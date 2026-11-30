<?php
// Run from the repository root: php core/tests/article-seo.php   (needs mbstring)
// Checks the search title, description and structured data of blog articles without Geeklog.
define('LB', "\n");
$_CONF = array('site_url' => 'https://www.happa.bz');
$source = file_get_contents(__DIR__ . '/../public_html/layout/denim_three/functions.php');
foreach (array('happa_articleSearchTitle', 'happa_articleSearchDescription', 'happa_jsonLd', 'happa_articleJsonLd', 'happa_gameJsonLd') as $name) {
    if (!preg_match('/^function ' . $name . '\(.*?^\}\R/ms', $source, $m)) {
        fwrite(STDERR, "FAIL: $name not found\n");
        exit(1);
    }
    eval($m[0]);
}
$passed = 0;
function check($condition, $label)
{
    global $passed;
    if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    $passed++;
    echo "PASS: $label\n";
}
$t = 'DEVELOPMENT PLAN #119 — 胞子病が街道を渡る：病床のひっ迫と検問所の隔離';
check(happa_articleSearchTitle($t, $t, 'devblog-119-spore-plague_ja') === '胞子病が街道を渡る：病床のひっ迫と検問所の隔離｜Ashwind Chronicle 開発構想 #119', 'ja plan title');
$t = 'DEVELOPMENT SNAPSHOT #132 — Hull Fatigue';
check(happa_articleSearchTitle($t, '', 'devblog-132-hull-fatigue_en') === 'Hull Fatigue | Ashwind Chronicle Devlog #132', 'en snapshot title');
check(happa_articleSearchTitle('布、フィルター', 'Ashwind Chronicle 開発者ブログ #35 — 世界に立ち向かう三つの装備', 'x_ja') === 'Ashwind Chronicle 開発者ブログ #35 — 世界に立ち向かう三つの装備', 'own page title kept');
check(happa_articleSearchTitle('Other title', 'Other title', 'x_ja') === 'Other title', 'other titles unchanged');
$intro = '<p>この記事は、これから開発したい内容を紹介する構想の記事です。ここで紹介する仕組みはまだ実装していません。</p><p>今日、診療所が&quot;病床&quot;を持つようになりました。</p>[image1]<p><em>画像1：今の画面。</em></p>';
check(happa_articleSearchDescription('', $intro, 'a_ja') === '今日、診療所が"病床"を持つようになりました。', 'notice and caption left out: ' . happa_articleSearchDescription('', $intro, 'a_ja'));
check(happa_articleSearchDescription('Own text', $intro, 'a_ja') === 'Own text', 'stored description used');
$long = '<p>This is a development plan: nothing is built yet.</p><p>' . str_repeat('word ', 60) . '</p>';
$d = happa_articleSearchDescription('', $long, 'a_en');
check(mb_strlen($d, 'UTF-8') === 155 && substr($d, -3) === '…' && strpos($d, 'development plan') === false, 'en description trimmed: ' . $d);
$ld = happa_articleJsonLd('T', 'D', 'https://www.happa.bz/article.php?story=a_ja', 'https://www.happa.bz/i.jpg', 1796000000, 1796000500, 'Takeshi Miyaoka', 'a_ja');
$json = json_decode(preg_replace('#^<script type="application/ld\+json">|</script>\s*$#', '', $ld), true);
check($json['@type'] === 'BlogPosting' && $json['inLanguage'] === 'ja' && isset($json['dateModified']) && $json['author']['name'] === 'Takeshi Miyaoka', 'BlogPosting');
check(strpos(happa_jsonLd(array('x' => '</script><b>')), '</script><b>') === false, 'JSON-LD cannot close its script element');
$game = json_decode(preg_replace('#^<script type="application/ld\+json">|</script>\s*$#', '', happa_gameJsonLd('Ashwind Chronicle', 'D', 'https://www.happa.bz/?lang=ja', 'https://www.happa.bz/i.jpg', 'ja')), true);
check($game['@type'] === 'VideoGame' && $game['isAccessibleForFree'] === true, 'VideoGame');
echo "TOTAL: $passed checks passed\n";
