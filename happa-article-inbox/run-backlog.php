<?php
/** Private, authenticated Backlog work-history inbox. No HTTP entry point. */
// The token-authenticated API (public_html/admin/plugins/backlog/api.php) loads this file as a library
// to validate requests before queueing them; this file itself stays outside public_html.
if (PHP_SAPI !== 'cli' && !defined('HAPPA_BACKLOG_LIBRARY_ONLY')) {
    http_response_code(404);
    exit(1);
}
$attachmentLibrary = dirname(__DIR__) . '/plugins/backlog/attachments.inc';
require_once is_file($attachmentLibrary) ? $attachmentLibrary : dirname(__DIR__) . '/backlog/plugins/backlog/attachments.inc';

function backlogValidateRequest($request)
{
    if (!is_array($request) || ($request['schema_version'] ?? null) !== 1) {
        throw new RuntimeException('Unsupported Backlog request schema.');
    }
    if (($request['kind'] ?? '') === 'attachment') {
        return backlogValidateAttachmentRequest($request);
    }
    if (($request['kind'] ?? 'ticket') === 'status') {
        return backlogValidateStatusRequest($request);
    }
    if (isset($request['kind']) && $request['kind'] !== 'ticket') {
        throw new RuntimeException('Backlog request kind must be ticket, status or attachment.');
    }
    if (!is_string($request['source_id'] ?? null) || !preg_match('/^[a-f0-9-]{36}$/D', $request['source_id'])) {
        throw new RuntimeException('A source chat UUID is required.');
    }
    foreach (array('title' => 255, 'text' => 50000) as $name => $limit) {
        if (!is_string($request[$name] ?? null) || trim($request[$name]) === '' || strlen($request[$name]) > $limit) {
            throw new RuntimeException('Missing or oversized Backlog ' . $name . '.');
        }
    }
    if (!is_int($request['status'] ?? null) || $request['status'] < 0 || $request['status'] > 6) {
        throw new RuntimeException('Backlog status must be an integer from 0 to 6.');
    }
    if (isset($request['category']) && !in_array($request['category'], array('improvement', 'other'), true)) {
        throw new RuntimeException('Backlog category must be improvement or other.');
    }
    if (isset($request['comment'])) {
        if (!is_string($request['comment']) || strlen($request['comment']) > 16000 || !is_string($request['event_id'] ?? null) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $request['event_id'])) {
            throw new RuntimeException('A bounded comment and stable event ID are required.');
        }
    }
    $hash = md5('codex-task:' . $request['source_id']);
    // Match the existing varchar(32) GUID format accepted by Backlog.
    $request['ticket_id'] = substr($hash, 0, 8) . '-' . substr($hash, 8, 4) . '-' . substr($hash, 12, 4) . '-' . substr($hash, 16, 4) . '-' . substr($hash, 20, 8);
    $request['marker'] = 'Codex作業ID: ' . $request['source_id'];
    return $request;
}

function backlogValidateAttachmentRequest($request)
{
    $keys = array('schema_version', 'kind', 'ticket_id', 'filename', 'content_base64', 'sha256');
    if (array_diff(array_keys($request), $keys) || array_diff($keys, array_keys($request))) {
        throw new RuntimeException('Attachment requests require only schema_version, kind, ticket_id, filename, content_base64 and sha256.');
    }
    if (!is_string($request['ticket_id']) || !preg_match('/\A[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-(?:[0-9A-F]{8}|[0-9A-F]{12})\z/i', $request['ticket_id']) ||
        !is_string($request['sha256']) || !preg_match('/\A[0-9a-f]{64}\z/', $request['sha256'])) {
        throw new RuntimeException('Invalid attachment ticket ID or SHA-256.');
    }
    // The existing Backlog filename column is varchar(50).
    if (!is_string($request['filename']) || strlen($request['filename']) > 50 ||
        !is_string($request['content_base64']) || strlen($request['content_base64']) > 4 * ceil(BACKLOG_ATTACHMENT_MAX_BYTES / 3)) {
        throw new RuntimeException('Attachment filename or content exceeds the allowed limit.');
    }
    $bytes = base64_decode($request['content_base64'], true);
    if ($bytes === false || !hash_equals($request['sha256'], hash('sha256', $bytes))) {
        throw new RuntimeException('Attachment content or SHA-256 is invalid.');
    }
    BACKLOG_attachmentMime($request['filename'], $bytes, BACKLOG_ATTACHMENT_MAX_BYTES);
    return $request;
}

function backlogApplyAttachmentRequest($request)
{
    global $_TABLES;
    $id = DB_escapeString($request['ticket_id']);
    $table = $_TABLES['backlog_ticket'];
    $existing = DB_fetchArray(DB_query("SELECT * FROM {$table} WHERE ticketid = '{$id}'"));
    if (!$existing || !BACKLOG_canModifyTicket($request['ticket_id'])) {
        throw new RuntimeException('Attachment target is missing or cannot be modified.');
    }
    $configuration = config::get_instance()->get_config('backlog');
    $bytes = base64_decode($request['content_base64'], true);
    BACKLOG_attachmentMime($request['filename'], $bytes, min(BACKLOG_ATTACHMENT_MAX_BYTES, (int) ($configuration['maxfilesize'] * 1024 * 1024)));
    $ticketId = $existing['ticketid'];
    $reference = 'backlog-file:v1:' . $request['sha256'] . ':' . strlen($bytes);
    $attachmentId = hash('sha256', $ticketId . "\0" . $request['filename'] . "\0" . $request['sha256']);
    $matchesLegacy = $existing['filename'] === $request['filename'] &&
        ($existing['filedata'] === $reference || $existing['filedata'] === BACKLOG_unpack($bytes));
    $matches = $matchesLegacy;
    if (!$matchesLegacy) {
        BACKLOG_ensureAttachmentSchema();
        $table = BACKLOG_attachmentTable();
        $row = DB_fetchArray(DB_query("SELECT * FROM {$table} WHERE attachment_id = '{$attachmentId}'"));
        $matches = (bool) $row;
        $reference = BACKLOG_storeAttachment($bytes);
        $name = DB_escapeString($request['filename']);
        $id = DB_escapeString($ticketId);
        $createdAt = (int) floor(microtime(true) * 1000);
        // The unique identity makes concurrent retries idempotent; the SELECT holds the parent read lock.
        DB_query("INSERT INTO {$table} (attachment_id, ticket_id, filename, reference, created_at)
            SELECT '{$attachmentId}', ticketid, '{$name}', '{$reference}', {$createdAt}
            FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'
            ON DUPLICATE KEY UPDATE attachment_id = attachment_id");
        $saved = DB_fetchArray(DB_query("SELECT * FROM {$table} WHERE attachment_id = '{$attachmentId}' AND ticket_id = '{$id}'"));
        if (!$saved || $saved['filename'] !== $request['filename'] || $saved['reference'] !== $reference) {
            throw new RuntimeException('Attachment read-back verification failed.');
        }
    }
    if ((!$matchesLegacy || $existing['filedata'] === $reference) && BACKLOG_readAttachment($reference) !== $bytes) {
        throw new RuntimeException('Attachment file read-back verification failed.');
    }
    $id = DB_escapeString($ticketId);
    $savedTicket = DB_fetchArray(DB_query("SELECT text FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$savedTicket) { throw new RuntimeException('Attachment target was deleted during registration.'); }
    return array('status' => 'completed', 'kind' => 'attachment', 'ticket_id' => $ticketId,
        'ticket_url' => 'https://www.happa.bz/admin/plugins/backlog/index.php?mode=comment&id=' . $ticketId,
        'attachment' => array('id' => $matchesLegacy ? 'legacy' : $attachmentId,
            'filename' => $request['filename'], 'bytes' => strlen($bytes), 'sha256' => $request['sha256'],
            'url' => BACKLOG_attachmentUrl($ticketId, $matchesLegacy ? '' : $attachmentId)),
        'ticket_text_sha256' => hash('sha256', $savedTicket['text']), 'already_attached' => $matches,
        'verified_at' => date(DATE_ATOM), 'authenticated' => true, 'backlog_admin' => true);
}
/**
 * Status-only change for any existing ticket (including tickets created on the admin screen).
 * Title, description, classification, dates and holder are never touched; the reason is kept as a comment.
 */
function backlogValidateStatusRequest($request)
{
    $allowed = array('schema_version', 'kind', 'ticket_id', 'status', 'event_id', 'comment');
    if (array_diff(array_keys($request), $allowed)) {
        throw new RuntimeException('A status request accepts only ticket_id, status, event_id and comment.');
    }
    if (!is_string($request['ticket_id'] ?? null) || !preg_match('/\A[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-(?:[0-9A-F]{8}|[0-9A-F]{12})\z/i', $request['ticket_id'])) {
        throw new RuntimeException('A status request requires an existing Backlog ticket ID.');
    }
    if (!is_int($request['status'] ?? null) || $request['status'] < 0 || $request['status'] > 6) {
        throw new RuntimeException('Backlog status must be an integer from 0 to 6.');
    }
    if (!is_string($request['comment'] ?? null) || trim($request['comment']) === '' || strlen($request['comment']) > 16000
        || !is_string($request['event_id'] ?? null) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $request['event_id'])) {
        throw new RuntimeException('A status change requires a bounded reason comment and a stable event ID.');
    }
    return $request;
}

function backlogApplyStatusRequest($request)
{
    global $_TABLES;
    $id = DB_escapeString($request['ticket_id']);
    $existing = DB_fetchArray(DB_query("SELECT ticketid, status, title, text, work_category FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$existing) {
        throw new RuntimeException('The Backlog ticket does not exist.');
    }
    if (!BACKLOG_canModifyTicket($request['ticket_id'])) {
        throw new RuntimeException('The authenticated account cannot modify this ticket.');
    }
    $status = (int) $request['status'];
    $previous = (int) $existing['status'];
    if ($previous !== $status) {
        DB_query("UPDATE {$_TABLES['backlog_ticket']} SET status = {$status} WHERE ticketid = '{$id}'");
    }
    $saved = DB_fetchArray(DB_query("SELECT ticketid, status, title, text, work_category FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$saved || (int) $saved['status'] !== $status || $saved['title'] !== $existing['title'] || $saved['text'] !== $existing['text']
        || $saved['work_category'] !== $existing['work_category']) {
        throw new RuntimeException('Ticket status read-back verification failed.');
    }
    $commentId = backlogAddComment($existing['ticketid'], $request['event_id'], $request['comment']);
    return array('status' => 'completed', 'kind' => 'status', 'ticket_id' => $existing['ticketid'], 'previous_status' => $previous,
        'ticket_status' => $status, 'ticket_category' => $saved['work_category'],
        'ticket_url' => 'https://www.happa.bz/admin/plugins/backlog/index.php?mode=comment&id=' . $existing['ticketid'],
        'ticket_text_sha256' => hash('sha256', $saved['text']), 'comment_id' => $commentId,
        'verified_at' => date(DATE_ATOM), 'authenticated' => true, 'backlog_admin' => true);
}

function backlogAddComment($ticketId, $eventId, $text)
{
    global $_TABLES, $_USER;
    $id = DB_escapeString($ticketId);
    $now = time();
    $comment = '[' . $eventId . "]\n" . $text;
    $escaped = DB_escapeString($comment);
    $actor = (int) $_USER['uid'];
    $row = DB_fetchArray(DB_query("SELECT commentid, regdate FROM {$_TABLES['backlog_comment']} WHERE ticketid = '{$id}' AND text = '{$escaped}' AND register = {$actor} LIMIT 1"));
    if (!$row) {
        BACKLOG_execute('addcomment', array('id' => $ticketId, 'comment' => $comment));
        $row = DB_fetchArray(DB_query("SELECT commentid, regdate FROM {$_TABLES['backlog_comment']} WHERE ticketid = '{$id}' AND text = '{$escaped}' AND register = {$actor} ORDER BY regdate DESC LIMIT 1"));
        if (!$row || abs((int) $row['regdate'] - $now) > 60) {
            throw new RuntimeException('Comment read-back or timestamp verification failed.');
        }
    }
    return $row['commentid'];
}

function backlogApplyRequest($request)
{
    global $_TABLES, $_USER;
    if (!SEC_hasRights('backlog.admin') || !function_exists('BACKLOG_execute')) {
        throw new RuntimeException('The authenticated account lacks Backlog administration access.');
    }
    if (($request['kind'] ?? '') === 'attachment') {
        return backlogApplyAttachmentRequest($request);
    }
    if (($request['kind'] ?? 'ticket') === 'status') {
        return backlogApplyStatusRequest($request);
    }
    $id = $request['ticket_id'];
    $query = DB_query("SELECT * FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'");
    $existing = DB_fetchArray($query);
    if ($existing && strpos($existing['text'], $request['marker']) === false) {
        throw new RuntimeException('Refusing to overwrite a ticket owned by another source.');
    }
    if ($existing && !BACKLOG_canModifyTicket($id)) {
        throw new RuntimeException('The authenticated account cannot modify this ticket.');
    }
    $category = $request['category'] ?? ($existing['work_category'] ?? 'other');
    $text = $request['marker'] . "\n" . $request['text'];
    $now = time();
    BACKLOG_execute('save', array(
        'id' => $id, 'status' => $request['status'], 'title' => $request['title'], 'text' => $text, 'category' => $category,
        'limit_year' => $existing ? (int) $existing['limityear'] : (int) date('Y'),
        'limit_month' => $existing ? (int) $existing['limitmonth'] : (int) date('m'),
        'limit_day' => $existing ? (int) $existing['limitday'] : (int) date('d'),
        'uid' => $existing ? (int) $existing['holder'] : (int) $_USER['uid']
    ));
    $saved = DB_fetchArray(DB_query("SELECT * FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$saved || $saved['title'] !== $request['title'] || $saved['text'] !== $text || (int) $saved['status'] !== $request['status'] || $saved['work_category'] !== $category) {
        throw new RuntimeException('Ticket read-back verification failed.');
    }
    if (!$existing && abs((int) $saved['regdate'] - $now) > 60) {
        throw new RuntimeException('Ticket timestamp verification failed.');
    }
    $commentId = null;
    if (!empty($request['comment'])) {
        $comment = '[' . $request['event_id'] . "]\n" . $request['comment'];
        $escaped = DB_escapeString($comment);
        $actor = (int) $_USER['uid'];
        $row = DB_fetchArray(DB_query("SELECT commentid, regdate FROM {$_TABLES['backlog_comment']} WHERE ticketid = '{$id}' AND text = '{$escaped}' AND register = {$actor} LIMIT 1"));
        if (!$row) {
            BACKLOG_execute('addcomment', array('id' => $id, 'comment' => $comment));
            $row = DB_fetchArray(DB_query("SELECT commentid, regdate FROM {$_TABLES['backlog_comment']} WHERE ticketid = '{$id}' AND text = '{$escaped}' AND register = {$actor} ORDER BY regdate DESC LIMIT 1"));
            if (!$row || abs((int) $row['regdate'] - $now) > 60) {
                throw new RuntimeException('Comment read-back or timestamp verification failed.');
            }
        }
        $commentId = $row['commentid'];
    }
    return array('status' => 'completed', 'ticket_id' => $id, 'ticket_category' => $category,
        'ticket_url' => 'https://www.happa.bz/admin/plugins/backlog/index.php?mode=comment&id=' . $id,
        'ticket_text_sha256' => hash('sha256', $text), 'comment_id' => $commentId,
        'verified_at' => date(DATE_ATOM), 'authenticated' => true, 'backlog_admin' => true);
}

function backlogMain()
{
    $root = __DIR__ . '/backlog';
    foreach (array('ready', 'processing', 'done', 'failed') as $directory) {
        if (!is_dir($root . '/' . $directory)) {
            mkdir($root . '/' . $directory, 0750, true);
        }
    }
    $lock = fopen($root . '/runner.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    $files = array_slice(glob($root . '/ready/*.json') ?: array(), 0, 100);
    if (!$files) {
        return;
    }
    define('HAPPA_ARTICLE_LIBRARY_ONLY', true);
    require_once __DIR__ . '/run-import.php';
    $initialized = false;
    foreach ($files as $file) {
        $name = basename($file);
        if (!preg_match('/^[a-zA-Z0-9_-]{1,100}\.json$/D', $name) || is_link($file) || filesize($file) > BACKLOG_ATTACHMENT_MAX_REQUEST) {
            continue;
        }
        $processing = $root . '/processing/' . $name;
        if (file_exists($processing) || !rename($file, $processing)) {
            continue;
        }
        try {
            $body = file_get_contents($processing);
            $decoded = json_decode($body, true);
            if (($decoded['kind'] ?? '') !== 'attachment' && strlen($body) > 65536) {
                throw new RuntimeException('The request exceeds 64 KiB.');
            }
            $request = backlogValidateRequest($decoded);
            if (!$initialized) {
                $credentials = readCredentials();
                bootstrapGeeklogSafely();
                authenticateGeeklog($credentials);
                unset($credentials);
                $initialized = true;
            }
            $result = backlogApplyRequest($request);
            $terminal = 'done';
        } catch (Throwable $error) {
            // Configuration/authentication details must not enter a ticket or result.
            $safe = $error instanceof RuntimeException && $error->getFile() === __FILE__;
            $result = array('status' => 'failed', 'error' => $safe ? $error->getMessage() : 'Backlog processing failed; inspect the private server log.',
                'error_type' => get_class($error), 'error_file' => basename($error->getFile()), 'error_line' => $error->getLine());
            $terminal = 'failed';
        }
        file_put_contents($root . '/' . $terminal . '/' . $name . '.result.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($processing, $root . '/' . $terminal . '/' . $name);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
}

if (!defined('HAPPA_BACKLOG_LIBRARY_ONLY')) {
    backlogMain();
}
