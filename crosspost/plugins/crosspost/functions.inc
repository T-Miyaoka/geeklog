<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
global $_CONF, $LANG_CROSSPOST;
require __DIR__ . '/language/' . (isset($_CONF['language']) && strpos($_CONF['language'], 'japanese') === 0 ? 'japanese_utf-8.php' : 'english.php');

function plugin_chkVersion_crosspost() { global $_CROSSPOST_CONF; return $_CROSSPOST_CONF['version']; }
function plugin_upgrade_crosspost() { return true; }
// Uninstalling keeps data/crosspost (drafts, history, credentials) so duplicate protection survives a reinstall.
function plugin_autouninstall_crosspost() { return array('tables' => array(), 'groups' => array(), 'features' => array()); }
function plugin_getadminoption_crosspost()
{
    global $_CONF, $LANG_CROSSPOST;
    if (!SEC_inGroup('Root')) { return false; }
    return array($LANG_CROSSPOST['menu'], $_CONF['site_admin_url'] . '/plugins/crosspost/index.php', '');
}

/**
 * Hook for later use by the article importer (not called anywhere yet): creates Cross-Post
 * drafts for published blog articles. SIDs of a Japanese/English pair (…_ja / …_en) become one
 * draft set. Existing drafts are kept; nothing is sent. Returns
 * array('created' => [keys], 'skipped' => [keys], 'errors' => [sid => message]).
 */
function crosspost_create_drafts_for_articles(array $sids)
{
    global $_CONF;
    require_once __DIR__ . '/classes/Drafts.php';
    require_once __DIR__ . '/classes/Articles.php';
    $result = array('created' => array(), 'skipped' => array(), 'errors' => array());
    try {
        $store = new \Happa\CrossPost\Store(\Happa\CrossPost\Store::privateDirectory($_CONF['path_data'], $_CONF['path_html']));
    } catch (\RuntimeException $error) {
        foreach ($sids as $sid) { $result['errors'][(string) $sid] = $error->getMessage(); }
        return $result;
    }
    $groups = array();
    foreach ($sids as $sid) {
        if (!is_string($sid) || !\Happa\CrossPost\Articles::validSid($sid)) { $result['errors'][(string) $sid] = '記事IDを確認してください。'; continue; }
        $groups[preg_replace('/_(?:ja|en)$/D', '', $sid)][] = $sid;
    }
    foreach ($groups as $group) {
        try {
            $articles = \Happa\CrossPost\Articles::selected(array_slice(array_values(array_unique($group)), 0, 2), false);
            $key = \Happa\CrossPost\Drafts::create($store, $articles);
            if ($key === null) { $result['skipped'][] = \Happa\CrossPost\Drafts::setKey(array_column($articles, 'sid')); }
            else { $result['created'][] = $key; }
        } catch (\RuntimeException $error) {
            foreach ($group as $sid) { $result['errors'][$sid] = $error->getMessage(); }
        }
    }
    return $result;
}
