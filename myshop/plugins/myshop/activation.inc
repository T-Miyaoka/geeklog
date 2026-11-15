<?php
/**
 * Ashwind Chronicle activation with a supporter token (MyShop).
 *
 * The game sends the supporter token issued after a PayPal order and its installation ID.
 * The token is accepted when its SHA-256 digest is in myshop_support_token and not revoked.
 * The answer is an activation certificate signed with the site's ECDSA P-256 key; the game
 * verifies it with the public key it embeds, so editing the local file cannot fake it.
 * A token may activate any number of installations (user decision 2026-11-16).
 *
 * Pure functions only; database access goes through the callable passed to MyShop_activation_handle.
 */

const MYSHOP_ACTIVATION_VERSION = 1;
const MYSHOP_ACTIVATION_MAX_BODY = 4096;
const MYSHOP_ACTIVATION_RATE_LIMIT = 20;      // requests per address
const MYSHOP_ACTIVATION_RATE_WINDOW = 3600;   // seconds

/** Same shape as MyShop_support_token_generate (43 characters of base64url). */
function MyShop_activation_token_valid($token)
{
    return is_string($token) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
}

function MyShop_activation_installation_valid($installationId)
{
    return is_string($installationId) && preg_match('/^[0-9a-f]{64}$/D', $installationId) === 1;
}

/** Reference stored in the certificate. It is not the database digest, so the file does not reveal it. */
function MyShop_activation_token_reference($token)
{
    return substr(hash('sha256', 'ashwind-activation|' . hash('sha256', $token)), 0, 32);
}

/** The exact bytes the signature covers. The game rebuilds the same text. */
function MyShop_activation_payload($tokenReference, $installationId, $issuedAt)
{
    return "AWC-ACTIVATION\n" . MYSHOP_ACTIVATION_VERSION . "\n" . $tokenReference . "\n" . $installationId . "\n" . $issuedAt;
}

function MyShop_activation_sign($payload, $privateKeyPem)
{
    $key = openssl_pkey_get_private($privateKeyPem);
    if ($key === false) throw new RuntimeException('The activation signing key could not be read.');
    $signature = '';
    if (!openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('The activation certificate could not be signed.');
    }
    return base64_encode($signature);
}

/**
 * Fixed-window counter per address digest. Returns false when the limit is exceeded.
 * Stores only a digest of the address and the window start.
 */
function MyShop_activation_rate_allow($directory, $address, $now)
{
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('The activation rate directory is not available.');
    }
    $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', 'rate|' . $address) . '.json';
    $handle = fopen($path, 'c+');
    if ($handle === false) throw new RuntimeException('The activation rate file is not available.');
    try {
        flock($handle, LOCK_EX);
        $state = json_decode((string) stream_get_contents($handle), true);
        if (!is_array($state) || !isset($state['start'], $state['count']) || $now - (int) $state['start'] >= MYSHOP_ACTIVATION_RATE_WINDOW) {
            $state = array('start' => $now, 'count' => 0);
        }
        $state['count'] = (int) $state['count'] + 1;
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state));
        fflush($handle);
        return $state['count'] <= MYSHOP_ACTIVATION_RATE_LIMIT;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Handles one request body. $tokenExists(string $sha256Hex): bool looks up an unrevoked token.
 * Returns array(httpStatus, responseArray).
 */
function MyShop_activation_handle($body, callable $tokenExists, $privateKeyPem, $issuedAt)
{
    if (!is_string($body) || strlen($body) > MYSHOP_ACTIVATION_MAX_BODY) {
        return array(413, array('status' => 'invalid_request'));
    }
    $request = json_decode($body, true);
    if (!is_array($request)) return array(400, array('status' => 'invalid_request'));
    $token = isset($request['token']) ? trim((string) $request['token']) : '';
    $installationId = isset($request['installation_id']) ? strtolower(trim((string) $request['installation_id'])) : '';
    if (!MyShop_activation_installation_valid($installationId)) return array(400, array('status' => 'invalid_request'));
    if (!MyShop_activation_token_valid($token) || !$tokenExists(hash('sha256', $token))) {
        return array(403, array('status' => 'invalid_token'));
    }
    if (!is_string($privateKeyPem) || $privateKeyPem === '') return array(503, array('status' => 'unavailable'));
    $reference = MyShop_activation_token_reference($token);
    $signature = MyShop_activation_sign(MyShop_activation_payload($reference, $installationId, $issuedAt), $privateKeyPem);
    return array(200, array(
        'status' => 'activated',
        'certificate' => array(
            'version' => MYSHOP_ACTIVATION_VERSION,
            'token_ref' => $reference,
            'installation_id' => $installationId,
            'issued_at' => $issuedAt,
            'signature' => $signature,
        ),
    ));
}
