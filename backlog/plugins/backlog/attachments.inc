<?php
/** Shared validation for browser uploads and queued API attachments. */
const BACKLOG_ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;
const BACKLOG_ATTACHMENT_MAX_REQUEST = 14 * 1024 * 1024;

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
