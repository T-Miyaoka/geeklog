<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
$LANG_CROSSPOST = array(
    'menu' => 'Cross-Post',
    'title' => 'Cross-Post',
    'root_only' => 'Cross-Post requires a Root administrator login.',
);

// Configuration entry (Geeklog configuration > Cross-Post).
$LANG_configsections['crosspost'] = array('label' => 'Cross-Post', 'title' => 'Cross-Post settings');
$LANG_configsubgroups['crosspost']['sg_main'] = 'Connections';
require_once dirname(__DIR__) . '/configuration-panel.php';
$LANG_tab['crosspost']['tab_bluesky'] = 'Bluesky';
$LANG_fs['crosspost']['fs_bluesky'] = 'Bluesky — Connection settings and check';
$LANG_confignames['crosspost']['settings_bluesky'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'bluesky', 'Bluesky');
$LANG_tab['crosspost']['tab_mastodon'] = 'Mastodon';
$LANG_fs['crosspost']['fs_mastodon'] = 'Mastodon — Connection settings and check';
$LANG_confignames['crosspost']['settings_mastodon'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'mastodon', 'Mastodon');
$LANG_tab['crosspost']['tab_qiita'] = 'Qiita';
$LANG_fs['crosspost']['fs_qiita'] = 'Qiita — Connection settings and check';
$LANG_confignames['crosspost']['settings_qiita'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'qiita', 'Qiita');
$LANG_tab['crosspost']['tab_zenn'] = 'Zenn (GitHub)';
$LANG_fs['crosspost']['fs_zenn'] = 'Zenn (GitHub) — Connection settings and check';
$LANG_confignames['crosspost']['settings_zenn'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'zenn', 'Zenn (GitHub)');
