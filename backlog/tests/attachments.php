<?php
define('HAPPA_BACKLOG_LIBRARY_ONLY', true);
require __DIR__ . '/../../happa-article-inbox/run-backlog.php';

function expect($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function rejects($callback) {
    try { $callback(); } catch (RuntimeException $error) { return; }
    throw new RuntimeException('Expected rejection.');
}

// Exercise the real legacy byte encoding without loading Geeklog's globals.
$source = file_get_contents(__DIR__ . '/../plugins/backlog/functions.inc');
$start = strpos($source, 'function BACKLOG_unpack(');
eval(substr($source, $start, strpos($source, 'function BACKLOG_newGuid(', $start) - $start));
$allBytes = implode('', array_map('chr', range(0, 255)));
$encoded = BACKLOG_unpack(str_repeat($allBytes, 40));
expect(pack('c*', ...array_map('intval', explode(',', $encoded))) === str_repeat($allBytes, 40), 'Byte encoding round-trips across chunks.');
expect(BACKLOG_unpack('') === '', 'Empty legacy byte input is preserved.');

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
$request = array('schema_version' => 1, 'kind' => 'attachment', 'ticket_id' => '74d26b06-275e-a698-5630-4aaee448',
    'filename' => 'city.png', 'content_base64' => base64_encode($png), 'sha256' => hash('sha256', $png));
expect(backlogValidateRequest($request) === $request, 'A valid PNG request passes.');
foreach (array(array('filename', '../city.png'), array('filename', 'a\\city.png'), array('filename', "a\n.png"),
    array('filename', str_repeat('a', 48) . '.png'), array('filename', 'city.php'), array('filename', 'city.jpg'),
    array('sha256', str_repeat('0', 64)), array('ticket_id', "';DROP"), array('content_base64', '!invalid!'),
    array('text', 'overwrite'), array('status', 4)) as $change) {
    $bad = $request; $bad[$change[0]] = $change[1];
    rejects(function () use ($bad) { backlogValidateRequest($bad); });
}
$bad = $request; unset($bad['sha256']); rejects(function () use ($bad) { backlogValidateRequest($bad); });
$bad = $request; $bad['content_base64'] = ''; $bad['sha256'] = hash('sha256', '');
rejects(function () use ($bad) { backlogValidateRequest($bad); });
rejects(function () use ($png) { BACKLOG_attachmentMime('city.png', $png, 1); });
$bad = $request; $bytes = str_repeat('x', BACKLOG_ATTACHMENT_MAX_BYTES + 1);
$bad['content_base64'] = base64_encode($bytes); $bad['sha256'] = hash('sha256', $bytes);
rejects(function () use ($bad) { backlogValidateRequest($bad); });
unset($bad, $bytes);

$allowed = true; $modifiable = true; $limit = 10; $writes = 0; $concurrent = false; $corrupt = false;
$ticket = array('filename' => '', 'filedata' => '', 'text' => 'Original description', 'status' => 0, 'title' => 'Original title');
$_CONF = array('path' => sys_get_temp_dir() . '/backlog-attachment-test-' . getmypid());
$_TABLES = array('backlog_ticket' => 'tickets');
function SEC_hasRights($right) { global $allowed; return $allowed; }
function BACKLOG_canModifyTicket($id) { global $modifiable; return $modifiable; }
function BACKLOG_execute($type, $args) { throw new RuntimeException('A ticket save must not be called.'); }
function DB_escapeString($text) { return addslashes($text); }
function DB_fetchArray($row) { return $row; }
function DB_query($sql) {
    global $ticket, $writes, $concurrent, $corrupt;
    if (strpos($sql, 'SELECT') === 0) { return $ticket; }
    if (preg_match("/^UPDATE tickets SET filename = '([^']*)', filedata = '([^']*)' WHERE ticketid = '[^']*' AND filename = '' AND filedata = ''$/", $sql, $m)) {
        $writes++;
        if ($concurrent) { $ticket['filename'] = 'browser.txt'; $ticket['filedata'] = '97'; return null; }
        $ticket['filename'] = $m[1]; $ticket['filedata'] = $corrupt ? 'broken' : $m[2]; return null;
    }
    throw new RuntimeException('Unexpected SQL: ' . $sql);
}
class config {
    static function get_instance() { return new self(); }
    function get_config($name) { global $limit; return array('maxfilesize' => $limit); }
}

$original = $ticket;
$allowed = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$allowed = true; $modifiable = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$modifiable = true; $ticket = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$ticket = $original; $limit = 0; rejects(function () use ($request) { backlogApplyRequest($request); });
expect($writes === 0, 'Permissions, missing tickets and site size limits are checked before writing.');
$limit = 10;
$result = backlogApplyRequest($request);
expect($result['attachment']['sha256'] === hash('sha256', $png) && $result['attachment']['bytes'] === strlen($png), 'Stored attachment is verified.');
expect($ticket['title'] === $original['title'] && $ticket['text'] === $original['text'] && $ticket['status'] === 0, 'Ticket fields are preserved.');
expect(backlogApplyRequest($request)['already_attached'] === true && $writes === 1, 'An identical retry performs no write.');
$ticket['filename'] = 'other.png'; rejects(function () use ($request) { backlogApplyRequest($request); });
expect($writes === 1, 'Existing files cannot be replaced.');
$metadata = BACKLOG_attachmentReference($ticket['filedata']);
expect($metadata['sha256'] === hash('sha256', $png) && BACKLOG_readAttachment($ticket['filedata']) === $png, 'Private storage round-trips original bytes.');
rejects(function () { BACKLOG_attachmentReference('backlog-file:v1:../../secret:1'); });
rejects(function () { BACKLOG_readAttachment('backlog-file:v1:' . str_repeat('0', 64) . ':1'); });
$ticket = $original; $concurrent = true;
rejects(function () use ($request) { backlogApplyRequest($request); });
expect($ticket['filename'] === 'browser.txt', 'A concurrent browser upload wins without being replaced.');
$ticket = $original; $concurrent = false; $corrupt = true;
rejects(function () use ($request) { backlogApplyRequest($request); });
$ticket = $original; $corrupt = false;
$legacy = $original;
$legacy['filename'] = $request['filename']; $legacy['filedata'] = BACKLOG_unpack($png); $ticket = $legacy;
expect(backlogApplyRequest($request)['already_attached'], 'An identical legacy database attachment is also a retry.');
unlink(BACKLOG_attachmentDirectory() . '/' . hash('sha256', $png));
rmdir(BACKLOG_attachmentDirectory()); rmdir($_CONF['path'] . '/data'); rmdir($_CONF['path']);
echo "Backlog attachment checks passed: validation, byte encoding, access, limits, retry, concurrency and read-back.\n";
