<?php
// 受信箱・返信一覧の時刻を Geeklog のロケール（日時の短縮フォーマットとサイトの時刻帯）で書くことを確かめる。
require_once __DIR__ . '/../plugins/xpost/classes/View.php';
use Happa\XPost\View;
$count = 0;
function check($ok, $label) { global $count; if (!$ok) { throw new RuntimeException($label); } ++$count; echo "PASS: $label\n"; }
date_default_timezone_set('Asia/Tokyo');
// 2026-12-28 19:40:02 UTC = 2026-12-29 04:40:02 JST
check(View::time(1798486802) === '2026-12-29 04:40', 'UNIX time follows the site time zone outside Geeklog');
check(View::time('1798486802') === '2026-12-29 04:40', 'Numeric string is read as UNIX time');
check(View::time('2026-12-28T19:40:02.000Z') === '2026-12-29 04:40', 'X ISO 8601 UTC time is converted');
check(View::time('2026-12-29T04:40:02+00:00') === '2026-12-29 13:40', 'gmdate(c) offset is honoured');
check(View::time('not a date') === 'not a date', 'Unreadable value is shown as is');
check(View::time(0) === '0', 'Zero is not shown as 1970');
date_default_timezone_set('UTC');
check(View::time(1798486802) === '2026-12-28 19:40', 'UTC site shows UTC');
// Geeklog の中では COM_getUserDateTimeFormat の 'daytime' に任せる。
// 条件付きで宣言する（無条件の関数宣言はファイルの先頭へ巻き上げられ、上の確かめが Geeklog の中の扱いになる）。
if (!function_exists('COM_getUserDateTimeFormat')) {
    function COM_getUserDateTimeFormat($date = '', $format = 'date') {
        $GLOBALS['xp_called'] = array($date, $format);
        return array('GL:' . date('Y/m/d H.i', (int) $date), (int) $date);
    }
}
check(View::time(1798486802) === 'GL:2026/12/28 19.40', 'Geeklog formatter is used when available');
check($GLOBALS['xp_called'] === array(1798486802, 'daytime'), 'Geeklog short date-time format (daytime) is requested');
check(View::time('2026-12-28T19:40:02Z') === 'GL:2026/12/28 19.40', 'ISO time also goes through Geeklog');
$src = file_get_contents(__DIR__ . '/../plugins/xpost/classes/View.php');
check(strpos($src, "' UTC'") === false && strpos($src, '取得時刻（UTC）') === false, 'Inbox and reply list no longer print fixed UTC labels');
echo "TOTAL: $count time display checks passed; no X requests\n";
