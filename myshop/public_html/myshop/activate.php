<?php
/**
 * POST https://www.happa.bz/myshop/activate.php
 * Body: {"token": "<supporter token>", "installation_id": "<64 hex>"}
 * 200 {"status":"activated","certificate":{...}} / 400 invalid_request / 403 invalid_token
 * 405 method / 413 too large / 429 rate_limited / 503 unavailable
 * The raw token is never stored or logged.
 */
require_once '../lib-common.php';
require_once $_CONF['path'] . 'plugins/myshop/activation.inc';
// functions.inc (loaded by lib-common) already includes it; requiring it again by another spelling of the path would redeclare it.
if (!function_exists('MyShop_test_token_table')) require_once $_CONF['path'] . 'plugins/myshop/activation-test-tokens.inc';

function MyShop_activation_respond($code, $payload)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!in_array('myshop', $_PLUGINS)) MyShop_activation_respond(503, array('status' => 'unavailable'));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    MyShop_activation_respond(405, array('status' => 'invalid_request'));
}

$dataDirectory = rtrim($_CONF['path_data'], '/\\') . DIRECTORY_SEPARATOR . 'myshop';
try {
    $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (!MyShop_activation_rate_allow($dataDirectory . DIRECTORY_SEPARATOR . 'activation-rate', $address, time())) {
        header('Retry-After: ' . MYSHOP_ACTIVATION_RATE_WINDOW);
        MyShop_activation_respond(429, array('status' => 'rate_limited'));
    }
    $body = (string) file_get_contents('php://input', false, null, 0, MYSHOP_ACTIVATION_MAX_BODY + 1);
    $keyPath = $dataDirectory . DIRECTORY_SEPARATOR . 'activation-signing-key.pem';
    $privateKey = is_readable($keyPath) ? (string) file_get_contents($keyPath) : '';
    $tokenExists = function ($digest) use ($_TABLES) {
        $safe = DB_escapeString($digest);
        // Test orders (registered for supporter messages) are judged by the test-token table below, with its expiry.
        $id = DB_getItem($_TABLES['myshop_support_token'], 'token_id', "token_hash='{$safe}' AND revoked=0 AND NOT " . MyShop_test_order_condition());
        if ($id !== '' && $id !== false && $id !== null) return true;
        // Test tokens issued on the administration screen (admin/plugins/myshop/activation-test-tokens.php).
        $testTable = MyShop_test_token_table();
        $exists = DB_query("SHOW TABLES LIKE '" . DB_escapeString($testTable) . "'", 1);
        if ($exists === false || DB_numRows($exists) === 0) return false;
        $db = function ($sql) {
            $result = DB_query($sql, 1);
            if ($result === false || DB_error()) return false;
            if (stripos(ltrim($sql), 'SELECT') !== 0) return true;
            $rows = array();
            while ($row = DB_fetchArray($result, false)) $rows[] = $row;
            return $rows;
        };
        return MyShop_test_token_accept($db, function ($value) { return DB_escapeString($value); }, $testTable, $digest, time());
    };
    list($code, $payload) = MyShop_activation_handle($body, $tokenExists, $privateKey, gmdate('Y-m-d\TH:i:s\Z'));
    MyShop_activation_respond($code, $payload);
} catch (Throwable $e) {
    COM_errorLog('MyShop activation: ' . get_class($e) . ' ' . $e->getMessage());
    MyShop_activation_respond(503, array('status' => 'unavailable'));
}
