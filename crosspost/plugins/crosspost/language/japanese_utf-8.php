<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
$LANG_CROSSPOST = array(
    'menu' => '外部連携',
    'title' => 'Cross-Post（外部連携）',
    'root_only' => 'Cross-Post（外部連携）にはRoot管理者のログインが必要です。',
);

// Configuration entry (Geeklog configuration > Cross-Post).
$LANG_configsections['crosspost'] = array('label' => 'Cross-Post（外部連携）', 'title' => 'Cross-Postの設定');
$LANG_configsubgroups['crosspost']['sg_main'] = '接続設定';
require_once dirname(__DIR__) . '/configuration-panel.php';
$LANG_tab['crosspost']['tab_bluesky'] = 'Bluesky';
$LANG_fs['crosspost']['fs_bluesky'] = 'Bluesky — 接続設定と接続確認';
$LANG_confignames['crosspost']['settings_bluesky'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'bluesky', 'Bluesky');
$LANG_tab['crosspost']['tab_mastodon'] = 'Mastodon';
$LANG_fs['crosspost']['fs_mastodon'] = 'Mastodon — 接続設定と接続確認';
$LANG_confignames['crosspost']['settings_mastodon'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'mastodon', 'Mastodon');
$LANG_tab['crosspost']['tab_qiita'] = 'Qiita';
$LANG_fs['crosspost']['fs_qiita'] = 'Qiita — 接続設定と接続確認';
$LANG_confignames['crosspost']['settings_qiita'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'qiita', 'Qiita');
$LANG_tab['crosspost']['tab_zenn'] = 'Zenn（GitHub連携）';
$LANG_fs['crosspost']['fs_zenn'] = 'Zenn（GitHub連携） — 接続設定と接続確認';
$LANG_confignames['crosspost']['settings_zenn'] = crosspost_configuration_panel($_CONF['site_admin_url'], 'zenn', 'Zenn（GitHub連携）');
