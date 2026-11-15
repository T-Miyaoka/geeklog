<?php
// Isolated test: php -n -d extension=openssl myshop/tests/activation.php (from the repository root)
require __DIR__ . '/../plugins/myshop/activation.inc';

$failures = 0;
function check($name, $condition) { global $failures; echo ($condition ? 'ok   ' : 'FAIL ') . $name . PHP_EOL; if (!$condition) $failures++; }

$config = array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1');
$key = openssl_pkey_new($config);
openssl_pkey_export($key, $privatePem, null, $config);
$publicPem = openssl_pkey_get_details($key)['key'];

$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$revoked = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$installation = hash('sha256', 'machine');
$known = array(hash('sha256', $token) => true);
$lookups = 0;
$exists = function ($digest) use ($known, &$lookups) { $lookups++; return isset($known[$digest]); };
$issued = '2026-11-16T00:00:00Z';

list($code, $body) = MyShop_activation_handle(json_encode(array('token' => $token, 'installation_id' => $installation)), $exists, $privatePem, $issued);
check('valid token is activated', $code === 200 && $body['status'] === 'activated');
$c = $body['certificate'];
$payload = MyShop_activation_payload($c['token_ref'], $c['installation_id'], $c['issued_at']);
check('signature verifies with the public key', openssl_verify($payload, base64_decode($c['signature']), $publicPem, OPENSSL_ALGO_SHA256) === 1);
check('certificate does not contain the token or its database digest',
    strpos(json_encode($body), $token) === false && strpos(json_encode($body), hash('sha256', $token)) === false);
check('tampered installation fails verification',
    openssl_verify(MyShop_activation_payload($c['token_ref'], hash('sha256', 'other'), $c['issued_at']), base64_decode($c['signature']), $publicPem, OPENSSL_ALGO_SHA256) !== 1);

list($code, $body) = MyShop_activation_handle(json_encode(array('token' => $revoked, 'installation_id' => $installation)), $exists, $privatePem, $issued);
check('unknown or revoked token is refused', $code === 403 && $body['status'] === 'invalid_token');
$before = $lookups;
list($code) = MyShop_activation_handle(json_encode(array('token' => "x' OR '1'='1", 'installation_id' => $installation)), $exists, $privatePem, $issued);
check('malformed token is refused without a lookup', $code === 403 && $lookups === $before);
list($code) = MyShop_activation_handle(json_encode(array('token' => $token, 'installation_id' => 'abc')), $exists, $privatePem, $issued);
check('malformed installation is refused', $code === 400);
list($code) = MyShop_activation_handle('not json', $exists, $privatePem, $issued);
check('non-JSON body is refused', $code === 400);
list($code) = MyShop_activation_handle(str_repeat('a', MYSHOP_ACTIVATION_MAX_BODY + 1), $exists, $privatePem, $issued);
check('oversized body is refused', $code === 413);
list($code, $body) = MyShop_activation_handle(json_encode(array('token' => $token, 'installation_id' => $installation)), $exists, '', $issued);
check('missing signing key answers unavailable', $code === 503 && $body['status'] === 'unavailable');
list($code) = MyShop_activation_handle(json_encode(array('token' => $token, 'installation_id' => hash('sha256', 'second pc'))), $exists, $privatePem, $issued);
check('the same token activates another installation', $code === 200);

$rate = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'myshop-activation-rate-' . bin2hex(random_bytes(4));
$allowed = 0;
for ($i = 0; $i < MYSHOP_ACTIVATION_RATE_LIMIT + 3; $i++) if (MyShop_activation_rate_allow($rate, '203.0.113.5', 1000)) $allowed++;
check('rate limit allows the configured count', $allowed === MYSHOP_ACTIVATION_RATE_LIMIT);
check('rate limit resets after the window', MyShop_activation_rate_allow($rate, '203.0.113.5', 1000 + MYSHOP_ACTIVATION_RATE_WINDOW));
check('rate file stores no address', strpos(implode('', array_map('file_get_contents', glob($rate . '/*.json'))), '203.0.113.5') === false
    && strpos(implode('', glob($rate . '/*.json')), '203.0.113.5') === false);
array_map('unlink', glob($rate . '/*.json'));
rmdir($rate);

// Fixture for the game's verification test (printed only with --fixture).
if (in_array('--fixture', $argv, true)) {
    echo json_encode(array('public_key' => $publicPem, 'certificate' => $c), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
}
echo $failures === 0 ? "ALL PASSED\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
