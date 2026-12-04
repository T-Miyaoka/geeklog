<?php
if (!defined('VERSION')) { http_response_code(404); exit; }
// The panel is filled by settings-embedded.js inside a Shadow DOM, so its forms (and secrets) never join
// Geeklog's surrounding configuration form.
function crosspost_configuration_panel($adminUrl, $target, $title)
{
    $url = htmlspecialchars($adminUrl . '/plugins/crosspost/settings.php?embedded=1&target=' . rawurlencode($target), ENT_QUOTES, 'UTF-8');
    return '<style>#config_main .config_name:has(.cp-settings-panel){padding:0;margin:0}'
        . '#config_main:has(.cp-settings-panel) .config_label{float:none;width:100%;padding:0}'
        . '#config_main:has(.cp-settings-panel) #bottom_buttons{display:none}</style>'
        . '<div class="cp-settings-panel" role="region" aria-label="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
        . '" data-settings-url="' . $url . '">接続設定を読み込んでいます…</div>';
}
