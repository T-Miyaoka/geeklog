<?php
// Run from the repository root: php -n core/tests/share-image.php
// Checks happa_articleShareImage() and the Open Graph image size without Geeklog.
define('LB', "\n");
function COM_getLanguageId() { return 'ja'; }
$source = file_get_contents(__DIR__ . '/../public_html/layout/denim_three/functions.php');
foreach (array('happa_articleShareImage', 'happa_buildOpenGraphHeader') as $name) {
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
$root = sys_get_temp_dir() . '/happa-share-' . bin2hex(random_bytes(4));
mkdir($root . '/articles', 0777, true);
$fallback = 'https://www.happa.bz/images/articles/ashwind-developer-blog-og.jpg';
$png = function ($path, $w, $h) { $im = imagecreatetruecolor($w, $h); imagepng($im, $path); imagedestroy($im); };
$hasGd = function_exists('imagecreatetruecolor');
check(happa_articleShareImage('devblog-116-x_ja', $fallback, $root, 'https://www.happa.bz/images') === array($fallback, 1200, 630),
    'no first image: the common blog image');
check(happa_articleShareImage('../etc/passwd', $fallback, $root, 'https://www.happa.bz/images')[0] === $fallback, 'unsafe story IDs are ignored');
// A minimal valid 1002x692 JPEG header is enough for getimagesize(); write one with GD when present, else a PNG header.
$file = $root . '/articles/devblog-116-x_ja_1.png';
if ($hasGd) { $png($file, 1002, 692); } else {
    file_put_contents($file, "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 1002, 692) . "\x08\x02\x00\x00\x00" . pack('N', 0));
}
check(happa_articleShareImage('devblog-116-x_ja', $fallback, $root, 'https://www.happa.bz/images')
    === array('https://www.happa.bz/images/articles/devblog-116-x_ja_1.png', 1002, 692), 'the first image and its real size are used');
$small = $root . '/articles/devblog-117-y_en_1.png';
file_put_contents($small, "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 200, 100) . "\x08\x02\x00\x00\x00" . pack('N', 0));
check(happa_articleShareImage('devblog-117-y_en', $fallback, $root, 'https://www.happa.bz/images')[0] === $fallback, 'images smaller than 300x157 fall back');
$h = happa_buildOpenGraphHeader('T', 'D', 'https://www.happa.bz/article.php?story=a_ja', 'https://www.happa.bz/images/articles/a_ja_1.jpg', 'article', '', '', 1002, 692);
check(strpos($h, '<meta property="og:image:width" content="1002">') !== false && strpos($h, '<meta property="og:image:height" content="692">') !== false
    && strpos($h, '<meta name="twitter:image" content="https://www.happa.bz/images/articles/a_ja_1.jpg">') !== false, 'Open Graph and Twitter tags carry the article image and size');
$d = happa_buildOpenGraphHeader('T', 'D', 'u', 'i');
check(strpos($d, 'content="1200"') !== false && strpos($d, 'content="630"') !== false, 'other pages keep 1200x630');
array_map('unlink', glob($root . '/articles/*')); rmdir($root . '/articles'); rmdir($root);
echo "TOTAL: $passed share image checks passed\n";
