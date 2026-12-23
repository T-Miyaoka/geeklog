<?php
// "いいねして閉じる" (like and close) in the reply inbox. Replaces the X API with a fake transport; no live requests.
require_once __DIR__ . '/../plugins/xpost/classes/Core.php';
require_once __DIR__ . '/../plugins/xpost/classes/View.php';
use Happa\XPost\Store;
use Happa\XPost\Client;
use Happa\XPost\Feedback;
use Happa\XPost\Budget;
use Happa\XPost\View;
$root = getenv('XPOST_TEST_DIR'); if (!$root) { throw new RuntimeException('Set XPOST_TEST_DIR'); }
if (!is_dir($root)) { mkdir($root, 0750, true); }
$count = 0;
function check($ok, $label) { global $count; if (!$ok) { throw new RuntimeException('FAIL: ' . $label); } ++$count; echo "PASS: $label\n"; }
function rejects($fn, $label) { try { $fn(); } catch (Throwable $e) { check(true, $label); return $e; } check(false, $label); }
$config = array('username' => '__MeeSan__', 'api_key' => 'key', 'api_secret' => 'secret', 'access_token' => 'token', 'access_secret' => 'secret2');
$entry = array('state' => 'posted', 'post_id' => '100', 'username' => '__MeeSan__', 'user_id' => '1', 'sids' => array('example_ja'), 'at' => gmdate('c'), 'url' => 'https://x.com/__MeeSan__/status/100');
$thanks = array('root' => '100', 'root_key' => 'root', 'received' => time(), 'status' => 'needs_review',
    'source' => array('id' => '301', 'text' => '🎵ありがとうございます', 'parent' => '250', 'direct' => false),
    'analysis' => array('status' => 'needs_review', 'summary' => 'いいね推奨：返信不要。', 'draft' => ''));
$drafted = $thanks; $drafted['status'] = 'reaction'; $drafted['source']['id'] = '302';
$drafted['analysis'] = array('status' => 'reaction', 'summary' => 'thanks', 'draft' => 'ありがとうございます！');
function fixture($policy = true) {
    global $root, $config, $entry, $thanks, $drafted;
    $store = new Store($root . '/likes-' . bin2hex(random_bytes(4)));
    $store->configure($config);
    $store->write('history', array('root' => $entry));
    $store->write('feedback', array('roots' => array(), 'last_sync' => time(), 'items' => array('301' => $thanks, '302' => $drafted)));
    if ($policy) { $store->write('reply-policy', array('user_enabled' => true, 'x_approval_reference' => 'https://example.invalid/approval')); }
    return $store;
}
$calls = array();
function transport($likeStatus = 200, $likeBody = '{"data":{"liked":true}}') {
    global $calls;
    return function ($method, $url, $headers, $body) use ($likeStatus, $likeBody, &$calls) {
        $calls[] = array($method, $url, $body);
        if ($method === 'GET' && str_ends_with($url, '/2/users/me')) { return array('status' => 200, 'body' => '{"data":{"id":"1","username":"__MeeSan__"}}'); }
        if ($method === 'POST' && str_ends_with($url, '/2/users/1/likes')) { return array('status' => $likeStatus, 'body' => $likeBody); }
        return array('status' => 404, 'body' => '{}');
    };
}
$v = Feedback::draftVersion($thanks, $config);

// Disabled policy: rejected before any API call.
$store = fixture(false); $calls = array();
rejects(function () use ($store, $v, $config) { (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(), $store)); }, 'Like rejected while explicit sends are disabled');
check($calls === array(), 'Disabled like performs zero network calls');

// Success: one identity check, one like, the reply is closed and kept out of the inbox.
$store = fixture(); $calls = array();
$item = (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(), $store));
check(count($calls) === 2 && $calls[1][0] === 'POST' && json_decode($calls[1][2], true) === array('tweet_id' => '301'), 'One like request with the reply ID after the account check');
check($item['like']['state'] === 'liked' && $item['review']['state'] === 'handled' && $item['review']['liked'] === true, 'Liked reply is recorded and closed');
check(!isset(Feedback::inbox($store->read('feedback'), array())['301']), 'Liked reply disappears from the inbox');
check($store->read('reply-history') === array(), 'Like writes no reply-history entry');
$budget = Budget::state($store); check($budget['spent'] === 25 && $budget['reserved'] === 0, 'Account check and like settle 10 + 15 in the budget');
$calls = array();
rejects(function () use ($store, $v, $config) { (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(), $store)); }, 'Second like of the same reply rejected');
check($calls === array(), 'Second like performs zero network calls');

// Only replies without a reply draft can be liked and closed.
$calls = array();
rejects(function () use ($store, $drafted, $config) { (new Feedback($store))->like('302', Feedback::draftVersion($drafted, $config), 2, $config, new Client($config, transport(), $store)); }, 'Reply with a draft cannot be liked and closed');
rejects(function () use ($config) { $s = fixture(); (new Feedback($s))->like('301', str_repeat('0', 64), 2, $config, new Client($config, transport(), $s)); }, 'Stale version rejected');
rejects(function () use ($config, $v) { $s = fixture(); (new Feedback($s))->like('301', $v, 1, $config, new Client($config, transport(), $s)); }, 'Anonymous UID rejected');
check($calls === array(), 'Rejected likes perform zero network calls');

// Clear refusal: recorded as failed, still listed, may be tried again.
$store = fixture(); $calls = array();
rejects(function () use ($store, $v, $config) { (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(403, '{"errors":[{"code":453}]}'), $store)); }, 'Refused like reports an error');
$state = $store->read('feedback');
check($state['items']['301']['like']['state'] === 'failed' && empty($state['items']['301']['review']) && isset(Feedback::inbox($state, array())['301']), 'Refused like stays listed as failed');
$item = (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(), $store));
check($item['like']['state'] === 'liked', 'Failed like can be tried again');

// Unknown outcome: never retried; still listed; can be closed with 「返信しない」.
foreach (array(array(500, '{}'), array(200, '{"data":{"liked":false}}')) as $case) {
    $store = fixture(); $calls = array();
    rejects(function () use ($store, $v, $config, $case) { (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport($case[0], $case[1]), $store)); }, 'Like with HTTP ' . $case[0] . ' is not reported as done');
    $state = $store->read('feedback');
    check($state['items']['301']['like']['state'] === 'uncertain' && isset(Feedback::inbox($state, array())['301']), 'Unknown like outcome (HTTP ' . $case[0] . ') stays listed');
    $calls = array();
    rejects(function () use ($store, $v, $config) { (new Feedback($store))->like('301', $v, 2, $config, new Client($config, transport(), $store)); }, 'Unknown like outcome is never retried');
    check($calls === array(), 'Retry refusal performs zero network calls');
    (new Feedback($store))->resolve('301', $v, 2, $config);
    check(!isset(Feedback::inbox($store->read('feedback'), array())['301']), 'Unknown like can be closed after checking on X');
}

// Screen.
define('CSRF_TOKEN', '_glsectoken');
$store = fixture();
$model = array('base' => '/admin/plugins/xpost/index.php', 'css' => 'style.css', 'token' => 'csrf', 'config' => $config, 'message' => '', 'error' => '',
    'search' => '', 'selected' => array(), 'recent' => array(), 'articles' => array(), 'text' => '', 'preview' => '', 'history' => array('root' => $entry),
    'feedback' => $store->read('feedback'), 'reply_history' => array(), 'reply_enabled' => true);
$html = View::render($model);
check(substr_count($html, 'value="like_reply"') === 1 && strpos($html, 'いいねして閉じる') !== false, 'Like button shown once, only for the reply without a draft');
$model['reply_enabled'] = false;
check(strpos(View::render($model), 'value="like_reply"') === false, 'No like button while explicit sends are disabled');
$model['reply_enabled'] = true;
$state = $store->read('feedback'); $state['items']['301']['like'] = array('state' => 'uncertain'); $model['feedback'] = $state;
$html = View::render($model);
check(strpos($html, 'value="like_reply"') === false && strpos($html, 'いいねの結果を確認できませんでした') !== false, 'Unknown like shows a check-on-X hint without the like button');
echo 'TOTAL: ' . $count . " like checks passed; no live X requests\n";
