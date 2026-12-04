<?php
// Run from the repository root: php -n crosspost/tests/configuration.php
// The configuration rows (navigation only) against a fake Geeklog config manager.
define('VERSION', '2.2.2');
require dirname(__DIR__) . '/plugins/crosspost/install_defaults.php';
class config
{
    public static $instance; public $rows = array(); public $adds = 0;
    public static function get_instance() { return self::$instance ?: (self::$instance = new config()); }
    public function group_exists($group) { foreach ($this->rows as $row) { if ($row['group'] === $group) { return true; } } return false; }
    public function get_config($group) { $out = array(); foreach ($this->rows as $name => $row) { if ($row['group'] === $group) { $out[$name] = $row['value']; } } return $out; }
    public function add($name, $value, $type, $subgroup, $fieldset, $selection, $sort, $set, $group, $tab)
    {
        $this->adds++;
        $this->rows[$name] = array('value' => $value, 'type' => $type, 'subgroup' => $subgroup, 'fieldset' => $fieldset, 'sort' => $sort, 'group' => $group, 'tab' => $tab);
    }
}
$count = 0;
function check($condition, $label) { global $count; if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); } $count++; echo "PASS: $label\n"; }
check(plugin_initconfig_crosspost() === true, 'Configuration group registered');
$rows = config::get_instance()->rows;
check(count($rows) === 13 && $rows['sg_main']['type'] === 'subgroup', 'One subgroup, and a tab, fieldset and panel per service');
foreach (array('bluesky' => 0, 'mastodon' => 1, 'qiita' => 2, 'zenn' => 3) as $target => $tab) {
    check($rows['tab_' . $target]['tab'] === $tab && $rows['fs_' . $target]['fieldset'] === $tab && $rows['settings_' . $target]['type'] === 'placeholder'
        && $rows['settings_' . $target]['tab'] === $tab && $rows['settings_' . $target]['fieldset'] === $tab && $rows['settings_' . $target]['value'] === '', "Tab $tab: $target");
}
$json = json_encode($rows);
check(strpos($json, 'token') === false && strpos($json, 'password') === false, 'No credentials in Geeklog configuration rows');
$adds = config::get_instance()->adds;
plugin_initconfig_crosspost();
check(config::get_instance()->adds === $adds, 'Registering again adds nothing (existing rows are never replaced)');
echo "TOTAL: $count configuration checks passed\n";
