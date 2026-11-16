<?php
/**
 * 管理画面：Ashwind Chronicle のアクティベーション用テストトークン（MyShop の管理権限 myshop.admin が要る。MyShop の管理画面と同じ）。
 * https://www.happa.bz/admin/plugins/myshop/activation-test-tokens.php
 * 払い出したトークンはこの画面に一度だけ表示する（保存するのは SHA-256 だけ）。
 */
require_once '../../../lib-common.php';
// functions.inc (loaded by lib-common) already includes it; requiring it again by another spelling of the path would redeclare it.
if (!function_exists('MyShop_test_token_table')) require_once $_CONF['path'] . 'plugins/myshop/activation-test-tokens.inc';

if (empty($_USER['uid']) || (int) $_USER['uid'] < 2 || !SEC_hasRights('myshop.admin')) {
    COM_accessLog('Access denied to MyShop activation test tokens for uid ' . (int) ($_USER['uid'] ?? 0));
    COM_output(COM_createHTMLDocument(COM_showMessageText($MESSAGE[29], $MESSAGE[30]), array('pagetitle' => $MESSAGE[30])));
    exit;
}

function myshop_tt_h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function myshop_tt_time($utc)
{
    if ($utc === null || $utc === '') return '—';
    $time = new DateTime($utc, new DateTimeZone('UTC'));
    $time->setTimezone(new DateTimeZone('Asia/Tokyo'));
    return $time->format('Y-m-d H:i');
}

$table = MyShop_test_token_table();
$db = function ($sql) {
    $result = DB_query($sql, 1);
    if ($result === false || DB_error()) {
        COM_errorLog('MyShop activation test tokens: SQL failed: ' . substr(strtok($sql, "\n"), 0, 120) . ' / ' . DB_error());
        return false;
    }
    // SHOW (columns of the table) also returns rows; treating it as a write made every later visit re-add the columns and fail.
    if (!preg_match('/^\s*(SELECT|SHOW)\b/i', $sql)) return true;
    $rows = array();
    while ($row = DB_fetchArray($result, false)) $rows[] = $row;
    return $rows;
};
$escape = function ($value) { return DB_escapeString($value); };

$message = '';
$error = '';
$issuedToken = '';
$issuedLabel = '';
$issuedTier = 0;
$tableReady = $db(MyShop_test_token_create_sql($table)) !== false;
if ($tableReady) {
    $columns = $db("SHOW COLUMNS FROM {$table}");
    if (!is_array($columns)) $tableReady = false;
    foreach ($tableReady ? MyShop_test_token_upgrade_sql($table, array_column($columns, 'Field')) : array() as $alter) {
        if ($db($alter) === false) $tableReady = false;
    }
}
if (!$tableReady) $error = 'テスト用トークンの表を作れませんでした（エラーログを確認してください）。';
$supportTable = $_TABLES['myshop_support_token'];
$tierLabels = array(1 => 'ライト', 2 => 'スタンダード', 3 => 'プラス', 4 => 'スポンサー');

if ($tableReady && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!SEC_checkToken()) throw new RuntimeException('セキュリティトークンが期限切れです。ページを再読み込みしてください。');
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'issue') {
            $days = filter_var($_POST['days'] ?? '', FILTER_VALIDATE_INT);
            $issuedLabel = MyShop_test_token_validate($_POST['label'] ?? '', $days === false ? 0 : $days);
            $commentTier = !empty($_POST['allow_comment']) ? filter_var($_POST['comment_tier'] ?? '', FILTER_VALIDATE_INT) : 0;
            if ($commentTier === false || ($commentTier !== 0 && !isset($tierLabels[$commentTier]))) throw new InvalidArgumentException('応援コメントのプランを選んでください。');
            $issuedToken = MyShop_test_token_issue($db, $escape, $table, $issuedLabel, $days, (int) $_USER['uid'], time(), $commentTier, $supportTable);
            $issuedTier = $commentTier;
            COM_errorLog('MyShop activation test token issued by uid ' . (int) $_USER['uid'] . ' (' . $issuedLabel . ', ' . $days . ' days, comment tier ' . $commentTier . ')');
        } elseif ($action === 'revoke') {
            $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
            if ($id === false || $id < 1 || !MyShop_test_token_revoke($db, $table, $id, $supportTable)) throw new RuntimeException('失効できませんでした。');
            COM_errorLog('MyShop activation test token ' . $id . ' revoked by uid ' . (int) $_USER['uid']);
            $message = 'テスト用トークンを失効させました。以後の有効化と応援コメントの投稿には使えず、投稿済みのコメントも表示されなくなります。すでに有効化した PC は有効のままです。';
        } else {
            throw new RuntimeException('不明な操作です。');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        COM_errorLog('MyShop activation test tokens: ' . $e->getMessage());
        $error = $e->getMessage();
    }
}

$token = SEC_createToken();
$self = myshop_tt_h($_CONF['site_admin_url'] . '/plugins/myshop/activation-test-tokens.php');
$hidden = '<input type="hidden" name="' . CSRF_TOKEN . '" value="' . myshop_tt_h($token) . '">';
$now = time();

$content = '<style>
.mstt{max-width:960px;margin:0 auto 32px;font-size:14px;line-height:1.7}
.mstt h2{font-size:20px;font-weight:normal;margin:8px 0 12px}
.mstt h3{font-size:16px;font-weight:normal;margin:24px 0 8px}
.mstt .note{color:#555;margin:0 0 12px}
.mstt .box{border:1px solid #ccc;border-radius:6px;padding:14px 16px;margin:0 0 16px;background:#fafafa}
.mstt .ok{border-color:#7a9;background:#eef7f1}.mstt .ng{border-color:#c88;background:#fbeeee}
.mstt label{display:inline-block;margin:0 16px 8px 0}
.mstt input[type=text]{width:320px;max-width:100%}.mstt input[type=number]{width:80px}
.mstt .token{font-family:Consolas,monospace;font-size:16px;padding:8px 10px;background:#fff;border:1px solid #bbb;display:inline-block;word-break:break-all;user-select:all}
.mstt table{border-collapse:collapse;width:100%}.mstt th,.mstt td{border-bottom:1px solid #ddd;padding:6px 8px;text-align:left;vertical-align:top}
.mstt th{font-weight:normal;color:#555;background:#f3f3f3}
.mstt .state-active{color:#276}.mstt .state-revoked,.mstt .state-expired{color:#999}
</style><div class="mstt">';
$content .= '<h2>アクティベーション用テストトークン</h2>';
$content .= '<p class="note">Ashwind Chronicle の 364 日目のアクティベーションを確かめるためのトークンを払い出します。形は PayPal 支援で発行される支援トークンと同じで、ゲームでそのまま使えます。'
    . '「応援コメントの投稿も許可する」を選ぶと、ホームページの応援コメント欄にも投稿できます。テスト用トークンで投稿したコメントは MyShop の管理者にだけ「テスト」と付けて表示され、一般の訪問者には表示されません。'
    . '有効期限を過ぎるか失効させると、それ以降の有効化と投稿には使えません（すでに有効化した PC は有効のままです。失効させると投稿済みのコメントも表示されなくなります）。</p>';
if ($error !== '') $content .= '<div class="box ng">' . myshop_tt_h($error) . '</div>';
if ($message !== '') $content .= '<div class="box ok">' . myshop_tt_h($message) . '</div>';
if ($issuedToken !== '') {
    $content .= '<div class="box ok"><p>テスト用トークンを払い出しました（' . myshop_tt_h($issuedLabel) . ($issuedTier > 0 ? '、応援コメント可・' . myshop_tt_h($tierLabels[$issuedTier]) : '') . '）。このトークンは今回だけ表示されます。コピーして安全な場所に保存してください。</p>'
        . '<p><span class="token" id="mstt-token">' . myshop_tt_h($issuedToken) . '</span> '
        . '<button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById(\'mstt-token\').textContent).then(function(){this.textContent=\'コピーしました\'}.bind(this))">コピー</button></p></div>';
}
$content .= '<h3>払い出す</h3><form method="post" action="' . $self . '" class="box">' . $hidden
    . '<input type="hidden" name="action" value="issue">'
    . '<label>用途（ラベル） <input type="text" name="label" maxlength="' . MYSHOP_TEST_TOKEN_LABEL_MAX . '" required placeholder="例：console での有効化の確認"></label>'
    . '<label>有効日数 <input type="number" name="days" min="1" max="' . MYSHOP_TEST_TOKEN_MAX_DAYS . '" value="30" required> 日</label><br>'
    . '<label><input type="checkbox" name="allow_comment" value="1"> 応援コメントの投稿も許可する（管理者にだけ表示）</label>'
    . '<label>表示の装飾のプラン <select name="comment_tier">' . implode('', array_map(function ($tier) use ($tierLabels) {
        return '<option value="' . $tier . '"' . ($tier === 2 ? ' selected' : '') . '>' . myshop_tt_h($tierLabels[$tier]) . '</option>';
    }, array_keys($tierLabels))) . '</select></label><br>'
    . '<button type="submit">テスト用トークンを払い出す</button></form>';

$rows = $tableReady ? MyShop_test_token_list($db, $table) : array();
$content .= '<h3>払い出したトークン（新しい順、最大 50 件）</h3>';
if (count($rows) === 0) {
    $content .= '<p class="note">まだありません。</p>';
} else {
    $content .= '<table><tr><th>No.</th><th>用途</th><th>払い出し</th><th>有効期限</th><th>最後の有効化</th><th>応援コメント</th><th>状態</th><th></th></tr>';
    $labels = array('active' => '有効', 'expired' => '期限切れ', 'revoked' => '失効');
    foreach ($rows as $row) {
        $state = MyShop_test_token_state($row, $now);
        $content .= '<tr><td>' . (int) $row['test_token_id'] . '</td><td>' . myshop_tt_h($row['label']) . '</td>'
            . '<td>' . myshop_tt_h(myshop_tt_time($row['issued_at'])) . '<br><small>uid ' . (int) $row['issued_by'] . '</small></td>'
            . '<td>' . myshop_tt_h(myshop_tt_time($row['expires_at'])) . '</td>'
            . '<td>' . myshop_tt_h(myshop_tt_time($row['last_used_at'])) . '</td>'
            . '<td>' . ((int) $row['comment_tier'] > 0 ? '可（' . myshop_tt_h($tierLabels[(int) $row['comment_tier']] ?? '') . '）' : '—') . '</td>'
            . '<td class="state-' . $state . '">' . $labels[$state] . '</td><td>';
        if ($state === 'active') {
            $content .= '<form method="post" action="' . $self . '" onsubmit="return confirm(\'このテスト用トークンを失効させますか？\')">' . $hidden
                . '<input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="' . (int) $row['test_token_id'] . '">'
                . '<button type="submit">失効</button></form>';
        }
        $content .= '</td></tr>';
    }
    $content .= '</table><p class="note">時刻は日本時間。</p>';
}
$content .= '</div>';
COM_output(COM_createHTMLDocument($content, array('pagetitle' => 'アクティベーション用テストトークン')));
