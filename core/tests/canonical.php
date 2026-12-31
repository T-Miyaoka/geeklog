<?php
// Run from the repository root: php -n core/tests/canonical.php
// Checks the canonical of the top page and the article lists without Geeklog.
define('LB', "\n");
$source = file_get_contents(__DIR__ . '/../public_html/layout/denim_three/functions.php');
foreach (array('happa_listCanonical', 'happa_removeCoreHomeCanonical') as $name) {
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
$site = 'https://www.happa.bz';
$topic = $site . '/index.php?topic=Blog_ja';
check(happa_listCanonical($topic, 1) === '<link rel="canonical" href="' . $topic . '">' . LB, 'page 1 has no page number');
check(happa_listCanonical($topic, 3) === '<link rel="canonical" href="' . $topic . '&amp;page=3">' . LB, 'page 3 is its own canonical');
check(strpos(happa_listCanonical($site . '/index.php?a=1&b=2', 1), 'a=1&amp;b=2') !== false, 'the address is escaped');

$own = '<link rel="canonical" href="' . $site . '/?lang=ja">';
foreach (array('/', ' /', '') as $close) {
    $core = '<link rel="canonical" href="' . $site . '/"' . $close . '>';
    $html = "<head>\n<link rel=\"alternate\" href=\"$site/backend/geeklog.rss\"$close>$core\n<link rel=\"search\" href=\"$site/search.php\">\n$own\n</head><body>x</body>";
    $result = happa_removeCoreHomeCanonical($html, $site);
    check(substr_count($result, 'rel="canonical"') === 1 && strpos($result, $own) !== false, "only the language canonical is left (\"$close>\")");
    check($result === str_replace($core . "\n", '', $html), 'nothing else changes');
}
$single = "<head>\n<link rel=\"canonical\" href=\"$site/\">\n</head>";
check(happa_removeCoreHomeCanonical($single, $site) === $single, "Geeklog's canonical stays when it is the only one");
$language = "<head>\n$own\n</head>";
check(happa_removeCoreHomeCanonical($language, $site) === $language, '/?lang=ja itself is unchanged');

// index.php runs only inside Geeklog, so check here that it uses the two functions.
$index = str_replace("\r\n", "\n", file_get_contents(__DIR__ . '/../public_html/index.php'));
check(strpos($index, 'happa_listCanonical(TOPIC_getUrl($current_topic), $page)') !== false, 'index.php: topic lists have a canonical');
check(preg_match('/\n\} else \{\n[^}]*content="noindex,follow"/', $index) === 1, 'index.php: page 2 and later of the front page are noindex');
check(strpos($index, 'happa_removeCoreHomeCanonical($display') > strpos($index, '$display = COM_createHTMLDocument('), 'index.php: the core canonical is removed from the finished page');
echo "TOTAL: $passed checks passed\n";
