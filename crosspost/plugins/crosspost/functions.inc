<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
global $_CONF, $LANG_CROSSPOST, $LANG_configsections, $LANG_configsubgroups, $LANG_tab, $LANG_fs, $LANG_confignames;
require __DIR__ . '/language/' . (isset($_CONF['language']) && strpos($_CONF['language'], 'japanese') === 0 ? 'japanese_utf-8.php' : 'english.php');

function plugin_chkVersion_crosspost() { global $_CROSSPOST_CONF; return $_CROSSPOST_CONF['version']; }
function plugin_upgrade_crosspost() { require_once __DIR__ . '/install_defaults.php'; return plugin_initconfig_crosspost(); }
/** On the configuration screen (Root only): registers the settings entry if missing and loads the panel script. */
function plugin_getheadercode_crosspost()
{
    global $_CONF;
    if (basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '') !== 'configuration.php' || !SEC_inGroup('Root')) { return ''; }
    crosspost_register_missing_configuration();
    return '<script src="' . htmlspecialchars($_CONF['site_admin_url'] . '/plugins/crosspost/settings-embedded.js?v=20261204', ENT_QUOTES, 'UTF-8') . '" defer></script>';
}
// One-time, non-destructive registration for an installation made before the configuration entry existed.
function crosspost_register_missing_configuration()
{
    if (!class_exists('config')) { return; }
    require_once __DIR__ . '/install_defaults.php';
    crosspost_ensure_configuration(config::get_instance());
}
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
