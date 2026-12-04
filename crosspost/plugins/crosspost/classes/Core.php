<?php
namespace Happa\CrossPost;

/**
 * Cross-Post core: text helpers, private storage, HTTP transport, signed confirmations and the
 * send history. Everything here works without mbstring, intl or cURL so the tests run with php -n
 * (graphemes use PCRE's \X; cURL is needed only by the real transport).
 */
class ApiException extends \RuntimeException
{
    /** True when the request may have reached the service: never retried automatically. */
    public $uncertain;
    public function __construct($message, $uncertain = false)
    {
        parent::__construct($message);
        $this->uncertain = (bool) $uncertain;
    }
}

class Text
{
    const PLAN_NOTICE_JA = 'これから開発したい内容を紹介する構想の記事です';
    const PLAN_NOTICE_EN = 'This is a development plan';

    public static function plain($html)
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function utf8($text)
    {
        if (!is_string($text) || !preg_match('//u', $text)) { throw new \RuntimeException('文字列はUTF-8で入力してください。'); }
        return $text;
    }

    /** Extended grapheme clusters (what Bluesky counts) through PCRE, without intl. */
    public static function graphemes($text)
    {
        preg_match_all('/\X/u', self::utf8($text), $matches);
        return $matches[0];
    }

    public static function graphemeCount($text) { return count(self::graphemes($text)); }

    /** Code points (Mastodon's count; never less than the grapheme count, so it is the safe side). */
    public static function codepointCount($text)
    {
        return preg_match_all('/./su', self::utf8($text));
    }

    public static function truncate($text, $limit)
    {
        $graphemes = self::graphemes($text);
        if (count($graphemes) <= $limit) { return $text; }
        if ($limit < 2) { return ''; }
        return rtrim(implode('', array_slice($graphemes, 0, $limit - 1))) . '…';
    }

    /** URLs in a text with their UTF-8 byte offsets (for Bluesky facets and the Mastodon count). */
    public static function urls($text)
    {
        $found = array();
        if (preg_match_all('~https?://[A-Za-z0-9\-._\~:/?#\[\]@!$&\'*+,;=%]+~', self::utf8($text), $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $url = rtrim($match[0], '.,;:!?\'');
                if (strlen($url) > 10) { $found[] = array('url' => $url, 'start' => $match[1], 'end' => $match[1] + strlen($url)); }
            }
        }
        return $found;
    }

    /** Hashtags (#word after the start or whitespace) with byte offsets; the tag excludes '#'. */
    public static function hashtags($text)
    {
        $found = array();
        if (preg_match_all('/(?<=^|\s)#([\p{L}\p{M}\p{N}_]+)/u', self::utf8($text), $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $tag = $matches[1][$i][0];
                if (preg_match('/^[0-9]+$/D', $tag) || self::graphemeCount($tag) > 64) { continue; }
                $found[] = array('tag' => $tag, 'start' => $match[1], 'end' => $match[1] + strlen($match[0]));
            }
        }
        return $found;
    }

    /** Mastodon counts every URL as 23 characters. */
    public static function mastodonLength($text)
    {
        $text = self::utf8($text);
        foreach (array_reverse(self::urls($text)) as $url) {
            $text = substr($text, 0, $url['start']) . str_repeat('x', 23) . substr($text, $url['end']);
        }
        return self::codepointCount($text);
    }

    /**
     * Short description of an article from its intro HTML (the same rules as the site's search
     * description): image tags removed, paragraphs that are only <em> (captions) and the
     * development-plan notice skipped.
     */
    public static function description($introHtml, $limit = 400)
    {
        $html = preg_replace('/\[(?:image|unscaled)\d+(?:_left|_right)?\]/i', ' ', (string) $introHtml);
        $parts = array();
        if (preg_match_all('#<p\b[^>]*>(.*?)</p>#is', $html, $paragraphs)) {
            foreach ($paragraphs[1] as $paragraph) {
                if (preg_match('#^\s*<em\b[^>]*>.*</em>\s*$#is', $paragraph)) { continue; }
                $text = self::plain($paragraph);
                if ($text === '' || strpos($text, self::PLAN_NOTICE_JA) !== false || stripos($text, self::PLAN_NOTICE_EN) === 0) { continue; }
                $parts[] = $text;
            }
        }
        if (!$parts) { $parts[] = self::plain($html); }
        return self::truncate(trim(implode(' ', $parts)), $limit);
    }

    /** Shrinks the named parts (in order) until $compose($parts) fits $limit by $count. */
    public static function fit(callable $compose, array $parts, array $order, $limit, callable $count)
    {
        foreach ($order as $name) {
            while ($count($compose($parts)) > $limit && $parts[$name] !== '') {
                $over = $count($compose($parts)) - $limit;
                $graphemes = self::graphemes($parts[$name]);
                $keep = count($graphemes) - $over - 1;
                $parts[$name] = $keep > 0 ? rtrim(implode('', array_slice($graphemes, 0, $keep))) . '…' : '';
            }
        }
        return $compose($parts);
    }

    /** Form input: CRLF to LF, UTF-8, no control characters except tab and line feed. */
    public static function input($value, $maxBytes, $label)
    {
        if (!is_string($value)) { throw new \RuntimeException($label . 'の形式を確認してください。'); }
        $value = str_replace(array("\r\n", "\r"), "\n", $value);
        if (strlen($value) > $maxBytes || !preg_match('//u', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new \RuntimeException($label . 'の長さ・文字を確認してください（制御文字は使用できません）。');
        }
        return $value;
    }
}

class Store
{
    private $directory;
    const DEFAULTS = array(
        'bluesky' => array('handle' => '', 'app_password' => '', 'pds' => 'https://bsky.social'),
        'mastodon' => array('instance' => '', 'access_token' => ''),
        'qiita' => array('access_token' => ''),
        // Zenn through its GitHub integration: the article file is committed to the linked repository.
        'zenn' => array('github_token' => '', 'repository' => '', 'branch' => 'main', 'zenn_user' => ''),
    );
    const SECRETS = array('bluesky' => array('app_password'), 'mastodon' => array('access_token'), 'qiita' => array('access_token'),
        'zenn' => array('github_token'));

    public static function privateDirectory($dataRoot, $webRoot)
    {
        $data = realpath($dataRoot); $web = realpath($webRoot);
        if ($data === false || $web === false) { throw new \RuntimeException('保存先と公開フォルダの設定を確認してください。'); }
        $data = str_replace('\\', '/', $data); $web = rtrim(str_replace('\\', '/', $web), '/');
        if (strcasecmp($data, $web) === 0 || stripos($data, $web . '/') === 0) {
            throw new \RuntimeException('Cross-Postの保存先は公開フォルダの外に設定してください。');
        }
        return rtrim($data, '/') . '/crosspost';
    }
    public function __construct($directory)
    {
        $this->directory = rtrim($directory, '/\\');
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true)) {
            throw new \RuntimeException('Cross-Post用データフォルダを作成できません。');
        }
    }
    public function directory() { return $this->directory; }
    public function read($name, array $fallback = array())
    {
        $path = $this->directory . '/' . $name . '.json';
        if (!file_exists($path)) { return $fallback; }
        $json = @file_get_contents($path);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Cross-Postの保存データ（' . $name . '.json）を読み取れません。ファイルを確認してください。');
        }
        return $data;
    }
    public function write($name, array $data)
    {
        $path = $this->directory . '/' . $name . '.json';
        $temp = $path . '.tmp-' . bin2hex(random_bytes(8));
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents($temp, $json, LOCK_EX) === false) {
            @unlink($temp);
            throw new \RuntimeException('Cross-Postの保存に失敗しました。');
        }
        @chmod($temp, 0600);
        if (!@rename($temp, $path)) {
            @unlink($temp);
            throw new \RuntimeException('Cross-Postの保存に失敗しました。');
        }
    }
    public function locked(callable $action, $name)
    {
        if (!in_array($name, array('sending', 'drafts', 'settings', 'confirm'), true)) { throw new \RuntimeException('Invalid lock'); }
        $handle = @fopen($this->directory . '/' . $name . '.lock', 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) { fclose($handle); }
            throw new \RuntimeException('別の処理が実行中です。しばらくしてからやり直してください。');
        }
        try { return $action(); }
        finally { flock($handle, LOCK_UN); fclose($handle); }
    }
    public function credentials()
    {
        $saved = $this->read('credentials');
        $result = array();
        foreach (self::DEFAULTS as $target => $fields) {
            $result[$target] = array();
            foreach ($fields as $key => $default) {
                $value = isset($saved[$target][$key]) && is_string($saved[$target][$key]) ? $saved[$target][$key] : '';
                $result[$target][$key] = $value !== '' ? $value : $default;
            }
        }
        return $result;
    }
    /** Whether a target has everything it needs to send. */
    public static function ready(array $credentials, $target)
    {
        if (!isset(self::DEFAULTS[$target])) { return false; }
        foreach (array_keys(self::DEFAULTS[$target]) as $key) {
            if (empty($credentials[$target][$key])) { return false; }
        }
        return true;
    }
    /** Values the settings form may show: secrets only as set / not set. */
    public static function visible(array $credentials)
    {
        $result = array();
        foreach (self::DEFAULTS as $target => $fields) {
            foreach (array_keys($fields) as $key) {
                $value = isset($credentials[$target][$key]) ? $credentials[$target][$key] : '';
                $result[$target][$key] = in_array($key, self::SECRETS[$target], true) ? ($value !== '') : $value;
            }
        }
        return $result;
    }
    public static function baseUrl($value, $label)
    {
        $value = rtrim(trim((string) $value), '/');
        $parts = parse_url($value);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || strtolower($parts['scheme']) !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '') || !preg_match('/^[A-Za-z0-9.-]{1,253}$/D', $parts['host'])
            || strpos($parts['host'], '.') === false) {
            throw new \RuntimeException($label . 'は https://ホスト名 の形で入力してください（パスは付けません）。');
        }
        return 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }
    /**
     * Saves one target's settings. Secrets left blank keep the saved value and are never echoed
     * back; the file is not rewritten when nothing changed.
     */
    public function configure($target, array $input)
    {
        if (!isset(self::DEFAULTS[$target])) { throw new \RuntimeException('設定する連携先を選択してください。'); }
        return $this->locked(function () use ($target, $input) {
            $saved = $this->read('credentials');
            $original = $saved;
            $entry = isset($saved[$target]) && is_array($saved[$target]) ? $saved[$target] : array();
            foreach (array_keys(self::DEFAULTS[$target]) as $key) {
                $value = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';
                if (in_array($key, self::SECRETS[$target], true)) {
                    if ($value === '') { continue; }
                    if (strlen($value) > 1024 || preg_match('/[\x00-\x20\x7F]/', $value)) {
                        throw new \RuntimeException('認証情報の形式を確認してください。');
                    }
                    $entry[$key] = $value;
                    continue;
                }
                if ($key === 'handle') {
                    $value = strtolower(ltrim($value, '@'));
                    if ($value !== '' && !preg_match('/^(?=.{3,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $value)) {
                        throw new \RuntimeException('Blueskyのハンドルを example.bsky.social の形で入力してください。');
                    }
                } elseif ($key === 'pds') {
                    $value = $value === '' ? self::DEFAULTS['bluesky']['pds'] : self::baseUrl($value, 'PDSのURL');
                } elseif ($key === 'instance') {
                    $value = $value === '' ? '' : self::baseUrl($value, 'MastodonインスタンスのURL');
                } elseif ($key === 'repository') {
                    if ($value !== '' && !preg_match('~^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})/[A-Za-z0-9._-]{1,100}$~D', $value)) {
                        throw new \RuntimeException('GitHubのリポジトリを 所有者/名前 の形で入力してください。');
                    }
                } elseif ($key === 'branch') {
                    $value = $value === '' ? self::DEFAULTS['zenn']['branch'] : $value;
                    if (!preg_match('~^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$~D', $value) || strlen($value) > 100 || strpos($value, '..') !== false) {
                        throw new \RuntimeException('ブランチ名を確認してください。');
                    }
                } elseif ($key === 'zenn_user') {
                    $value = ltrim($value, '@');
                    if ($value !== '' && !preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $value)) {
                        throw new \RuntimeException('Zennのユーザー名（zenn.dev/ の後ろの部分）を入力してください。');
                    }
                }
                $entry[$key] = $value;
            }
            $saved[$target] = $entry;
            if ($saved !== $original) { $this->write('credentials', $saved); }
            return true;
        }, 'settings');
    }
}

class Http
{
    private $transport;
    private $sleeper;
    /**
     * $transport(method, url, headers[], body|null) returns array('status' => int, 'body' => string).
     * Tests inject it; the default uses cURL with the bundled CA file and verification on.
     */
    public function __construct(?callable $transport = null, ?callable $sleeper = null)
    {
        $this->transport = $transport;
        $this->sleeper = $sleeper;
    }
    public function sleep($seconds)
    {
        if ($this->sleeper) { call_user_func($this->sleeper, $seconds); } else { sleep($seconds); }
    }
    public static function caBundle()
    {
        $path = dirname(__DIR__) . '/certs/cacert.pem';
        if (!is_file($path)) { throw new ApiException('Cross-PostのCA証明書ファイルがありません。配置を確認してください。'); }
        return $path;
    }
    public static function connectionFailure($number, $method, $service)
    {
        // Fixed messages only: raw cURL errors may contain server paths or proxy credentials.
        $messages = array(5 => 'プロキシの名前解決に失敗しました。', 6 => 'の名前解決に失敗しました。',
            7 => 'へ接続できません。', 28 => 'への接続がタイムアウトしました。',
            35 => 'とのTLS接続に失敗しました。', 60 => 'のサーバー証明書を検証できません。',
            77 => 'CA証明書ファイルを読み取れません。');
        $text = isset($messages[$number]) ? $messages[$number] : 'との通信に失敗しました。';
        $message = (in_array($number, array(5, 77), true) ? '' : $service) . $text;
        return new ApiException($message . '（cURL ' . (int) $number . '）', $method !== 'GET');
    }
    public function request($method, $url, array $headers, $body, $service)
    {
        if (strpos($url, 'https://') !== 0) { throw new ApiException($service . 'のURLはhttpsにしてください。'); }
        if ($this->transport) {
            $response = call_user_func($this->transport, $method, $url, $headers, $body);
            if ($response instanceof \Throwable) { throw $response; }
        } else {
            if (!function_exists('curl_init')) { throw new ApiException('サーバーのPHP cURL拡張を有効にしてください。'); }
            $caBundle = self::caBundle();
            $curl = curl_init($url);
            curl_setopt_array($curl, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_CAINFO => $caBundle,
                CURLOPT_USERAGENT => 'HappaCrossPost/1.0'));
            if ($body !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, $body); }
            $raw = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $number = curl_errno($curl);
            curl_close($curl);
            if ($raw === false) { throw self::connectionFailure($number, $method, $service); }
            $response = array('status' => $status, 'body' => $raw);
        }
        return array('status' => (int) $response['status'], 'body' => (string) $response['body']);
    }
    /**
     * A fixed message for a non-2xx answer: status, response format and, when it is a plain
     * identifier, the service's error code. Never the raw body (it may echo tokens or input).
     * A POST/PATCH answered by 5xx, 408 or a redirect may have been applied: uncertain.
     */
    public static function failure($service, $method, $status, $body)
    {
        $data = json_decode($body, true);
        $format = is_array($data) ? 'JSON' : (stripos(ltrim($body), '<') === 0 ? 'HTML' : 'その他');
        $code = '';
        foreach (array('error', 'type') as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $data[$field])) { $code = $data[$field]; break; }
        }
        $messages = array(400 => 'が要求を受理しませんでした。内容を確認してください。', 401 => 'の認証情報を確認してください。',
            403 => 'の権限（スコープ）を確認してください。', 404 => 'で対象が見つかりません。', 413 => 'が画像・本文を大きすぎるとして拒否しました。',
            422 => 'が内容を受理しませんでした。内容を確認してください。', 429 => 'の利用制限です。時間をおいてください。');
        $message = $service . (isset($messages[$status]) ? $messages[$status] : 'が要求を受理しませんでした。')
            . '（HTTP ' . (int) $status . '、' . $format . '応答' . ($code !== '' ? '、コード ' . $code : '') . '）';
        $uncertain = $method !== 'GET' && ($status >= 500 || $status === 408 || $status < 400);
        return new ApiException($message, $uncertain);
    }
}

/** Signed confirmation (send / publish), bound to the user, the content hash and the target's settings. */
class Confirm
{
    private static function key(Store $store)
    {
        return $store->locked(function () use ($store) {
            $key = $store->read('confirm-key');
            if (!$key) { $key = array('key' => bin2hex(random_bytes(32))); $store->write('confirm-key', $key); }
            if (empty($key['key'])) { throw new \RuntimeException('確認情報の署名キーを読み取れません。'); }
            return $key['key'];
        }, 'confirm');
    }
    public static function configHash(array $credentials, $target)
    {
        return hash('sha256', json_encode(isset($credentials[$target]) ? $credentials[$target] : array()));
    }
    public static function create(Store $store, array $payload, $uid, $configHash, $ttl = 1200)
    {
        $payload['uid'] = (int) $uid; $payload['expires'] = time() + $ttl; $payload['config'] = $configHash;
        $data = base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $data . '.' . hash_hmac('sha256', $data, self::key($store));
    }
    public static function verify(Store $store, $signed, $uid, callable $configHashFor)
    {
        $parts = explode('.', (string) $signed);
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', $parts[0], self::key($store)), $parts[1])) {
            throw new \RuntimeException('確認情報が変更されています。もう一度内容を確認してください。');
        }
        $data = json_decode((string) base64_decode($parts[0], true), true);
        if (!is_array($data) || !isset($data['uid'], $data['expires'], $data['config'], $data['target'], $data['kind'])
            || $data['uid'] !== (int) $uid || $data['expires'] < time()
            || !hash_equals($configHashFor($data['target']), $data['config'])) {
            throw new \RuntimeException('確認情報が期限切れ、または接続設定が変更されています。もう一度内容を確認してください。');
        }
        return $data;
    }
}

/**
 * history.json: one record per (target, article set). A record that is sending, sent or unknown
 * blocks any new send of the same target for an overlapping article (like X-Post). Only failed
 * (clearly refused, nothing posted) records allow a new attempt; earlier attempts are kept.
 */
class History
{
    const BLOCKING = array('sending', 'sent', 'unknown');

    public static function key($target, array $sids)
    {
        $sids = array_values(array_unique($sids)); sort($sids, SORT_STRING);
        return $target . ':' . implode('+', $sids);
    }
    public static function blocking(array $history, $target, array $sids)
    {
        foreach ($history as $key => $entry) {
            if (!isset($entry['target'], $entry['sids'], $entry['state']) || !is_array($entry['sids'])) {
                throw new \RuntimeException('送信履歴の形式を確認してください。');
            }
            if ($entry['target'] === $target && array_intersect($sids, $entry['sids']) && in_array($entry['state'], self::BLOCKING, true)) {
                $entry['key'] = $key;
                return $entry;
            }
        }
        return null;
    }
    /** The record to show for a draft: a blocking one, else the exact failed one, else null. */
    public static function state(array $history, $target, array $sids)
    {
        $blocking = self::blocking($history, $target, $sids);
        if ($blocking) { return $blocking; }
        $key = self::key($target, $sids);
        if (isset($history[$key])) { $entry = $history[$key]; $entry['key'] = $key; return $entry; }
        return null;
    }
    /** Starts an attempt (caller holds the sending lock). Returns the record key. */
    public static function begin(array &$history, $target, array $sids, $uid, array $extra = array())
    {
        if (self::blocking($history, $target, $sids)) {
            throw new \RuntimeException('この記事はこの連携先へ送信済み、または送信結果の確認待ちです。履歴を確認してください。');
        }
        $key = self::key($target, $sids);
        $previous = array();
        if (isset($history[$key])) {
            $previous = isset($history[$key]['previous']) && is_array($history[$key]['previous']) ? $history[$key]['previous'] : array();
            $old = $history[$key]; unset($old['previous']);
            $previous[] = $old;
            $previous = array_slice($previous, -5);
        }
        $sorted = array_values(array_unique($sids)); sort($sorted, SORT_STRING);
        $history[$key] = array_merge(array('target' => $target, 'sids' => $sorted, 'state' => 'sending', 'at' => gmdate('c'),
            'uid' => (int) $uid, 'url' => ''), $extra);
        if ($previous) { $history[$key]['previous'] = $previous; }
        return $key;
    }
    /** Records a post made by hand (draft-only targets) so the article is not drafted twice. */
    public static function markManual(Store $store, $target, array $sids, $url, $uid, array $credentials)
    {
        $url = Targets::postUrl($target, $url, $credentials);
        return $store->locked(function () use ($store, $target, $sids, $url, $uid) {
            $history = $store->read('history');
            $key = self::begin($history, $target, $sids, $uid, array('manual' => true));
            $history[$key]['state'] = 'sent';
            $history[$key]['url'] = $url;
            $store->write('history', $history);
            return $history[$key];
        }, 'sending');
    }
    /**
     * Manual resolution of a sending/unknown record: the administrator either registers the
     * published URL (checked on the service by a person, not by the API) or confirms that nothing
     * was posted, which allows a new attempt.
     */
    public static function reconcile(Store $store, $key, $url, $notPublished, array $credentials)
    {
        return $store->locked(function () use ($store, $key, $url, $notPublished, $credentials) {
            $history = $store->read('history');
            if (!isset($history[$key]['state']) || !in_array($history[$key]['state'], array('sending', 'unknown'), true)) {
                throw new \RuntimeException('確認待ちの送信を選択してください。');
            }
            if ($notPublished) {
                $history[$key]['state'] = 'failed';
            } else {
                $history[$key]['url'] = Targets::postUrl($history[$key]['target'], $url, $credentials);
                $history[$key]['state'] = 'sent';
            }
            $history[$key]['reconciled_at'] = gmdate('c');
            $store->write('history', $history);
            return $history[$key];
        }, 'sending');
    }
}

class Image
{
    const TYPES = array(IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp');

    /** Article image images/articles/<sid>_<number>.<ext> (the first one by default), or null. */
    public static function find($directory, $sid, $siteUrl, $number = 1)
    {
        if (!preg_match('/^[A-Za-z0-9_.\-]{1,128}$/D', $sid) || (int) $number < 1 || (int) $number > 99) { return null; }
        foreach (array('jpg', 'jpeg', 'png', 'gif', 'webp', 'JPG', 'JPEG', 'PNG') as $ext) {
            $name = $sid . '_' . (int) $number . '.' . $ext;
            $path = rtrim($directory, '/\\') . '/' . $name;
            if (is_file($path)) {
                $info = @getimagesize($path);
                if (!is_array($info) || !isset(self::TYPES[$info[2]])) { return null; }
                return array('name' => $name, 'url' => rtrim($siteUrl, '/') . '/images/articles/' . rawurlencode($name),
                    'bytes' => (int) filesize($path), 'width' => (int) $info[0], 'height' => (int) $info[1], 'mime' => self::TYPES[$info[2]]);
            }
        }
        return null;
    }
    /** Reads an image named in a draft from the article image folder for sending. */
    public static function load($directory, $name)
    {
        if (!is_string($name) || !preg_match('/^[A-Za-z0-9_.\-]{1,128}_1\.(?:jpe?g|png|gif|webp)$/iD', $name)) {
            throw new \RuntimeException('記事の画像名を確認してください。');
        }
        $bytes = @file_get_contents(rtrim($directory, '/\\') . '/' . $name);
        $info = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
        if (!is_array($info) || !isset(self::TYPES[$info[2]])) {
            throw new \RuntimeException('記事の画像を読み取れません。画像を外すか、記事の画像を確認してください。');
        }
        return array('name' => $name, 'bytes' => $bytes, 'mime' => self::TYPES[$info[2]], 'width' => (int) $info[0], 'height' => (int) $info[1]);
    }
}
