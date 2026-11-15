<?php
/**
 * Test supporter tokens for Ashwind Chronicle activation (2026-11-16).
 *
 * Issued only from the administration screen (Root). They have the same shape as the tokens issued after a
 * PayPal order (43 characters of base64url), so the game cannot tell them apart, but they live in their own
 * table: they are not orders, they cannot post supporter messages, and they can expire or be revoked.
 * Only the SHA-256 digest is stored; the raw token is shown once when it is issued.
 *
 * Database access goes through the $db callable so the functions can be tested without Geeklog:
 *   $db(string $sql): array of associative rows for SELECT, true/false otherwise.
 */

const MYSHOP_TEST_TOKEN_MAX_DAYS = 365;
const MYSHOP_TEST_TOKEN_LABEL_MAX = 60;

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
  PRIMARY KEY (test_token_id),
  UNIQUE KEY token_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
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
function MyShop_test_token_issue(callable $db, callable $escape, $table, $label, $days, $uid, $now)
{
    $label = MyShop_test_token_validate($label, $days);
    $issued = gmdate('Y-m-d H:i:s', $now);
    $expires = gmdate('Y-m-d H:i:s', $now + $days * 86400);
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $token = MyShop_test_token_generate();
        $hash = hash('sha256', $token);
        $ok = $db("INSERT INTO {$table} (token_hash,label,issued_by,issued_at,expires_at,revoked) VALUES ('"
            . $escape($hash) . "','" . $escape($label) . "'," . (int) $uid . ",'{$issued}','{$expires}',0)");
        if ($ok !== false) return $token;
    }
    throw new RuntimeException('テスト用トークンを登録できませんでした。');
}

/** Rows for the administration list, newest first (no digests). */
function MyShop_test_token_list(callable $db, $table, $limit = 50)
{
    $rows = $db("SELECT test_token_id,label,issued_by,issued_at,expires_at,last_used_at,revoked FROM {$table} ORDER BY test_token_id DESC LIMIT " . (int) $limit);
    return is_array($rows) ? $rows : array();
}

function MyShop_test_token_revoke(callable $db, $table, $id)
{
    return $db("UPDATE {$table} SET revoked=1 WHERE test_token_id=" . (int) $id) !== false;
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
