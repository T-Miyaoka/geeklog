<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
/**
 * Configuration entry (Geeklog configuration > Cross-Post): one tab per service, each holding
 * a placeholder that loads admin/plugins/crosspost/settings.php?embedded=1&target=<service>.
 * Only navigation rows are stored in Geeklog's configuration table; credentials stay in the
 * private data/crosspost/credentials.json.
 */
const CROSSPOST_CONFIG_TARGETS = array('bluesky', 'mastodon', 'qiita', 'zenn');

function plugin_initconfig_crosspost()
{
    $manager = config::get_instance();
    // Labels are cached in the configuration search JavaScript; refresh on explicit install/registration only.
    if (class_exists('Geeklog\\Cache')) { \Geeklog\Cache::delete('configuration.autocomplete_data'); }
    crosspost_ensure_configuration($manager);
    return $manager->group_exists('crosspost');
}

/** Adds missing rows only: Geeklog's config::add() replaces an existing row, so nothing present is touched. */
function crosspost_ensure_configuration($manager)
{
    $existing = $manager->group_exists('crosspost') ? $manager->get_config('crosspost') : array();
    if (!is_array($existing)) { $existing = array(); }
    $rows = array(array('sg_main', null, 'subgroup', 0, 0, 0, 0));
    foreach (CROSSPOST_CONFIG_TARGETS as $index => $target) {
        $rows[] = array('tab_' . $target, null, 'tab', 0, $index, 0, $index);
        $rows[] = array('fs_' . $target, null, 'fieldset', 0, $index, 0, $index);
        $rows[] = array('settings_' . $target, '', 'placeholder', 0, $index, 10, $index);
    }
    foreach ($rows as $row) {
        if (!array_key_exists($row[0], $existing)) {
            $manager->add($row[0], $row[1], $row[2], $row[3], $row[4], null, $row[5], true, 'crosspost', $row[6]);
        }
    }
}
