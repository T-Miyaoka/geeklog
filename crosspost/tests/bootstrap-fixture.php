<?php
// Isolated controller fixture (copied as lib-common.php into a test folder). Never install it on the website.
define('VERSION', '2.2.2'); define('CSRF_TOKEN', '_glsectoken');
$case = getenv('CROSSPOST_CASE');
$_USER = array('uid' => $case === 'anonymous' ? 1 : 2);
$_CONF = array('path' => dirname(__DIR__) . '/', 'path_html' => __DIR__ . '/', 'path_data' => dirname(__DIR__) . '/data/',
    'path_images' => __DIR__ . '/images/', 'site_url' => 'https://www.happa.bz', 'site_admin_url' => 'https://www.happa.bz/admin');
$_TABLES = array('stories' => 'test_stories', 'topics' => 'test_topics', 'topic_assignments' => 'test_topic_assignments');
$post = getenv('CROSSPOST_POST');
$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
$_GET = json_decode((string) getenv('CROSSPOST_GET'), true) ?: array();
$_POST = $post ? json_decode($post, true) : array();
// The controller test runs with php -n; a send must never reach a real service from here.
if (function_exists('curl_init')) { fwrite(STDERR, "Run the controller fixture with php -n (no cURL).\n"); exit(1); }
function SEC_inGroup($group) { global $case; return $case !== 'anonymous'; }
function SECINT_checkToken() { global $case; return $case !== 'csrf'; }
function SEC_createToken() { return 'fixture-csrf'; }
function COM_createHTMLDocument($content, $options) { return '<!doctype html><meta charset="UTF-8"><title>' . $options['pagetitle'] . '</title>' . $content; }
function DB_escapeString($value) { return addslashes($value); }
class FixtureResult { public $rows; public function __construct($rows) { $this->rows = $rows; } }
function DB_query($sql)
{
    $rows = array(
        array('sid' => 'devblog-1-test_ja', 'title' => '開発記録 #1 — テスト', 'date' => '2026-11-29 12:00:00', 'blog_topic' => 'Blog_ja',
            'introtext' => '<p>この記事は、これから開発したい内容を紹介する構想の記事です。</p><p>テストの記事です。</p>[image1]'),
        array('sid' => 'devblog-1-test_en', 'title' => 'Devlog #1 — Test', 'date' => '2026-11-29 12:00:00', 'blog_topic' => 'Blog_en',
            'introtext' => '<p>A test article.</p>'),
        array('sid' => 'tech-1-alloc_ja', 'title' => 'C# の確保を減らす', 'date' => '2026-12-03 12:00:00', 'blog_topic' => 'Tech_ja',
            'introtext' => '<p>確保を減らしました。</p>', 'bodytext' => '<h2>手順</h2><pre><code class="language-csharp">Span&lt;int&gt; s;</code></pre>'),
    );
    if (preg_match("/s\\.sid='([^']*)'/", $sql, $match)) {
        $rows = array_values(array_filter($rows, function ($row) use ($match) { return $row['sid'] === $match[1]; }));
    }
    return new FixtureResult($rows);
}
function DB_fetchArray($result) { return array_shift($result->rows); }
