<?php
define('HAPPA_BACKLOG_LIBRARY_ONLY', true);
require __DIR__ . '/../../happa-article-inbox/run-backlog.php';

function expect($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function rejects($callback) {
    try { $callback(); } catch (RuntimeException | InvalidArgumentException $error) { return; }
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

$allowed = true; $modifiable = true; $limit = 10; $writes = 0; $schema = false; $corrupt = false; $deleteDuringInsert = false;
$original = array('ticketid' => $request['ticket_id'], 'filename' => '', 'filedata' => '',
    'text' => 'Original description', 'status' => 0, 'title' => 'Original title');
$ticket = $original; $files = array();
$_CONF = array('path' => sys_get_temp_dir() . '/backlog-attachment-test-' . getmypid());
$_TABLES = array('backlog_ticket' => 'tickets');
function SEC_hasRights($right) { global $allowed; return $allowed; }
function BACKLOG_canModifyTicket($id) { global $modifiable; return $modifiable; }
function BACKLOG_execute($type, $args) { throw new RuntimeException('A ticket save must not be called.'); }
function DB_escapeString($text) { return addslashes($text); }
function DB_fetchArray($row) {
    if ($row instanceof ArrayIterator) {
        if (!$row->valid()) { return false; }
        $current = $row->current(); $row->next(); return $current;
    }
    return $row;
}
function DB_numrows($rows) { return $rows instanceof ArrayIterator ? $rows->count() : ($rows ? 1 : 0); }
function DB_query($sql) {
    global $ticket, $files, $writes, $schema, $corrupt, $deleteDuringInsert;
    if (strpos($sql, 'SHOW TABLES') === 0) { return $schema ? array('table' => 'tickets_attachments') : false; }
    if (strpos($sql, 'CREATE TABLE') === 0) { $schema = true; return null; }
    if (strpos($sql, 'SELECT') === 0 && preg_match("/FROM tickets WHERE ticketid = '([^']*)'/", $sql, $m)) {
        if (!$ticket || strcasecmp($ticket['ticketid'], $m[1]) !== 0) { return false; }
        return $ticket + array('reference' => $ticket['filedata']);
    }
    if (strpos($sql, 'SELECT') === 0 && strpos($sql, 'FROM tickets_attachments') !== false) {
        if (preg_match("/attachment_id = '([^']*)'/", $sql, $m)) {
            $file = $files[$m[1]] ?? false;
            if ($file && preg_match("/ticket_id = '([^']*)'/", $sql, $parent) && $file['ticket_id'] !== $parent[1]) { return false; }
            return $file;
        }
        preg_match("/ticket_id = '([^']*)'/", $sql, $m);
        $rows = array_values(array_filter($files, function ($file) use ($m) { return $file['ticket_id'] === $m[1]; }));
        if (strpos($sql, 'LIMIT 1') !== false) { return $rows[0] ?? false; }
        return new ArrayIterator($rows);
    }
    if (preg_match("/INSERT INTO tickets_attachments .*SELECT '([^']*)', ticketid, '([^']*)', '([^']*)', ([0-9]+)/s", $sql, $m)) {
        if ($deleteDuringInsert) { $ticket = false; return null; }
        if (!isset($files[$m[1]])) {
            $files[$m[1]] = array('attachment_id' => $m[1], 'ticket_id' => $ticket['ticketid'], 'filename' => stripslashes($m[2]),
                'reference' => $corrupt ? 'broken' : $m[3], 'created_at' => (int) $m[4]);
            $writes++;
        }
        return null;
    }
    throw new RuntimeException('Unexpected SQL: ' . $sql);
}
class config {
    static function get_instance() { return new self(); }
    function get_config($name) { global $limit; return array('maxfilesize' => $limit); }
}

$allowed = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$allowed = true; $modifiable = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$modifiable = true; $ticket = false; rejects(function () use ($request) { backlogApplyRequest($request); });
$ticket = $original; $limit = 0; rejects(function () use ($request) { backlogApplyRequest($request); });
expect($writes === 0, 'Access and size checks run before writes.');
$limit = 10;
expect(BACKLOG_ticketAttachments($request['ticket_id']) === array(), 'An installation without the extra table reads as an empty list.');
$result = backlogApplyRequest($request);
expect($result['attachment']['sha256'] === hash('sha256', $png), 'Stored checksum is verified.');
expect($ticket === $original, 'All original ticket fields remain unchanged.');
expect(backlogApplyRequest($request)['already_attached'] && $writes === 1, 'Repeated uploads add no duplicate.');
$id = $result['attachment']['id'];
expect(BACKLOG_readAttachment(BACKLOG_findAttachment($request['ticket_id'], $id)['filedata']) === $png, 'An individual download resolves exact content.');
expect(BACKLOG_findAttachment($request['ticket_id'])['filename'] === 'city.png', 'Ticket-only URL falls back to the first added file.');
expect(BACKLOG_findAttachment('00000000-0000-0000-0000-00000000', $id) === null, 'Another ticket cannot download this file.');
rejects(function () use ($request) { BACKLOG_findAttachment($request['ticket_id'], '../bad'); });

$ticket['filename'] = 'original.txt'; $ticket['filedata'] = '97,98,99';
$legacy = $ticket;
$list = BACKLOG_ticketAttachments($request['ticket_id']);
expect(count($list) === 2 && $list[0]['id'] === 'legacy' && $list[1]['id'] === $id, 'Old database attachment and additions are listed together.');
expect(BACKLOG_findAttachment($request['ticket_id'])['filedata'] === '97,98,99', 'The original ticket-only download remains unchanged.');

$second = $request;
$second['content_base64'] = base64_encode('Second document'); $second['sha256'] = hash('sha256', 'Second document'); $second['filename'] = 'notes.txt';
$secondResult = backlogApplyRequest($second);
expect(count(BACKLOG_ticketAttachments($request['ticket_id'])) === 3 && $ticket === $legacy, 'A different file is added without altering the legacy attachment.');
$third = $second; $third['content_base64'] = base64_encode('Revised document'); $third['sha256'] = hash('sha256', 'Revised document');
$thirdResult = backlogApplyRequest($third);
expect($thirdResult['attachment']['id'] !== $secondResult['attachment']['id'] && count($files) === 3, 'Same filename with changed content creates another file.');
expect(backlogApplyRequest($third)['already_attached'] && count($files) === 3, 'Same name and content is idempotent.');
$quoted = $second; $quoted['filename'] = 'notes<&".txt';
backlogApplyRequest($quoted);
$html = BACKLOG_renderAttachmentLinks($request['ticket_id']);
expect(strpos($html, 'notes&lt;&amp;&quot;.txt') !== false && strpos($html, 'notes<&"') === false, 'Attachment names are escaped in text and attributes.');
expect(count(BACKLOG_ticketAttachments($request['ticket_id'], false)) === 4, 'Editor can list additions separately from the old removal control.');

$ticket['filename'] = $request['filename']; $ticket['filedata'] = BACKLOG_unpack($png);
expect(backlogApplyRequest($request)['already_attached'] && count($files) === 4, 'A matching old byte-encoded file is a retry.');
$ticket['filedata'] = BACKLOG_storeAttachment($png);
expect(backlogApplyRequest($request)['already_attached'], 'A matching previous API reference is a retry.');
expect(BACKLOG_readAttachment($ticket['filedata']) === $png, 'Private storage retains exact bytes.');
rejects(function () { BACKLOG_attachmentReference('backlog-file:v1:../../secret:1'); });

$ticket = $original; $files = array(); $corrupt = true;
rejects(function () use ($request) { backlogApplyRequest($request); });
$files = array(); $corrupt = false; $deleteDuringInsert = true;
rejects(function () use ($request) { backlogApplyRequest($request); });
expect(count($files) === 0, 'Deletion before insertion does not create a parentless record.');
foreach (glob(BACKLOG_attachmentDirectory() . '/*') as $path) { unlink($path); }
rmdir(BACKLOG_attachmentDirectory()); rmdir($_CONF['path'] . '/data'); rmdir($_CONF['path']);
echo "Backlog attachment checks passed: legacy preservation, multiple additions, individual downloads, safe names, retries and races.\n";