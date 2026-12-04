<?php
namespace Happa\CrossPost;

require_once __DIR__ . '/Core.php';

/**
 * drafts.json: one entry per selected article set (key = sorted SIDs joined by '+'), holding the
 * article summaries and one editable draft per target. Nothing here talks to a service.
 */
class Drafts
{
    const TAGS = '#AshwindChronicle #gamedev';
    const QIITA_TAGS = array('GameDev', 'CSharp');
    const ZENN_TOPICS = array('gamedev', 'csharp');
    // Technical blog (Tech_ja, 2026-12-04): full-body Markdown for Qiita/Zenn, no itch.io/Reddit.
    const TECH_TAGS = '#CSharp #dotnet #AshwindChronicle';
    const TECH_QIITA_TAGS = array('C#', '.NET', 'パフォーマンス', 'ゲーム開発');
    const TECH_ZENN_TOPICS = array('csharp', 'dotnet', 'performance');
    const TARGETS = array('bluesky', 'mastodon', 'qiita', 'zenn', 'itch', 'reddit');
    const NOT_FOR_TECH = array('itch', 'reddit');
    const BLUESKY_LIMIT = 300;
    const MASTODON_LIMIT = 500;

    public static function setKey(array $sids)
    {
        $sids = array_values(array_unique($sids)); sort($sids, SORT_STRING);
        return implode('+', $sids);
    }

    /** Articles a target uses: both for Bluesky/Mastodon; Japanese first for Qiita/Zenn; English first for itch.io/Reddit. */
    public static function targetSids(array $articles, $target)
    {
        $byLang = array();
        foreach ($articles as $article) { if (!isset($byLang[$article['lang']])) { $byLang[$article['lang']] = $article['sid']; } }
        if (in_array($target, array('bluesky', 'mastodon'), true)) { return array_values(array_column($articles, 'sid')); }
        $order = in_array($target, array('qiita', 'zenn'), true) ? array('ja', 'en') : array('en', 'ja');
        foreach ($order as $lang) { if (isset($byLang[$lang])) { return array($byLang[$lang]); } }
        return array($articles[0]['sid']);
    }

    private static function pick(array $articles, array $sids)
    {
        $picked = array();
        foreach ($articles as $article) { if (in_array($article['sid'], $sids, true)) { $picked[] = $article; } }
        return $picked;
    }

    private static function image(array $articles)
    {
        foreach ($articles as $article) { if (!empty($article['image'])) { return $article; } }
        return null;
    }

    /** Joins lines; null drops a line, '' keeps a blank line; runs of blank lines collapse to one. */
    private static function lines(array $lines)
    {
        $text = implode("\n", array_values(array_filter($lines, function ($line) { return $line !== null; })));
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private static function optional($text) { return $text === '' ? null : $text; }

    /** Short post for Bluesky (graphemes) and Mastodon (code points, URL = 23). */
    public static function shortText(array $articles, $limit, callable $count, $tags = self::TAGS)
    {
        if (count($articles) === 1) {
            $a = $articles[0];
            $compose = function ($p) use ($a, $tags) { return self::lines(array($p['title'], '', self::optional($p['desc']), '', $a['url'], '', $tags)); };
            $text = Text::fit($compose, array('title' => $a['title'], 'desc' => $a['description']), array('desc', 'title'), $limit, $count);
        } else {
            list($a, $b) = $articles;
            $compose = function ($p) use ($a, $b, $tags) {
                return self::lines(array(self::optional($p['t0']), self::optional($p['d0']), $a['url'], '',
                    self::optional($p['t1']), self::optional($p['d1']), $b['url'], '', $tags));
            };
            $parts = array('t0' => $a['title'], 't1' => $b['title'], 'd0' => $a['description'], 'd1' => $b['description']);
            $text = Text::fit($compose, $parts, array('d1', 'd0', 't1', 't0'), $limit, $count);
        }
        return $text;
    }

    public static function build(array $articles)
    {
        $targets = array();
        $tech = self::isTech($articles);
        foreach (self::TARGETS as $target) {
            if ($tech && in_array($target, self::NOT_FOR_TECH, true)) { continue; }
            $sids = self::targetSids($articles, $target);
            $own = self::pick($articles, $sids);
            $withImage = self::image($own);
            $first = $own[0];
            $image = $withImage ? $withImage['image'] : null;
            $common = array('sids' => $sids, 'updated_at' => gmdate('c'));
            if ($target === 'bluesky' || $target === 'mastodon') {
                $isBluesky = $target === 'bluesky';
                $text = $isBluesky
                    ? self::shortText($own, self::BLUESKY_LIMIT, array(Text::class, 'graphemeCount'), $tech ? self::TECH_TAGS : self::TAGS)
                    : self::shortText($own, self::MASTODON_LIMIT, array(Text::class, 'mastodonLength'), $tech ? self::TECH_TAGS : self::TAGS);
                $draft = $common + array('text' => $text, 'alt' => $withImage ? Text::truncate($withImage['title'], 1000) : '',
                    'use_image' => $image !== null, 'image' => $image ? $image['name'] : '');
                if ($isBluesky) { $draft['langs'] = array_values(array_unique(array_column($own, 'lang'))); }
                else { $draft['language'] = $first['lang']; $draft['idempotency_key'] = bin2hex(random_bytes(16)); }
            } elseif ($tech && $target === 'qiita') {
                $draft = $common + array('title' => $first['title'], 'body' => self::techBody($first), 'tags' => self::TECH_QIITA_TAGS);
            } elseif ($tech && $target === 'zenn') {
                $draft = $common + array('slug' => self::zennSlug($first['sid']),
                    'body' => self::zennFront($first['title'], 'tech', self::TECH_ZENN_TOPICS) . self::techBody($first));
            } elseif ($target === 'qiita') {
                $body = self::lines(array(self::optional($first['description']), '',
                    $image ? '![' . self::markdownText($first['title']) . '](' . $image['url'] . ')' : null, $image ? '' : null,
                    $first['lang'] === 'ja' ? '詳しくは開発者ブログの記事をご覧ください。' : 'Read the full article on the developer blog:',
                    '[' . self::markdownText($first['title']) . '](' . $first['url'] . ')')) . "\n";
                $draft = $common + array('title' => $first['title'], 'body' => $body, 'tags' => self::QIITA_TAGS);
            } elseif ($target === 'zenn') {
                $front = self::zennFront($first['title'], 'idea', self::ZENN_TOPICS);
                $body = self::lines(array(self::optional($first['description']), '',
                    $image ? '![' . self::markdownText($first['title']) . '](' . $image['url'] . ')' : null, $image ? '' : null,
                    ($first['lang'] === 'ja' ? '開発者ブログの記事: ' : 'Developer blog: ') . '[' . self::markdownText($first['title']) . '](' . $first['url'] . ')'));
                $draft = $common + array('slug' => self::zennSlug($first['sid']), 'body' => $front . $body . "\n");
            } elseif ($target === 'itch') {
                $draft = $common + array('title' => $first['title'],
                    'body' => self::lines(array(self::optional(Text::truncate($first['description'], 300)), '', 'Read the full devlog on the developer blog:', $first['url'])));
            } else {
                $draft = $common + array('title' => Text::truncate($first['title'], 300),
                    'body' => self::lines(array(self::optional($first['description']), '', 'Full article: ' . $first['url'])));
            }
            $targets[$target] = $draft;
        }
        return $targets;
    }

    /** Zenn article slug (a-z0-9, "-", "_"; 12-50 characters) from the article SID, without the _ja/_en suffix. */
    public static function zennSlug($sid)
    {
        $slug = preg_replace('/_(?:ja|en)$/D', '', strtolower((string) $sid));
        $slug = trim(preg_replace('/[^a-z0-9_-]+/', '-', $slug), '-_');
        $slug = rtrim(substr($slug, 0, 50), '-_');
        if (strlen($slug) < 12) { $slug = substr($slug . '-happa-article', 0, 50); }
        return $slug;
    }

    public static function isTech(array $articles)
    {
        foreach ($articles as $article) { if (isset($article['kind']) && $article['kind'] === 'tech') { return true; } }
        return false;
    }

    public static function zennFront($title, $type, array $topics)
    {
        return "---\ntitle: \"" . self::yamlString($title) . "\"\nemoji: \"🎮\"\ntype: \"" . $type . "\"\ntopics: [\""
            . implode('", "', $topics) . "\"]\npublished: false\n---\n\n";
    }

    /**
     * Qiita/Zenn body of a technical article: the origin note (Qiita has no canonical setting),
     * the whole article as Markdown for the administrator to restructure around steps and code,
     * and one line about the game.
     */
    public static function techBody(array $article)
    {
        $site = preg_match('~^(https?://[^/]+)~', $article['url'], $m) ? $m[1] : '';
        return '> この記事は [Happa 技術ブログ](' . $article['url'] . ') に掲載した記事を、手順とコードを中心に再構成したものです。' . "\n\n"
            . rtrim(isset($article['markdown']) ? $article['markdown'] : '') . "\n\n---\n\n"
            . '筆者は個人開発のゲーム「[Ashwind Chronicle](' . $site . '/)」を C# で作っています。' . "\n";
    }

    public static function markdownText($text) { return str_replace(array('\\', '[', ']'), array('\\\\', '\\[', '\\]'), $text); }
    public static function yamlString($text) { return str_replace(array('\\', '"'), array('\\\\', '\\"'), $text); }

    /** Key of an existing draft set that shares an article with $sids, or null. */
    public static function existing(array $drafts, array $sids)
    {
        foreach ($drafts as $key => $entry) {
            if (isset($entry['sids']) && is_array($entry['sids']) && array_intersect($sids, $entry['sids'])) { return (string) $key; }
        }
        return null;
    }

    /** Creates the drafts of an article set. Returns the key, or null when a draft set already has one of the articles. */
    public static function create(Store $store, array $articles)
    {
        if (count($articles) < 1 || count($articles) > 2) { throw new \RuntimeException('記事を1件、または日英の2件選択してください。'); }
        $key = self::setKey(array_column($articles, 'sid'));
        $entry = array('sids' => array_column($articles, 'sid'), 'created_at' => gmdate('c'), 'articles' => array(), 'targets' => self::build($articles));
        // The converted Markdown is only needed for the drafts above; it is not kept twice.
        foreach ($articles as $article) { unset($article['markdown']); $entry['articles'][$article['sid']] = $article; }
        return $store->locked(function () use ($store, $key, $entry) {
            $drafts = $store->read('drafts');
            if (self::existing($drafts, $entry['sids']) !== null) { return null; }
            $drafts[$key] = $entry;
            $store->write('drafts', $drafts);
            return $key;
        }, 'drafts');
    }

    public static function delete(Store $store, $key)
    {
        return $store->locked(function () use ($store, $key) {
            $drafts = $store->read('drafts');
            if (!isset($drafts[$key])) { throw new \RuntimeException('下書きが見つかりません。'); }
            unset($drafts[$key]);
            $store->write('drafts', $drafts);
        }, 'drafts');
    }

    public static function fields($target)
    {
        $fields = array('bluesky' => array('text', 'alt', 'use_image'), 'mastodon' => array('text', 'alt', 'use_image'),
            'qiita' => array('title', 'body', 'tags'), 'zenn' => array('slug', 'body'), 'itch' => array('title', 'body'), 'reddit' => array('title', 'body'));
        if (!isset($fields[$target])) { throw new \RuntimeException('連携先を選択してください。'); }
        return $fields[$target];
    }

    public static function parseTags($value)
    {
        $tags = array();
        foreach (preg_split('/[\s,、]+/u', Text::utf8((string) $value), -1, PREG_SPLIT_NO_EMPTY) as $tag) {
            if (!in_array($tag, $tags, true)) { $tags[] = $tag; }
        }
        return $tags;
    }

    /** Applies edited fields (lengths are checked only at confirmation, so a long draft can be saved). */
    public static function edit(array $draft, $target, array $input)
    {
        foreach (self::fields($target) as $field) {
            if ($field === 'use_image') { $draft['use_image'] = !empty($input['use_image']) && !empty($draft['image']); continue; }
            $value = Text::input(isset($input[$field]) ? $input[$field] : '', $field === 'body' ? 500000 : 20000, self::label($field));
            if ($field === 'tags') { $draft['tags'] = self::parseTags($value); continue; }
            if ($field === 'slug') { $draft['slug'] = strtolower(trim($value)); continue; }
            $draft[$field] = $field === 'body' ? $value : ($field === 'text' ? $value : trim($value));
        }
        $draft['updated_at'] = gmdate('c');
        return $draft;
    }

    public static function label($field)
    {
        $labels = array('text' => '本文', 'alt' => '画像の説明（代替テキスト）', 'title' => 'タイトル', 'body' => '本文', 'tags' => 'タグ', 'slug' => 'slug（Zennの記事URLの末尾。12〜50文字の英小文字・数字・-・_）');
        return isset($labels[$field]) ? $labels[$field] : $field;
    }

    public static function update(Store $store, $key, $target, array $input)
    {
        return $store->locked(function () use ($store, $key, $target, $input) {
            $drafts = $store->read('drafts');
            if (!isset($drafts[$key]['targets'][$target])) { throw new \RuntimeException('下書きが見つかりません。'); }
            $drafts[$key]['targets'][$target] = self::edit($drafts[$key]['targets'][$target], $target, $input);
            $store->write('drafts', $drafts);
            return $drafts[$key]['targets'][$target];
        }, 'drafts');
    }

    public static function hash(array $draft)
    {
        unset($draft['updated_at']);
        return hash('sha256', json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Checks a draft before the confirmation and again before sending. $articles is keyed by SID. */
    public static function validate($target, array $draft, array $articles)
    {
        $urls = array();
        foreach ($draft['sids'] as $sid) {
            if (!isset($articles[$sid]['url'])) { throw new \RuntimeException('下書きの記事情報を確認してください。'); }
            $urls[] = $articles[$sid]['url'];
        }
        $requireUrls = function ($text, $label) use ($urls) {
            foreach ($urls as $url) {
                if (!preg_match('~(?:^|\s|\()' . preg_quote($url, '~') . '(?=\s|\)|$)~u', $text)) {
                    throw new \RuntimeException($label . 'に記事のURL（' . $url . '）を入れてください。');
                }
            }
        };
        foreach (self::fields($target) as $field) {
            if ($field !== 'use_image' && $field !== 'tags' && $field !== 'alt') {
                if (!isset($draft[$field]) || !is_string($draft[$field])) { throw new \RuntimeException(self::label($field) . 'を入力して保存してください。'); }
                Text::input($draft[$field], 500000, self::label($field));
                if (trim($draft[$field]) === '') { throw new \RuntimeException(self::label($field) . 'を入力してください。'); }
            }
        }
        if ($target === 'bluesky') {
            if (Text::graphemeCount($draft['text']) > self::BLUESKY_LIMIT || strlen($draft['text']) > 3000) {
                throw new \RuntimeException('Blueskyの本文が300文字（書記素）の上限を超えています。短くしてください。');
            }
            $requireUrls($draft['text'], '本文');
        } elseif ($target === 'mastodon') {
            if (Text::mastodonLength($draft['text']) > self::MASTODON_LIMIT) {
                throw new \RuntimeException('Mastodonの本文が500文字（URLは23文字換算）の上限を超えています。短くしてください。');
            }
            $requireUrls($draft['text'], '本文');
        } elseif ($target === 'qiita') {
            if (strpos($draft['title'], "\n") !== false || Text::graphemeCount($draft['title']) > 255) {
                throw new \RuntimeException('Qiitaのタイトルは1行・255文字以内にしてください。');
            }
            if (count($draft['tags']) < 1 || count($draft['tags']) > 5) { throw new \RuntimeException('Qiitaのタグは1〜5個にしてください。'); }
            foreach ($draft['tags'] as $tag) {
                if (Text::graphemeCount($tag) > 64) { throw new \RuntimeException('Qiitaのタグを短くしてください。'); }
            }
            $requireUrls($draft['body'], '本文');
        } elseif ($target === 'zenn') {
            if (!preg_match('/^[a-z0-9_-]{12,50}$/D', $draft['slug'])) {
                throw new \RuntimeException('Zennのslugは12〜50文字の英小文字・数字・-・_にしてください。');
            }
            if (!preg_match('/\A---\n(.*?)\n---\n/s', $draft['body'], $front) || !preg_match('/^title:\s*\S/m', $front[1])
                || !preg_match('/^(?:emoji|type|topics):/m', $front[1])) {
                throw new \RuntimeException('Zennの本文は front matter（---で囲んだ title・emoji・type・topics・published）から始めてください。');
            }
            if (!preg_match('/^published:\s*false\s*$/m', $front[1])) {
                throw new \RuntimeException('Zennへは下書き（published: false）で送ります。front matter を published: false にしてください。');
            }
            $requireUrls($draft['body'], '本文');
        }
        if (in_array($target, array('bluesky', 'mastodon'), true) && !empty($draft['use_image'])) {
            Text::input($draft['alt'], 20000, '画像の説明');
            $limit = $target === 'bluesky' ? 2000 : 1500;
            if (trim($draft['alt']) === '' || Text::graphemeCount($draft['alt']) > $limit) {
                throw new \RuntimeException('画像の説明（代替テキスト）を' . $limit . '文字以内で入力してください。');
            }
        }
    }
}
