<?php
// +---------------------------------------------------------------------------+
// | MyShop Plugin                                                             |
// +---------------------------------------------------------------------------+
// | geeklog/plugins/myshop/functions.inc                                      |
// +---------------------------------------------------------------------------+
// | Copyright (C) 2019 MeYan                                                  |
// +---------------------------------------------------------------------------+
// | This program is free software; you can redistribute it and/or             |
// | modify it under the terms of the GNU General Public License               |
// | as published by the Free Software Foundation; either version 2            |
// | of the License, or (at your option) any later version.                    |
// |                                                                           |
// | This program is distributed in the hope that it will be useful,           |
// | but WITHOUT ANY WARRANTY; without even the implied warranty of            |
// | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the             |
// | GNU General Public License for more details.                              |
// |                                                                           |
// | You should have received a copy of the GNU General Public License         |
// | along with this program; if not, write to the Free Software Foundation,   |
// | Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.           |
// +---------------------------------------------------------------------------+
if (stripos($_SERVER['PHP_SELF'], basename(__FILE__)) !== false) {
    die ('This file can not be used on its own.');
}
require_once dirname(__FILE__) . '/config.php';
require_once dirname(__FILE__) . '/activation-test-tokens.inc';
require_once dirname(__FILE__) . '/supporter-wall.inc';

// Language file Include
$myshopLanguages = array('ja' => 'japanese_utf-8', 'en' => 'english_utf-8');

function MyShop_browser_language($acceptLanguage) {
    $bestLanguage = 'en';
    $bestQuality = -1.0;
    $position = 0;
    $bestPosition = PHP_INT_MAX;

    foreach (explode(',', (string) $acceptLanguage) as $item) {
        $parts = array_map('trim', explode(';', $item));
        $tag = strtolower($parts[0]);
        $quality = 1.0;
        foreach (array_slice($parts, 1) as $parameter) {
            if (preg_match('/^q=([01](?:\.\d{1,3})?)$/i', $parameter, $matches)) {
                $quality = (float) $matches[1];
                break;
            }
        }
        if ($quality <= 0.0 || $tag === '') {
            $position++;
            continue;
        }

        $candidate = preg_match('/^ja(?:-|$)/', $tag) ? 'ja' : 'en';
        if ($quality > $bestQuality || ($quality === $bestQuality && $position < $bestPosition)) {
            $bestLanguage = $candidate;
            $bestQuality = $quality;
            $bestPosition = $position;
        }
        $position++;
    }

    return $bestLanguage;
}

$geeklogLanguage = function_exists('COM_getLanguage') ? strtolower(COM_getLanguage()) : '';
$selectedMyShopLanguage = strpos($geeklogLanguage, 'japanese') === 0 ? 'ja' : 'en';
$language = $myshopLanguages[$selectedMyShopLanguage];
$GLOBALS['MYSHOP_DISPLAY_LANGUAGE'] = $selectedMyShopLanguage;
$GLOBALS['MYSHOP_DISPLAY_CURRENCY'] = $selectedMyShopLanguage === 'ja' ? 'JPY' : 'USD';
$langfile = $_CONF['path'] . 'plugins/myshop/language/' . $language . '.php';
if (!file_exists($langfile)) {
    $langfile = $_CONF['path'] . 'plugins/myshop/language/english.php';
}
include_once $langfile;

// +---------------------------------------------------------------------------+
// | Geeklog Plugin API Implementation                                         |
// +---------------------------------------------------------------------------+
/**
* Return the version for this plugin
*
* @return string VersionNo
*/
function plugin_chkVersion_myshop() {
    global $_MYSHOP_CONF;
    return $_MYSHOP_CONF['pi_version'];
}

/**
* Upgrade the plugin
*
* @return boolean true (= success)
*/
function plugin_upgrade_myshop() {
    global $_TABLES, $_MYSHOP_CONF;

    $sql = "UPDATE {$_TABLES['plugins']} SET "
    . "pi_version = '{$_MYSHOP_CONF['pi_version']}',"
    . "pi_gl_version = '{$_MYSHOP_CONF['pi_gl_version']}' "
    . "WHERE pi_name = '{$_MYSHOP_CONF['pi_name']}'";
    DB_query($sql);

    return True;
}

/**
* Automatic uninstall function for plugins
*
* @return array
*/
function plugin_autouninstall_myshop() {
    global $_MYSHOP_CONF;

    return array(
        'groups'    => array('MyShop Admin'),
        'features'  => array('myshop.admin'),
        'tables'    => array('myshop_config', 'myshop_product', 'myshop_order', 'myshop_support_token', 'myshop_support_comment')
    );
}

/**
* This will put an option for the plugin in the command and control block on
* moderation.php
*
* @return   array   Array containing (plugin name, admin url, url of plugin icon)
*/
function plugin_cclabel_myshop() {
    global $_CONF, $_MYSHOP_CONF;
    
    $pi_display_name = $_MYSHOP_CONF['pi_display_name'];
    $admin_url       = $_CONF['site_admin_url'] . '/plugins/myshop/index.php';
    $icon_url        = $_CONF['site_url'] . '/myshop/images/myshop.png';

    return array($pi_display_name, $admin_url, $icon_url);
}

/**
* Returns the administrative option for this plugin
*
* @return   array   Array containing (plugin name, plugin admin url, # of items
*                   in plugin or '')
*/
function plugin_getadminoption_myshop() {
    global $_CONF, $_MYSHOP_CONF;

    if (SEC_hasRights('myshop.admin')){
        $pi_display_name = $_MYSHOP_CONF['pi_display_name'];
        $admin_url       = $_CONF['site_admin_url'] . '/plugins/myshop/index.php';
        $num_items       = "";

        $language = (strpos((string) $_CONF['language'], 'japanese') === 0) ? 'ja' : 'en';
        return array(
            array($pi_display_name, $admin_url, $num_items),
            array(
                $language === 'ja' ? 'ヘッダーメニュー管理' : 'Header Menu',
                $_CONF['site_admin_url'] . '/plugins/myshop/menu.php',
                ''
            ),
            array(
                $language === 'ja' ? 'アクティベーション用テストトークン' : 'Activation Test Tokens',
                $_CONF['site_admin_url'] . '/plugins/myshop/activation-test-tokens.php',
                ''
            ),
        );
    }
}

/**
 * Returns the items for this plugin that should appear on the main menu
 * NOTE: this MUST return the url/value pairs in the following format
 * $<arrayname>[<label>] = <url>
 */
function plugin_getmenuitems_myshop() {
    global $_CONF;
    $menuitems[MyShop_str('menu_label')] = $_CONF['site_url'] . '/myshop/index.php';
    return $menuitems;
}

function plugin_getheadercode_myshop() {
   global $_CONF, $_SCRIPTS;
   $_SCRIPTS->setCSSFile('myshop', '/myshop/style-20261116-1.css', false);
}

/** Display supporter messages beneath the homepage concept block. */
function plugin_centerblock_myshop($where = 1, $page = 1, $topic = '') {
    if ((int) $where !== 1 || (int) $page !== 1 || $topic !== '') {
        return '';
    }
    return MyShop_supporter_messages_html();
}

// -------------------------------------------------------------------------------------------------------------- //
// MyShop Functions                                                                                               //
// -------------------------------------------------------------------------------------------------------------- //

/*'-------------------------------------------------------------------------------------------------------------------------------------------
' MyShop_str
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_str($str) {
    global $LANG_MYSHOP;
    return isset($LANG_MYSHOP[$str]) ? $LANG_MYSHOP[$str] : '(undefined)';
}

function MyShop_language_switcher() {
    return '<nav class="myshop-language" aria-label="Language"><a href="?myshop_lang=ja" lang="ja">日本語</a> | <a href="?myshop_lang=en" lang="en">English</a></nav>';
}

function MyShop_currency($currency) {
    return in_array($currency, array('JPY', 'USD'), true) ? $currency : 'JPY';
}

function MyShop_display_currency() {
    return isset($GLOBALS['MYSHOP_DISPLAY_CURRENCY']) && $GLOBALS['MYSHOP_DISPLAY_CURRENCY'] === 'JPY' ? 'JPY' : 'USD';
}

function MyShop_price_value($price, $currency) {
    $currency = MyShop_currency($currency);
    return $currency === 'JPY' ? number_format((float)$price, 0, '.', '') : number_format((float)$price, 2, '.', '');
}

function MyShop_price_display($price, $currency) {
    $currency = MyShop_currency($currency);
    $value = $currency === 'JPY' ? number_format((float)$price, 0) : number_format((float)$price, 2);
    return sprintf(MyShop_str($currency === 'JPY' ? 'price_format_jpy' : 'price_format_usd'), $value);
}

function MyShop_support_tier($productId) {
    $tiers = array(
        'support_jpy300' => 1, 'support_usd2' => 1,
        'support_jpy500' => 2, 'support_usd5' => 2,
        'support_jp1k' => 3, 'support_us10' => 3,
        'support_jp3k' => 4, 'support_us25' => 4,
    );
    return isset($tiers[$productId]) ? $tiers[$productId] : 0;
}

function MyShop_support_tier_label($tier) {
    $labels = array(1 => 'support_tier_light', 2 => 'support_tier_standard', 3 => 'support_tier_plus', 4 => 'support_tier_sponsor');
    return isset($labels[(int) $tier]) ? MyShop_str($labels[(int) $tier]) : MyShop_str('support_tier_supporter');
}

function MyShop_support_token_generate() {
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/** Store only a SHA-256 digest. The raw credential is returned once after payment. */
function MyShop_support_token_issue($orderId, $productId) {
    global $_TABLES;
    $tier = MyShop_support_tier($productId);
    if ($tier < 1) return '';
    $safeOrder = DB_escapeString($orderId);
    $existing = DB_getItem($_TABLES['myshop_support_token'], 'token_id', "orderid='{$safeOrder}'");
    if ($existing !== '' && $existing !== false && $existing !== null) {
        return isset($_SESSION['myshop_support_tokens'][$orderId]) ? $_SESSION['myshop_support_tokens'][$orderId] : '';
    }
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $token = MyShop_support_token_generate();
        $safeHash = DB_escapeString(hash('sha256', $token));
        $safeProduct = DB_escapeString($productId);
        $ok = DB_query("INSERT INTO {$_TABLES['myshop_support_token']} (orderid,token_hash,productid,tier,issued_at,revoked) VALUES ('{$safeOrder}','{$safeHash}','{$safeProduct}',{$tier},NOW(),0)", 1);
        if ($ok !== false && DB_affectedRows($ok) === 1) {
            if (!isset($_SESSION['myshop_support_tokens']) || !is_array($_SESSION['myshop_support_tokens'])) $_SESSION['myshop_support_tokens'] = array();
            $_SESSION['myshop_support_tokens'][$orderId] = $token;
            return $token;
        }
    }
    COM_errorLog('MyShop could not issue a supporter token for order ' . $orderId);
    return '';
}

function MyShop_support_comment_input($value, $maxLength, $singleLine = false) {
    $value = trim((string) $value);
    if ($singleLine) $value = preg_replace('/[\r\n\t]+/u', ' ', $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) return false;
    return $value;
}

function MyShop_support_comment_save($token, $displayName, $commentText, $language) {
    global $_TABLES;
    $token = trim((string) $token);
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $token)) return false;
    $displayName = MyShop_support_comment_input($displayName, 40, true);
    $commentText = MyShop_support_comment_input($commentText, 500, false);
    if ($displayName === false || $commentText === false) return false;
    $hash = DB_escapeString(hash('sha256', $token));
    // Test orders issued on the administration screen may post only while their test token is active.
    $testCondition = MyShop_test_tokens_available() ? ' AND ' . MyShop_test_token_comment_condition(MyShop_test_token_table(), 't', time()) : ' AND NOT ' . MyShop_test_order_condition('t');
    $q = DB_query("SELECT t.token_id FROM {$_TABLES['myshop_support_token']} t WHERE t.token_hash='{$hash}' AND t.revoked=0{$testCondition} LIMIT 1");
    if (DB_numRows($q) !== 1) return false;
    $row = DB_fetchArray($q);
    $tokenId = (int) $row['token_id'];
    $safeName = DB_escapeString($displayName);
    $safeComment = DB_escapeString($commentText);
    $safeLanguage = $language === 'ja' ? 'ja' : 'en';
    $existing = DB_getItem($_TABLES['myshop_support_comment'], 'comment_id', "token_id={$tokenId}");
    if ($existing !== '' && $existing !== false && $existing !== null) {
        DB_query("UPDATE {$_TABLES['myshop_support_comment']} SET display_name='{$safeName}',comment_text='{$safeComment}',language='{$safeLanguage}',status='visible',updated_at=NOW() WHERE token_id={$tokenId}");
    } else {
        DB_query("INSERT INTO {$_TABLES['myshop_support_comment']} (token_id,display_name,comment_text,language,status,created_at,updated_at) VALUES ({$tokenId},'{$safeName}','{$safeComment}','{$safeLanguage}','visible',NOW(),NOW())");
    }
    DB_query("UPDATE {$_TABLES['myshop_support_token']} SET last_used_at=NOW() WHERE token_id={$tokenId}");
    return true;
}

/** True when the activation test-token table exists (created by the administration screen). */
function MyShop_test_tokens_available() {
    static $available = null;
    if ($available === null) {
        $result = DB_query("SHOW TABLES LIKE '" . DB_escapeString(MyShop_test_token_table()) . "'", 1);
        $available = $result !== false && DB_numRows($result) > 0;
    }
    return $available;
}

function MyShop_language() {
    return isset($GLOBALS['MYSHOP_DISPLAY_LANGUAGE']) && $GLOBALS['MYSHOP_DISPLAY_LANGUAGE'] === 'ja' ? 'ja' : 'en';
}

/** Messages from test tokens (administration screen) are shown only to MyShop administrators, marked as tests. */
function MyShop_wall_visibility_sql() {
    $showTests = function_exists('SEC_hasRights') && SEC_hasRights('myshop.admin');
    return "c.status='visible' AND t.revoked=0" . ($showTests ? '' : ' AND NOT ' . MyShop_test_order_condition('t'));
}

/** Visible messages, plan high first and newest first; $tier 0 = every plan. */
function MyShop_wall_select_sql($tier, $offset, $limit) {
    global $_TABLES;
    $tierFilter = (int) $tier > 0 ? ' AND t.tier=' . (int) $tier : '';
    return "SELECT c.display_name,c.comment_text,c.created_at,t.tier,t.orderid FROM {$_TABLES['myshop_support_comment']} c INNER JOIN {$_TABLES['myshop_support_token']} t ON t.token_id=c.token_id"
        . ' WHERE ' . MyShop_wall_visibility_sql() . $tierFilter . ' ORDER BY t.tier DESC,c.created_at DESC,c.comment_id DESC LIMIT ' . (int) $offset . ',' . (int) $limit;
}

/** Visible message counts per plan (tier => count; tiers outside 1-4 count as light). */
function MyShop_wall_counts() {
    global $_TABLES;
    $counts = array(4 => 0, 3 => 0, 2 => 0, 1 => 0);
    $q = DB_query("SELECT t.tier,COUNT(*) AS n FROM {$_TABLES['myshop_support_comment']} c INNER JOIN {$_TABLES['myshop_support_token']} t ON t.token_id=c.token_id WHERE "
        . MyShop_wall_visibility_sql() . ' GROUP BY t.tier');
    while ($row = DB_fetchArray($q, false)) $counts[MyShop_wall_normalize_tier($row['tier'])] += (int) $row['n'];
    return $counts;
}

function MyShop_supporter_messages_html() {
    global $_TABLES, $_CONF;
    $message = isset($_GET['myshop_comment']) ? COM_applyFilter($_GET['myshop_comment']) : '';
    $html = '<section id="supporter-messages" class="myshop-support-wall" aria-labelledby="supporter-messages-title">';
    $html .= '<header class="myshop-support-wall__header"><img class="myshop-support-wall__icon" src="' . htmlspecialchars($_CONF['site_url'], ENT_QUOTES, 'UTF-8') . '/myshop/assets/supporter-message-sprout-icon-v1.png" alt="" width="104" height="104" loading="lazy" decoding="async" aria-hidden="true"><p class="myshop-support-wall__eyebrow">' . htmlspecialchars(MyShop_str('support_wall_eyebrow'), ENT_QUOTES, 'UTF-8') . '</p><h2 id="supporter-messages-title">' . htmlspecialchars(MyShop_str('support_wall_title'), ENT_QUOTES, 'UTF-8') . '</h2><p>' . htmlspecialchars(MyShop_str('support_wall_intro'), ENT_QUOTES, 'UTF-8') . '</p></header>';
    if ($message === 'saved') $html .= '<p class="myshop-support-notice myshop-support-notice--success" role="status">' . htmlspecialchars(MyShop_str('support_comment_saved'), ENT_QUOTES, 'UTF-8') . '</p>';
    if ($message === 'invalid') $html .= '<p class="myshop-support-notice myshop-support-notice--error" role="alert">' . htmlspecialchars(MyShop_str('support_comment_invalid'), ENT_QUOTES, 'UTF-8') . '</p>';
    // Homepage: only the newest few per plan (the rows the layout fills), then a link to every message (2026-11-16).
    $language = MyShop_language();
    $rows = array();
    foreach (MyShop_wall_home_limits() as $tier => $limit) {
        $q = DB_query(MyShop_wall_select_sql($tier, 0, $limit));
        while ($row = DB_fetchArray($q, false)) $rows[] = $row;
    }
    $total = array_sum(MyShop_wall_counts());
    if (count($rows) > 0) {
        $html .= MyShop_wall_sections_html($rows, $language);
        $html .= '<p class="msw-more"><a class="msw-more__link" href="' . htmlspecialchars($_CONF['site_url'] . '/myshop/messages.php', ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(MyShop_wall_text($language, 'すべてのメッセージを見る', 'See all messages'), ENT_QUOTES, 'UTF-8')
            . '<span class="msw-more__count">' . htmlspecialchars(MyShop_wall_text($language, '（' . $total . ' 件）', ' (' . $total . ')'), ENT_QUOTES, 'UTF-8') . '</span></a></p>';
    } else {
        $html .= '<p class="myshop-support-empty">' . htmlspecialchars(MyShop_str('support_comment_empty'), ENT_QUOTES, 'UTF-8') . '</p>';
    }
    $action = htmlspecialchars($_CONF['site_url'] . '/myshop/index.php', ENT_QUOTES, 'UTF-8');
    $csrf = htmlspecialchars(MyShop_csrf_token(), ENT_QUOTES, 'UTF-8');
    $html .= '<details class="myshop-support-form"><summary>' . htmlspecialchars(MyShop_str('support_comment_open'), ENT_QUOTES, 'UTF-8') . '</summary><form action="' . $action . '" method="post"><input type="hidden" name="mode" value="support_comment"><input type="hidden" name="csrf_token" value="' . $csrf . '"><label>' . htmlspecialchars(MyShop_str('support_token_label'), ENT_QUOTES, 'UTF-8') . '<input type="password" name="support_token" required maxlength="64" autocomplete="off" spellcheck="false"></label><label>' . htmlspecialchars(MyShop_str('support_name_label'), ENT_QUOTES, 'UTF-8') . '<input type="text" name="display_name" required maxlength="40"></label><label>' . htmlspecialchars(MyShop_str('support_comment_label'), ENT_QUOTES, 'UTF-8') . '<textarea name="comment_text" required maxlength="500" rows="5"></textarea></label><p class="myshop-support-form__help">' . htmlspecialchars(MyShop_str('support_comment_help'), ENT_QUOTES, 'UTF-8') . '</p><button type="submit" class="uk-button uk-button-primary">' . htmlspecialchars(MyShop_str('support_comment_submit'), ENT_QUOTES, 'UTF-8') . '</button></form></details></section>';
    return $html;
}

/*'-------------------------------------------------------------------------------------------------------------------------------------------
* MyShop_unpack
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_unpack($data) {
  $ret = '';
  $tmp = unpack("c*", $data);
  foreach($tmp as $val) {
    if($ret == "") { 
      $ret = $val;
    }
    else {
      $ret .= ",".$val;
    }
  }
  return $ret;
}

/*'-------------------------------------------------------------------------------------------------------------------------------------------
* MyShop_paypal
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_paypal() {
    global $_TABLES;
    $sql = "SELECT username, password, signature, sandbox FROM {$_TABLES['myshop_config']}";
    $result = DB_query($sql);

    $num = DB_numrows($result);
    if($num > 0)
    {
        $A = DB_fetchArray($result);
        
        if($A['sandbox'] == "on") {
            $PAYPAL_URL   = "https://www.sandbox.paypal.com/webscr?cmd=_express-checkout&token=";
            $API_Endpoint = "https://api-3t.sandbox.paypal.com/nvp";
        }
        else {
            $PAYPAL_URL   = "https://www.paypal.com/cgi-bin/webscr?cmd=_express-checkout&token=";
            $API_Endpoint = "https://api-3t.paypal.com/nvp";
        }

        $resArray = array (
            'API_UserName'  => $A['username'],
            'API_Password'  => $A['password'],
            'API_Signature' => $A['signature'],
            'API_Endpoint'  => $API_Endpoint,
            'PAYPAL_URL'    => $PAYPAL_URL,
        );
    }

    return $resArray;
}

/** PayPal Checkout REST API v2 configuration. */
function MyShop_paypal_rest_config() {
    global $_TABLES;
    $result = DB_query("SELECT username,password,sandbox FROM {$_TABLES['myshop_config']} LIMIT 1");
    if (DB_numRows($result) !== 1) {
        throw new RuntimeException('PayPal REST credentials are not configured.');
    }
    $row = DB_fetchArray($result);
    $sandbox = ($row['sandbox'] === 'on');
    if ($row['username'] === '' || $row['password'] === '') {
        throw new RuntimeException('PayPal REST credentials are not configured.');
    }
    return array(
        'client_id' => $row['username'],
        'secret' => $row['password'],
        'sandbox' => $sandbox,
        'api_base' => $sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com'
    );
}

/** Perform a PayPal REST request with strict TLS and JSON validation. */
function MyShop_paypal_rest_request($method, $path, $body = null, $requestId = '') {
    $cfg = MyShop_paypal_rest_config();
    $ch = curl_init($cfg['api_base'] . '/v1/oauth2/token');
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
        CURLOPT_USERPWD => $cfg['client_id'] . ':' . $cfg['secret'],
        CURLOPT_HTTPHEADER => array('Accept: application/json', 'Accept-Language: ja_JP'),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO => dirname(__FILE__) . '/cacert.pem',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $token = json_decode((string) $raw, true);
    if ($err !== '' || $status !== 200 || empty($token['access_token'])) {
        COM_errorLog('MyShop PayPal authentication failed: HTTP ' . $status . ($err !== '' ? ' / transport error' : ''));
        throw new RuntimeException('PayPal authentication failed.');
    }

    $headers = array('Authorization: Bearer ' . $token['access_token'], 'Content-Type: application/json', 'Accept: application/json');
    if ($requestId !== '') $headers[] = 'PayPal-Request-Id: ' . $requestId;
    $ch = curl_init($cfg['api_base'] . $path);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CAINFO => dirname(__FILE__) . '/cacert.pem',
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 45
    ));
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $data = json_decode((string) $raw, true);
    if ($err !== '' || $status < 200 || $status >= 300 || !is_array($data)) {
        COM_errorLog('MyShop PayPal REST error: HTTP ' . $status . ($err ? ' / ' . $err : ''));
        throw new RuntimeException('PayPal request failed.');
    }
    return $data;
}

/*'-------------------------------------------------------------------------------------------------------------------------------------------
* MyShop_paypal_hash
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_paypal_hash($API_Endpoint, $nvpreq) {

    //setting the curl parameters.
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $API_Endpoint);
    curl_setopt($ch, CURLOPT_VERBOSE, 1);

    // Keep certificate verification enabled even for the legacy helper.
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, TRUE);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_CAINFO, dirname(__FILE__) . '/cacert.pem');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);

    //setting the nvpreq as POST FIELD to curl
    curl_setopt($ch, CURLOPT_POSTFIELDS, $nvpreq);

    //getting response from server
    $response = curl_exec($ch);

    //convrting NVPResponse to an Associative Array
    $resArray = MyShop_paypal_deformatNVP($response);

    if (curl_errno($ch))  {
        $_SESSION['curl_error_no']  = curl_errno($ch) ;
        $_SESSION['curl_error_msg'] = curl_error($ch);
    }
    else {
        curl_close($ch);
    }

    return $resArray;
}
/*'-------------------------------------------------------------------------------------------------------------------------------------------
* MyShop_paypal_deformatNVP
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_paypal_deformatNVP($nvpstr) {
    $intial=0;
    $nvpArray = array();

    while(strlen($nvpstr)) {

        $keypos= strpos($nvpstr,'=');
        $valuepos = strpos($nvpstr,'&') ? strpos($nvpstr,'&'): strlen($nvpstr);

        /*getting the Key and Value values and storing in a Associative Array*/
        $keyval=substr($nvpstr, $intial, $keypos);
        $valval=substr($nvpstr, $keypos + 1, $valuepos-$keypos-1);

        //decoding the respose
        $nvpArray[urldecode($keyval)] = urldecode($valval);
        $nvpstr = substr($nvpstr, $valuepos + 1, strlen($nvpstr));
    }
    return $nvpArray;
}

/*'-------------------------------------------------------------------------------------------------------------------------------------------
' MyShop_GetProduct
'-------------------------------------------------------------------------------------------------------------------------------------------*/
function MyShop_GetProduct($edit) {
    global $_TABLES, $_CONF;

    $row = '';

    $where = '';
    if ($edit !== 'on') {
        $displayCurrency = DB_escapeString(MyShop_display_currency());
        $where = " WHERE currency='{$displayCurrency}'";
    }
    $sql = "select productid,name,text,price,currency,stop,recommended FROM {$_TABLES['myshop_product']}{$where} ORDER BY recommended DESC, price ASC, productid ASC";
    $result = DB_query($sql);

    $num = DB_numrows($result);
    if($num > 0)
    {
        for ($i = 0; $i < $num; $i++)
        {
            $A = DB_fetchArray($result);
            $text = str_replace(array("\r\n", "\r", "\n"), '<br/>', $A['text']);

            if ($edit == "on") {
                $stop = '';
                if($A['stop'] == "on") {
                    $stop = " checked";
                }
                $recommended = $A['recommended'] == "on" ? " checked" : "";

                $editFormId = 'myshop-edit-' . preg_replace('/[^A-Za-z0-9_-]/', '', $A['productid']);
                $safeProductId = htmlspecialchars($A['productid'], ENT_QUOTES, 'UTF-8');
                $safeName = htmlspecialchars($A['name'], ENT_QUOTES, 'UTF-8');
                $safeText = htmlspecialchars($A['text'], ENT_QUOTES, 'UTF-8');
                $fileNone = htmlspecialchars(MyShop_str('file_none_selected'), ENT_QUOTES, 'UTF-8');
                $currency = MyShop_currency($A['currency']);
                $jpySelected = $currency === 'JPY' ? ' selected' : '';
                $usdSelected = $currency === 'USD' ? ' selected' : '';
                $row .= "<tr class=\"myshop-admin-card-row\"><td colspan=\"5\">\n";
                $row .= "<form id=\"{$editFormId}\" class=\"myshop-admin-product-card\" enctype=\"multipart/form-data\" action=\"index.php\" method=\"post\">";
                $row .= "<input type=\"hidden\" name=\"productid\" value=\"{$safeProductId}\">";
                $row .= "<div class=\"myshop-admin-card-media\"><img src=\"{$_CONF['site_url']}/myshop/image.php?productid={$safeProductId}\" alt=\"\"></div>\n";
                $row .= "<label class=\"myshop-admin-edit-field myshop-admin-card-name\"><span>" . MyShop_str('product_name') . "</span><input type=\"text\" name=\"name\" value=\"{$safeName}\"></label>\n";
                $row .= "<div class=\"myshop-admin-card-price\"><span class=\"myshop-admin-cell-label\">" . MyShop_str('tbl_head_price') . "</span><div class=\"myshop-admin-edit-price\"><input type=\"text\" name=\"price\" value=\"" . MyShop_price_value($A['price'], $currency) . "\"><select name=\"currency\"><option value=\"JPY\"{$jpySelected}>JPY</option><option value=\"USD\"{$usdSelected}>USD</option></select></div></div>\n";
                $row .= "<div class=\"myshop-admin-card-options\"><label><input type=\"checkbox\" name=\"stop\"{$stop}> " . MyShop_str('stock') . "</label><label><input type=\"checkbox\" name=\"recommended\"{$recommended}> " . MyShop_str('recommended') . "</label></div>\n";
                $row .= "<label class=\"myshop-admin-edit-field myshop-admin-card-description\"><span>" . MyShop_str('tbl_head_text') . "</span><textarea name=\"text\">{$safeText}</textarea></label>\n";
                $row .= "<label class=\"myshop-admin-edit-field myshop-admin-card-file\"><span>" . MyShop_str('tbl_head_image') . "</span><span class=\"myshop-file-picker\"><input class=\"myshop-file-input\" type=\"file\" name=\"upfile\" data-empty=\"{$fileNone}\"><span class=\"myshop-file-name\">{$fileNone}</span></span></label>\n";
                $row .= "<div class=\"myshop-admin-card-actions\"><button type=\"submit\" name=\"mode\" value=\"product_save\" class=\"uk-button uk-button-primary\">" . MyShop_str('button_update') . "</button>";
                $row .= "<button type=\"submit\" name=\"mode\" value=\"product_delete\" class=\"uk-button\">" . MyShop_str('button_delete') . "</button></div>";
                $row .= "</form></td></tr>\n";

            }
            else {

                if($A['stop'] != "on") {
                    $formId = 'myshop-buy-' . preg_replace('/[^A-Za-z0-9_-]/', '', $A['productid']);
                    $amount = "<select name=\"qty\" form=\"{$formId}\">\n";
                    for ($c = 1; $c < 101; $c++)
                    {
                        $amount .= "<option value=\"{$c}\">{$c}</option>\n";
                    }
                    $amount .= "</select>";

                    $row .= "<tr class=\"myshop-product-main\">\n";
                    $csrf = htmlspecialchars(MyShop_csrf_token(), ENT_QUOTES, 'UTF-8');
                    $imageAlt = htmlspecialchars(strip_tags($A['name']), ENT_QUOTES, 'UTF-8');
                    $row .= "<td rowspan=\"2\" class=\"myshop-product-media\"><img src=\"{$_CONF['site_url']}/myshop/image.php?productid={$A['productid']}\" alt=\"{$imageAlt}\" class=\"myshop-product-image\"></td>\n";
                    $badge = $A['recommended'] === 'on' ? '<span class="myshop-recommended">' . MyShop_str('recommended') . '</span>' : '';
                    $row .= "<td rowspan=\"2\" class=\"myshop-product-description\"><div><h2>{$A['name']} {$badge}</h2></div><div>{$text}</div></td>\n";
                    $row .= "<td class=\"myshop-product-price\">" . MyShop_price_display($A['price'], $A['currency']) . "</td>\n";
                    $row .= "<td class=\"myshop-product-quantity\">\n{$amount}\n</td>\n";
                    $loadingText = htmlspecialchars(MyShop_str('button_redirecting'), ENT_QUOTES, 'UTF-8');
                    $checkoutUrl = htmlspecialchars($_CONF['site_url'] . '/myshop/index.php', ENT_QUOTES, 'UTF-8');
                    $safeProductId = htmlspecialchars($A['productid'], ENT_QUOTES, 'UTF-8');
                    $row .= "</tr>\n<tr class=\"myshop-product-checkout\"><td colspan=\"2\" class=\"myshop-product-action\"><div class=\"myshop-paypal-buttons\" data-form-id=\"{$formId}\"></div><form id=\"{$formId}\" class=\"myshop-checkout-form myshop-paypal-fallback\" action=\"{$checkoutUrl}\" method=\"post\" hidden><input type=\"hidden\" name=\"mode\" value=\"check\"><input type=\"hidden\" name=\"productid\" value=\"{$safeProductId}\"><input type=\"hidden\" name=\"csrf_token\" value=\"{$csrf}\"><button type=\"submit\" class=\"uk-button uk-button-primary\" data-loading-text=\"{$loadingText}\">" . MyShop_str('button_buy_paypal') . "</button></form></td></tr>\n";
                }
            }
        }
    }
    
    return $row;
}

function MyShop_csrf_token() {
    if (empty($_SESSION['myshop_csrf'])) $_SESSION['myshop_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['myshop_csrf'];
}

function MyShop_csrf_valid($token) {
    return is_string($token) && !empty($_SESSION['myshop_csrf']) && hash_equals($_SESSION['myshop_csrf'], $token);
}
?>
