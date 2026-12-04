<?php
namespace Happa\CrossPost;

require_once __DIR__ . '/Core.php';
require_once __DIR__ . '/Markdown.php';

/**
 * Published articles of the developer blog (Blog_ja / Blog_en) and the technical blog (Tech_ja,
 * Japanese only, 2026-12-04) read from Geeklog's database.
 */
class Articles
{
    const TOPICS = array('Blog_ja' => 'ja', 'Blog_en' => 'en', 'Tech_ja' => 'ja');
    const TECH_TOPICS = array('Tech_ja');

    private static function topicList() { return "'" . implode("','", array_keys(self::TOPICS)) . "'"; }

    private static function wherePublic()
    {
        global $_TABLES;
        // Public story in a blog topic; every assigned topic must be public (the same rule as X-Post).
        return "s.draft_flag = 0 AND s.date <= NOW() AND s.perm_anon >= 2"
            . " AND (s.statuscode = 0 OR s.expire IS NULL OR s.expire > NOW())"
            . " AND EXISTS (SELECT 1 FROM {$_TABLES['topic_assignments']} tb WHERE tb.type='article' AND tb.id=s.sid AND tb.tid IN (" . self::topicList() . "))"
            . " AND NOT EXISTS (SELECT 1 FROM {$_TABLES['topic_assignments']} ta LEFT JOIN {$_TABLES['topics']} t ON t.tid=ta.tid"
            . " WHERE ta.type='article' AND ta.id=s.sid AND (t.tid IS NULL OR t.perm_anon < 2))";
    }
    private static function topicColumn()
    {
        global $_TABLES;
        return "(SELECT tc.tid FROM {$_TABLES['topic_assignments']} tc WHERE tc.type='article' AND tc.id=s.sid AND tc.tid IN (" . self::topicList() . ") ORDER BY tc.tid = 'Tech_ja' DESC, tc.tid LIMIT 1) AS blog_topic";
    }
    public static function recent($search = '')
    {
        global $_TABLES;
        $where = self::wherePublic();
        if ($search !== '') {
            // Escape LIKE wildcards, then SQL-escape the complete literal.
            $like = DB_escapeString('%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $search) . '%');
            $where .= " AND (s.sid LIKE '$like' OR s.title LIKE '$like')";
        }
        $result = DB_query("SELECT s.sid,s.title,s.date," . self::topicColumn() . " FROM {$_TABLES['stories']} s WHERE $where ORDER BY s.date DESC, s.sid LIMIT 60");
        $rows = array();
        while ($row = DB_fetchArray($result)) { $rows[] = $row; }
        return $rows;
    }
    public static function validSid($sid)
    {
        return is_string($sid) && $sid !== '' && strlen($sid) <= 128 && preg_match('/^[A-Za-z0-9_.\-]+$/D', $sid);
    }
    /** One published blog article with its summary, or null. */
    public static function find($sid)
    {
        global $_TABLES, $_CONF;
        if (!self::validSid($sid)) { return null; }
        $id = DB_escapeString($sid);
        $result = DB_query("SELECT s.sid,s.title,s.introtext,s.bodytext," . self::topicColumn() . " FROM {$_TABLES['stories']} s WHERE s.sid='$id' AND " . self::wherePublic());
        $row = DB_fetchArray($result);
        if (!$row) { return null; }
        return self::summary($row, rtrim($_CONF['path_images'], '/\\') . '/articles', $_CONF['site_url']);
    }
    /**
     * Summary of an article row. A Tech_ja article also gets 'markdown': its intro and body
     * converted to Markdown with absolute URLs ([imageN] -> images/articles/<sid>_<N>.<ext>).
     */
    public static function summary(array $row, $imageDirectory, $siteUrl)
    {
        $topic = isset($row['blog_topic']) ? $row['blog_topic'] : '';
        $lang = isset(self::TOPICS[$topic]) ? self::TOPICS[$topic] : (substr($row['sid'], -3) === '_en' ? 'en' : 'ja');
        $tech = in_array($topic, self::TECH_TOPICS, true);
        $summary = array('sid' => $row['sid'], 'title' => Text::plain($row['title']), 'lang' => $lang, 'kind' => $tech ? 'tech' : 'blog',
            'url' => rtrim($siteUrl, '/') . '/article.php?story=' . rawurlencode($row['sid']),
            'description' => Text::description(isset($row['introtext']) ? $row['introtext'] : ''),
            'image' => Image::find($imageDirectory, $row['sid'], $siteUrl));
        if ($tech) {
            $sid = $row['sid'];
            $html = (isset($row['introtext']) ? $row['introtext'] : '') . "\n" . (isset($row['bodytext']) ? $row['bodytext'] : '');
            $summary['markdown'] = Markdown::convert($html, $siteUrl, function ($number) use ($imageDirectory, $sid, $siteUrl) {
                $image = Image::find($imageDirectory, $sid, $siteUrl, $number);
                return $image ? $image['url'] : null;
            });
        }
        return $summary;
    }

    private static function isTech($sid)
    {
        $article = self::find($sid);
        return $article !== null && $article['kind'] === 'tech';
    }

    /** The other language of a devblog SID (…_ja ⇔ …_en), or ''. */
    public static function counterpart($sid)
    {
        if (preg_match('/^(.+)_(ja|en)$/D', $sid, $m)) { return $m[1] . '_' . ($m[2] === 'ja' ? 'en' : 'ja'); }
        return '';
    }
    /**
     * The selected articles (one, or a Japanese/English pair), Japanese first. With $pair the
     * published counterpart of a single article is added.
     */
    public static function selected(array $sids, $pair = false)
    {
        $sids = array_values(array_unique(array_filter($sids, function ($sid) { return $sid !== ''; })));
        // Technical articles are Japanese only: no counterpart is looked up for them.
        if ($pair && count($sids) === 1 && !self::isTech($sids[0])) {
            $other = self::counterpart($sids[0]);
            if ($other !== '' && self::find($other)) { $sids[] = $other; }
        }
        if (count($sids) < 1 || count($sids) > 2) { throw new \RuntimeException('記事を1件、または日英の2件選択してください。'); }
        $articles = array();
        foreach ($sids as $sid) {
            $article = self::find($sid);
            if (!$article) { throw new \RuntimeException('公開中のブログ記事を選択してください。下書き・予約・非公開の記事は使えません。'); }
            $articles[] = $article;
        }
        if (count($articles) === 2 && ($articles[0]['kind'] === 'tech' || $articles[1]['kind'] === 'tech')) {
            throw new \RuntimeException('技術ブログの記事は1件だけで選んでください（日英の組はありません）。');
        }
        if (count($articles) === 2) {
            if ($articles[0]['lang'] === $articles[1]['lang']) { throw new \RuntimeException('2件選ぶ時は日本語と英語の記事を1件ずつ選んでください。'); }
            if ($articles[0]['lang'] === 'en') { $articles = array($articles[1], $articles[0]); }
        }
        return $articles;
    }
}
