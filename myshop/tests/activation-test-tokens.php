<?php
// Isolated test (SQLite in memory stands in for MySQL):
// php -n -d extension=pdo_sqlite -d extension=mbstring myshop/tests/activation-test-tokens.php (from the repository root)
require __DIR__ . '/../plugins/myshop/activation-test-tokens.inc';
require __DIR__ . '/../plugins/myshop/activation.inc';

$failures = 0;
function check($name, $condition) { global $failures; echo ($condition ? 'ok   ' : 'FAIL ') . $name . PHP_EOL; if (!$condition) $failures++; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
$pdo->exec('CREATE TABLE t (test_token_id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash TEXT NOT NULL UNIQUE, label TEXT NOT NULL,
  issued_by INTEGER NOT NULL, issued_at TEXT NOT NULL, expires_at TEXT NOT NULL, last_used_at TEXT NULL, revoked INTEGER NOT NULL DEFAULT 0,
  comment_tier INTEGER NOT NULL DEFAULT 0, support_token_id INTEGER NULL)');
$pdo->exec('CREATE TABLE s (token_id INTEGER PRIMARY KEY AUTOINCREMENT, orderid TEXT NOT NULL UNIQUE, token_hash TEXT NOT NULL UNIQUE,
  productid TEXT NOT NULL, tier INTEGER NOT NULL, issued_at TEXT NOT NULL, last_used_at TEXT NULL, revoked INTEGER NOT NULL DEFAULT 0)');
$pdo->exec("INSERT INTO s (orderid,token_hash,productid,tier,issued_at,revoked) VALUES ('PAYPAL-1','" . hash('sha256', 'real-supporter-token') . "','support_jpy500',2,'2026-11-01 00:00:00',0)");
$statements = array();
$db = function ($sql) use ($pdo, &$statements) {
    $statements[] = $sql;
    $result = $pdo->query($sql);
    if ($result === false) return false;
    return stripos(ltrim($sql), 'SELECT') === 0 ? $result->fetchAll(PDO::FETCH_ASSOC) : true;
};
$escape = function ($value) { return str_replace("'", "''", (string) $value); };
$now = 1794787200; // 2026-11-16T00:00:00Z

$token = MyShop_test_token_issue($db, $escape, 't', "  console での\t確認 ", 30, 2, $now);
check('issued token has the supporter token shape', MyShop_activation_token_valid($token));
$rows = MyShop_test_token_list($db, 't');
check('label is normalized and listed', count($rows) === 1 && $rows[0]['label'] === 'console での 確認' && (int) $rows[0]['issued_by'] === 2);
check('only the digest is stored', strpos(implode('|', $statements), $token) === false
    && $pdo->query('SELECT token_hash FROM t')->fetchColumn() === hash('sha256', $token));
check('list does not expose the digest', !isset($rows[0]['token_hash']));
check('expiry is the requested days later', $rows[0]['expires_at'] === '2026-12-16 00:00:00');

check('unexpired test token is accepted', MyShop_test_token_accept($db, $escape, 't', hash('sha256', $token), $now + 60));
check('use is recorded', $pdo->query('SELECT last_used_at FROM t')->fetchColumn() === '2026-11-16 00:01:00');
check('unknown digest is refused', !MyShop_test_token_accept($db, $escape, 't', hash('sha256', 'other'), $now));
check('malformed digest is refused', !MyShop_test_token_accept($db, $escape, 't', "x' OR '1'='1", $now));
check('expired test token is refused', !MyShop_test_token_accept($db, $escape, 't', hash('sha256', $token), $now + 30 * 86400));
check('state shows expired after the limit', MyShop_test_token_state($rows[0], $now + 31 * 86400) === 'expired');
check('state shows active before the limit', MyShop_test_token_state($rows[0], $now) === 'active');

check('revoke succeeds', MyShop_test_token_revoke($db, 't', (int) $rows[0]['test_token_id']));
check('revoked test token is refused', !MyShop_test_token_accept($db, $escape, 't', hash('sha256', $token), $now + 60));
check('state shows revoked', MyShop_test_token_state(MyShop_test_token_list($db, 't')[0], $now) === 'revoked');

// End to end through the activation handler with a real key.
$config = array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1');
if (extension_loaded('openssl')) {
    $key = openssl_pkey_new($config);
    openssl_pkey_export($key, $privatePem, null, $config);
    $second = MyShop_test_token_issue($db, $escape, 't', 'e2e', 1, 2, $now);
    $exists = function ($digest) use ($db, $escape, $now) { return MyShop_test_token_accept($db, $escape, 't', $digest, $now + 10); };
    list($code, $body) = MyShop_activation_handle(json_encode(array('token' => $second, 'installation_id' => hash('sha256', 'pc'))), $exists, $privatePem, '2026-11-16T00:00:10Z');
    check('test token activates through the handler', $code === 200 && $body['status'] === 'activated');
}

// Supporter messages (2026-11-16): a token issued with a tier is also a test order in the supporter-token table.
$plain = MyShop_test_token_issue($db, $escape, 't', 'activation only', 30, 2, $now);
check('a token without a tier is not registered for messages', (int) $pdo->query("SELECT COUNT(*) FROM s WHERE token_hash='" . hash('sha256', $plain) . "'")->fetchColumn() === 0);
$commenter = MyShop_test_token_issue($db, $escape, 't', 'message check', 7, 2, $now, 3, 's');
$order = $pdo->query("SELECT orderid,productid,tier,revoked FROM s WHERE token_hash='" . hash('sha256', $commenter) . "'")->fetch(PDO::FETCH_ASSOC);
check('a token with a tier is a TEST- order with that tier', $order && strpos($order['orderid'], MYSHOP_TEST_ORDER_PREFIX) === 0 && (int) $order['tier'] === 3 && $order['productid'] === 'test');
$listed = MyShop_test_token_list($db, 't')[0];
check('the list shows the message tier', (int) $listed['comment_tier'] === 3);
check('the test row points at the order', (int) $pdo->query("SELECT support_token_id FROM t WHERE token_hash='" . hash('sha256', $commenter) . "'")->fetchColumn() > 0);
// The query used by MyShop_support_comment_save, with the test condition.
$canPost = function ($token, $at) use ($pdo) {
    $sql = "SELECT t.token_id FROM s t WHERE t.token_hash='" . hash('sha256', $token) . "' AND t.revoked=0 AND " . MyShop_test_token_comment_condition('t', 't', $at) . ' LIMIT 1';
    return count($pdo->query($sql)->fetchAll()) === 1;
};
check('an active test token may post', $canPost($commenter, $now + 60));
check('a real supporter token may still post', $canPost('real-supporter-token', $now + 60));
check('an expired test token may not post', !$canPost($commenter, $now + 8 * 86400));
check('a real supporter token is not affected by test expiry', $canPost('real-supporter-token', $now + 8 * 86400));
// activate.php looks up the supporter table without test orders, then the test table (with its expiry).
$supporterHit = function ($token) use ($pdo) {
    return count($pdo->query("SELECT token_id FROM s WHERE token_hash='" . hash('sha256', $token) . "' AND revoked=0 AND NOT " . MyShop_test_order_condition())->fetchAll()) === 1;
};
check('activation ignores the test order in the supporter table', !$supporterHit($commenter) && $supporterHit('real-supporter-token'));
check('activation still accepts the test token through the test table', MyShop_test_token_accept($db, $escape, 't', hash('sha256', $commenter), $now + 60));
$testId = (int) $pdo->query("SELECT test_token_id FROM t WHERE token_hash='" . hash('sha256', $commenter) . "'")->fetchColumn();
check('revoking revokes the test order too', MyShop_test_token_revoke($db, 't', $testId, 's')
    && (int) $pdo->query("SELECT revoked FROM s WHERE token_hash='" . hash('sha256', $commenter) . "'")->fetchColumn() === 1);
check('a revoked test token may not post', !$canPost($commenter, $now + 60));
check('revoking a test token never touches real supporter tokens', (int) $pdo->query("SELECT revoked FROM s WHERE orderid='PAYPAL-1'")->fetchColumn() === 0);
$thrown = false;
try { MyShop_test_token_issue($db, $escape, 't', 'bad tier', 7, 2, $now, 5, 's'); } catch (InvalidArgumentException $e) { $thrown = true; }
check('an unknown tier is refused', $thrown);
check('upgrade adds only the missing columns', count(MyShop_test_token_upgrade_sql('t', array('test_token_id', 'comment_tier'))) === 1
    && count(MyShop_test_token_upgrade_sql('t', array('comment_tier', 'support_token_id'))) === 0);

foreach (array(array('', 30), array(str_repeat('あ', MYSHOP_TEST_TOKEN_LABEL_MAX + 1), 30), array('ok', 0), array('ok', MYSHOP_TEST_TOKEN_MAX_DAYS + 1)) as $case) {
    $thrown = false;
    try { MyShop_test_token_validate($case[0], $case[1]); } catch (InvalidArgumentException $e) { $thrown = true; }
    check('invalid input is refused (' . mb_strlen($case[0]) . ' chars, ' . $case[1] . ' days)', $thrown);
}
check('label of the maximum length is allowed', MyShop_test_token_validate(str_repeat('あ', MYSHOP_TEST_TOKEN_LABEL_MAX), 365) !== '');

echo $failures === 0 ? "ALL PASSED\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
