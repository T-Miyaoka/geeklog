<?php
/**
 * Supporter-message wall (2026-11-16, approved mock "支援者メッセージ 改善案").
 *
 * Each plan has its own look and its own row width: sponsor 1 per row, plus 2, standard 3, light 4.
 * The homepage shows only the newest few per plan (MyShop_wall_home_limits) and links to
 * /myshop/messages.php, which pages through every message (24 per page, plan tabs).
 * Rendering only; the caller passes rows (display_name, comment_text, created_at, tier, orderid).
 */

const MYSHOP_WALL_PAGE_SIZE = 24;
const MYSHOP_WALL_TEST_PREFIX = 'TEST-';

/** Plans from the highest; the key is used in CSS classes and in the messages page's ?tier= value. */
function MyShop_wall_tiers()
{
    return array(4 => 'sponsor', 3 => 'plus', 2 => 'standard', 1 => 'light');
}

/** Messages per plan on the homepage: exactly the rows the layout fills. */
function MyShop_wall_home_limits()
{
    return array(4 => 2, 3 => 2, 2 => 3, 1 => 4);
}

function MyShop_wall_normalize_tier($tier)
{
    $tier = (int) $tier;
    return $tier >= 1 && $tier <= 4 ? $tier : 1;
}

function MyShop_wall_h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function MyShop_wall_text($language, $ja, $en)
{
    return $language === 'ja' ? $ja : $en;
}

/** Plan name (shown on the card) and plan tab label. */
function MyShop_wall_tier_names($tier, $language)
{
    $names = array(
        4 => array('ja' => array('灰風の守護者', 'スポンサー'), 'en' => array('Ashwind Guardian', 'Sponsor')),
        3 => array('ja' => array('金の羅針盤', 'プラス'), 'en' => array('Golden Compass', 'Plus')),
        2 => array('ja' => array('灯火の支援', 'スタンダード'), 'en' => array('Lantern Supporter', 'Standard')),
        1 => array('ja' => array('若葉の支援', 'ライト'), 'en' => array('Sprout Supporter', 'Light')),
    );
    $pair = $names[MyShop_wall_normalize_tier($tier)][$language === 'ja' ? 'ja' : 'en'];
    return array('badge' => $pair[0], 'tab' => $pair[1]);
}

/** Decorative emblem per plan (inline SVG, hidden from assistive technology). */
function MyShop_wall_emblem($tier)
{
    switch (MyShop_wall_normalize_tier($tier)) {
        case 4:
            return '<svg class="msw-emblem" width="92" height="108" viewBox="0 0 92 108" aria-hidden="true" focusable="false">'
                . '<path d="M46 4 L84 18 V54 C84 80 66 96 46 104 C26 96 8 80 8 54 V18 Z" fill="#1d4a3d" stroke="#e2c060" stroke-width="3"/>'
                . '<path d="M46 14 L74 24 V54 C74 74 61 86 46 93 C31 86 18 74 18 54 V24 Z" fill="none" stroke="#b8952f" stroke-width="1.5"/>'
                . '<ellipse cx="46" cy="50" rx="20" ry="8" fill="#e2c060"/><path d="M26 50 Q46 30 66 50" fill="none" stroke="#e2c060" stroke-width="2.5"/>'
                . '<path d="M34 58 L46 76 L58 58" fill="none" stroke="#e2c060" stroke-width="2.5" stroke-linejoin="round"/><circle cx="46" cy="38" r="3.5" fill="#fff3c4"/></svg>';
        case 3:
            return '<svg class="msw-emblem" width="60" height="60" viewBox="0 0 60 60" aria-hidden="true" focusable="false">'
                . '<circle cx="30" cy="30" r="27" fill="#fff4d6" stroke="#b48a24" stroke-width="2.5"/><circle cx="30" cy="30" r="21" fill="none" stroke="#d9bd6a" stroke-width="1"/>'
                . '<path d="M30 8 L35 30 L30 52 L25 30 Z" fill="#b48a24"/><path d="M8 30 L30 26 L52 30 L30 34 Z" fill="#d9bd6a"/><circle cx="30" cy="30" r="3.5" fill="#674c0d"/></svg>';
        case 2:
            return '<svg class="msw-emblem msw-flicker" width="22" height="26" viewBox="0 0 22 26" aria-hidden="true" focusable="false">'
                . '<path d="M11 2 C15 8 17 11 17 15 A6 6 0 0 1 5 15 C5 11 7 8 11 2 Z" fill="#f3c55b"/><path d="M11 9 C13 12 14 14 14 16 A3 3 0 0 1 8 16 C8 14 9 12 11 9 Z" fill="#fff3c4"/></svg>';
        default:
            return '<svg class="msw-emblem msw-sway" width="20" height="22" viewBox="0 0 20 22" aria-hidden="true" focusable="false">'
                . '<path d="M10 21 V11" stroke="#6f9a6a" stroke-width="2" stroke-linecap="round"/><path d="M10 12 C4 12 2 7 3 3 C7 3 10 6 10 12 Z" fill="#8fbf7f"/>'
                . '<path d="M10 10 C15 10 18 6 17 2 C13 2 10 5 10 10 Z" fill="#a9d39a"/></svg>';
    }
}

function MyShop_wall_sparkles()
{
    $star = '<svg class="msw-spark msw-spark--%d" viewBox="0 0 10 10" aria-hidden="true" focusable="false"><path d="M5 0L6 4L10 5L6 6L5 10L4 6L0 5L4 4Z" fill="#f3d77a"/></svg>';
    return sprintf($star, 1) . sprintf($star, 2) . sprintf($star, 3) . sprintf($star, 4);
}

/** One message card. */
function MyShop_wall_card_html(array $row, $language)
{
    $tier = MyShop_wall_normalize_tier($row['tier']);
    $key = MyShop_wall_tiers()[$tier];
    $names = MyShop_wall_tier_names($tier, $language);
    $name = MyShop_wall_h($row['display_name']);
    $text = nl2br(MyShop_wall_h($row['comment_text']));
    $timestamp = strtotime((string) $row['created_at']);
    $date = MyShop_wall_h($timestamp ? date('Y-m-d', $timestamp) : '');
    $badge = MyShop_wall_h($names['badge']);
    $test = strpos((string) ($row['orderid'] ?? ''), MYSHOP_WALL_TEST_PREFIX) === 0
        ? '<span class="msw-test">' . MyShop_wall_h(MyShop_wall_text($language, 'テスト・管理者にだけ表示', 'Test, shown to administrators only')) . '</span>' : '';
    $time = '<time class="msw-date" datetime="' . $date . '">' . $date . '</time>';
    switch ($tier) {
        case 4:
            return '<article class="msw-card msw-card--sponsor"><span class="msw-sheen" aria-hidden="true"></span>' . MyShop_wall_sparkles()
                . '<div class="msw-crest">' . MyShop_wall_emblem(4) . '</div>'
                . '<div class="msw-meta"><span class="msw-plate"><span class="msw-plate__en">SPONSOR</span>' . $badge . '</span>' . $test . $time . '</div>'
                . '<p class="msw-name">' . $name . '</p><p class="msw-text">' . $text . '</p></article>';
        case 3:
            return '<article class="msw-card msw-card--plus"><span class="msw-sheen msw-sheen--soft" aria-hidden="true"></span>'
                . '<span class="msw-ribbon" aria-hidden="true">PLUS</span>' . MyShop_wall_emblem(3)
                . '<div class="msw-meta"><span class="msw-badge">' . $badge . '</span>' . $test . $time . '</div>'
                . '<p class="msw-name">' . $name . '</p><p class="msw-text">' . $text . '</p></article>';
        case 2:
            return '<article class="msw-card msw-card--standard"><div class="msw-band">' . MyShop_wall_emblem(2)
                . '<span class="msw-band__en">STANDARD</span><span class="msw-band__name">' . $badge . '</span></div>'
                . '<div class="msw-body"><div class="msw-meta"><p class="msw-name">' . $name . '</p>' . $time . '</div>'
                . '<p class="msw-text">' . $text . '</p>' . $test . '</div>'
                . '<svg class="msw-seal" width="30" height="30" viewBox="0 0 30 30" aria-hidden="true" focusable="false"><circle cx="15" cy="15" r="13" fill="#8f2f2a"/>'
                . '<circle cx="15" cy="15" r="9" fill="none" stroke="#c9645c" stroke-width="1.2"/><path d="M15 9 L17 14 L22 15 L17 16 L15 21 L13 16 L8 15 L13 14 Z" fill="#f2c9c3"/></svg></article>';
        default:
            return '<article class="msw-card msw-card--light"><div class="msw-meta">' . MyShop_wall_emblem(1)
                . '<span class="msw-badge">' . $badge . '</span>' . $time . '</div>'
                . '<p class="msw-name">' . $name . '</p><p class="msw-text">' . $text . '</p>' . $test . '</article>';
    }
}

/** Rows already ordered by plan (high first) are grouped into one section per plan, each with its own grid. */
function MyShop_wall_sections_html(array $rows, $language)
{
    $html = '';
    $current = null;
    foreach ($rows as $row) {
        $tier = MyShop_wall_normalize_tier($row['tier']);
        if ($tier !== $current) {
            if ($current !== null) $html .= '</div></section>';
            $key = MyShop_wall_tiers()[$tier];
            $html .= '<section class="msw-tier msw-tier--' . $key . '" aria-label="' . MyShop_wall_h(MyShop_wall_tier_names($tier, $language)['tab']) . '"><div class="msw-grid msw-grid--' . $key . '">';
            $current = $tier;
        }
        $html .= MyShop_wall_card_html($row, $language);
    }
    if ($current !== null) $html .= '</div></section>';
    return $html === '' ? '' : '<div class="msw-wall">' . $html . '</div>';
}

/** Validates the messages page's query: tier key or "all", page from 1. */
function MyShop_wall_query($tier, $page)
{
    $keys = array_flip(MyShop_wall_tiers());
    $tier = is_string($tier) && isset($keys[$tier]) ? $tier : 'all';
    $page = filter_var($page, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
    return array('tier' => $tier, 'tier_value' => $tier === 'all' ? 0 : $keys[$tier], 'page' => $page === false ? 1 : $page);
}

function MyShop_wall_messages_url($baseUrl, $tier, $page)
{
    return $baseUrl . '?tier=' . rawurlencode($tier) . ($page > 1 ? '&page=' . (int) $page : '');
}

/** Plan tabs with counts. $counts: tier value => count. */
function MyShop_wall_tabs_html($baseUrl, $selected, array $counts, $language)
{
    $html = '<nav class="msw-tabs" aria-label="' . MyShop_wall_h(MyShop_wall_text($language, '支援プラン', 'Support plans')) . '">';
    $items = array('all' => array(MyShop_wall_text($language, 'すべて', 'All'), array_sum($counts)));
    foreach (MyShop_wall_tiers() as $tier => $key) $items[$key] = array(MyShop_wall_tier_names($tier, $language)['tab'], (int) ($counts[$tier] ?? 0));
    foreach ($items as $key => $item) {
        $current = $key === $selected ? ' aria-current="page"' : '';
        $html .= '<a class="msw-tab' . ($current ? ' is-current' : '') . '" href="' . MyShop_wall_h(MyShop_wall_messages_url($baseUrl, $key, 1)) . '"' . $current . '>'
            . MyShop_wall_h($item[0]) . '<span class="msw-tab__count">' . (int) $item[1] . '</span></a>';
    }
    return $html . '</nav>';
}

/** Page numbers: first, last, and two around the current page, with gaps as "…". */
function MyShop_wall_page_numbers($page, $pages)
{
    $numbers = array();
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= 2) $numbers[] = $i;
        elseif (end($numbers) !== '…') $numbers[] = '…';
    }
    return $numbers;
}

function MyShop_wall_pager_html($baseUrl, $tier, $page, $pages, $language)
{
    if ($pages <= 1) return '';
    $html = '<nav class="msw-pager" aria-label="' . MyShop_wall_h(MyShop_wall_text($language, 'ページ', 'Pages')) . '">';
    $prev = MyShop_wall_text($language, '前へ', 'Previous');
    $next = MyShop_wall_text($language, '次へ', 'Next');
    $html .= $page > 1 ? '<a class="msw-page" rel="prev" href="' . MyShop_wall_h(MyShop_wall_messages_url($baseUrl, $tier, $page - 1)) . '">' . $prev . '</a>'
        : '<span class="msw-page is-disabled" aria-disabled="true">' . $prev . '</span>';
    foreach (MyShop_wall_page_numbers($page, $pages) as $number) {
        if ($number === '…') { $html .= '<span class="msw-page-gap">…</span>'; continue; }
        $html .= $number === $page ? '<a class="msw-page is-current" aria-current="page" href="' . MyShop_wall_h(MyShop_wall_messages_url($baseUrl, $tier, $number)) . '">' . $number . '</a>'
            : '<a class="msw-page" href="' . MyShop_wall_h(MyShop_wall_messages_url($baseUrl, $tier, $number)) . '">' . $number . '</a>';
    }
    $html .= $page < $pages ? '<a class="msw-page" rel="next" href="' . MyShop_wall_h(MyShop_wall_messages_url($baseUrl, $tier, $page + 1)) . '">' . $next . '</a>'
        : '<span class="msw-page is-disabled" aria-disabled="true">' . $next . '</span>';
    return $html . '</nav>';
}
