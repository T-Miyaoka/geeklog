<?php
/**
 * Test supporter tokens for Ashwind Chronicle activation (2026-11-16).
 *
 * Issued only from the administration screen (Root). They have the same shape as the tokens issued after a
 * PayPal order (43 characters of base64url), so the game cannot tell them apart, but they live in their own
 * table: they are not orders, and they can expire or be revoked. A token issued with a supporter-message tier
 * (2026-11-16) is also registered in myshop_support_token with an order ID starting with "TEST-", so the
 * existing supporter-message form accepts it; its messages are shown only to MyShop administrators.
 * Only the SHA-256 digest is stored; the raw token is shown once when it is issued.
 *
 * Database access goes through the $db callable so the functions can be tested without Geeklog:
 *   $db(string $sql): array of associative rows for SELECT, true/false otherwise.
 */

const MYSHOP_TEST_TOKEN_MAX_DAYS = 365;
const MYSHOP_TEST_TOKEN_LABEL_MAX = 60;
const MYSHOP_TEST_ORDER_PREFIX = 'TEST-';

function MyShop_test_token_table()
{
    global $_DB_table_prefix;
    return (isset($_DB_table_prefix) ? $_DB_table_prefix : '') . 'myshop_activation_test_token';
}

function MyShop_test_token_create_sql($table)
{
    return "CREATE TABLE IF NOT EXISTS {$table} (
  test_token_id bigint unsigned NOT NULL auto_increment,
  token_hash char(64) NOT NULL,
  label varchar(" . MYSHOP_TEST_TOKEN_LABEL_MAX . ") NOT NULL,
  issued_by mediumint unsigned NOT NULL,
  issued_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  last_used_at datetime NULL,
  revoked tinyint(1) NOT NULL default 0,
  comment_tier tinyint unsigned NOT NULL default 0,
  support_token_id bigint unsigned NULL,
  PRIMARY KEY (test_token_id),
  UNIQUE KEY token_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
}

/** Columns added after the first release of the table (2026-11-16). Returns ALTER statements still needed. */
function MyShop_test_token_upgrade_sql($table, array $existingColumns)
{
    $sql = array();
    if (!in_array('comment_tier', $existingColumns, true)) $sql[] = "ALTER TABLE {$table} ADD COLUMN comment_tier tinyint unsigned NOT NULL default 0";
    if (!in_array('support_token_id', $existingColumns, true)) $sql[] = "ALTER TABLE {$table} ADD COLUMN support_token_id bigint unsigned NULL";
    return $sql;
}

/** SQL condition for myshop_support_token rows that are test tokens (alias optional). */
function MyShop_test_order_condition($alias = '')
{
    $column = ($alias === '' ? '' : $alias . '.') . 'orderid';
    return "{$column} LIKE '" . MYSHOP_TEST_ORDER_PREFIX . "%'";
}

function MyShop_test_token_generate()
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/** Validates the label and the lifetime. Returns the normalized label or throws. */
function MyShop_test_token_validate($label, $days)
{
    $label = trim(preg_replace('/\s+/u', ' ', (string) $label));
    if ($label === '') throw new InvalidArgumentException('用途（ラベル）を入力してください。');
    if (function_exists('mb_strlen') ? mb_strlen($label, 'UTF-8') > MYSHOP_TEST_TOKEN_LABEL_MAX : strlen($label) > MYSHOP_TEST_TOKEN_LABEL_MAX * 3) {
        throw new InvalidArgumentException('用途は ' . MYSHOP_TEST_TOKEN_LABEL_MAX . ' 文字以内にしてください。');
    }
    if (!is_int($days) || $days < 1 || $days > MYSHOP_TEST_TOKEN_MAX_DAYS) {
        throw new InvalidArgumentException('有効日数は 1〜' . MYSHOP_TEST_TOKEN_MAX_DAYS . ' 日にしてください。');
    }
    return $label;
}

/**
 * Issues one test token and returns it (the only time it is available).
 * $escape(string): string is the SQL string escaper (DB_escapeString in Geeklog).
 */
function MyShop_test_token_issue(callable $db, callable $escape, $table, $label, $days, $uid, $now, $commentTier = 0, $supportTable = '')
{
    $label = MyShop_test_token_validate($label, $days);
    $commentTier = (int) $commentTier;
    if ($commentTier < 0 || $commentTier > 4) throw new InvalidArgumentException('応援コメントのプランが正しくありません。');
    if ($commentTier > 0 && $supportTable === '') throw new InvalidArgumentException('支援トークンの表が指定されていません。');
    $issued = gmdate('Y-m-d H:i:s', $now);
    $expires = gmdate('Y-m-d H:i:s', $now + $days * 86400);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $token = MyShop_test_token_generate();
        $hash = hash('sha256', $token);
        $ok = $db("INSERT INTO {$table} (token_hash,label,issued_by,issued_at,expires_at,revoked,comment_tier) VALUES ('"
            . $escape($hash) . "','" . $escape($label) . "'," . (int) $uid . ",'{$issued}','{$expires}',0,{$commentTier})");
        if ($ok === false) continue;
        if ($commentTier > 0) {
            // The supporter-message form looks only at myshop_support_token; register the token there as a test order.
            $order = MYSHOP_TEST_ORDER_PREFIX . bin2hex(random_bytes(8));
            $registered = $db("INSERT INTO {$supportTable} (orderid,token_hash,productid,tier,issued_at,revoked) VALUES ('"
                . $escape($order) . "','" . $escape($hash) . "','test',{$commentTier},'{$issued}',0)");
            $rows = $registered === false ? false : $db("SELECT token_id FROM {$supportTable} WHERE token_hash='" . $escape($hash) . "' LIMIT 1");
            if (!is_array($rows) || count($rows) !== 1) {
                $db("UPDATE {$table} SET revoked=1 WHERE token_hash='" . $escape($hash) . "'");
                throw new RuntimeException('応援コメント用の登録ができませんでした。');
            }
            $db("UPDATE {$table} SET support_token_id=" . (int) $rows[0]['token_id'] . " WHERE token_hash='" . $escape($hash) . "'");
        }
        return $token;
    }
    throw new RuntimeException('テスト用トークンを登録できませんでした。');
}

/** Rows for the administration list, newest first (no digests). */
function MyShop_test_token_list(callable $db, $table, $limit = 50)
{
    $rows = $db("SELECT test_token_id,label,issued_by,issued_at,expires_at,last_used_at,revoked,comment_tier FROM {$table} ORDER BY test_token_id DESC LIMIT " . (int) $limit);
    return is_array($rows) ? $rows : array();
}

function MyShop_test_token_revoke(callable $db, $table, $id, $supportTable = '')
{
    $id = (int) $id;
    if ($supportTable !== '') {
        // Also revoke the test order, so the token can no longer post and its message leaves the wall.
        $rows = $db("SELECT support_token_id FROM {$table} WHERE test_token_id={$id}");
        if (is_array($rows) && count($rows) === 1 && (int) $rows[0]['support_token_id'] > 0) {
            if ($db("UPDATE {$supportTable} SET revoked=1 WHERE token_id=" . (int) $rows[0]['support_token_id'] . " AND " . MyShop_test_order_condition()) === false) return false;
        }
    }
    return $db("UPDATE {$table} SET revoked=1 WHERE test_token_id={$id}") !== false;
}

/**
 * Condition for the supporter-message form: a test order may post only while its test token is active.
 * $supportAlias names myshop_support_token in the caller's query.
 */
function MyShop_test_token_comment_condition($table, $supportAlias, $now)
{
    $at = gmdate('Y-m-d H:i:s', $now);
    return "(NOT " . MyShop_test_order_condition($supportAlias) . " OR EXISTS (SELECT 1 FROM {$table} x WHERE x.token_hash={$supportAlias}.token_hash AND x.revoked=0 AND x.expires_at>'{$at}'))";
}

/** True when the digest belongs to an unrevoked, unexpired test token; records the use. */
function MyShop_test_token_accept(callable $db, callable $escape, $table, $digest, $now)
{
    if (!preg_match('/^[0-9a-f]{64}$/D', (string) $digest)) return false;
    $at = gmdate('Y-m-d H:i:s', $now);
    $rows = $db("SELECT test_token_id FROM {$table} WHERE token_hash='" . $escape($digest) . "' AND revoked=0 AND expires_at>'{$at}' LIMIT 1");
    if (!is_array($rows) || count($rows) === 0) return false;
    $db("UPDATE {$table} SET last_used_at='{$at}' WHERE test_token_id=" . (int) $rows[0]['test_token_id']);
    return true;
}

/** Status label for the list. */
function MyShop_test_token_state(array $row, $now)
{
    if ((int) $row['revoked'] === 1) return 'revoked';
    return strtotime($row['expires_at'] . ' UTC') <= $now ? 'expired' : 'active';
}
