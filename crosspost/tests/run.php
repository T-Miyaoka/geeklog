<?php
// Run from the repository root: php -n crosspost/tests/run.php
// No Geeklog, no network: every service call goes through an injected fake transport.
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Core.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Drafts.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Targets.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/Articles.php';
require_once dirname(__DIR__) . '/plugins/crosspost/classes/View.php';
use Happa\CrossPost\ApiException;
use Happa\CrossPost\Text;
use Happa\CrossPost\Store;
use Happa\CrossPost\Http;
use Happa\CrossPost\Confirm;
use Happa\CrossPost\History;
use Happa\CrossPost\Image;
use Happa\CrossPost\Drafts;
use Happa\CrossPost\Targets;
use Happa\CrossPost\Articles;
use Happa\CrossPost\Bluesky;
use Happa\CrossPost\Mastodon;
use Happa\CrossPost\Qiita;
use Happa\CrossPost\Zenn;
use Happa\CrossPost\Sender;
use Happa\CrossPost\View;

$root = getenv('CROSSPOST_TEST_DIR') ?: sys_get_temp_dir() . '/crosspost-tests';
if (!is_dir($root)) { mkdir($root, 0750, true); }
$count = 0;
function check($condition, $label) { global $count; if (!$condition) { fwrite(STDERR, 'FAIL: ' . $label . "\n"); exit(1); } $count++; echo "PASS: $label\n"; }
function rejects(callable $action, $label, $expect = '')
{
    try { $action(); } catch (Throwable $error) {
        check($expect === '' || strpos($error->getMessage(), $expect) !== false, $label . ($expect !== '' ? ' (' . $error->getMessage() . ')' : ''));
        return $error;
    }
    check(false, $label);
}
function fixture($name) { global $root; return new Store($root . '/' . $name . '-' . bin2hex(random_bytes(4))); }

define('VERSION', '2.2.2');
function metadataFixture() { require dirname(__DIR__) . '/plugins/crosspost/autoinstall.php'; return plugin_autoinstall_crosspost('crosspost'); }
$metadata = metadataFixture();
check($metadata['info']['pi_name'] === 'crosspost' && $metadata['info']['pi_display_name'] === 'Cross-Post' && $metadata['info']['pi_gl_version'] === '2.2.2', 'Plugin metadata');
check(is_readable(Http::caBundle()) && strpos(file_get_contents(Http::caBundle()), 'BEGIN CERTIFICATE') !== false, 'Plugin has its own CA bundle');
check(Http::connectionFailure(28, 'POST', 'Bluesky')->uncertain && !Http::connectionFailure(28, 'GET', 'Bluesky')->uncertain, 'Transport failure of a POST is unknown, of a GET is not');

// --- Text ---
$intro = '<p>この記事は、これから開発したい内容を紹介する構想の記事です。ここで紹介する仕組みはまだ実装していません。</p>'
    . '<p>船体が&quot;疲労&quot;を持つようになりました。</p>[image1]<p><em>画像1：今の画面。</em></p><p>航海のたびに傷みます。</p>';
check(Text::description($intro) === '船体が"疲労"を持つようになりました。 航海のたびに傷みます。', 'Description skips the plan notice, captions and image tags');
check(Text::description('<p>This is a development plan: nothing yet.</p><p>Hulls <b>wear</b> out.</p>') === 'Hulls wear out.', 'English plan notice skipped');
check(Text::description('Plain intro [image2_left] text') === 'Plain intro text', 'Intro without paragraphs');
check(Text::graphemeCount('👨‍👩‍👧あa') === 3 && Text::codepointCount('👨‍👩‍👧') === 5, 'Graphemes and code points without mbstring');
check(Text::truncate('あいうえお', 3) === 'あい…' && Text::truncate('あい', 3) === 'あい', 'Grapheme truncation');
$sample = "日本語 https://www.happa.bz/article.php?story=x_ja。 #AshwindChronicle #12 a#b";
$urls = Text::urls($sample);
check(count($urls) === 1 && $urls[0]['start'] === strlen('日本語 ') && substr($sample, $urls[0]['start'], $urls[0]['end'] - $urls[0]['start']) === 'https://www.happa.bz/article.php?story=x_ja', 'URL byte offsets');
$tags = Text::hashtags($sample);
check(count($tags) === 1 && $tags[0]['tag'] === 'AshwindChronicle' && substr($sample, $tags[0]['start'], $tags[0]['end'] - $tags[0]['start']) === '#AshwindChronicle', 'Hashtag facets skip numbers and mid-word #');
check(Text::mastodonLength('あ https://www.happa.bz/article.php?story=very-long-article-identifier_ja') === 25, 'Mastodon counts URLs as 23');
rejects(function () { Text::input("a\x07b", 100, '本文'); }, 'Control characters rejected');
check(Text::input("a\r\nb", 100, '本文') === "a\nb", 'CRLF normalized');

// --- Article images and summaries ---
$images = $root . '/images-' . bin2hex(random_bytes(4)) . '/articles';
mkdir($images, 0750, true);
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
file_put_contents($images . '/devblog-132-hull-fatigue_ja_1.png', $png);
file_put_contents($images . '/devblog-133-big_en_1.png', $png . str_repeat("\0", 1000001));
$site = 'https://www.happa.bz';
$ja = Articles::summary(array('sid' => 'devblog-132-hull-fatigue_ja', 'title' => 'DEVELOPMENT SNAPSHOT #132 — 船体の疲労', 'introtext' => $intro, 'blog_topic' => 'Blog_ja'), $images, $site);
$en = Articles::summary(array('sid' => 'devblog-132-hull-fatigue_en', 'title' => 'DEVELOPMENT SNAPSHOT #132 &mdash; Hull Fatigue', 'introtext' => '<p>Hulls now wear out.</p>', 'blog_topic' => 'Blog_en'), $images, $site);
check($ja['url'] === 'https://www.happa.bz/article.php?story=devblog-132-hull-fatigue_ja' && $ja['lang'] === 'ja' && $en['lang'] === 'en', 'Canonical URL and language');
check($ja['image']['name'] === 'devblog-132-hull-fatigue_ja_1.png' && $ja['image']['url'] === 'https://www.happa.bz/images/articles/devblog-132-hull-fatigue_ja_1.png' && $en['image'] === null, 'First article image found');
check($en['title'] === 'DEVELOPMENT SNAPSHOT #132 — Hull Fatigue', 'Title entities decoded');
check(Articles::counterpart('devblog-1_ja') === 'devblog-1_en' && Articles::counterpart('other') === '', 'Counterpart SID');
check(Image::find($images, '../etc', $site) === null, 'Image lookup rejects path characters');
rejects(function () use ($images) { Image::load($images, '../secret_1.png'); }, 'Image load rejects path traversal');

// --- Drafts ---
$single = Drafts::build(array($ja));
check(Text::graphemeCount($single['bluesky']['text']) <= 300 && strpos($single['bluesky']['text'], $ja['url']) !== false && strpos($single['bluesky']['text'], '#AshwindChronicle') !== false, 'Bluesky draft fits and links the article');
check($single['bluesky']['langs'] === array('ja') && $single['bluesky']['use_image'] && $single['bluesky']['alt'] === $ja['title'], 'Bluesky draft language and image');
check(Text::mastodonLength($single['mastodon']['text']) <= 500 && $single['mastodon']['language'] === 'ja' && preg_match('/^[0-9a-f]{32}$/D', $single['mastodon']['idempotency_key']), 'Mastodon draft');
check($single['qiita']['tags'] === array('GameDev', 'CSharp') && strpos($single['qiita']['body'], '](' . $ja['url'] . ')') !== false
    && strpos($single['qiita']['body'], '![') !== false, 'Qiita Markdown draft with link back and image');
check(strpos($single['zenn']['body'], "---\ntitle: \"DEVELOPMENT SNAPSHOT #132 — 船体の疲労\"\nemoji: \"🎮\"\ntype: \"idea\"\ntopics: [\"gamedev\", \"csharp\"]\npublished: false\n---\n") === 0, 'Zenn front matter');
$pair = Drafts::build(array($ja, $en));
check($pair['bluesky']['sids'] === array($ja['sid'], $en['sid']) && $pair['bluesky']['langs'] === array('ja', 'en')
    && strpos($pair['bluesky']['text'], $en['url']) !== false, 'Pair: one bilingual Bluesky post');
check($pair['qiita']['sids'] === array($ja['sid']) && $pair['zenn']['sids'] === array($ja['sid'])
    && $pair['itch']['sids'] === array($en['sid']) && $pair['reddit']['sids'] === array($en['sid']), 'Pair: Qiita/Zenn Japanese, itch.io/Reddit English');
check($pair['reddit']['title'] === $en['title'] && strpos($pair['itch']['body'], $en['url']) !== false, 'English draft-only targets');
$long = $ja; $long['title'] = str_repeat('長いタイトル', 80); $long['description'] = str_repeat('説明文です。', 200);
$longEn = $en; $longEn['title'] = str_repeat('Long title ', 60); $longEn['description'] = str_repeat('Words here. ', 100);
$built = Drafts::build(array($long, $longEn));
check(Text::graphemeCount($built['bluesky']['text']) <= 300 && strpos($built['bluesky']['text'], $long['url']) !== false && strpos($built['bluesky']['text'], $longEn['url']) !== false, 'Long pair still fits Bluesky with both URLs');
check(Text::mastodonLength($built['mastodon']['text']) <= 500 && strpos($built['mastodon']['text'], $longEn['url']) !== false, 'Long pair still fits Mastodon');
$articlesBySid = array($ja['sid'] => $ja, $en['sid'] => $en);
Drafts::validate('bluesky', $pair['bluesky'], $articlesBySid);
check(true, 'Generated pair draft validates');
$edited = Drafts::edit($single['bluesky'], 'bluesky', array('text' => str_repeat('あ', 301) . ' ' . $ja['url'], 'alt' => 'x', 'use_image' => ''));
check(!$edited['use_image'] && Drafts::hash($edited) !== Drafts::hash($single['bluesky']), 'Editing changes the hash; image can be removed');
rejects(function () use ($edited, $articlesBySid) { Drafts::validate('bluesky', $edited, $articlesBySid); }, 'Over 300 graphemes rejected at confirmation', '300');
rejects(function () use ($single, $articlesBySid) { Drafts::validate('mastodon', Drafts::edit($single['mastodon'], 'mastodon', array('text' => 'no link', 'alt' => 'a', 'use_image' => '1')), $articlesBySid); }, 'Missing article URL rejected', 'URL');
$q = Drafts::edit($single['qiita'], 'qiita', array('title' => 'T', 'body' => $ja['url'], 'tags' => 'a b c d e f'));
check($q['tags'] === array('a', 'b', 'c', 'd', 'e', 'f'), 'Tags parsed by spaces');
rejects(function () use ($q, $articlesBySid) { Drafts::validate('qiita', $q, $articlesBySid); }, 'More than five Qiita tags rejected', '1〜5');
$noImage = Drafts::edit(Drafts::build(array($en))['bluesky'], 'bluesky', array('text' => 'x', 'alt' => '', 'use_image' => '1'));
check(!$noImage['use_image'], 'use_image stays off when the article has no image');

// --- Store and settings ---
mkdir($root . '/public-fixture', 0750, true) || is_dir($root . '/public-fixture');
check(substr(Store::privateDirectory($root, $root . '/public-fixture'), -10) === '/crosspost', 'Private directory outside the web root');
rejects(function () use ($root) { Store::privateDirectory($root . '/public-fixture', $root . '/public-fixture'); }, 'Public storage rejected');
$store = fixture('settings');
$store->configure('bluesky', array('handle' => '@Example.bsky.social', 'app_password' => 'abcd-efgh-ijkl-mnop', 'pds' => ''));
$store->configure('bluesky', array('handle' => 'example.bsky.social', 'app_password' => '', 'pds' => 'https://bsky.social/'));
$creds = $store->credentials();
check($creds['bluesky'] === array('handle' => 'example.bsky.social', 'app_password' => 'abcd-efgh-ijkl-mnop', 'pds' => 'https://bsky.social'), 'Blank secret keeps the saved value; handle normalized');
$mtime = filemtime($store->directory() . '/credentials.json'); clearstatcache();
$store->configure('bluesky', array('handle' => 'example.bsky.social', 'app_password' => '', 'pds' => ''));
check(Store::visible($store->credentials())['bluesky']['app_password'] === true && strpos(json_encode(Store::visible($store->credentials())), 'abcd') === false, 'Visible settings never contain secrets');
rejects(function () use ($store) { $store->configure('bluesky', array('handle' => 'bad handle')); }, 'Invalid handle rejected');
rejects(function () use ($store) { $store->configure('mastodon', array('instance' => 'http://mastodon.social')); }, 'Non-https instance rejected');
rejects(function () use ($store) { $store->configure('mastodon', array('instance' => 'https://mastodon.social/path')); }, 'Instance with a path rejected');
rejects(function () use ($store) { $store->configure('mastodon', array('access_token' => "with space")); }, 'Token with whitespace rejected');
rejects(function () use ($store) { $store->configure('x', array()); }, 'Unknown target rejected');
check(!Store::ready($store->credentials(), 'mastodon') && Store::ready($store->credentials(), 'bluesky'), 'Ready only with complete settings');
$html = View::settingsPage(array('target' => 'bluesky', 'token' => 't', 'message' => '', 'error' => '', 'base' => '/s?embedded=1&target=bluesky', 'css' => 'c.css',
    'visible' => Store::visible($store->credentials()), 'ready' => true));
check(strpos($html, 'abcd-efgh') === false && strpos($html, 'placeholder="••••••••"') !== false && strpos($html, 'value="example.bsky.social"') !== false, 'Settings form masks secrets');

// --- Confirmation ---
$hashFor = function ($target) use ($store) { return Confirm::configHash($store->credentials(), $target); };
$signed = Confirm::create($store, array('kind' => 'send', 'target' => 'bluesky', 'key' => 'k', 'hash' => 'h'), 2, $hashFor('bluesky'));
check(Confirm::verify($store, $signed, 2, $hashFor)['key'] === 'k', 'Confirmation round trip');
rejects(function () use ($store, $signed, $hashFor) { Confirm::verify($store, 'X' . $signed, 2, $hashFor); }, 'Tampered confirmation rejected');
rejects(function () use ($store, $signed, $hashFor) { Confirm::verify($store, $signed, 3, $hashFor); }, 'Confirmation bound to the user');
$expired = Confirm::create($store, array('kind' => 'send', 'target' => 'bluesky'), 2, $hashFor('bluesky'), -1);
rejects(function () use ($store, $expired, $hashFor) { Confirm::verify($store, $expired, 2, $hashFor); }, 'Expired confirmation rejected');
$store->configure('bluesky', array('handle' => 'other.bsky.social'));
rejects(function () use ($store, $signed, $hashFor) { Confirm::verify($store, $signed, 2, $hashFor); }, 'Changed settings invalidate the confirmation');

// --- Fake services ---
function fakeHttp(array $script, &$calls)
{
    $calls = array();
    return new Http(function ($method, $url, $headers, $body) use (&$script, &$calls) {
        $calls[] = array('method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body);
        foreach ($script as $i => $step) {
            if ($step[0] === $method && strpos($url, $step[1]) !== false) {
                unset($script[$i]);
                return is_array($step[2]) ? $step[2] : $step[2];
            }
        }
        throw new RuntimeException('Unexpected request ' . $method . ' ' . $url);
    }, function () {});
}
$session = array('status' => 200, 'body' => json_encode(array('accessJwt' => 'jwt-secret', 'refreshJwt' => 'r', 'did' => 'did:plc:abc123', 'handle' => 'example.bsky.social')));
$blob = array('status' => 200, 'body' => json_encode(array('blob' => array('$type' => 'blob', 'ref' => array('$link' => 'bafkrei'), 'mimeType' => 'image/png', 'size' => 70))));
$created = array('status' => 200, 'body' => json_encode(array('uri' => 'at://did:plc:abc123/app.bsky.feed.post/3kabcxyz222', 'cid' => 'bafy')));
$blueskyConfig = array('handle' => 'example.bsky.social', 'app_password' => 'app-pass-secret', 'pds' => 'https://bsky.social');

$store = fixture('bluesky');
$sender = new Sender($store, $images);
$draft = $pair['bluesky'];
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', $blob), array('POST', 'createRecord', $created)), $calls);
$result = $sender->send('bluesky', $draft, $articlesBySid, 2, new Bluesky($blueskyConfig, $http));
check($result['state'] === 'sent' && $result['url'] === 'https://bsky.app/profile/example.bsky.social/post/3kabcxyz222', 'Bluesky web URL recorded after success');
check(count($calls) === 3 && $calls[0]['url'] === 'https://bsky.social/xrpc/com.atproto.server.createSession'
    && json_decode($calls[0]['body'], true) === array('identifier' => 'example.bsky.social', 'password' => 'app-pass-secret'), 'createSession with handle and app password');
check(in_array('Content-Type: image/png', $calls[1]['headers'], true) && $calls[1]['body'] === $png && in_array('Authorization: Bearer jwt-secret', $calls[1]['headers'], true), 'uploadBlob sends the raw image');
$record = json_decode($calls[2]['body'], true);
check($record['repo'] === 'did:plc:abc123' && $record['collection'] === 'app.bsky.feed.post' && $record['record']['text'] === $draft['text']
    && $record['record']['langs'] === array('ja', 'en'), 'createRecord payload');
$links = array(); $tagFacets = array();
foreach ($record['record']['facets'] as $facet) {
    $slice = substr($draft['text'], $facet['index']['byteStart'], $facet['index']['byteEnd'] - $facet['index']['byteStart']);
    $feature = $facet['features'][0];
    if ($feature['$type'] === 'app.bsky.richtext.facet#link') { $links[] = $slice === $feature['uri'] ? $slice : 'MISMATCH'; }
    else { $tagFacets[] = $slice === '#' . $feature['tag'] ? $feature['tag'] : 'MISMATCH'; }
}
check($links === array($ja['url'], $en['url']) && $tagFacets === array('AshwindChronicle', 'gamedev'), 'Link and tag facets point at the right UTF-8 bytes');
check($record['record']['embed']['$type'] === 'app.bsky.embed.images' && $record['record']['embed']['images'][0]['alt'] === $draft['alt']
    && $record['record']['embed']['images'][0]['aspectRatio'] === array('width' => 1, 'height' => 1) && $record['record']['embed']['images'][0]['image']['ref']['$link'] === 'bafkrei', 'Image embed with alt text');
$historyJson = file_get_contents($store->directory() . '/history.json');
check(strpos($historyJson, 'app-pass-secret') === false && strpos($historyJson, 'jwt-secret') === false, 'History holds no secrets');
$before = count($calls);
rejects(function () use ($sender, $draft, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $draft, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Same article set refused', '送信済み');
$jaOnly = Drafts::build(array($ja))['bluesky'];
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Overlapping article set refused', '送信済み');
check(count($calls) === $before, 'Refused sends make no requests');
$mastodonJa = Drafts::build(array($ja))['mastodon'];
check(History::blocking($store->read('history'), 'mastodon', array($ja['sid'])) === null, 'Other targets are independent');

// Over 1,000,000 bytes: posted without the image, and the note says so.
$bigArticle = Articles::summary(array('sid' => 'devblog-133-big_en', 'title' => 'Big', 'introtext' => '<p>Big image.</p>', 'blog_topic' => 'Blog_en'), $images, $site);
$big = Drafts::build(array($bigArticle))['bluesky'];
$store = fixture('bluesky-big'); $sender = new Sender($store, $images);
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'createRecord', $created)), $calls);
$result = $sender->send('bluesky', $big, array($bigArticle['sid'] => $bigArticle), 2, new Bluesky($blueskyConfig, $http));
check(count($calls) === 2 && !isset(json_decode($calls[1]['body'], true)['record']['embed']) && strpos($result['image_note'], '1,000,000') !== false, 'Image over 1,000,000 bytes skipped with a note');

// Unknown outcome: 5xx on createRecord, then manual reconciliation.
$store = fixture('bluesky-unknown'); $sender = new Sender($store, $images);
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', $blob),
    array('POST', 'createRecord', array('status' => 502, 'body' => '<html>gateway jwt-secret</html>'))), $calls);
$error = rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, '5xx after posting is unknown', '自動再送はしません');
check(strpos($error->getMessage(), 'jwt-secret') === false && strpos($error->getMessage(), 'HTTP 502') !== false, 'Error message has no raw body');
$history = $store->read('history'); $key = History::key('bluesky', $jaOnly['sids']);
check($history[$key]['state'] === 'unknown', 'Unknown recorded');
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Unknown blocks re-sending', '確認待ち');
rejects(function () use ($store, $key) { History::reconcile($store, $key, 'https://example.com/x', false, array()); }, 'Reconcile needs a Bluesky post URL');
History::reconcile($store, $key, '', true, array());
check($store->read('history')[$key]['state'] === 'failed', 'Allow retry turns unknown into failed');
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', $blob), array('POST', 'createRecord', $created)), $calls);
$result = $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http));
check($result['state'] === 'sent' && count($result['previous']) === 1 && $result['previous'][0]['state'] === 'failed', 'Retry after manual release keeps the earlier attempt');

// Clear refusals before anything is posted are failed (retryable), never unknown.
$store = fixture('bluesky-401'); $sender = new Sender($store, $images);
$http = fakeHttp(array(array('POST', 'createSession', array('status' => 401, 'body' => '{"error":"AuthenticationRequired","message":"Invalid identifier or password app-pass-secret"}'))), $calls);
$error = rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Login refusal reported', 'AuthenticationRequired');
check(strpos($error->getMessage(), 'app-pass-secret') === false && $store->read('history')[History::key('bluesky', $jaOnly['sids'])]['state'] === 'failed', 'Login refusal is failed and hides the message body');
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', array('status' => 503, 'body' => ''))), $calls);
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Image upload failure');
check($store->read('history')[History::key('bluesky', $jaOnly['sids'])]['state'] === 'failed', 'Upload failure before the post is failed, not unknown');
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', $blob), array('POST', 'createRecord', Http::connectionFailure(28, 'POST', 'Bluesky'))), $calls);
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Timeout of the post');
check($store->read('history')[History::key('bluesky', $jaOnly['sids'])]['state'] === 'unknown', 'Timeout of the post is unknown');
$http = fakeHttp(array(array('POST', 'createSession', $session), array('POST', 'uploadBlob', $blob), array('POST', 'createRecord', array('status' => 200, 'body' => '{}'))), $calls);
History::reconcile($store, History::key('bluesky', $jaOnly['sids']), '', true, array());
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Success without a URI');
check($store->read('history')[History::key('bluesky', $jaOnly['sids'])]['state'] === 'unknown', 'Success without a URI is unknown');

// Concurrent send: the sending lock is held elsewhere.
$store = fixture('bluesky-lock'); $sender = new Sender($store, $images);
$handle = fopen($store->directory() . '/sending.lock', 'c'); flock($handle, LOCK_EX);
$http = fakeHttp(array(), $calls);
rejects(function () use ($sender, $jaOnly, $articlesBySid, $blueskyConfig, $http) { $sender->send('bluesky', $jaOnly, $articlesBySid, 2, new Bluesky($blueskyConfig, $http)); }, 'Concurrent send refused', '別の処理');
flock($handle, LOCK_UN); fclose($handle);
check(count($calls) === 0 && !is_file($store->directory() . '/history.json'), 'Refused concurrent send leaves no record');

// --- Mastodon ---
$mastodonConfig = array('instance' => 'https://mastodon.example', 'access_token' => 'masto-secret');
$store = fixture('mastodon'); $sender = new Sender($store, $images);
$http = fakeHttp(array(array('POST', '/api/v2/media', array('status' => 202, 'body' => '{"id":"777","url":null}')),
    array('GET', '/api/v1/media/777', array('status' => 206, 'body' => '{"id":"777","url":null}')),
    array('GET', '/api/v1/media/777', array('status' => 200, 'body' => '{"id":"777","url":"https://files.example/1.png"}')),
    array('POST', '/api/v1/statuses', array('status' => 200, 'body' => '{"id":"112233","url":"https://mastodon.example/@dev/112233"}'))), $calls);
$result = $sender->send('mastodon', $mastodonJa, $articlesBySid, 2, new Mastodon($mastodonConfig, $http));
check($result['url'] === 'https://mastodon.example/@dev/112233' && count($calls) === 4, 'Mastodon post waits for media processing');
check(strpos($calls[0]['body'], "name=\"description\"\r\n\r\n" . $mastodonJa['alt'] . "\r\n") !== false && strpos($calls[0]['body'], "filename=\"devblog-132-hull-fatigue_ja_1.png\"\r\nContent-Type: image/png") !== false
    && preg_grep('/^Content-Type: multipart\/form-data; boundary=crosspost[0-9a-f]+$/', $calls[0]['headers']), 'Multipart media upload with description');
$status = json_decode($calls[3]['body'], true);
check($status === array('status' => $mastodonJa['text'], 'language' => 'ja', 'visibility' => 'public', 'media_ids' => array('777'))
    && in_array('Idempotency-Key: ' . $mastodonJa['idempotency_key'], $calls[3]['headers'], true), 'Status with language, visibility and Idempotency-Key');
$store = fixture('mastodon-422'); $sender = new Sender($store, $images);
$noImageMastodon = Drafts::edit($mastodonJa, 'mastodon', array('text' => $mastodonJa['text'], 'alt' => $mastodonJa['alt'], 'use_image' => ''));
$http = fakeHttp(array(array('POST', '/api/v1/statuses', array('status' => 422, 'body' => '{"error":"Validation failed: masto-secret"}'))), $calls);
$error = rejects(function () use ($sender, $noImageMastodon, $articlesBySid, $mastodonConfig, $http) { $sender->send('mastodon', $noImageMastodon, $articlesBySid, 2, new Mastodon($mastodonConfig, $http)); }, 'Mastodon 422');
check(strpos($error->getMessage(), 'masto-secret') === false && $store->read('history')[History::key('mastodon', $mastodonJa['sids'])]['state'] === 'failed', 'Mastodon refusal is failed without the raw body');
$http = fakeHttp(array(array('POST', '/api/v1/statuses', array('status' => 200, 'body' => '{"id":"5","url":"https://mastodon.example/@dev/5"}'))), $calls2);
$sender->send('mastodon', $noImageMastodon, $articlesBySid, 2, new Mastodon($mastodonConfig, $http));
check(in_array('Idempotency-Key: ' . $mastodonJa['idempotency_key'], $calls2[0]['headers'], true) && !isset(json_decode($calls2[0]['body'], true)['media_ids']), 'Retry reuses the draft Idempotency-Key; image removed');
$http = fakeHttp(array(array('GET', 'verify_credentials', array('status' => 200, 'body' => '{"acct":"dev","url":"https://mastodon.example/@dev"}'))), $calls);
check((new Mastodon($mastodonConfig, $http))->verify()['acct'] === 'dev' && $calls[0]['method'] === 'GET', 'Mastodon connection check only reads');
rejects(function () use ($http) { new Mastodon(array('instance' => '', 'access_token' => ''), $http); }, 'Mastodon without settings refuses', '接続設定');

// --- Qiita ---
$qiitaConfig = array('access_token' => 'qiita-secret');
$store = fixture('qiita'); $sender = new Sender($store, $images);
$qiitaDraft = $single['qiita'];
$http = fakeHttp(array(array('POST', 'qiita.com/api/v2/items', array('status' => 201, 'body' => '{"id":"c686397e4a0f4f11683d","url":"https://qiita.com/dev/items/c686397e4a0f4f11683d","private":true}'))), $calls);
$result = $sender->send('qiita', $qiitaDraft, $articlesBySid, 2, new Qiita($qiitaConfig, $http));
$payload = json_decode($calls[0]['body'], true);
check($payload['private'] === true && $payload['tags'] === array(array('name' => 'GameDev', 'versions' => array()), array('name' => 'CSharp', 'versions' => array()))
    && $payload['title'] === $qiitaDraft['title'] && $payload['body'] === $qiitaDraft['body'], 'Qiita item created as 限定共有');
check($result['private'] === true && $result['url'] === 'https://qiita.com/dev/items/c686397e4a0f4f11683d', 'Qiita item recorded as private');
$key = History::key('qiita', $qiitaDraft['sids']);
$item = array('id' => 'c686397e4a0f4f11683d', 'url' => 'https://qiita.com/dev/items/c686397e4a0f4f11683d', 'private' => true, 'title' => 'Edited on Qiita',
    'body' => 'Edited body', 'tags' => array(array('name' => 'GameDev', 'versions' => array())));
$http = fakeHttp(array(array('GET', '/items/c686397e4a0f4f11683d', array('status' => 200, 'body' => json_encode($item))),
    array('PATCH', '/items/c686397e4a0f4f11683d', array('status' => 500, 'body' => 'oops'))), $calls);
rejects(function () use ($sender, $key, $qiitaConfig, $http) { $sender->publishQiita($key, new Qiita($qiitaConfig, $http)); }, 'Qiita publish 500', '公開された可能性');
check($store->read('history')[$key]['publish_state'] === 'unknown' && $store->read('history')[$key]['private'] === true, 'Publish outcome unknown is recorded');
$http = fakeHttp(array(array('GET', '/items/c686397e4a0f4f11683d', array('status' => 200, 'body' => json_encode($item))),
    array('PATCH', '/items/c686397e4a0f4f11683d', array('status' => 200, 'body' => json_encode(array('private' => false) + $item)))), $calls);
$result = $sender->publishQiita($key, new Qiita($qiitaConfig, $http));
$patch = json_decode($calls[1]['body'], true);
check($patch === array('title' => 'Edited on Qiita', 'body' => 'Edited body', 'tags' => $item['tags'], 'private' => false), 'Publish keeps the edits made on Qiita');
check($result['private'] === false && $result['publish_state'] === 'sent', 'Qiita item recorded as public');
rejects(function () use ($sender, $key, $qiitaConfig, $http) { $sender->publishQiita($key, new Qiita($qiitaConfig, $http)); }, 'Public item cannot be published again', '公開済み');
$store = fixture('qiita-public'); $sender = new Sender($store, $images);
$http = fakeHttp(array(array('POST', '/items', array('status' => 201, 'body' => json_encode($item)))), $calls);
$sender->send('qiita', $qiitaDraft, $articlesBySid, 2, new Qiita($qiitaConfig, $http));
$http = fakeHttp(array(array('GET', '/items/', array('status' => 200, 'body' => json_encode(array('private' => false) + $item)))), $calls);
$sender->publishQiita($key, new Qiita($qiitaConfig, $http));
check(count($calls) === 1 && $store->read('history')[$key]['private'] === false, 'Already public item is only recorded (no PATCH)');
$http = fakeHttp(array(array('GET', '/authenticated_user', array('status' => 200, 'body' => '{"id":"dev"}'))), $calls);
check((new Qiita($qiitaConfig, $http))->verify()['id'] === 'dev' && in_array('Authorization: Bearer qiita-secret', $calls[0]['headers'], true), 'Qiita connection check');

// --- Zenn (GitHub integration) ---
$zennConfig = array('github_token' => 'gh-secret', 'repository' => 'T-Miyaoka/zenn-articles', 'branch' => 'main', 'zenn_user' => 'happa');
$zennDraft = $single['zenn'];
check($zennDraft['slug'] === Drafts::zennSlug($zennDraft['sids'][0]) && preg_match('/^[a-z0-9_-]{12,50}$/D', $zennDraft['slug']), 'Zenn draft has a valid default slug');
check(Drafts::zennSlug('tech-001-daily-economy-33s-to-8s_ja') === 'tech-001-daily-economy-33s-to-8s' && Drafts::zennSlug('a_ja') === 'a-happa-article'
    && strlen(Drafts::zennSlug(str_repeat('x', 80) . '_ja')) === 50, 'Zenn slug from the SID (suffix removed, 12-50 characters)');
rejects(function () use ($zennDraft, $articlesBySid) { Drafts::validate('zenn', array('slug' => 'Bad Slug') + $zennDraft, $articlesBySid); }, 'Zenn slug checked', 'slug');
rejects(function () use ($zennDraft, $articlesBySid) { Drafts::validate('zenn', array('body' => str_replace('published: false', 'published: true', $zennDraft['body'])) + $zennDraft, $articlesBySid); }, 'Zenn is sent unpublished only', 'published: false');
$old = $zennDraft; unset($old['slug']);
rejects(function () use ($old, $articlesBySid) { Drafts::validate('zenn', $old, $articlesBySid); }, 'Zenn draft made before the slug field needs a saved slug', 'slug');
$store = fixture('zenn'); $sender = new Sender($store, $images);
$path = '/repos/T-Miyaoka/zenn-articles/contents/articles/' . $zennDraft['slug'] . '.md';
$commit = array('status' => 201, 'body' => json_encode(array('content' => array('sha' => str_repeat('a', 40)), 'commit' => array('sha' => str_repeat('b', 40)))));
$http = fakeHttp(array(array('GET', $path . '?ref=main', array('status' => 404, 'body' => '{"message":"Not Found"}')), array('PUT', $path, $commit)), $calls);
$result = $sender->send('zenn', $zennDraft, $articlesBySid, 2, new Zenn($zennConfig, $http));
$put = json_decode($calls[1]['body'], true);
check($calls[1]['url'] === 'https://api.github.com' . $path && base64_decode($put['content']) === $zennDraft['body'] && $put['branch'] === 'main' && !isset($put['sha'])
    && in_array('Authorization: Bearer gh-secret', $calls[1]['headers'], true) && in_array('X-GitHub-Api-Version: 2022-11-28', $calls[1]['headers'], true), 'Zenn article committed as a new file on the branch');
check($result['private'] === true && $result['url'] === 'https://zenn.dev/happa/articles/' . $zennDraft['slug'] && $result['commit'] === str_repeat('b', 40)
    && View::stateLabel($result) === '下書きで作成済み（非公開）', 'Zenn article recorded as unpublished');
$store2 = fixture('zenn-exists'); $sender2 = new Sender($store2, $images);
$existing = array('status' => 200, 'body' => json_encode(array('sha' => str_repeat('c', 40), 'content' => base64_encode($zennDraft['body']))));
$http = fakeHttp(array(array('GET', $path, $existing)), $calls);
rejects(function () use ($sender2, $zennDraft, $articlesBySid, $zennConfig, $http) { $sender2->send('zenn', $zennDraft, $articlesBySid, 2, new Zenn($zennConfig, $http)); }, 'Existing file is never overwritten', '既にあります');
check(count($calls) === 1 && $store2->read('history')[History::key('zenn', $zennDraft['sids'])]['state'] === 'failed', 'Existing file: nothing written, failed (retry allowed)');
$http = fakeHttp(array(array('GET', $path, array('status' => 404, 'body' => '{}')), array('PUT', $path, array('status' => 502, 'body' => 'bad gateway'))), $calls);
$store3 = fixture('zenn-502'); $sender3 = new Sender($store3, $images);
rejects(function () use ($sender3, $zennDraft, $articlesBySid, $zennConfig, $http) { $sender3->send('zenn', $zennDraft, $articlesBySid, 2, new Zenn($zennConfig, $http)); }, 'Zenn commit 502', '送信された可能性');
check($store3->read('history')[History::key('zenn', $zennDraft['sids'])]['state'] === 'unknown', 'Zenn commit outcome unknown is recorded');
$key = History::key('zenn', $zennDraft['sids']);
$edited = str_replace("published: false\n", "published: false\n", $zennDraft['body']) . "\nEdited in the repository\n";
$file = array('status' => 200, 'body' => json_encode(array('sha' => str_repeat('d', 40), 'content' => chunk_split(base64_encode($edited), 60, "\n"))));
$http = fakeHttp(array(array('GET', $path . '?ref=main', $file), array('PUT', $path, $commit)), $calls);
$result = $sender->publishZenn($key, new Zenn($zennConfig, $http));
$put = json_decode($calls[1]['body'], true);
$published = base64_decode($put['content']);
check($put['sha'] === str_repeat('d', 40) && Zenn::published($published) === true && strpos($published, 'Edited in the repository') !== false
    && substr_count($published, 'published: true') === 1 && strpos($published, 'published: false') === false, 'Publish flips published: true and keeps edits made in the repository');
check($result['private'] === false && $result['publish_state'] === 'sent' && View::stateLabel($result) === '公開済み', 'Zenn article recorded as public');
rejects(function () use ($sender, $key, $zennConfig, $http) { $sender->publishZenn($key, new Zenn($zennConfig, $http)); }, 'Public Zenn article cannot be published again', '公開済み');
check(Zenn::published("---\ntitle: \"a\"\npublished: true\n---\n\npublished: false\n") === true && Zenn::published("no front matter") === null
    && Zenn::publishedText("---\npublished: false\n---\n\npublished: false\n") === "---\npublished: true\n---\n\npublished: false\n", 'Only the front matter is read and changed');
$http = fakeHttp(array(array('GET', '/repos/T-Miyaoka/zenn-articles', array('status' => 200, 'body' => '{"full_name":"T-Miyaoka/zenn-articles","private":true,"permissions":{"push":true}}')),
    array('GET', '/branches/main', array('status' => 200, 'body' => '{"name":"main"}'))), $calls);
check((new Zenn($zennConfig, $http))->verify() === array('repository' => 'T-Miyaoka/zenn-articles', 'private' => true) && count($calls) === 2
    && $calls[0]['method'] === 'GET' && $calls[1]['method'] === 'GET', 'Zenn connection check only reads');
$http = fakeHttp(array(array('GET', '/repos/T-Miyaoka/zenn-articles', array('status' => 200, 'body' => '{"full_name":"T-Miyaoka/zenn-articles","permissions":{"push":false}}'))), $calls);
rejects(function () use ($zennConfig, $http) { (new Zenn($zennConfig, $http))->verify(); }, 'Read-only token refused', 'Read and write');
rejects(function () use ($http) { new Zenn(array('github_token' => '', 'repository' => '', 'branch' => 'main', 'zenn_user' => ''), $http); }, 'Zenn without settings refuses', '接続設定');
$store4 = fixture('zenn-settings');
rejects(function () use ($store4) { $store4->configure('zenn', array('repository' => 'not a repo')); }, 'Repository format checked', '所有者/名前');
$store4->configure('zenn', array('repository' => 'T-Miyaoka/zenn-articles', 'branch' => '', 'zenn_user' => '@happa', 'github_token' => 'gh-secret'));
$saved = $store4->credentials()['zenn'];
check($saved === array('github_token' => 'gh-secret', 'repository' => 'T-Miyaoka/zenn-articles', 'branch' => 'main', 'zenn_user' => 'happa')
    && Store::visible($store4->credentials())['zenn']['github_token'] === true && Store::ready($store4->credentials(), 'zenn'), 'Zenn settings saved; token shown only as set');

// --- Draft-only targets and manual records ---
$store = fixture('manual');
rejects(function () use ($store, $pair) { History::markManual($store, 'zenn', $pair['zenn']['sids'], 'https://example.com/a', 2, array()); }, 'Zenn URL must be on zenn.dev');
History::markManual($store, 'zenn', $pair['zenn']['sids'], 'https://zenn.dev/happa/articles/hull-fatigue', 2, array());
rejects(function () use ($store, $pair) { History::markManual($store, 'zenn', $pair['zenn']['sids'], 'https://zenn.dev/happa/articles/again', 2, array()); }, 'Zenn cannot be recorded twice', '送信済み');
History::markManual($store, 'reddit', $pair['reddit']['sids'], 'https://www.reddit.com/r/4Xgaming/comments/abc123/hull_fatigue/', 2, array());
History::markManual($store, 'itch', $pair['itch']['sids'], 'https://happa.itch.io/ashwind-chronicle/devlog/123/hull-fatigue', 2, array());
check(count($store->read('history')) === 3 && View::stateLabel(History::state($store->read('history'), 'zenn', $pair['zenn']['sids'])) === '投稿済み（手動で記録）', 'Manual records');
check(Targets::postUrl('mastodon', 'https://mastodon.example/@dev/5', array('mastodon' => $mastodonConfig)) === 'https://mastodon.example/@dev/5', 'Mastodon URL on the configured instance');
rejects(function () use ($mastodonConfig) { Targets::postUrl('mastodon', 'https://evil.example/@dev/5', array('mastodon' => $mastodonConfig)); }, 'Mastodon URL on another host rejected');

// --- Draft storage ---
$store = fixture('drafts');
$key = Drafts::create($store, array($ja, $en));
check($key === $en['sid'] . '+' . $ja['sid'] && Drafts::create($store, array($en, $ja)) === null, 'Draft set key is order independent; existing drafts kept');
check(Drafts::create($store, array($ja)) === null && Drafts::existing($store->read('drafts'), array($ja['sid'])) === $key, 'No second draft set for an article already in one');
$updated = Drafts::update($store, $key, 'reddit', array('title' => ' New title ', 'body' => "Body\r\nline"));
check($updated['title'] === 'New title' && $updated['body'] === "Body\nline", 'Draft update');
rejects(function () use ($store, $key) { Drafts::update($store, $key, 'nope', array()); }, 'Unknown target rejected');
$html = View::render(array('base' => '/admin/plugins/crosspost/index.php', 'css' => 's.css', 'js' => '', 'token' => 't', 'message' => '', 'error' => '',
    'search' => '', 'selected' => array(), 'recent' => array(), 'drafts' => $store->read('drafts'), 'history' => array(), 'visible' => Store::visible($store->credentials()),
    'ready' => array('bluesky' => false, 'mastodon' => false, 'qiita' => false, 'zenn' => false), 'confirm' => null));
check(substr_count($html, 'value="confirm" formaction="/admin/plugins/crosspost/index.php#confirm" disabled') === 4, 'Send disabled without settings');
check(substr_count($html, 'value="mark_posted"') === 2 && strpos($html, 'r/4Xgaming') !== false && strpos($html, 'cp-copy') !== false, 'Draft-only targets offer copy and manual record');
check(strpos($html, 'name="slug" value="') !== false && strpos($html, 'name="github_token"') === false, 'Zenn slug field shown; settings are not on the main page');
$page = View::settingsPage(array('target' => 'zenn', 'token' => 't', 'message' => '', 'error' => '', 'base' => '/s?embedded=1&target=zenn', 'css' => 'c.css',
    'visible' => Store::visible($store->credentials()), 'ready' => false));
check(strpos($page, 'name="github_token" value=""') !== false && strpos($page, 'name="repository"') !== false && strpos($page, 'name="handle"') === false
    && strpos($page, 'disabled>接続確認') !== false, 'Zenn settings page: GitHub fields only; check disabled until saved');
$zennHistory = array('zenn:x' => array('target' => 'zenn', 'sids' => $store->read('drafts')[$key]['targets']['zenn']['sids'], 'state' => 'sent', 'private' => true,
    'post_id' => 'slug-for-test-1', 'url' => 'https://zenn.dev/happa/articles/slug-for-test-1', 'at' => gmdate('c')));
$html = View::render(array('base' => '/b', 'css' => 's.css', 'js' => '', 'token' => 't', 'message' => '', 'error' => '', 'search' => '', 'selected' => array(), 'recent' => array(),
    'drafts' => $store->read('drafts'), 'history' => $zennHistory, 'visible' => Store::visible($store->credentials()), 'ready' => array('zenn' => true), 'confirm' => null));
check(strpos($html, 'value="publish_confirm"') !== false && strpos($html, '下書きで作成済み（非公開）') !== false, 'Unpublished Zenn article offers the publish confirmation');
// Drafts whose targets are all done are hidden (2026-12-05).
$draftSet = $store->read('drafts')[$key];
$done = array();
foreach ($draftSet['targets'] as $t => $d) {
    $done[$t . ':done'] = array('target' => $t, 'sids' => $d['sids'], 'state' => 'sent', 'url' => 'https://example.com/' . $t, 'at' => gmdate('c'))
        + (Targets::isTwoStep($t) ? array('private' => false, 'post_id' => 'p') : array()) + (Targets::isApi($t) ? array() : array('manual' => true));
}
check(View::completed($done, $draftSet), 'All targets sent or posted: draft completed');
$partial = $done; $partial['zenn:done']['private'] = true;
check(!View::completed($partial, $draftSet), 'Zenn created but not yet published: draft still open');
$partial = $done; unset($partial['reddit:done']);
check(!View::completed($partial, $draftSet), 'A target without a record: draft still open');
$partial = $done; $partial['bluesky:done']['state'] = 'unknown';
check(!View::completed($partial, $draftSet), 'An unresolved send: draft still open');
$render = function (array $history) use ($store) {
    return View::render(array('base' => '/b', 'css' => 's.css', 'js' => '', 'token' => 't', 'message' => '', 'error' => '', 'search' => '', 'selected' => array(), 'recent' => array(),
        'drafts' => $store->read('drafts'), 'history' => $history, 'visible' => Store::visible($store->credentials()), 'ready' => array(), 'confirm' => null));
};
$html = $render($done);
check(strpos($html, 'class="cp-draft"') === false && strpos($html, '対応済みの下書き 1 件は表示していません') !== false
    && strpos($html, '対応中の下書きはありません') !== false && strpos($html, 'https://example.com/reddit') !== false, 'Completed draft hidden; history still listed');
$html = $render($partial);
check(substr_count($html, 'class="cp-draft"') === 1 && strpos($html, '表示していません') === false, 'Open draft still shown');
Drafts::delete($store, $key);
check($store->read('drafts') === array(), 'Draft deleted');
check(!preg_match('/font-weight:\s*(?:bold|[6-9]00)/', file_get_contents(dirname(__DIR__) . '/public_html/admin/plugins/crosspost/style.css')), 'No bold font weight in the stylesheet');

echo "TOTAL: $count checks passed; no network requests\n";
