<?php
require_once dirname(__DIR__, 3) . '/lib-common.php';

// Root only. Shown inside Geeklog's configuration screen (Cross-Post, one tab per service) by settings-embedded.js.
if (empty($_USER['uid']) || (int) $_USER['uid'] < 2 || !SEC_inGroup('Root')) {
    http_response_code(403);
    echo COM_createHTMLDocument('<p>Cross-Postの接続設定にはRoot管理者のログインが必要です。</p>', array('pagetitle' => 'Cross-Post'));
    exit;
}
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
$embedded = isset($_GET['embedded']) && $_GET['embedded'] === '1';
if (!$embedded) {
    header('Location: ' . $_CONF['site_admin_url'] . '/configuration.php#crosspost', true, 303);
    exit;
}
require_once $_CONF['path'] . 'plugins/crosspost/classes/Core.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/Drafts.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/Targets.php';
require_once $_CONF['path'] . 'plugins/crosspost/classes/View.php';

use Happa\CrossPost\Store;
use Happa\CrossPost\Http;
use Happa\CrossPost\Targets;
use Happa\CrossPost\View;

function cp_settings_input($key, $max = 1024)
{
    if (!isset($_POST[$key])) { return ''; }
    if (!is_string($_POST[$key]) || strlen($_POST[$key]) > $max) { throw new RuntimeException('入力値の形式または長さを確認してください。'); }
    return $_POST[$key];
}

$target = isset($_GET['target']) && is_string($_GET['target']) ? $_GET['target'] : '';
$message = ''; $error = '';
try {
    if (!isset(View::SETTINGS[$target])) { throw new RuntimeException('連携先を選択してください。'); }
    $store = new Store(Store::privateDirectory($_CONF['path_data'], $_CONF['path_html']));
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Fail closed without Geeklog's reauthentication form, which would serialize entered secrets into HTML.
        if (!SECINT_checkToken()) { throw new RuntimeException('セキュリティトークンが期限切れです。ページを再読み込みしてください。'); }
        if (cp_settings_input('target', 20) !== $target) { throw new RuntimeException('連携先を確認してください。'); }
        $action = cp_settings_input('action', 20);
        if ($action === 'settings') {
            $input = array();
            foreach (array_keys(View::SETTINGS[$target][1]) as $field) { $input[$field] = cp_settings_input($field); }
            $store->configure($target, $input);
            $message = Targets::label($target) . 'の接続設定を保存しました。空欄の認証情報は変更していません。';
        } elseif ($action === 'check') {
            $credentials = $store->credentials();
            $client = Targets::client($target, $credentials, new Http());
            if ($target === 'bluesky') { $profile = $client->profile(); $message = 'Blueskyへ接続できました: @' . $profile['handle'] . ($profile['name'] !== '' ? '（' . $profile['name'] . '）' : ''); }
            elseif ($target === 'mastodon') { $account = $client->verify(); $message = 'Mastodonへ接続できました: @' . $account['acct']; }
            elseif ($target === 'zenn') { $repo = $client->verify(); $message = 'GitHubのリポジトリへ接続できました: ' . $repo['repository'] . '（' . ($repo['private'] ? '非公開' : '公開') . '、ブランチ ' . $credentials['zenn']['branch'] . '）'; }
            else { $user = $client->verify(); $message = 'Qiitaへ接続できました: ' . $user['id']; }
            $message .= '（投稿はしていません）。';
        } else { throw new RuntimeException('操作を選択してください。'); }
    }
} catch (Throwable $exception) {
    // Never show raw service responses or credentials.
    $error = $exception instanceof RuntimeException ? $exception->getMessage() : '処理を完了できませんでした。設定とサーバーの状態を確認してください。';
}
try {
    if (!isset($store)) { throw new RuntimeException($error !== '' ? $error : 'Cross-Post用データフォルダを確認してください。'); }
    $credentials = $store->credentials();
    $content = View::settingsPage(array('target' => $target, 'token' => SEC_createToken(), 'message' => $message, 'error' => $error,
        'base' => $_CONF['site_admin_url'] . '/plugins/crosspost/settings.php?embedded=1&target=' . rawurlencode($target),
        'css' => $_CONF['site_admin_url'] . '/plugins/crosspost/settings-native.css?v=20261204',
        'visible' => Store::visible($credentials), 'ready' => Store::ready($credentials, $target)));
} catch (Throwable $exception) {
    $content = '<main class="cp-shell"><p role="alert">' . htmlspecialchars($exception instanceof RuntimeException ? $exception->getMessage() : '接続設定を表示できません。', ENT_QUOTES, 'UTF-8') . '</p></main>';
}
echo '<!doctype html><html lang="ja"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>Cross-Postの接続設定</title></head><body>' . $content . '</body></html>';
