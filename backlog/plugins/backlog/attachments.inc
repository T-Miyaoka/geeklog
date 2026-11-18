<?php
/** Shared validation for browser uploads and queued API attachments. */
const BACKLOG_ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;
const BACKLOG_ATTACHMENT_MAX_REQUEST = 14 * 1024 * 1024;

function BACKLOG_attachmentTable()
{
    global $_TABLES;
    $_TABLES['backlog_ticket_attachments'] = $_TABLES['backlog_ticket'] . '_attachments';
    return $_TABLES['backlog_ticket_attachments'];
}

function BACKLOG_ensureAttachmentSchema()
{
    static $ready = false;
    if ($ready) { return; }
    if (!SEC_hasRights('backlog.admin')) {
        throw new RuntimeException('Backlog administration access is required for attachments.');
    }
    $table = BACKLOG_attachmentTable();
    DB_query("CREATE TABLE IF NOT EXISTS {$table} (
        attachment_id char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        ticket_id varchar(36) NOT NULL,
        filename varchar(255) NOT NULL,
        reference varchar(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        created_at bigint NOT NULL,
        PRIMARY KEY (attachment_id), KEY ticket_files (ticket_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ready = true;
}

function BACKLOG_attachmentSchemaExists()
{
    $pattern = DB_escapeString(addcslashes(BACKLOG_attachmentTable(), '\\_%'));
    return DB_numrows(DB_query("SHOW TABLES LIKE '{$pattern}'")) > 0;
}

function BACKLOG_attachmentUrl($ticketId, $attachmentId = '')
{
    return 'https://www.happa.bz/backlog/create_file.php?id=' . rawurlencode($ticketId) .
        ($attachmentId === '' ? '' : '&attachment=' . rawurlencode($attachmentId));
}

/** Includes the untouched legacy attachment first, followed by independently addressed additions. */
function BACKLOG_ticketAttachments($ticketId, $includeLegacy = true)
{
    global $_TABLES;
    $id = DB_escapeString($ticketId);
    $legacy = DB_fetchArray(DB_query("SELECT ticketid, filename, LEFT(filedata, 128) AS reference FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$legacy) { return array(); }
    $ticketId = $legacy['ticketid'];
    $id = DB_escapeString($ticketId);
    $attachments = array();
    if ($includeLegacy && $legacy['filename'] !== '') {
        $file = array('id' => 'legacy', 'filename' => $legacy['filename'], 'url' => BACKLOG_attachmentUrl($ticketId));
        if (strpos($legacy['reference'], 'backlog-file:v1:') === 0) {
            $file += BACKLOG_attachmentReference($legacy['reference']);
        }
        $attachments[] = $file;
    }
    if (!BACKLOG_attachmentSchemaExists()) { return $attachments; }
    $table = BACKLOG_attachmentTable();
    $rows = DB_query("SELECT attachment_id, filename, reference, created_at FROM {$table} WHERE ticket_id = '{$id}' ORDER BY created_at, attachment_id");
    while ($row = DB_fetchArray($rows)) {
        $attachments[] = array('id' => $row['attachment_id'], 'filename' => $row['filename'],
            'url' => BACKLOG_attachmentUrl($ticketId, $row['attachment_id'])) + BACKLOG_attachmentReference($row['reference']);
    }
    return $attachments;
}

function BACKLOG_renderAttachmentLinks($ticketId, $includeLegacy = true)
{
    $html = '';
    foreach (BACKLOG_ticketAttachments($ticketId, $includeLegacy) as $file) {
        $escape = function ($value) { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
        $title = $file['filename'] . (isset($file['sha256']) ? ' SHA-256 ' . $file['sha256'] : '');
        $html .= '<div><a href="' . $escape($file['url']) . '" title="' . $escape($title) . '">' . $escape($file['filename']) . '</a></div>';
    }
    return $html;
}

/** Resolves a file only through its parent ticket; old ticket-only URLs still resolve. */
function BACKLOG_findAttachment($ticketId, $attachmentId = '')
{
    global $_TABLES;
    if ($attachmentId !== '' && !preg_match('/\A[0-9a-f]{64}\z/', $attachmentId)) {
        throw new InvalidArgumentException('Invalid attachment ID.');
    }
    $id = DB_escapeString($ticketId);
    $parent = DB_fetchArray(DB_query("SELECT ticketid, filename, filedata FROM {$_TABLES['backlog_ticket']} WHERE ticketid = '{$id}'"));
    if (!$parent) { return null; }
    if ($attachmentId === '' && $parent['filename'] !== '') {
        return array('filename' => $parent['filename'], 'filedata' => $parent['filedata']);
    }
    if (!BACKLOG_attachmentSchemaExists()) { return null; }
    $table = BACKLOG_attachmentTable();
    $condition = $attachmentId === '' ? ' ORDER BY created_at, attachment_id LIMIT 1' : " AND attachment_id = '{$attachmentId}'";
    $row = DB_fetchArray(DB_query("SELECT filename, reference FROM {$table} WHERE ticket_id = '{$id}'{$condition}"));
    return $row ? array('filename' => $row['filename'], 'filedata' => $row['reference']) : null;
}

/** Large API files stay outside public_html; the legacy column stores a bounded reference. */
function BACKLOG_attachmentDirectory()
{
    global $_CONF;
    return rtrim($_CONF['path'], '/\\') . '/data/backlog-attachments';
}

function BACKLOG_storeAttachment($bytes)
{
    $hash = hash('sha256', $bytes);
    $directory = BACKLOG_attachmentDirectory();
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Attachment storage cannot be created.');
    }
    $path = $directory . '/' . $hash;
    if (!is_file($path)) {
        $temporary = tempnam($directory, 'upload-');
        if ($temporary === false) { throw new RuntimeException('Attachment storage is unavailable.'); }
        try {
            if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes) || hash_file('sha256', $temporary) !== $hash) {
                throw new RuntimeException('Attachment storage verification failed.');
            }
            if (!rename($temporary, $path) && !is_file($path)) {
                throw new RuntimeException('Attachment storage commit failed.');
            }
        } finally {
            if (is_file($temporary)) { unlink($temporary); }
        }
    }
    if (is_link($path) || filesize($path) !== strlen($bytes) || hash_file('sha256', $path) !== $hash) {
        throw new RuntimeException('Stored attachment checksum mismatch.');
    }
    return 'backlog-file:v1:' . $hash . ':' . strlen($bytes);
}

function BACKLOG_attachmentReference($reference)
{
    if (!preg_match('/\Abacklog-file:v1:([0-9a-f]{64}):([1-9][0-9]{0,7})\z/', $reference, $match) ||
        (int) $match[2] > BACKLOG_ATTACHMENT_MAX_BYTES) {
        throw new RuntimeException('Invalid attachment storage reference.');
    }
    return array('sha256' => $match[1], 'bytes' => (int) $match[2]);
}

function BACKLOG_readAttachment($reference)
{
    $metadata = BACKLOG_attachmentReference($reference);
    $path = BACKLOG_attachmentDirectory() . '/' . $metadata['sha256'];
    if (is_link($path) || !is_file($path) || filesize($path) !== $metadata['bytes']) {
        throw new RuntimeException('Stored attachment is unavailable.');
    }
    $bytes = file_get_contents($path);
    if ($bytes === false || !hash_equals($metadata['sha256'], hash('sha256', $bytes))) {
        throw new RuntimeException('Stored attachment checksum mismatch.');
    }
    return $bytes;
}

function BACKLOG_attachmentMime($name, $bytes, $maximum)
{
    if (!is_string($name) || $name === '' || strlen($name) > 255 || preg_match('/[\\\\\/\x00-\x1f\x7f]/', $name)) {
        throw new RuntimeException('Invalid attachment filename.');
    }
    if (!is_string($bytes) || strlen($bytes) === 0 || strlen($bytes) > $maximum) {
        throw new RuntimeException('Attachment size exceeds the allowed limit or is empty.');
    }
    $types = array(
        'txt' => array('text/plain'),
        'csv' => array('text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'),
        'pdf' => array('application/pdf'),
        'png' => array('image/png'), 'jpg' => array('image/jpeg'), 'jpeg' => array('image/jpeg'),
        'gif' => array('image/gif'), 'webp' => array('image/webp'),
        'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'),
        'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'),
        'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'),
    );
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset($types[$extension]) || !class_exists('finfo')) {
        throw new RuntimeException('Unsupported attachment type or fileinfo is unavailable.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if (!in_array($mime, $types[$extension], true)) {
        throw new RuntimeException('Attachment extension and MIME type do not match.');
    }
    if (strpos($mime, 'image/') === 0 && @getimagesizefromstring($bytes) === false) {
        throw new RuntimeException('Invalid attachment image.');
    }
    return $mime;
}
