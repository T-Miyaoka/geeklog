<?php
namespace Happa\CrossPost;

require_once __DIR__ . '/Core.php';
require_once __DIR__ . '/Drafts.php';

class Targets
{
    const LABELS = array('bluesky' => 'Bluesky', 'mastodon' => 'Mastodon', 'qiita' => 'Qiita',
        'zenn' => 'Zenn', 'itch' => 'itch.io devlog', 'reddit' => 'Reddit');
    const API = array('bluesky', 'mastodon', 'qiita', 'zenn');
    /** Targets created unpublished first and made public by a separate, confirmed action. */
    const TWO_STEP = array('qiita', 'zenn');

    public static function label($target) { return isset(self::LABELS[$target]) ? self::LABELS[$target] : $target; }
    public static function isApi($target) { return in_array($target, self::API, true); }
    public static function isTwoStep($target) { return in_array($target, self::TWO_STEP, true); }
    public static function check($target)
    {
        if (!isset(self::LABELS[$target])) { throw new \RuntimeException('連携先を選択してください。'); }
        return $target;
    }

    /** A published URL typed in by the administrator, checked against the target's site. */
    public static function postUrl($target, $url, array $credentials)
    {
        $url = trim((string) $url);
        $patterns = array(
            'bluesky' => '~^https://bsky\.app/profile/[A-Za-z0-9.:_-]+/post/[A-Za-z0-9]+$~D',
            'qiita' => '~^https://qiita\.com/[A-Za-z0-9_-]+/(?:items|private)/[0-9A-Za-z]+$~D',
            'zenn' => '~^https://zenn\.dev/[A-Za-z0-9_-]+/articles/[A-Za-z0-9_-]+$~D',
            'itch' => '~^https://[a-z0-9-]+\.itch\.io/[A-Za-z0-9_\-/]+$~D',
            'reddit' => '~^https://(?:www\.|old\.)?reddit\.com/r/[A-Za-z0-9_]+/comments/[a-z0-9]+(?:/[A-Za-z0-9_\-]*)*/?$~D',
        );
        if ($target === 'mastodon') {
            $instance = isset($credentials['mastodon']['instance']) ? $credentials['mastodon']['instance'] : '';
            $ok = $instance !== '' && preg_match('~^' . preg_quote($instance, '~') . '/@[A-Za-z0-9_.@-]+/[0-9]+$~D', $url);
            if (!$ok) { throw new \RuntimeException('設定したMastodonインスタンスの投稿URL（' . ($instance !== '' ? $instance : 'https://インスタンス') . '/@アカウント/番号）を入力してください。'); }
            return $url;
        }
        if (!isset($patterns[$target]) || strlen($url) > 500 || !preg_match($patterns[$target], $url)) {
            throw new \RuntimeException(self::label($target) . 'の投稿URLを確認してください。');
        }
        return $url;
    }

    public static function client($target, array $credentials, Http $http)
    {
        if ($target === 'bluesky') { return new Bluesky($credentials['bluesky'], $http); }
        if ($target === 'mastodon') { return new Mastodon($credentials['mastodon'], $http); }
        if ($target === 'qiita') { return new Qiita($credentials['qiita'], $http); }
        if ($target === 'zenn') { return new Zenn($credentials['zenn'], $http); }
        throw new \RuntimeException('この連携先はAPIで送信しません。');
    }
}

abstract class Service
{
    protected $config;
    protected $http;
    const SERVICE = '';

    protected static function json($value) { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

    /** Sends one request; non-2xx answers become fixed messages (Http::failure). */
    protected function call($method, $url, array $headers, $body)
    {
        $response = $this->http->request($method, $url, $headers, $body, static::SERVICE);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw Http::failure(static::SERVICE, $method, $response['status'], $response['body']);
        }
        $data = json_decode($response['body'], true);
        if (!is_array($data)) { throw new ApiException(static::SERVICE . 'の応答を確認できませんでした。', $method !== 'GET'); }
        return array('status' => $response['status'], 'data' => $data);
    }

    /** Steps before the actual post publish nothing, so their failures are never "unknown". */
    protected static function certain(callable $step, $prefix = '')
    {
        try { return $step(); }
        catch (ApiException $error) { throw new ApiException($prefix . $error->getMessage(), false); }
    }
}

/** Bluesky through the AT Protocol XRPC endpoints of the account's PDS. */
class Bluesky extends Service
{
    const SERVICE = 'Bluesky';
    const IMAGE_LIMIT = 1000000;

    public function __construct(array $config, Http $http)
    {
        if (empty($config['handle']) || empty($config['app_password']) || empty($config['pds'])) {
            throw new \RuntimeException('Blueskyの接続設定（ハンドルとアプリパスワード）を保存してください。');
        }
        $this->config = $config; $this->http = $http;
    }
    private function xrpc($method, $nsid, $token, $body, $contentType = 'application/json', array $query = array())
    {
        $headers = array('Accept: application/json');
        if ($body !== null) { $headers[] = 'Content-Type: ' . $contentType; }
        if ($token !== null) { $headers[] = 'Authorization: Bearer ' . $token; }
        $url = $this->config['pds'] . '/xrpc/' . $nsid . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        return $this->call($method, $url, $headers, $body)['data'];
    }
    public function session()
    {
        return self::certain(function () {
            $session = $this->xrpc('POST', 'com.atproto.server.createSession', null,
                self::json(array('identifier' => $this->config['handle'], 'password' => $this->config['app_password'])));
            if (empty($session['accessJwt']) || !is_string($session['accessJwt']) || empty($session['did'])
                || !preg_match('/^did:[a-z]+:[A-Za-z0-9._:%-]{1,2000}$/D', $session['did'])
                || empty($session['handle']) || !preg_match('/^[A-Za-z0-9.-]{3,253}$/D', $session['handle'])) {
                throw new ApiException('Blueskyのログイン結果を確認できませんでした。');
            }
            return $session;
        }, 'ログイン: ');
    }
    public function profile()
    {
        $session = $this->session();
        $profile = $this->xrpc('GET', 'app.bsky.actor.getProfile', $session['accessJwt'], null, null, array('actor' => $session['did']));
        return array('handle' => isset($profile['handle']) ? (string) $profile['handle'] : $session['handle'],
            'name' => isset($profile['displayName']) ? (string) $profile['displayName'] : '');
    }
    /** Whether an image is attached and, when it is skipped, why. */
    public static function imagePlan(array $draft, ?array $image)
    {
        if (empty($draft['use_image']) || !$image) { return array(false, ''); }
        if (strlen($image['bytes']) > self::IMAGE_LIMIT) {
            return array(false, '画像が1,000,000バイトを超えるため、Blueskyへは画像なしで投稿します。');
        }
        return array(true, '');
    }
    /** The app.bsky.feed.post record: link and hashtag facets use UTF-8 byte offsets. */
    public static function record(array $draft, $blob, ?array $image, $createdAt)
    {
        $record = array('$type' => 'app.bsky.feed.post', 'text' => $draft['text'], 'createdAt' => $createdAt,
            'langs' => array_values($draft['langs']));
        $facets = array();
        foreach (Text::urls($draft['text']) as $url) {
            $facets[] = array('index' => array('byteStart' => $url['start'], 'byteEnd' => $url['end']),
                'features' => array(array('$type' => 'app.bsky.richtext.facet#link', 'uri' => $url['url'])));
        }
        foreach (Text::hashtags($draft['text']) as $tag) {
            $facets[] = array('index' => array('byteStart' => $tag['start'], 'byteEnd' => $tag['end']),
                'features' => array(array('$type' => 'app.bsky.richtext.facet#tag', 'tag' => $tag['tag'])));
        }
        if ($facets) { $record['facets'] = $facets; }
        if ($blob !== null) {
            $entry = array('alt' => $draft['alt'], 'image' => $blob);
            if ($image && $image['width'] > 0 && $image['height'] > 0) { $entry['aspectRatio'] = array('width' => $image['width'], 'height' => $image['height']); }
            $record['embed'] = array('$type' => 'app.bsky.embed.images', 'images' => array($entry));
        }
        return $record;
    }
    public function post(array $draft, ?array $image)
    {
        list($attach, $note) = self::imagePlan($draft, $image);
        $session = $this->session();
        $blob = null;
        if ($attach) {
            $blob = self::certain(function () use ($session, $image) {
                $result = $this->xrpc('POST', 'com.atproto.repo.uploadBlob', $session['accessJwt'], $image['bytes'], $image['mime']);
                if (!isset($result['blob']) || !is_array($result['blob']) || empty($result['blob']['ref'])) {
                    throw new ApiException('画像のアップロード結果を確認できませんでした。');
                }
                return $result['blob'];
            }, '画像のアップロード: ');
        }
        $record = self::record($draft, $blob, $image, gmdate('Y-m-d\TH:i:s.000\Z'));
        $result = $this->xrpc('POST', 'com.atproto.repo.createRecord', $session['accessJwt'],
            self::json(array('repo' => $session['did'], 'collection' => 'app.bsky.feed.post', 'record' => $record)));
        if (!isset($result['uri']) || !is_string($result['uri'])
            || !preg_match('~^at://([^/\s]+)/app\.bsky\.feed\.post/([A-Za-z0-9._:\~-]{1,512})$~D', $result['uri'], $match)) {
            throw new ApiException('Blueskyの投稿URIを確認できませんでした。', true);
        }
        return array('post_id' => $result['uri'], 'url' => 'https://bsky.app/profile/' . $session['handle'] . '/post/' . $match[2],
            'account' => $session['handle'], 'image_note' => $note);
    }
}

class Mastodon extends Service
{
    const SERVICE = 'Mastodon';
    const IMAGE_LIMIT = 16777216;

    public function __construct(array $config, Http $http)
    {
        if (empty($config['instance']) || empty($config['access_token'])) {
            throw new \RuntimeException('Mastodonの接続設定（インスタンスURLとアクセストークン）を保存してください。');
        }
        $this->config = $config; $this->http = $http;
    }
    private function api($method, $path, $body, $contentType = 'application/json', array $extra = array())
    {
        $headers = array_merge(array('Accept: application/json', 'Authorization: Bearer ' . $this->config['access_token']), $extra);
        if ($body !== null) { $headers[] = 'Content-Type: ' . $contentType; }
        return $this->call($method, $this->config['instance'] . $path, $headers, $body);
    }
    public function verify()
    {
        $account = $this->api('GET', '/api/v1/accounts/verify_credentials', null)['data'];
        if (empty($account['acct']) || !is_string($account['acct'])) { throw new ApiException('Mastodonのアカウント情報を確認できませんでした。'); }
        return array('acct' => $account['acct'], 'url' => isset($account['url']) && is_string($account['url']) ? $account['url'] : '');
    }
    public static function multipart($boundary, array $fields, array $file)
    {
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $name . "\"\r\n\r\n" . $value . "\r\n";
        }
        $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"" . $file['name'] . "\"\r\n"
            . 'Content-Type: ' . $file['mime'] . "\r\n\r\n" . $file['bytes'] . "\r\n--" . $boundary . "--\r\n";
        return $body;
    }
    private function upload(array $image, $alt)
    {
        return self::certain(function () use ($image, $alt) {
            if (strlen($image['bytes']) > self::IMAGE_LIMIT) { throw new ApiException('画像が16MBを超えています。画像を外してください。'); }
            $boundary = 'crosspost' . bin2hex(random_bytes(12));
            $result = $this->api('POST', '/api/v2/media', self::multipart($boundary, array('description' => $alt), $image),
                'multipart/form-data; boundary=' . $boundary);
            $id = isset($result['data']['id']) ? (string) $result['data']['id'] : '';
            if (!preg_match('/^[0-9A-Za-z]{1,40}$/D', $id)) { throw new ApiException('画像のIDを確認できませんでした。'); }
            // 202 (and 206 from GET): still processing. Wait briefly until GET /api/v1/media/:id answers 200.
            for ($try = 0; in_array($result['status'], array(202, 206), true) && $try < 10; $try++) {
                $this->http->sleep(1);
                $result = $this->api('GET', '/api/v1/media/' . $id, null);
            }
            if ($result['status'] !== 200) { throw new ApiException('画像の処理が終わりませんでした。しばらくしてからやり直してください。'); }
            return $id;
        }, '画像のアップロード: ');
    }
    public function post(array $draft, ?array $image)
    {
        $payload = array('status' => $draft['text'], 'language' => $draft['language'], 'visibility' => 'public');
        if (!empty($draft['use_image']) && $image) { $payload['media_ids'] = array($this->upload($image, $draft['alt'])); }
        // The same key for every attempt of a draft: Mastodon returns the earlier status instead of a duplicate.
        $result = $this->api('POST', '/api/v1/statuses', self::json($payload), 'application/json',
            array('Idempotency-Key: ' . $draft['idempotency_key']))['data'];
        $id = isset($result['id']) ? (string) $result['id'] : '';
        $url = isset($result['url']) && is_string($result['url']) ? $result['url'] : '';
        if (!preg_match('/^[0-9]{1,40}$/D', $id) || strpos($url, 'https://') !== 0) {
            throw new ApiException('Mastodonの投稿IDを確認できませんでした。', true);
        }
        return array('post_id' => $id, 'url' => $url, 'image_note' => '');
    }
}

/** Qiita API v2: the item is created as 限定共有 (private) and made public by a separate action. */
class Qiita extends Service
{
    const SERVICE = 'Qiita';
    const BASE = 'https://qiita.com/api/v2';

    public function __construct(array $config, Http $http)
    {
        if (empty($config['access_token'])) { throw new \RuntimeException('Qiitaのアクセストークンを保存してください。'); }
        $this->config = $config; $this->http = $http;
    }
    private function api($method, $path, $payload)
    {
        $headers = array('Accept: application/json', 'Authorization: Bearer ' . $this->config['access_token']);
        if ($payload !== null) { $headers[] = 'Content-Type: application/json'; }
        return $this->call($method, self::BASE . $path, $headers, $payload === null ? null : self::json($payload))['data'];
    }
    private static function item(array $item, $uncertain)
    {
        if (empty($item['id']) || !preg_match('/^[0-9A-Za-z]{1,40}$/D', (string) $item['id'])
            || empty($item['url']) || strpos((string) $item['url'], 'https://qiita.com/') !== 0) {
            throw new ApiException('Qiitaの記事IDを確認できませんでした。', $uncertain);
        }
        return $item;
    }
    public function verify()
    {
        $user = $this->api('GET', '/authenticated_user', null);
        if (empty($user['id']) || !is_string($user['id'])) { throw new ApiException('Qiitaのユーザー情報を確認できませんでした。'); }
        return array('id' => $user['id']);
    }
    public static function tags(array $names)
    {
        return array_map(function ($name) { return array('name' => $name, 'versions' => array()); }, array_values($names));
    }
    public function post(array $draft, ?array $image)
    {
        $item = self::item($this->api('POST', '/items', array('title' => $draft['title'], 'body' => $draft['body'],
            'tags' => self::tags($draft['tags']), 'private' => true)), true);
        return array('post_id' => (string) $item['id'], 'url' => $item['url'], 'image_note' => '', 'private' => true);
    }
    /**
     * Makes a 限定共有 item public. Reads the item first so edits made on Qiita are kept (PATCH
     * needs title, body and tags) and an item that is already public is just recorded.
     */
    public function publish($id)
    {
        if (!preg_match('/^[0-9A-Za-z]{1,40}$/D', (string) $id)) { throw new \RuntimeException('Qiitaの記事IDを確認してください。'); }
        $item = self::item(self::certain(function () use ($id) { return $this->api('GET', '/items/' . $id, null); }), false);
        if (isset($item['private']) && $item['private'] === false) { return array('url' => $item['url'], 'already' => true); }
        $tags = array();
        foreach (isset($item['tags']) && is_array($item['tags']) ? $item['tags'] : array() as $tag) {
            if (isset($tag['name']) && is_string($tag['name'])) {
                $tags[] = array('name' => $tag['name'], 'versions' => isset($tag['versions']) && is_array($tag['versions']) ? $tag['versions'] : array());
            }
        }
        if (!isset($item['title'], $item['body']) || !$tags) { throw new ApiException('Qiitaの記事内容を確認できませんでした。'); }
        $updated = self::item($this->api('PATCH', '/items/' . $id, array('title' => $item['title'], 'body' => $item['body'],
            'tags' => $tags, 'private' => false)), true);
        if (!isset($updated['private']) || $updated['private'] !== false) { throw new ApiException('Qiitaの公開状態を確認できませんでした。', true); }
        return array('url' => $updated['url'], 'already' => false);
    }
}

/**
 * Zenn through its GitHub integration (Zenn Connect): the article is committed as
 * articles/<slug>.md with "published: false" through the GitHub contents API, so Zenn deploys it
 * as an unpublished draft; publish() commits the same file with "published: true".
 */
class Zenn extends Service
{
    const SERVICE = 'GitHub（Zenn）';
    const BASE = 'https://api.github.com';

    public function __construct(array $config, Http $http)
    {
        if (empty($config['github_token']) || empty($config['repository']) || empty($config['branch']) || empty($config['zenn_user'])) {
            throw new \RuntimeException('Zennの接続設定（GitHubのトークン・リポジトリ・ブランチ・Zennのユーザー名）を保存してください。');
        }
        $this->config = $config; $this->http = $http;
    }
    private function headers($json)
    {
        $headers = array('Accept: application/vnd.github+json', 'Authorization: Bearer ' . $this->config['github_token'],
            'X-GitHub-Api-Version: 2022-11-28');
        if ($json) { $headers[] = 'Content-Type: application/json'; }
        return $headers;
    }
    private function repoPath($path) { return self::BASE . '/repos/' . $this->config['repository'] . $path; }
    public static function path($slug) { return 'articles/' . $slug . '.md'; }
    public function articleUrl($slug) { return 'https://zenn.dev/' . $this->config['zenn_user'] . '/articles/' . $slug; }

    /** The repository is readable, writable with this token and has the branch. */
    public function verify()
    {
        $repo = $this->call('GET', $this->repoPath(''), $this->headers(false), null)['data'];
        if (empty($repo['full_name']) || !is_string($repo['full_name'])) { throw new ApiException('GitHubのリポジトリ情報を確認できませんでした。'); }
        if (isset($repo['permissions']['push']) && $repo['permissions']['push'] !== true) {
            throw new ApiException('このトークンではリポジトリへ書き込めません（Contents の Read and write が必要です）。');
        }
        $this->call('GET', $this->repoPath('/branches/' . rawurlencode($this->config['branch'])), $this->headers(false), null);
        return array('repository' => $repo['full_name'], 'private' => !empty($repo['private']));
    }
    /** The file on the branch, or null when it does not exist. */
    private function read($slug)
    {
        $url = $this->repoPath('/contents/' . self::path($slug) . '?ref=' . rawurlencode($this->config['branch']));
        $response = $this->http->request('GET', $url, $this->headers(false), null, self::SERVICE);
        if ($response['status'] === 404) { return null; }
        if ($response['status'] < 200 || $response['status'] >= 300) { throw Http::failure(self::SERVICE, 'GET', $response['status'], $response['body']); }
        $data = json_decode($response['body'], true);
        $text = is_array($data) && isset($data['content'], $data['sha']) && is_string($data['content']) ? base64_decode(str_replace(array("\n", "\r"), '', $data['content']), true) : false;
        if ($text === false || !preg_match('/^[0-9a-f]{40}$/D', (string) $data['sha'])) { throw new ApiException('GitHubの記事ファイルを読み取れませんでした。'); }
        return array('text' => $text, 'sha' => $data['sha']);
    }
    private function write($slug, $text, $message, $sha)
    {
        $payload = array('message' => $message, 'content' => base64_encode($text), 'branch' => $this->config['branch']);
        if ($sha !== null) { $payload['sha'] = $sha; }
        $result = $this->call('PUT', $this->repoPath('/contents/' . self::path($slug)), $this->headers(true), self::json($payload))['data'];
        if (empty($result['commit']['sha']) || !preg_match('/^[0-9a-f]{40}$/D', (string) $result['commit']['sha'])) {
            throw new ApiException('GitHubのコミットを確認できませんでした。', true);
        }
        return $result['commit']['sha'];
    }
    /** Whether the front matter (between the first two "---" lines) says published: true / false, or null. */
    public static function published($text)
    {
        if (!preg_match('/\A---\r?\n(.*?)\r?\n---\r?\n/s', (string) $text, $match)) { return null; }
        if (preg_match('/^published:\s*true\s*$/mi', $match[1])) { return true; }
        if (preg_match('/^published:\s*false\s*$/mi', $match[1])) { return false; }
        return null;
    }
    /** The same file with "published: true" in its front matter. */
    public static function publishedText($text)
    {
        return preg_replace_callback('/\A(---\r?\n)(.*?)(\r?\n---\r?\n)/s', function ($match) {
            return $match[1] . preg_replace('/^published:\s*false\s*$/mi', 'published: true', $match[2], 1) . $match[3];
        }, (string) $text, 1);
    }
    public function post(array $draft, ?array $image)
    {
        $slug = $draft['slug'];
        $existing = self::certain(function () use ($slug) { return $this->read($slug); });
        if ($existing !== null) {
            throw new ApiException('リポジトリに同じ slug の記事ファイル（' . self::path($slug) . '）が既にあります。slug を変えるか、Zenn で確認してください。');
        }
        $commit = $this->write($slug, $draft['body'], 'Add ' . self::path($slug) . ' (unpublished) from Happa Cross-Post', null);
        return array('post_id' => $slug, 'url' => $this->articleUrl($slug), 'image_note' => '', 'private' => true, 'commit' => $commit);
    }
    /** Commits published: true. A file that is already published is only recorded. */
    public function publish($slug)
    {
        if (!preg_match('/^[a-z0-9_-]{12,50}$/D', (string) $slug)) { throw new \RuntimeException('Zennの記事のslugを確認してください。'); }
        $file = self::certain(function () use ($slug) { return $this->read($slug); });
        if ($file === null) { throw new ApiException('リポジトリに記事ファイル（' . self::path($slug) . '）がありません。'); }
        $state = self::published($file['text']);
        if ($state === true) { return array('url' => $this->articleUrl($slug), 'already' => true); }
        if ($state !== false) { throw new ApiException('記事ファイルの front matter に published: false が見つかりません。'); }
        $commit = $this->write($slug, self::publishedText($file['text']), 'Publish ' . self::path($slug) . ' from Happa Cross-Post', $file['sha']);
        return array('url' => $this->articleUrl($slug), 'already' => false, 'commit' => $commit);
    }
}

class Sender
{
    private $store;
    private $imageDirectory;
    public function __construct(Store $store, $imageDirectory)
    {
        $this->store = $store;
        $this->imageDirectory = $imageDirectory;
    }
    public function image(array $draft)
    {
        return !empty($draft['use_image']) && !empty($draft['image']) ? Image::load($this->imageDirectory, $draft['image']) : null;
    }
    /**
     * Sends one draft. "sending" is saved before the request; a clear refusal becomes failed
     * (may be retried), anything that may have been posted becomes unknown (never retried
     * automatically; the administrator records the URL or allows a retry).
     */
    public function send($target, array $draft, array $articles, $uid, Service $client)
    {
        Drafts::validate($target, $draft, $articles);
        $image = $this->image($draft);
        return $this->store->locked(function () use ($target, $draft, $uid, $client, $image) {
            $history = $this->store->read('history');
            $key = History::begin($history, $target, $draft['sids'], $uid);
            $this->store->write('history', $history);
            try {
                $result = $client->post($draft, $image);
            } catch (ApiException $error) {
                $history[$key]['state'] = $error->uncertain ? 'unknown' : 'failed';
                $history[$key]['error'] = $error->getMessage();
                $this->store->write('history', $history);
                throw new \RuntimeException($error->getMessage() . ($error->uncertain
                    ? ' 送信された可能性があります。' . Targets::label($target) . 'で確認し、履歴に結果を記録してください。自動再送はしません。'
                    : ' 送信していません。'));
            } catch (\Throwable $error) {
                // Unexpected failure after the request may have gone out: keep it unresolved.
                $history[$key]['state'] = 'unknown';
                $this->store->write('history', $history);
                throw new \RuntimeException('送信結果を確認できませんでした。' . Targets::label($target) . 'で確認し、履歴に結果を記録してください。');
            }
            $history[$key]['state'] = 'sent';
            $history[$key]['url'] = $result['url'];
            $history[$key]['post_id'] = $result['post_id'];
            if (!empty($result['account'])) { $history[$key]['account'] = $result['account']; }
            if ($result['image_note'] !== '') { $history[$key]['image_note'] = $result['image_note']; }
            if (Targets::isTwoStep($target)) { $history[$key]['private'] = true; }
            if (!empty($result['commit'])) { $history[$key]['commit'] = $result['commit']; }
            $this->store->write('history', $history);
            return $history[$key];
        }, 'sending');
    }
    /**
     * Makes a Qiita item created by send() public. The item is read first, so repeating this
     * after a failed or unknown attempt only records it when it is already public.
     */
    public function publishQiita($key, Qiita $client) { return $this->publish($key, 'qiita', $client); }
    public function publishZenn($key, Zenn $client) { return $this->publish($key, 'zenn', $client); }

    /** Two-step targets (Qiita: 限定共有, Zenn: published: false) made public by the administrator. */
    public function publish($key, $target, Service $client)
    {
        $label = $target === 'zenn' ? 'Zennに下書きで作成済みの記事' : '限定共有で作成済みのQiita記事';
        return $this->store->locked(function () use ($key, $target, $client, $label) {
            $history = $this->store->read('history');
            if (!Targets::isTwoStep($target) || !isset($history[$key]['target'], $history[$key]['state']) || $history[$key]['target'] !== $target
                || $history[$key]['state'] !== 'sent' || empty($history[$key]['post_id']) || !empty($history[$key]['manual'])) {
                throw new \RuntimeException($label . 'を選択してください。');
            }
            if (empty($history[$key]['private'])) { throw new \RuntimeException('この' . Targets::label($target) . '記事は公開済みです。'); }
            $history[$key]['publish_state'] = 'sending';
            $history[$key]['publish_at'] = gmdate('c');
            $this->store->write('history', $history);
            try {
                $result = $client->publish($history[$key]['post_id']);
            } catch (ApiException $error) {
                $history[$key]['publish_state'] = $error->uncertain ? 'unknown' : 'failed';
                $this->store->write('history', $history);
                throw new \RuntimeException($error->getMessage() . ($error->uncertain
                    ? ' 公開された可能性があります。' . Targets::label($target) . 'で確認してください（もう一度「公開する」を押すと、公開済みなら記録だけを更新します）。' : ' 公開していません。'));
            }
            $history[$key]['publish_state'] = 'sent';
            $history[$key]['private'] = false;
            $history[$key]['url'] = $result['url'];
            if (!empty($result['commit'])) { $history[$key]['publish_commit'] = $result['commit']; }
            $this->store->write('history', $history);
            return $history[$key];
        }, 'sending');
    }
}
