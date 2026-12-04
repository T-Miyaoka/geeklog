<?php
require_once dirname(__DIR__, 3) . '/lib-common.php';

// Root only: drafts, send actions and credentials are not for ordinary editors.
if (empty($_USER['uid']) || (int) $_USER['uid'] < 2 || !SEC_inGroup('Root')) {
    http_response_code(403);
    $denied = isset($LANG_CROSSPOST['root_only']) ? $LANG_CROSSPOST['root_only'] : 'Cross-Post（外部連携）にはRoot管理者のログインが必要です。';
    echo COM_createHTMLDocument('<p>' . htmlspecialchars($denied, ENT_QUOTES, 'UTF-8') . '</p>', array('pagetitle' => 'Cross-Post'));
    exit;
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
require_once $_CONF['path'] . 'plugins/crosspost/classes/Core.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/Drafts.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/Targets.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/Articles.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/View.php';

use Happa\CrossPost\Store;
use Happa\CrossPost\Http;
use Happa\CrossPost\Confirm;
use Happa\CrossPost\History;
use Happa\CrossPost\Drafts;
use Happa\CrossPost\Targets;
use Happa\CrossPost\Articles;
use Happa\CrossPost\Sender;
use Happa\CrossPost\Bluesky;
use Happa\CrossPost\View;

function cp_input(array $source, $key, $max = 4000)
{
    if (!isset($source[$key])) { return ''; }
    if (!is_string($source[$key]) || strlen($source[$key]) > $max) {
        throw new RuntimeException('入力値の形式または長さを確認してください。');
    }
    return str_replace(array("\r\n", "\r"), "\n", $source[$key]);
}

/** Draft of one target from drafts.json, with the article summaries of its entry. */
function cp_draft(Store $store, $key, $target)
{
    $drafts = $store->read('drafts');
    if (!isset($drafts[$key]['targets'][$target], $drafts[$key]['articles'])) { throw new RuntimeException('下書きが見つかりません。'); }
    return array($drafts[$key]['targets'][$target], $drafts[$key]['articles']);
}

/** Re-reads every article of a draft from the database: it must still be published. */
function cp_check_published(array $sids)
{
    foreach ($sids as $sid) {
        if (!Articles::find($sid)) { throw new RuntimeException('記事 ' . $sid . ' が公開中ではありません。送信できません。'); }
    }
}

$message = ''; $error = ''; $confirm = null; $open = '';
$selected = array('sid' => '', 'second_sid' => '', 'pair' => true);
try {
    $store = new Store(Store::privateDirectory($_CONF['path_data'], $_CONF['path_html']));
    $imageDirectory = rtrim($_CONF['path_images'], '/\\') . '/articles';
    $search = trim(cp_input($_GET, 'q', 300));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Fail closed without Geeklog's reauthentication form, which would serialize entered secrets into HTML.
        if (!SECINT_checkToken()) { throw new RuntimeException('セキュリティトークンが期限切れです。ページを再読み込みしてください。'); }
        $credentials = $store->credentials();
        $configHash = function ($target) use ($store) {
            return Confirm::configHash($store->credentials(), strpos($target, 'publish:') === 0 ? substr($target, 8) : $target);
        };
        $action = cp_input($_POST, 'action', 40);
        if ($action === 'create_drafts') {
            $selected = array('sid' => cp_input($_POST, 'sid', 128), 'second_sid' => cp_input($_POST, 'second_sid', 128), 'pair' => cp_input($_POST, 'pair', 1) === '1');
            $articles = Articles::selected(array($selected['sid'], $selected['second_sid']), $selected['pair']);
            $key = Drafts::create($store, $articles);
            if ($key === null) {
                $open = (string) Drafts::existing($store->read('drafts'), array_column($articles, 'sid'));
                throw new RuntimeException('この記事の下書きは既にあります（' . $open . '）。作り直す場合は、その下書きを削除してから作成してください。');
            }
            $open = $key;
            $message = '下書きを作りました（' . $key . '）。内容を確認・編集してください。まだどこへも送信していません。';
        } elseif ($action === 'save_draft' || $action === 'confirm') {
            $key = cp_input($_POST, 'key', 300); $target = Targets::check(cp_input($_POST, 'target', 20)); $open = $key;
            $input = array();
            foreach (Drafts::fields($target) as $field) { $input[$field] = cp_input($_POST, $field, 500000); }
            $draft = Drafts::update($store, $key, $target, $input);
            $message = '下書きを保存しました。';
            if ($action === 'confirm') {
                if (!Targets::isApi($target)) { throw new RuntimeException('この連携先はAPIで送信しません。下書きをコピーして投稿してください。'); }
                if (!Store::ready($credentials, $target)) { throw new RuntimeException(Targets::label($target) . 'の接続設定を保存してください。'); }
                list($draft, $articles) = cp_draft($store, $key, $target);
                Drafts::validate($target, $draft, $articles);
                if (History::blocking($store->read('history'), $target, $draft['sids'])) {
                    throw new RuntimeException('この記事はこの連携先へ送信済み、または送信結果の確認待ちです。');
                }
                $image = (new Sender($store, $imageDirectory))->image($draft);
                $note = '';
                if ($target === 'bluesky') { list($attach, $note) = Bluesky::imagePlan($draft, $image); if (!$attach) { $image = null; } }
                $accounts = array('bluesky' => '@' . $credentials['bluesky']['handle'], 'mastodon' => $credentials['mastodon']['instance'],
                    'qiita' => 'Qiita（アクセストークンのアカウント）',
                    'zenn' => 'GitHub ' . $credentials['zenn']['repository'] . '（' . $credentials['zenn']['branch'] . '）→ Zenn ' . $credentials['zenn']['zenn_user']);
                $account = $accounts[$target];
                $confirm = array('kind' => 'send', 'target' => $target, 'draft' => $draft, 'account' => $account, 'image_note' => $note,
                    'url' => $target === 'zenn' ? 'https://zenn.dev/' . $credentials['zenn']['zenn_user'] . '/articles/' . $draft['slug'] : '',
                    'image' => $image ? array('name' => $image['name'], 'bytes' => strlen($image['bytes'])) : null,
                    'signed' => Confirm::create($store, array('kind' => 'send', 'target' => $target, 'key' => $key, 'hash' => Drafts::hash($draft)),
                        $_USER['uid'], $configHash($target)));
                $message = '下書きを保存しました。送信内容を確認して、送信ボタンを押してください。';
            }
        } elseif ($action === 'send') {
            $data = Confirm::verify($store, cp_input($_POST, 'confirmation', 20000), $_USER['uid'], $configHash);
            if ($data['kind'] !== 'send' || !isset($data['key'], $data['hash'])) { throw new RuntimeException('確認情報を確認してください。'); }
            $target = Targets::check($data['target']); $open = $data['key'];
            list($draft, $articles) = cp_draft($store, $data['key'], $target);
            if (!hash_equals($data['hash'], Drafts::hash($draft))) { throw new RuntimeException('確認後に下書きが変更されています。もう一度送信内容を確認してください。'); }
            cp_check_published($draft['sids']);
            $client = Targets::client($target, $credentials, new Http());
            $result = (new Sender($store, $imageDirectory))->send($target, $draft, $articles, $_USER['uid'], $client);
            $messages = array('qiita' => 'Qiitaに限定共有で作成しました。内容を確かめてから「公開の確認へ」で公開してください。',
                'zenn' => 'GitHubへコミットしました。Zennに非公開の記事として取り込まれます。Zennのダッシュボードで確かめてから「公開の確認へ」で公開してください。');
            $message = isset($messages[$target]) ? $messages[$target]
                : Targets::label($target) . 'へ送信しました。' . (!empty($result['image_note']) ? $result['image_note'] : '');
        } elseif ($action === 'publish_confirm') {
            $historyKey = cp_input($_POST, 'history_key', 400);
            $history = $store->read('history');
            $target = isset($history[$historyKey]['target']) ? $history[$historyKey]['target'] : '';
            if (!Targets::isTwoStep($target) || $history[$historyKey]['state'] !== 'sent' || empty($history[$historyKey]['private']) || !empty($history[$historyKey]['manual'])) {
                throw new RuntimeException('非公開で作成済みのQiita・Zennの記事を選択してください。');
            }
            if (!Store::ready($credentials, $target)) { throw new RuntimeException(Targets::label($target) . 'の接続設定を保存してください。'); }
            $confirm = array('kind' => 'publish', 'target' => $target, 'url' => $history[$historyKey]['url'],
                'signed' => Confirm::create($store, array('kind' => 'publish', 'target' => 'publish:' . $target, 'history_key' => $historyKey),
                    $_USER['uid'], $configHash('publish:' . $target)));
        } elseif ($action === 'publish') {
            $data = Confirm::verify($store, cp_input($_POST, 'confirmation', 20000), $_USER['uid'], $configHash);
            if ($data['kind'] !== 'publish' || !isset($data['history_key'], $data['target']) || strpos($data['target'], 'publish:') !== 0) {
                throw new RuntimeException('確認情報を確認してください。');
            }
            $target = substr($data['target'], 8);
            if (!Targets::isTwoStep($target)) { throw new RuntimeException('確認情報を確認してください。'); }
            $history = $store->read('history');
            if (isset($history[$data['history_key']]['sids'])) { cp_check_published($history[$data['history_key']]['sids']); }
            $result = (new Sender($store, $imageDirectory))->publish($data['history_key'], $target, Targets::client($target, $credentials, new Http()));
            $message = Targets::label($target) . 'の記事を公開しました。' . ($target === 'zenn' ? 'Zennへの反映に少し時間がかかります。' : '');
        } elseif ($action === 'mark_posted') {
            $key = cp_input($_POST, 'key', 300); $target = Targets::check(cp_input($_POST, 'target', 20)); $open = $key;
            if (Targets::isApi($target)) { throw new RuntimeException('APIで送る連携先は、送信結果の確認欄で記録してください。'); }
            list($draft) = cp_draft($store, $key, $target);
            History::markManual($store, $target, $draft['sids'], cp_input($_POST, 'post_url', 500), $_USER['uid'], $credentials);
            $message = Targets::label($target) . 'の投稿済みURLを記録しました。';
        } elseif ($action === 'reconcile') {
            $resolution = cp_input($_POST, 'resolution', 20);
            if ($resolution !== 'posted' && ($resolution !== 'retry' || cp_input($_POST, 'not_published', 1) !== '1')) {
                throw new RuntimeException('再試行を許可するには、投稿されていないことを確認してチェックしてください。');
            }
            History::reconcile($store, cp_input($_POST, 'history_key', 400), cp_input($_POST, 'post_url', 500), $resolution === 'retry', $credentials);
            $message = $resolution === 'retry' ? '再試行を許可しました。下書きから送信内容を確認し直してください。' : '公開済みのURLを記録しました。';
        } elseif ($action === 'delete_draft') {
            Drafts::delete($store, cp_input($_POST, 'key', 300));
            $message = '下書きを削除しました（送信履歴は残しています）。';
        } elseif ($action === 'settings') {
            $target = cp_input($_POST, 'target', 20);
            $input = array();
            foreach (array('handle', 'app_password', 'pds', 'instance', 'access_token', 'github_token', 'repository', 'branch', 'zenn_user') as $field) { $input[$field] = cp_input($_POST, $field, 1024); }
            $store->configure($target, $input);
            $message = Targets::label($target) . 'の接続設定を保存しました。空欄の認証情報は変更していません。';
        } elseif ($action === 'check') {
            $target = Targets::check(cp_input($_POST, 'target', 20));
            $client = Targets::client($target, $credentials, new Http());
            if ($target === 'bluesky') { $profile = $client->profile(); $message = 'Blueskyへ接続できました: @' . $profile['handle'] . ($profile['name'] !== '' ? '（' . $profile['name'] . '）' : ''); }
            elseif ($target === 'mastodon') { $account = $client->verify(); $message = 'Mastodonへ接続できました: @' . $account['acct']; }
            elseif ($target === 'zenn') { $repo = $client->verify(); $message = 'GitHubのリポジトリへ接続できました: ' . $repo['repository'] . '（' . ($repo['private'] ? '非公開' : '公開') . '、ブランチ ' . $credentials['zenn']['branch'] . '）'; }
            else { $user = $client->verify(); $message = 'Qiitaへ接続できました: ' . $user['id']; }
            $message .= '（投稿はしていません）。';
        } else { throw new RuntimeException('操作を選択してください。'); }
    }
} catch (Throwable $exception) {
    // Never show or log raw service responses, credentials or database details.
    $error = $exception instanceof RuntimeException ? $exception->getMessage() : '処理を完了できませんでした。設定とサーバーの状態を確認してください。';
}
try {
    if (!isset($store)) { throw new RuntimeException('Cross-Post用データフォルダを確認してください。'); }
    $credentials = $store->credentials();
    $recent = Articles::recent(isset($search) ? $search : '');
    $ready = array();
    foreach (Targets::API as $target) { $ready[$target] = Store::ready($credentials, $target); }
    $content = View::render(array('base' => $_CONF['site_admin_url'] . '/plugins/crosspost/index.php',
        'css' => $_CONF['site_admin_url'] . '/plugins/crosspost/style.css?v=20261130',
        'js' => $_CONF['site_admin_url'] . '/plugins/crosspost/crosspost.js?v=20261130',
        'token' => SEC_createToken(), 'message' => $message, 'error' => $error, 'search' => isset($search) ? $search : '',
        'selected' => $selected, 'recent' => $recent, 'drafts' => $store->read('drafts'), 'history' => $store->read('history'),
        'visible' => Store::visible($credentials), 'ready' => $ready, 'confirm' => $confirm, 'open' => $open));
} catch (Throwable $exception) {
    $content = '<p>Cross-Postを表示できません。データフォルダの権限と保存データを確認してください。</p>'
        . ($error !== '' ? '<p>' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . '</p>' : '');
}
echo COM_createHTMLDocument($content, array('pagetitle' => 'Cross-Post'));
