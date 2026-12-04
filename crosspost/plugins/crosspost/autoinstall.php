<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
// No tables or groups: drafts, history and credentials live in path_data/crosspost.
function plugin_autoinstall_crosspost($name)
{
    global $_CROSSPOST_CONF;
    return array('info' => array('pi_name' => 'crosspost', 'pi_display_name' => 'Cross-Post',
        'pi_version' => $_CROSSPOST_CONF['version'], 'pi_gl_version' => $_CROSSPOST_CONF['geeklog'],
        'pi_homepage' => 'https://www.happa.bz/'), 'groups' => array(), 'features' => array(),
        'mappings' => array(), 'tables' => array(), 'requires' => array());
}
// Only the navigation rows of the configuration entry; credentials are kept out of Geeklog's configuration table.
function plugin_load_configuration_crosspost($name)
{
    require_once __DIR__ . '/install_defaults.php';
    return plugin_initconfig_crosspost();
}
