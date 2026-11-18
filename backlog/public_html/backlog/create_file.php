<?php

// +---------------------------------------------------------------------------+
// | Backlog Plugin for Geeklog                                                |
// +---------------------------------------------------------------------------+
// | public_html/create_file.php                                               |
// +---------------------------------------------------------------------------+
// | Copyright (C) 2022 Takeshi Miyaoka                                        |
// |                                                                           |
// | Constructed with the Universal Plugin                                     |
// +---------------------------------------------------------------------------+
// | This program is free software; you can redistribute it and/or             |
// | modify it under the terms of the GNU General Public License               |
// | as published by the Free Software Foundation; either version 2            |
// | of the License, or (at your option) any later version.                    |
// |                                                                           |
// | This program is distributed in the hope that it will be useful,           |
// | but WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the             |
// | GNU General Public License for more details.                              |
// |                                                                           |
// | You should have received a copy of the GNU General Public License         |
// | along with this program; if not, write to the Free Software Foundation,   |
// | Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.           |
// |                                                                           |
// +---------------------------------------------------------------------------+

require_once ('../lib-common.php');

if (!SEC_hasRights('backlog.admin')) {
    http_response_code(403);
    exit;
}

if ( isset($_GET['id']) ) {
    $id = COM_applyFilter($_GET['id']);
} else {
    if ( isset($_POST['id']) ) {
        $id = COM_applyFilter($_POST['id']);
    } else {
        $id = '';
    }
}

if (!BACKLOG_isValidTicketId($id)) {
    http_response_code(400);
    exit;
}

$attachmentId = $_GET['attachment'] ?? '';
if (!is_string($attachmentId)) { http_response_code(400); exit; }
try {
    $attachment = BACKLOG_findAttachment($id, $attachmentId);
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    exit;
}
if ($attachment === null) { http_response_code(404); exit; }
$fdata = $attachment['filedata'];
$fname = $attachment['filename'];

$info = new SplFileInfo($fname);
$name = str_replace(array("\r", "\n", '"'), '', $info->getFileName());

if ($name === '' || $fdata === '') {
    http_response_code(404);
    exit;
}

if (strpos($fdata, 'backlog-file:v1:') === 0) {
    try {
        $str = BACKLOG_readAttachment($fdata);
    } catch (RuntimeException $error) {
        COM_errorLog('Backlog attachment download failed: ' . $error->getMessage());
        http_response_code(404);
        exit;
    }
} else {
    $arr = explode(",", $fdata);
    $str = '';
    foreach($arr as $val) {
        $str .= pack("c*", $val);
    }
}

$fdata = $str;

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . strlen($fdata));
ob_clean();
ob_flush();
flush();
echo $fdata;

?>
