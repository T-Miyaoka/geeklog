<?php
namespace Happa\CrossPost;

require_once __DIR__ . '/Targets.php';
require_once __DIR__ . '/Drafts.php';

class View
{
    public static function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private static function token($token)
    {
        return '<input type="hidden" name="' . self::h(defined('CSRF_TOKEN') ? CSRF_TOKEN : '_glsectoken') . '" value="' . self::h($token) . '">';
    }
    private static function hidden(array $values)
    {
        $out = '';
        foreach ($values as $name => $value) { $out .= '<input type="hidden" name="' . self::h($name) . '" value="' . self::h($value) . '">'; }
        return $out;
    }
    public static function stateLabel(?array $entry)
    {
        if (!$entry) { return '未送信'; }
        if ($entry['state'] === 'sent') {
            if (!empty($entry['manual'])) { return '投稿済み（手動で記録）'; }
            if ($entry['target'] === 'qiita' && !empty($entry['private'])) { return '限定共有で作成済み'; }
            if ($entry['target'] === 'zenn' && !empty($entry['private'])) { return '下書きで作成済み（非公開）'; }
            return Targets::isTwoStep($entry['target']) ? '公開済み' : '送信済み';
        }
        $labels = array('sending' => '送信中（結果の確認が必要）', 'unknown' => '結果不明（確認が必要）', 'failed' => '未送信・再試行可能');
        return isset($labels[$entry['state']]) ? $labels[$entry['state']] : $entry['state'];
    }
    private static function imageInfo(array $entry, array $draft)
    {
        if (empty($draft['image'])) { return null; }
        foreach ($entry['articles'] as $article) {
            if (!empty($article['image']) && $article['image']['name'] === $draft['image']) { return $article['image']; }
        }
        return null;
    }
    private static function counter($target, $text)
    {
        if ($target === 'bluesky') { return '文字数: ' . Text::graphemeCount($text) . ' / 300（書記素で数えます）'; }
        if ($target === 'mastodon') { return '文字数: ' . Text::mastodonLength($text) . ' / 500（URLは23文字換算）'; }
        return '';
    }

    public static function render(array $m)
    {
        $m += array('settings_url' => '/admin/configuration.php#crosspost');
        $h = array(__CLASS__, 'h');
        $base = $h($m['base']); $token = self::token($m['token']);
        $out = '<link rel="stylesheet" href="' . $h($m['css']) . '"><main class="cp-shell">'
            . '<header class="cp-header"><p class="cp-kicker">HAPPA / CROSS-POST</p><h1>Cross-Post（外部連携）</h1>'
            . '<p>公開中の開発者ブログ・技術ブログの記事から、Bluesky・Mastodon・Qiita・Zenn・itch.io・Reddit 向けの下書きを作ります。'
            . '下書きを編集し、送信内容を確認してから送信します。自動では投稿しません。Zenn は GitHub 連携のリポジトリへ非公開で送り、確認してから公開します。itch.io・Reddit は下書きだけを作り、投稿は手作業です。</p></header>'
            . '<nav class="cp-nav"><a href="#select">記事を選ぶ</a><a href="#drafts">下書き</a><a href="#history">送信履歴</a><a href="' . $h($m['settings_url']) . '">接続設定（コンフィギュレーション）</a></nav>';
        if ($m['message'] !== '') { $out .= '<div class="cp-notice" role="status">' . $h($m['message']) . '</div>'; }
        if ($m['error'] !== '') { $out .= '<div class="cp-notice cp-error" role="alert">' . $h($m['error']) . '</div>'; }
        if (!empty($m['confirm'])) { $out .= self::confirmation($m, $base, $token); }
        $out .= self::select($m, $base, $token);
        $out .= self::drafts($m, $base, $token);
        $out .= self::unresolved($m, $base, $token);
        $out .= self::history($m);
        if (!empty($m['js'])) { $out .= '<script src="' . $h($m['js']) . '" defer></script>'; }
        return $out . '</main>';
    }

    private static function select(array $m, $base, $token)
    {
        $h = array(__CLASS__, 'h');
        $out = '<section class="cp-panel" id="select"><h2>記事を選ぶ</h2>'
            . '<p>開発者ブログ（Blog_ja・Blog_en）と技術ブログ（Tech_ja）の公開中の記事（新しい順に60件）から選びます。開発者ブログは日英の対になる記事も含めると、両方の記事から下書きを作ります。'
            . '技術ブログの記事は日本語だけで、Qiita・Zenn には記事全体を Markdown に変換した下書きを作ります（itch.io・Reddit は対象外）。</p>'
            . '<form method="get" action="' . $base . '" class="cp-search"><label for="cp-q">タイトル・記事IDで検索</label>'
            . '<div><input id="cp-q" name="q" value="' . $h($m['search']) . '" maxlength="100"><button type="submit">検索</button></div></form>'
            . '<form method="post" action="' . $base . '#drafts">' . $token . self::hidden(array('action' => 'create_drafts'));
        foreach (array('sid' => '記事', 'second_sid' => '追加の記事（任意・もう一方の言語）') as $name => $label) {
            $selected = isset($m['selected'][$name]) ? $m['selected'][$name] : '';
            $out .= '<label for="cp-' . $name . '">' . $label . '</label><select id="cp-' . $name . '" name="' . $name . '"><option value="">選択してください</option>';
            foreach ($m['recent'] as $row) {
                $out .= '<option value="' . $h($row['sid']) . '"' . ($selected === $row['sid'] ? ' selected' : '') . '>'
                    . (isset($row['blog_topic']) && $row['blog_topic'] === 'Tech_ja' ? '［技術］' : '')
                    . $h(Text::plain($row['title'])) . ' / ' . $h($row['sid']) . '</option>';
            }
            $out .= '</select>';
        }
        $out .= '<label class="cp-checkbox"><input type="checkbox" name="pair" value="1"' . (!empty($m['selected']['pair']) ? ' checked' : '')
            . '>1件だけ選んだ時は、対になる日英の記事（…_ja ⇔ …_en）も含める</label>'
            . '<button type="submit">下書きを作る</button></form></section>';
        return $out;
    }

    private static function drafts(array $m, $base, $token)
    {
        $h = array(__CLASS__, 'h');
        $out = '<section class="cp-panel" id="drafts"><h2>下書き</h2>';
        $drafts = $m['drafts'];
        // 全ての連携先が対応済みになった下書きは表示しない（保存データには残す。2026-12-05、利用者の指示）。
        $total = count($drafts);
        $drafts = array_filter($drafts, function ($entry) use ($m) { return !self::completed($m['history'], $entry); });
        $hidden = $total - count($drafts);
        uasort($drafts, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
        if (!$drafts) {
            $out .= $hidden > 0
                ? '<p class="cp-empty">対応中の下書きはありません。記事を選んで「下書きを作る」を押してください。</p>'
                : '<p class="cp-empty">下書きはまだありません。記事を選んで「下書きを作る」を押してください。</p>';
        }
        $shown = 0;
        foreach ($drafts as $key => $entry) {
            if (++$shown > 20) { $out .= '<p class="cp-hint">古い下書きは表示を省略しています（保存データには残っています）。</p>'; break; }
            $open = isset($m['open']) && $m['open'] === $key;
            $out .= '<details class="cp-draft"' . ($open || $shown === 1 ? ' open' : '') . '><summary>';
            foreach ($entry['articles'] as $article) { $out .= '<span class="cp-draft-title">' . $h($article['title']) . '</span>'; }
            $out .= '<span class="cp-hint">' . $h($key) . ' / 作成 ' . $h(substr($entry['created_at'], 0, 16)) . ' UTC</span></summary>';
            foreach ($entry['articles'] as $article) {
                $out .= '<p class="cp-hint"><a href="' . $h($article['url']) . '" target="_blank" rel="noopener noreferrer">' . $h($article['url']) . '</a>'
                    . ($article['image'] ? ' / 画像 ' . $h($article['image']['name']) . '（' . number_format($article['image']['bytes']) . 'バイト）' : ' / 画像なし') . '</p>';
            }
            foreach ($entry['targets'] as $target => $draft) { $out .= self::target($m, $base, $token, $key, $entry, $target, $draft); }
            $out .= '<form method="post" action="' . $base . '#drafts" class="cp-delete">' . $token . self::hidden(array('action' => 'delete_draft', 'key' => $key))
                . '<button type="submit" class="cp-secondary">この下書きを削除</button><span class="cp-hint">送信履歴は削除しません。</span></form></details>';
        }
        if ($hidden > 0) { $out .= '<p class="cp-hint">全ての連携先が対応済みの下書き ' . $hidden . ' 件は表示していません（送信履歴に残っています）。</p>'; }
        return $out . '</section>';
    }

    /**
     * 下書きの全ての連携先が対応済みか。送信済み・手動で投稿済みの記録があり、Qiita・Zenn は公開まで済んだもの
     * （限定共有・非公開で作成しただけのものは公開の操作が残るので対応中）。
     */
    public static function completed(array $history, array $entry)
    {
        if (empty($entry['targets'])) { return false; }
        foreach ($entry['targets'] as $target => $draft) {
            $state = History::state($history, $target, $draft['sids']);
            if (!$state || $state['state'] !== 'sent') { return false; }
            if (Targets::isTwoStep($target) && !empty($state['private']) && empty($state['manual'])) { return false; }
        }
        return true;
    }

    private static function target(array $m, $base, $token, $key, array $entry, $target, array $draft)
    {
        $h = array(__CLASS__, 'h');
        $state = History::state($m['history'], $target, $draft['sids']);
        $blocked = $state && in_array($state['state'], History::BLOCKING, true);
        $id = 'cp-' . substr(hash('sha256', $key . '|' . $target), 0, 12);
        $api = Targets::isApi($target);
        $ready = $api && !empty($m['ready'][$target]);
        $out = '<article class="cp-target" id="' . $id . '"><h3>' . $h(Targets::label($target))
            . ' <span class="cp-badge cp-state-' . $h($state ? $state['state'] : 'none') . '">' . $h(self::stateLabel($state)) . '</span></h3>'
            . '<p class="cp-hint">対象記事: ' . $h(implode(' / ', $draft['sids'])) . '</p>';
        if ($state && $state['url'] !== '') {
            $out .= '<p><a href="' . $h($state['url']) . '" target="_blank" rel="noopener noreferrer">' . $h($state['url']) . '</a></p>';
        }
        if ($state && !empty($state['image_note'])) { $out .= '<p class="cp-hint">' . $h($state['image_note']) . '</p>'; }
        if ($state && $state['state'] === 'failed' && !empty($state['error'])) { $out .= '<p class="cp-hint">前回の送信: ' . $h($state['error']) . '</p>'; }
        if ($blocked) {
            if (Targets::isTwoStep($target) && $state['state'] === 'sent' && !empty($state['private']) && empty($state['manual'])) {
                $out .= '<p class="cp-hint">' . ($target === 'zenn'
                        ? 'Zennのダッシュボード（記事の管理）で非公開の記事を確かめてから公開してください。GitHubへの反映後、Zennへの取り込みに少し時間がかかります。'
                        : '限定共有の記事をQiitaで確かめてから公開してください。')
                    . (!empty($state['publish_state']) && $state['publish_state'] !== 'sent' ? '前回の公開操作: ' . $h($state['publish_state']) . '。' : '') . '</p>'
                    . '<form method="post" action="' . $base . '#confirm">' . $token . self::hidden(array('action' => 'publish_confirm', 'history_key' => $state['key']))
                    . '<button type="submit"' . ($ready ? '' : ' disabled') . '>公開の確認へ</button></form>';
            } elseif ($state['state'] !== 'sent') {
                $out .= '<p class="cp-hint">下の「送信結果の確認が必要です」で結果を記録してください。自動再送はしません。</p>';
            }
            return $out . '</article>';
        }
        $out .= '<form method="post" action="' . $base . '#' . $id . '">' . $token . self::hidden(array('key' => $key, 'target' => $target));
        if ($target === 'reddit') { $out .= '<p class="cp-hint">投稿先 r/4Xgaming のルール（自己宣伝の頻度、フレア、開発者であることの表記など）を投稿前に必ず確認してください。</p>'; }
        $tech = Drafts::isTech($entry['articles']);
        if ($tech && ($target === 'qiita' || $target === 'zenn')) {
            $out .= '<p class="cp-hint">技術記事の全文を Markdown に変換した下書きです。そのまま転載せず、手順とコードを中心に再構成してください。'
                . '冒頭の掲載元の注記（Qiita には正規URLの設定がないため）は残し、ゲームの紹介は末尾の1〜2行までにしてください。</p>';
        }
        if ($target === 'qiita') { $out .= '<p class="cp-hint">Qiitaへは限定共有で作成します。外部記事への誘導だけの投稿にならないよう、本文を書き足してから送信してください。タグは空白区切りで1〜5個です。</p>'; }
        if ($target === 'zenn') { $out .= '<p class="cp-hint">Zennの記事ファイル（front matter付き、published: false）です。送信すると、接続設定のGitHubリポジトリに articles/&lt;slug&gt;.md としてコミットし、Zennに非公開の記事として取り込まれます。公開は後で別に行います。</p>'; }
        foreach (Drafts::fields($target) as $field) {
            $fid = $id . '-' . $field;
            if ($field === 'use_image') {
                $image = self::imageInfo($entry, $draft);
                if ($image) {
                    $out .= '<label class="cp-checkbox"><input type="checkbox" name="use_image" value="1"' . (!empty($draft['use_image']) ? ' checked' : '')
                        . '>記事の画像を付ける（' . $h($image['name']) . '、' . number_format($image['bytes']) . 'バイト）</label>';
                    if ($target === 'bluesky' && $image['bytes'] > Bluesky::IMAGE_LIMIT) {
                        $out .= '<p class="cp-hint">この画像は1,000,000バイトを超えるため、Blueskyへは画像なしで投稿します。</p>';
                    }
                }
                continue;
            }
            $value = $field === 'tags' ? implode(' ', $draft['tags'])
                : ($field === 'slug' && !isset($draft['slug']) ? Drafts::zennSlug($draft['sids'][0]) : $draft[$field]);
            $out .= '<label for="' . $fid . '">' . $h(Drafts::label($field)) . '</label>';
            if ($field === 'title' || $field === 'tags' || $field === 'slug') {
                $out .= '<input id="' . $fid . '" name="' . $field . '" value="' . $h($value) . '" maxlength="1000">';
            } else {
                $rows = $field === 'alt' ? 2 : ($field === 'body' ? 14 : 12);
                $out .= '<textarea id="' . $fid . '" name="' . $field . '" rows="' . $rows . '">' . $h($value) . '</textarea>';
            }
            if ($field === 'text') { $out .= '<p class="cp-hint">' . $h(self::counter($target, $value)) . '（保存時点）</p>'; }
            if (!$api) { $out .= '<button type="button" class="cp-secondary cp-copy" data-copy="' . $fid . '">' . $h(Drafts::label($field)) . 'をコピー</button>'; }
        }
        $out .= '<div class="cp-actions"><button type="submit" name="action" value="save_draft" class="cp-secondary">保存</button>';
        if ($api) {
            $out .= '<button type="submit" name="action" value="confirm" formaction="' . $base . '#confirm"' . ($ready ? '' : ' disabled') . '>保存して送信内容を確認</button>';
            if (!$ready) { $out .= '<span class="cp-hint">接続設定がないため送信できません（<a href="' . $h($m['settings_url']) . '">コンフィギュレーションの Cross-Post</a> で設定してください）。</span>'; }
        }
        $out .= '</div></form>';
        if (!$api) {
            $out .= '<form method="post" action="' . $base . '#' . $id . '" class="cp-manual">' . $token . self::hidden(array('action' => 'mark_posted', 'key' => $key, 'target' => $target))
                . '<label for="' . $id . '-url">投稿したURL</label><input id="' . $id . '-url" name="post_url" type="url" maxlength="500" required>'
                . '<button type="submit">投稿済みにする</button></form>';
        }
        return $out . '</article>';
    }

    private static function confirmation(array $m, $base, $token)
    {
        $h = array(__CLASS__, 'h');
        $c = $m['confirm'];
        $target = $c['target'];
        $out = '<section class="cp-panel cp-confirm" id="confirm"><h2>' . $h(Targets::label($target)) . ' — '
            . ($c['kind'] === 'publish' ? '公開の確認' : '送信内容の確認') . '</h2>';
        if ($c['kind'] === 'publish') {
            $out .= ($target === 'zenn'
                    ? '<p>GitHubの記事ファイルを published: true に書き換えてコミットし、Zennで公開します。Zennのダッシュボードで内容を確かめてから押してください。</p>'
                    : '<p>限定共有で作成したQiita記事を公開します。公開後は限定共有へ戻せません。Qiitaで内容を確かめてから押してください。</p>')
                . '<p><a href="' . $h($c['url']) . '" target="_blank" rel="noopener noreferrer">' . $h($c['url']) . '</a></p>';
            $button = Targets::label($target) . 'で公開する'; $action = 'publish';
        } else {
            $draft = $c['draft'];
            $out .= '<p class="cp-account">送信先 ' . $h($c['account']) . '</p>';
            if ($target === 'qiita') {
                $out .= '<p>限定共有の記事として作成します（公開は後で別に行います）。</p><p>タイトル: ' . $h($draft['title']) . '</p>'
                    . '<p>タグ: ' . $h(implode(' ', $draft['tags'])) . '</p><div class="cp-preview"><pre>' . $h($draft['body']) . '</pre></div>';
            } elseif ($target === 'zenn') {
                $out .= '<p>リポジトリに articles/' . $h($draft['slug']) . '.md を新しく作り、非公開（published: false）の記事としてZennへ取り込ませます（公開は後で別に行います）。</p>'
                    . '<p>記事のURL（公開後）: ' . $h($c['url']) . '</p><div class="cp-preview"><pre>' . $h($draft['body']) . '</pre></div>';
            } else {
                $out .= '<div class="cp-preview"><pre>' . $h($draft['text']) . '</pre></div><p class="cp-hint">' . $h(self::counter($target, $draft['text']))
                    . ($target === 'bluesky' ? ' / 言語 ' . $h(implode(', ', $draft['langs'])) : ' / 言語 ' . $h($draft['language']) . ' / 公開範囲 public') . '</p>';
                if (!empty($c['image'])) {
                    $out .= '<p>画像: ' . $h($c['image']['name']) . '（' . number_format($c['image']['bytes']) . 'バイト）</p><p class="cp-hint">画像の説明: ' . $h($draft['alt']) . '</p>';
                } else { $out .= '<p class="cp-hint">画像なし</p>'; }
                if (!empty($c['image_note'])) { $out .= '<p class="cp-hint">' . $h($c['image_note']) . '</p>'; }
            }
            $button = $target === 'qiita' ? 'Qiitaに限定共有で作成する' : ($target === 'zenn' ? 'GitHubへコミットしてZennに非公開で作成する' : Targets::label($target) . 'へ送信する'); $action = 'send';
        }
        $out .= '<form method="post" action="' . $base . '#history">' . $token . self::hidden(array('action' => $action, 'confirmation' => $c['signed']))
            . '<p class="cp-hint">確認情報の有効期限は20分です。下書きや接続設定を変えた場合は確認し直してください。</p>'
            . '<button type="submit">' . $h($button) . '</button> <a href="' . $base . '#drafts">やめる</a></form></section>';
        return $out;
    }

    private static function unresolved(array $m, $base, $token)
    {
        $h = array(__CLASS__, 'h');
        $items = array_filter($m['history'], function ($entry) { return in_array($entry['state'], array('sending', 'unknown'), true); });
        if (!$items) { return ''; }
        $out = '<section class="cp-panel" id="unresolved"><h2>送信結果の確認が必要です</h2>'
            . '<p>送信されたか分からない記録です。自動再送はしません。連携先で確認し、公開済みならURLを記録してください。本当に投稿されていない時だけ再試行を許可してください。</p>';
        foreach ($items as $key => $entry) {
            $out .= '<details><summary>' . $h(Targets::label($entry['target'])) . ' / ' . $h(implode(' / ', $entry['sids'])) . ' / ' . $h(self::stateLabel($entry)) . '</summary>'
                . (!empty($entry['error']) ? '<p class="cp-hint">' . $h($entry['error']) . '</p>' : '')
                . '<form method="post" action="' . $base . '#unresolved">' . $token . self::hidden(array('action' => 'reconcile', 'history_key' => $key))
                . '<label>公開済みの投稿URL<input name="post_url" type="url" maxlength="500"></label>'
                . '<button type="submit" name="resolution" value="posted">公開済みURLを記録</button>'
                . '<label class="cp-checkbox"><input type="checkbox" name="not_published" value="1">連携先で投稿されていないことを確認しました</label>'
                . '<button type="submit" name="resolution" value="retry" class="cp-secondary">再試行を許可</button></form></details>';
        }
        return $out . '</section>';
    }

    private static function history(array $m)
    {
        $h = array(__CLASS__, 'h');
        $out = '<section class="cp-panel" id="history"><h2>送信履歴</h2>';
        $entries = $m['history'];
        uasort($entries, function ($a, $b) { return strcmp($b['at'], $a['at']); });
        if (!$entries) { return $out . '<p class="cp-empty">送信・手動記録の履歴はまだありません。</p></section>'; }
        $out .= '<p class="cp-hint">新しい順に30件まで表示します。重複送信の判定には全件を使います。</p><ul class="cp-history">';
        foreach (array_slice($entries, 0, 30, true) as $entry) {
            $out .= '<li><span class="cp-badge cp-state-' . $h($entry['state']) . '">' . $h(self::stateLabel($entry)) . '</span> '
                . $h(Targets::label($entry['target'])) . ' / ' . $h(implode(' / ', $entry['sids'])) . ' / ' . $h(substr($entry['at'], 0, 16)) . ' UTC'
                . ($entry['url'] !== '' ? ' / <a href="' . $h($entry['url']) . '" target="_blank" rel="noopener noreferrer">投稿を開く</a>' : '') . '</li>';
        }
        return $out . '</ul></section>';
    }

    const SETTINGS = array(
        'bluesky' => array('Bluesky', array('handle' => array('ハンドル（例: example.bsky.social）', false), 'app_password' => array('アプリパスワード', true),
            'pds' => array('PDSのURL（空欄で https://bsky.social）', false))),
        'mastodon' => array('Mastodon', array('instance' => array('インスタンスのURL（例: https://mastodon.social）', false),
            'access_token' => array('アクセストークン（write:statuses と write:media）', true))),
        'qiita' => array('Qiita', array('access_token' => array('アクセストークン（write_qiita と read_qiita）', true))),
        'zenn' => array('Zenn（GitHub連携）', array('repository' => array('Zennと連携したGitHubリポジトリ（例: T-Miyaoka/zenn-articles）', false),
            'branch' => array('デプロイするブランチ（空欄で main）', false), 'zenn_user' => array('Zennのユーザー名（zenn.dev/ の後ろ）', false),
            'github_token' => array('GitHubのトークン（fine-grained、このリポジトリだけ・Contents: Read and write）', true))),
    );

    /**
     * One service's settings, shown inside Geeklog's configuration screen (Cross-Post tab of that
     * service) through settings.php?embedded=1. Secrets are never echoed: only set / not set.
     */
    public static function settingsPage(array $m)
    {
        $h = array(__CLASS__, 'h');
        $target = $m['target'];
        if (!isset(self::SETTINGS[$target])) { throw new \RuntimeException('連携先を選択してください。'); }
        $form = self::SETTINGS[$target];
        $base = $h($m['base']); $token = self::token($m['token']); $v = $m['visible'];
        $out = '<link rel="stylesheet" href="' . $h($m['css']) . '"><main class="cp-shell cp-settings-shell">'
            . '<header class="cp-config-header"><p>' . $h($form[0]) . ' の接続設定です（状態: ' . (!empty($m['ready']) ? '設定済み' : '未設定') . '）。'
            . '認証情報はサイトの非公開データフォルダ（data/crosspost/credentials.json）に保存し、保存済みの秘密値は伏字で表示します。空欄のまま保存すると以前の値を保ちます。'
            . '「接続確認」は保存済みの設定でアカウント情報を読むだけで、投稿はしません。</p></header>';
        if ($m['message'] !== '') { $out .= '<div class="cp-notice" role="status">' . $h($m['message']) . '</div>'; }
        if ($m['error'] !== '') { $out .= '<div class="cp-notice cp-error" role="alert">' . $h($m['error']) . '</div>'; }
        $out .= '<section class="cp-setting" id="settings"><form method="post" action="' . $base . '" autocomplete="off">' . $token
            . self::hidden(array('action' => 'settings', 'target' => $target));
        foreach ($form[1] as $field => $spec) {
            $fid = 'cp-set-' . $target . '-' . $field;
            if ($spec[1]) {
                $out .= '<label for="' . $fid . '">' . $h($spec[0]) . ' <span class="cp-hint">' . (!empty($v[$target][$field]) ? '設定済み' : '未設定') . '</span></label>'
                    . '<input id="' . $fid . '" type="password" name="' . $field . '" value=""' . (!empty($v[$target][$field]) ? ' placeholder="••••••••"' : '')
                    . ' autocomplete="new-password" maxlength="1024">';
            } else {
                $out .= '<label for="' . $fid . '">' . $h($spec[0]) . '</label><input id="' . $fid . '" name="' . $field . '" value="' . $h($v[$target][$field]) . '" maxlength="300">';
            }
        }
        $out .= '<button type="submit" data-primary="1">保存</button></form>'
            . '<form method="post" action="' . $base . '">' . $token . self::hidden(array('action' => 'check', 'target' => $target))
            . '<button type="submit" class="cp-secondary"' . (!empty($m['ready']) ? '' : ' disabled') . '>接続確認</button></form></section></main>';
        return $out;
    }
}
