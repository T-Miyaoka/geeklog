<?php
// Isolated test: php -n -d extension=mbstring myshop/tests/supporter-wall.php (from the repository root)
require __DIR__ . '/../plugins/myshop/supporter-wall.inc';
$failures = 0;
function check($name, $condition) { global $failures; echo ($condition ? 'ok   ' : 'FAIL ') . $name . PHP_EOL; if (!$condition) $failures++; }
$row = function ($tier, $name, $order = 'P') { return array('display_name' => $name, 'comment_text' => "a<b>\nb", 'created_at' => '2026-11-16 09:00:00', 'tier' => $tier, 'orderid' => $order); };

$html = MyShop_wall_sections_html(array($row(4, 'S'), $row(3, 'P1'), $row(3, 'P2'), $row(2, 'St'), $row(1, 'L', 'TEST-x')), 'ja');
check('one section per plan, high first', preg_match_all('/<section class="msw-tier msw-tier--(\w+)"/', $html, $m) === 4 && $m[1] === array('sponsor', 'plus', 'standard', 'light'));
check('each plan has its own card', substr_count($html, 'msw-card--plus') === 2 && substr_count($html, 'msw-card--sponsor') === 1);
check('message text and name are escaped', strpos($html, '<b>') === false && strpos($html, 'a&lt;b&gt;<br />') !== false);
check('test orders are marked', substr_count($html, 'テスト・管理者にだけ表示') === 1 && strpos($html, 'msw-card--light') !== false);
check('plan names in Japanese', strpos($html, '灰風の守護者') !== false && strpos($html, '若葉の支援') !== false);
check('plan names in English', strpos(MyShop_wall_sections_html(array($row(3, 'x')), 'en'), 'Golden Compass') !== false);
check('unknown tier is shown as light', strpos(MyShop_wall_card_html($row(0, 'x'), 'ja'), 'msw-card--light') !== false);
check('empty list renders nothing', MyShop_wall_sections_html(array(), 'ja') === '');
check('emblems are hidden from assistive technology', substr_count($html, 'aria-hidden="true"') >= 5);

check('homepage limits fill one layout row per plan', MyShop_wall_home_limits() === array(4 => 2, 3 => 2, 2 => 3, 1 => 4));
check('query: unknown tier becomes all', MyShop_wall_query('<script>', '2') === array('tier' => 'all', 'tier_value' => 0, 'page' => 2));
check('query: plan key maps to its tier', MyShop_wall_query('plus', 'x')['tier_value'] === 3 && MyShop_wall_query('plus', 'x')['page'] === 1);
check('query: page below 1 becomes 1', MyShop_wall_query('light', '-4')['page'] === 1);
check('page numbers keep first, last and neighbours', MyShop_wall_page_numbers(1, 6) === array(1, 2, 3, '…', 6)
    && MyShop_wall_page_numbers(5, 9) === array(1, '…', 3, 4, 5, 6, 7, '…', 9));
$pager = MyShop_wall_pager_html('https://example/messages.php', 'standard', 2, 3, 'ja');
check('pager links keep the plan and page', strpos($pager, 'messages.php?tier=standard&amp;page=3') !== false && strpos($pager, 'href="https://example/messages.php?tier=standard"') !== false);
check('pager marks the current page', strpos($pager, 'aria-current="page" href="https://example/messages.php?tier=standard&amp;page=2"') !== false);
check('no pager for one page', MyShop_wall_pager_html('u', 'all', 1, 1, 'ja') === '');
$tabs = MyShop_wall_tabs_html('https://example/messages.php', 'plus', array(4 => 2, 3 => 4, 2 => 26, 1 => 96), 'ja');
check('tabs show counts and the total', strpos($tabs, 'すべて<span class="msw-tab__count">128</span>') !== false && strpos($tabs, 'プラス<span class="msw-tab__count">4</span>') !== false);
check('selected tab is marked', substr_count($tabs, 'aria-current="page"') === 1 && preg_match('/is-current" href="[^"]*tier=plus"/', $tabs) === 1);
echo $failures === 0 ? "ALL PASSED\n" : "$failures FAILED\n";
exit($failures === 0 ? 0 : 1);
