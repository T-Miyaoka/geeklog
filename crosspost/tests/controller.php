<?php
// Run from the repository root: php -n crosspost/tests/controller.php
// Runs the real admin controller against an isolated Geeklog bootstrap fixture (no database, no network).
$base = dirname(__DIR__);
$output = getenv('CROSSPOST_TEST_DIR') ?: sys_get_temp_dir() . '/crosspost-tests';
$fixture = $output . '/controller-' . bin2hex(random_bytes(4));
foreach (array('/public_html/admin/plugins/crosspost', '/public_html/images/articles', '/plugins/crosspost/classes', '/data') as $path) { mkdir($fixture . $path, 0750, true); }
foreach (array('index.php', 'settings.php') as $page) { copy($base . '/public_html/admin/plugins/crosspost/' . $page, $fixture . '/public_html/admin/plugins/crosspost/' . $page); }
copy(__DIR__ . '/bootstrap-fixture.php', $fixture . '/public_html/lib-common.php');
foreach (glob($base . '/plugins/crosspost/classes/*.php') as $file) { copy($file, $fixture . '/plugins/crosspost/classes/' . basename($file)); }
file_put_contents($fixture . '/public_html/images/articles/devblog-1-test_ja_1.png',
    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$data = $fixture . '/data/crosspost';
$count = 0;
function run($case, ?array $post, $page = 'index.php', array $get = array())
{
    global $fixture;
    putenv('CROSSPOST_CASE=' . $case);
    putenv('CROSSPOST_POST=' . ($post === null ? '' : json_encode($post)));
    putenv('CROSSPOST_GET=' . json_encode($get));
    $process = proc_open(array(PHP_BINARY, '-n', $fixture . '/public_html/admin/plugins/crosspost/' . $page),
        array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    fclose($pipes[0]); $html = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]); $exit = proc_close($process);
    if ($exit !== 0 || $errors !== '') { fwrite(STDERR, "FAIL: $case exited $exit: $errors\n"); exit(1); }
    return $html;
}
function expect($condition, $label) { global $count; if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } $count++; echo "PASS: $label\n"; }
function history() { global $data; return is_file($data . '/history.json') ? json_decode(file_get_contents($data . '/history.json'), true) : array(); }
$token = array('_glsectoken' => 'fixture-csrf');

$html = run('anonymous', null);
expect(strpos($html, 'Root管理者のログインが必要') !== false && !is_dir($data), 'Non-Root is refused before the data folder is touched');
$html = run('get', null);
expect(strpos($html, 'Cross-Post（外部連携）') !== false && strpos($html, 'devblog-1-test_en') !== false && strpos($html, '下書きはまだありません') !== false, 'Admin page lists published blog articles');
$secrets = array('action' => 'settings', 'target' => 'bluesky', 'handle' => 'dev.bsky.social', 'app_password' => 'fixture-app-password', 'pds' => '') + $token;
$embed = array('embedded' => '1', 'target' => 'bluesky');
expect(strpos($html, 'configuration.php#crosspost') !== false && strpos($html, 'name="app_password"') === false, 'Settings moved out of the main page (link to the configuration)');
$html = run('settings_old_action', $secrets);
expect(strpos($html, '操作を選択してください') !== false && !is_file($data . '/credentials.json'), 'Main page no longer saves settings');
$html = run('csrf', $secrets, 'settings.php', $embed);
expect(strpos($html, 'セキュリティトークンが期限切れ') !== false && !is_file($data . '/credentials.json'), 'Invalid CSRF token saves nothing');
$html = run('settings_get', null, 'settings.php', $embed);
expect(strpos($html, 'class="cp-shell cp-settings-shell"') !== false && strpos($html, 'name="app_password"') !== false && strpos($html, 'name="access_token"') === false
    && strpos($html, '<html') !== false && strpos($html, 'Happa') === false, 'Embedded settings page shows only the selected service');
$html = run('settings_mismatch', array('target' => 'qiita') + $secrets, 'settings.php', $embed);
expect(strpos($html, '連携先を確認してください') !== false && !is_file($data . '/credentials.json'), 'Posted service must match the panel');
$html = run('settings', $secrets, 'settings.php', $embed);
expect(strpos($html, '接続設定を保存しました') !== false && strpos($html, 'fixture-app-password') === false && strpos($html, 'placeholder="••••••••"') !== false
    && strpos(file_get_contents($data . '/credentials.json'), 'fixture-app-password') !== false, 'Settings saved, secret not echoed');
$html = run('settings_zenn', array('action' => 'settings', 'target' => 'zenn', 'repository' => 'T-Miyaoka/zenn-articles', 'branch' => '', 'zenn_user' => 'happa', 'github_token' => 'fixture-gh-token') + $token,
    'settings.php', array('embedded' => '1', 'target' => 'zenn'));
expect(strpos($html, 'Zennの接続設定を保存しました') !== false && strpos($html, 'fixture-gh-token') === false && strpos($html, 'value="main"') !== false, 'Zenn settings saved from its tab');
$html = run('settings_unknown', null, 'settings.php', array('embedded' => '1', 'target' => 'x'));
expect(strpos($html, '連携先を選択してください') !== false, 'Unknown service refused');
$html = run('settings_standalone', null, 'settings.php', array());
expect(strpos($html, 'cp-settings-shell') === false, 'Standalone settings page only redirects to the configuration');
$html = run('check_missing', array('action' => 'check', 'target' => 'qiita') + $token, 'settings.php', array('embedded' => '1', 'target' => 'qiita'));
expect(strpos($html, 'Qiitaのアクセストークンを保存してください') !== false, 'Connection check without settings stops before any request');
$html = run('drafts', array('action' => 'create_drafts', 'sid' => 'devblog-1-test_ja', 'second_sid' => '', 'pair' => '1') + $token);
$drafts = json_decode(file_get_contents($data . '/drafts.json'), true);
$key = 'devblog-1-test_en+devblog-1-test_ja';
expect(isset($drafts[$key]['targets']['bluesky']) && strpos($html, '下書きを作りました') !== false && count($drafts[$key]['targets']) === 6, 'Drafts created for the ja/en pair and all six targets');
expect(strpos($drafts[$key]['targets']['qiita']['body'], 'テストの記事です。') !== false && strpos($drafts[$key]['targets']['qiita']['body'], 'これから開発したい') === false, 'Description skips the plan notice');
$html = run('drafts_again', array('action' => 'create_drafts', 'sid' => 'devblog-1-test_en', 'second_sid' => 'devblog-1-test_ja') + $token);
expect(strpos($html, '下書きは既にあります') !== false, 'Existing drafts are not overwritten');
$bluesky = $drafts[$key]['targets']['bluesky'];
$html = run('confirm', array('action' => 'confirm', 'key' => $key, 'target' => 'bluesky', 'text' => $bluesky['text'] . "\r\n", 'alt' => '代替テキスト', 'use_image' => '1') + $token);
expect(strpos($html, 'Blueskyへ送信する') !== false && strpos($html, '@dev.bsky.social') !== false && strpos($html, '代替テキスト') !== false && history() === array(), 'Confirmation shows the exact content and sends nothing');
preg_match('/name="confirmation" value="([^"]+)"/', $html, $m);
$signed = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
$html = run('mastodon_confirm', array('action' => 'confirm', 'key' => $key, 'target' => 'mastodon', 'text' => 'x', 'alt' => '', 'use_image' => '') + $token);
expect(strpos($html, 'Mastodonの接続設定を保存してください') !== false, 'Target without settings cannot be confirmed');
$html = run('tamper', array('action' => 'send', 'confirmation' => 'X' . $signed) + $token);
expect(strpos($html, '確認情報が変更されています') !== false && history() === array(), 'Tampered confirmation rejected');
$changed = $drafts = json_decode(file_get_contents($data . '/drafts.json'), true);
$changed[$key]['targets']['bluesky']['text'] .= ' edited';
file_put_contents($data . '/drafts.json', json_encode($changed));
$html = run('changed', array('action' => 'send', 'confirmation' => $signed) + $token);
expect(strpos($html, '確認後に下書きが変更されています') !== false && history() === array(), 'Draft changed after confirmation is not sent');
file_put_contents($data . '/drafts.json', json_encode($drafts));
$html = run('send_without_curl', array('action' => 'send', 'confirmation' => $signed) + $token);
$entry = history()['bluesky:devblog-1-test_en+devblog-1-test_ja'];
expect(strpos($html, 'cURL拡張') !== false && $entry['state'] === 'failed', 'Send reaches the transport only after confirmation (no cURL here: recorded as failed, nothing sent)');
$html = run('mark_api', array('action' => 'mark_posted', 'key' => $key, 'target' => 'zenn', 'post_url' => 'https://zenn.dev/happa/articles/test') + $token);
expect(strpos($html, 'APIで送る連携先は') !== false, 'Zenn (GitHub integration) is not recorded by hand');
$html = run('mark_bad', array('action' => 'mark_posted', 'key' => $key, 'target' => 'itch', 'post_url' => 'https://example.com/x') + $token);
expect(strpos($html, 'itch.io devlogの投稿URLを確認してください') !== false, 'Manual URL is checked');
$html = run('mark', array('action' => 'mark_posted', 'key' => $key, 'target' => 'itch', 'post_url' => 'https://happa.itch.io/ashwind-chronicle/devlog/1/test') + $token);
expect(strpos($html, 'itch.io devlogの投稿済みURLを記録しました') !== false && history()['itch:devblog-1-test_en']['state'] === 'sent', 'Draft-only target recorded as posted');
$html = run('reconcile_unchecked', array('action' => 'reconcile', 'history_key' => 'itch:devblog-1-test_en', 'resolution' => 'retry') + $token);
expect(strpos($html, '投稿されていないことを確認してチェック') !== false, 'Allowing a retry needs the confirmation checkbox');
$html = run('delete', array('action' => 'delete_draft', 'key' => $key) + $token);
expect(strpos($html, '下書きを削除しました') !== false && count(history()) === 2, 'Deleting drafts keeps the history');

// Technical blog (Tech_ja): no ja/en pair, no itch.io/Reddit, full Markdown for Qiita/Zenn.
$html = run('tech_mixed', array('action' => 'create_drafts', 'sid' => 'tech-1-alloc_ja', 'second_sid' => 'devblog-1-test_en') + $token);
expect(strpos($html, '技術ブログの記事は1件だけで選んでください') !== false, 'A technical article cannot be paired with a blog article');
$html = run('tech', array('action' => 'create_drafts', 'sid' => 'tech-1-alloc_ja', 'second_sid' => '', 'pair' => '1') + $token);
$drafts = json_decode(file_get_contents($data . '/drafts.json'), true);
$tech = $drafts['tech-1-alloc_ja'];
expect(array_keys($tech['targets']) === array('bluesky', 'mastodon', 'qiita', 'zenn') && !isset($tech['articles']['tech-1-alloc_ja']['markdown'])
    && strpos($tech['targets']['qiita']['body'], "```csharp\nSpan<int> s;\n```") !== false, 'Tech drafts: pair checkbox ignored, full Markdown for Qiita');
expect(strpos($html, '対象外</span>') === false && strpos($html, 'value="mark_posted"') === false && strpos($html, '［技術］C# の確保を減らす') !== false && strpos($html, '手順とコードを中心に再構成してください') !== false, 'itch.io and Reddit are not shown for a technical article');

// The importer hook (functions.inc), loaded the way Geeklog loads an enabled plugin.
mkdir($fixture . '/plugins/crosspost/language', 0750, true);
foreach (array('functions.inc', 'config.php', 'install_defaults.php', 'configuration-panel.php', 'language/japanese_utf-8.php', 'language/english.php') as $file) { copy($base . '/plugins/crosspost/' . $file, $fixture . '/plugins/crosspost/' . $file); }
file_put_contents($fixture . '/public_html/hook.php', '<?php require __DIR__ . "/lib-common.php"; $_CONF["language"] = "japanese_utf-8";'
    . ' define("HAPPA_ARTICLE_LIBRARY_ONLY", true); require ' . var_export($base . '/../happa-article-inbox/run-import.php', true) . ';'
    . ' $items = array(array("sid"=>"devblog-1-test_ja","publish"=>true),array("sid"=>"devblog-1-test_en","publish"=>true),array("sid"=>"hidden","publish"=>false));'
    . ' $disabled = importerCreateCrosspostDrafts($items);'
    . ' require $_CONF["path"] . "plugins/crosspost/functions.inc";'
    . ' $imported = importerCreateCrosspostDrafts($items);'
    . ' echo json_encode(array(crosspost_create_drafts_for_articles(array("devblog-1-test_ja", "devblog-1-test_en", "bad sid", "devblog-9-missing_ja")),'
    . ' crosspost_create_drafts_for_articles(array("devblog-1-test_en")), plugin_getadminoption_crosspost(), plugin_chkVersion_crosspost(),'
    . ' $LANG_confignames["crosspost"]["settings_zenn"], $LANG_tab["crosspost"], plugin_getheadercode_crosspost(),'
    . ' $disabled, $imported, importerCreateCrosspostDrafts(array($items[2]))));');
putenv('CROSSPOST_CASE=hook'); putenv('CROSSPOST_POST=');
$process = proc_open(array(PHP_BINARY, '-n', $fixture . '/public_html/hook.php'), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
$out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($process);
$hook = json_decode($out, true);
expect($hook[7]['state'] === 'unavailable' && $hook[9]['state'] === 'no_published_articles', 'Missing plugin and unpublished packages are skipped');
expect($hook[8]['state'] === 'completed' && $hook[8]['created'] === array($key) && !$hook[8]['failed_sids'], 'Importer creates the published pair only');
expect($err === '' && $hook[0]['skipped'] === array($key) && isset($hook[0]['errors']['bad sid'], $hook[0]['errors']['devblog-9-missing_ja']), 'Importer hook preserves the pair drafts and reports bad SIDs');
expect($hook[1]['created'] === array() && $hook[1]['skipped'] === array('devblog-1-test_en'), 'Importer hook never overwrites drafts');
expect($hook[2] === array('外部連携', 'https://www.happa.bz/admin/plugins/crosspost/index.php', '') && $hook[3] === '1.0.0' && count(history()) === 2, 'Admin menu entry; the hook sends nothing');
expect(strpos($hook[4], 'class="cp-settings-panel"') !== false && strpos($hook[4], 'settings.php?embedded=1&amp;target=zenn') !== false && strpos($hook[4], '<iframe') === false
    && array_keys($hook[5]) === array('tab_bluesky', 'tab_mastodon', 'tab_qiita', 'tab_zenn') && $hook[6] === '', 'Configuration entry: one tab per service; no script outside the configuration screen');
echo "TOTAL: $count controller checks passed; no network requests\n";
