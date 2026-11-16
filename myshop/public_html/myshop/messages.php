<?php
/**
 * Every supporter message, by plan, 24 per page (2026-11-16).
 * https://www.happa.bz/myshop/messages.php?tier=all|sponsor|plus|standard|light&page=N
 * The homepage shows only the newest few per plan and links here.
 */
require_once '../lib-common.php';
if (!in_array('myshop', $_PLUGINS)) { COM_handle404(); exit; }

$language = MyShop_language();
$query = MyShop_wall_query($_GET['tier'] ?? 'all', $_GET['page'] ?? 1);
$counts = MyShop_wall_counts();
$total = $query['tier_value'] > 0 ? $counts[$query['tier_value']] : array_sum($counts);
$pages = max(1, (int) ceil($total / MYSHOP_WALL_PAGE_SIZE));
$page = min($query['page'], $pages);
$offset = ($page - 1) * MYSHOP_WALL_PAGE_SIZE;
$base = $_CONF['site_url'] . '/myshop/messages.php';

$rows = array();
if ($total > 0) {
    $q = DB_query(MyShop_wall_select_sql($query['tier_value'], $offset, MYSHOP_WALL_PAGE_SIZE));
    while ($row = DB_fetchArray($q, false)) $rows[] = $row;
}

$h = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$title = MyShop_wall_text($language, '支援者からのメッセージ', 'Messages from supporters');
$content = '<section class="myshop-support-wall msw-page-wall" aria-labelledby="msw-page-title">'
    . '<nav class="msw-crumbs" aria-label="' . $h(MyShop_wall_text($language, 'パンくず', 'Breadcrumb')) . '"><a href="' . $h($_CONF['site_url'] . '/#supporter-messages') . '">'
    . $h(MyShop_wall_text($language, 'ホーム', 'Home')) . '</a> ／ ' . $h($title) . '</nav>'
    . '<header class="myshop-support-wall__header"><p class="myshop-support-wall__eyebrow">' . $h(MyShop_str('support_wall_eyebrow')) . '</p>'
    . '<h1 id="msw-page-title" class="msw-page-title">' . $h($title) . '</h1><p>' . $h(MyShop_str('support_wall_intro')) . '</p></header>'
    . MyShop_wall_tabs_html($base, $query['tier'], $counts, $language);
if ($total === 0) {
    $content .= '<p class="myshop-support-empty">' . $h(MyShop_str('support_comment_empty')) . '</p>';
} else {
    $first = $offset + 1;
    $last = $offset + count($rows);
    $content .= '<p class="msw-summary">' . $h(MyShop_wall_text($language,
        "{$total} 件中 {$first}〜{$last} 件目",
        "{$first}–{$last} of {$total}")) . '</p>'
        . MyShop_wall_sections_html($rows, $language)
        . MyShop_wall_pager_html($base, $query['tier'], $page, $pages, $language);
}
$content .= '</section>';

COM_output(COM_createHTMLDocument($content, array('pagetitle' => $title . ($page > 1 ? ' (' . $page . ')' : ''))));
