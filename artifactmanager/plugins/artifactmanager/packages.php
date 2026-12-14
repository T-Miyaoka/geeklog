<?php
/**
 * Distribution folder helpers of the Artifact Manager: manifest reading and deletion of
 * packages whose publication has finished. Used by the admin page and the build tab.
 */
if (stripos($_SERVER['PHP_SELF'], basename(__FILE__)) !== false) {
    die('This file can not be used on its own.');
}

function am_target($dir, $name) { return $dir . DIRECTORY_SEPARATOR . basename(str_replace('\\', '/', (string) $name)); }
function am_read_manifest($path) {
    $raw = @file_get_contents($path);
    if (is_string($raw) && substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
    $m = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($m) || json_last_error() !== JSON_ERROR_NONE) throw new RuntimeException('manifest.jsonをJSONとして読み取れません。');
    if (isset($m['package']) && is_array($m['package'])) {
        foreach (array('version', 'channel') as $key) if (empty($m[$key])) throw new RuntimeException('manifest.jsonに必須項目 ' . $key . ' がありません。');
        foreach (array('fileName', 'sha256') as $key) if (empty($m['package'][$key])) throw new RuntimeException('manifest.jsonのpackageに必須項目 ' . $key . ' がありません。');
        return array('version'=>(string)$m['version'], 'channel'=>(string)$m['channel'], 'package'=>basename(str_replace('\\','/',(string)$m['package']['fileName'])), 'sha256'=>strtolower((string)$m['package']['sha256']), 'published_at'=>isset($m['timestampUtc'])?(string)$m['timestampUtc']:'');
    }
    foreach (array('version', 'packageUri', 'sha256') as $key) if (empty($m[$key])) throw new RuntimeException('manifest.jsonに必須項目 ' . $key . ' がありません。');
    return array('version'=>(string)$m['version'], 'channel'=>'stable', 'package'=>basename((string)parse_url((string)$m['packageUri'], PHP_URL_PATH)), 'sha256'=>strtolower((string)$m['sha256']), 'published_at'=>isset($m['publishedAtUtc'])?(string)$m['publishedAtUtc']:'');
}
function am_package_version($name) {
    return preg_match('/^AshwindChronicle-(.+?)(?:-win-x64)?\.zip$/i', (string) $name, $matches)
        ? (string) $matches[1]
        : '';
}
/** The manifest that decides what is published: manifest.json, or manifest.json.disabled while stopped. */
function am_current_manifest($dir) {
    foreach (array('manifest.json', 'manifest.json.disabled') as $name) {
        $path = am_target($dir, $name);
        if (is_file($path)) return am_read_manifest($path);
    }
    return null;
}
/**
 * Returns '' when the ZIP finished its publication (an older version than the current manifest and
 * not its target), otherwise why it must be kept. Packages awaiting publication are never deletable,
 * nor are the versions players may choose (IDM-029: the versions in versions.json, see $offered).
 */
function am_delete_blocker($name, $manifest, array $offered = array()) {
    if (!is_array($manifest)) return 'manifestがないため、公開を終えたか判定できません。';
    if ($name === $manifest['package']) return 'manifestの配信対象です。';
    $version = am_package_version($name);
    if (!preg_match('/^\d+(?:\.\d+){1,3}$/', $version)) return 'ファイル名からバージョンを判定できません。';
    if (version_compare($version, $manifest['version'], '>=')) return '公開中または公開待ちのバージョンです。';
    if (in_array($version, $offered, true)) return '選べる版の一覧に載っている版です。';
    return '';
}
function am_remove_tree($path) {
    if (is_link($path) || is_file($path)) return @unlink($path);
    if (!is_dir($path)) return true;
    $ok = true;
    foreach ((array) @scandir($path) as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $ok = am_remove_tree($path . DIRECTORY_SEPARATOR . $entry) && $ok;
    }
    return @rmdir($path) && $ok;
}
/**
 * Deletes a finished package: the ZIP, its online installer (installer\<version>) and its staged
 * manifest (pending\<version>). Manifest backups in pending\history are kept.
 * Returns the list of problems with the companion folders (the ZIP itself throws).
 */
function am_delete_package($dir, $name, $manifest, array &$registry) {
    $name = basename(str_replace('\\', '/', (string) $name));
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') throw new RuntimeException('ZIPファイルだけが削除の対象です。');
    $path = am_target($dir, $name);
    if (!is_file($path)) throw new RuntimeException('対象ファイルが見つかりません: ' . $name);
    $blocker = am_delete_blocker($name, $manifest, am_offered_versions($dir));
    if ($blocker !== '') throw new RuntimeException($name . ' は削除できません。' . $blocker);
    if (!@unlink($path)) throw new RuntimeException($name . ' を削除できませんでした。ダウンロード中で使用されているか、ファイル権限が不足しています。');
    unset($registry[$dir . '|' . $name]);
    $problems = array();
    $version = am_package_version($name);
    foreach (array('installer', 'pending') as $folder) {
        $companion = $dir . DIRECTORY_SEPARATOR . $folder . DIRECTORY_SEPARATOR . $version;
        if (file_exists($companion) && !am_remove_tree($companion)) $problems[] = $folder . DIRECTORY_SEPARATOR . $version . ' の一部を削除できませんでした。';
    }
    return $problems;
}

/*
 * IDM-029: the versions players may choose in the game's system menu. versions.json sits beside
 * manifest.json and lists, newest first, the signed manifest of each chosen version as the build wrote
 * it (pending\<version>\manifest.json, or its copy in pending\history). The game checks every entry with
 * the manifest key, so this page signs nothing. The published version is always in the list.
 */
const AM_VERSIONS_FILE = 'versions.json';

/** The versions in versions.json (none when there is no list yet). */
function am_offered_versions($dir) {
    $raw = @file_get_contents(am_target($dir, AM_VERSIONS_FILE));
    if (!is_string($raw)) return array();
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
    $list = json_decode($raw, true);
    $versions = array();
    if (is_array($list) && isset($list['versions']) && is_array($list['versions']))
        foreach ($list['versions'] as $entry) if (is_array($entry) && isset($entry['version'])) $versions[] = (string) $entry['version'];
    return $versions;
}

/** The signed manifest the build wrote for a version (decoded), or null when none is kept. */
function am_signed_manifest($dir, $version) {
    $version = (string) $version;
    if (!preg_match('/^\d+(?:\.\d+){1,3}$/', $version)) return null;
    $candidates = array($dir . DIRECTORY_SEPARATOR . 'pending' . DIRECTORY_SEPARATOR . $version . DIRECTORY_SEPARATOR . 'manifest.json');
    $copies = glob($dir . DIRECTORY_SEPARATOR . 'pending' . DIRECTORY_SEPARATOR . 'history' . DIRECTORY_SEPARATOR . 'manifest-' . $version . '-*.json');
    if (is_array($copies)) { rsort($copies, SORT_STRING); $candidates = array_merge($candidates, $copies); }
    foreach (array_merge($candidates, array(am_target($dir, 'manifest.json'), am_target($dir, 'manifest.json.disabled'))) as $path) {
        $raw = @file_get_contents($path);
        if (!is_string($raw)) continue;
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
        $m = json_decode($raw, true);
        if (!is_array($m) || !isset($m['version']) || (string) $m['version'] !== $version) continue;
        foreach (array('packageUri', 'sha256', 'publishedAtUtc', 'signature') as $key) if (empty($m[$key]) || !is_string($m[$key])) continue 2;
        return $m;
    }
    return null;
}

/** Whether a version can go in the list: its ZIP is here and its signed manifest is kept. */
function am_can_offer($dir, $version) {
    $m = am_signed_manifest($dir, $version);
    return is_array($m) && is_file(am_target($dir, basename((string) parse_url($m['packageUri'], PHP_URL_PATH))));
}

/**
 * Writes versions.json with the given versions and the published one (newest first) and returns the
 * versions it lists. Versions above the published one (awaiting publication) are refused.
 */
function am_write_offered_versions($dir, array $versions) {
    $manifest = am_current_manifest($dir);
    if (!is_array($manifest)) throw new RuntimeException('manifestがないため、選べる版の一覧を作れません。');
    $versions[] = $manifest['version'];
    $versions = array_values(array_unique(array_map('strval', $versions)));
    usort($versions, function ($a, $b) { return version_compare($b, $a); });
    $entries = array();
    foreach ($versions as $version) {
        if (version_compare($version, $manifest['version'], '>')) throw new RuntimeException($version . ' はまだ公開されていない版です。');
        if (!am_can_offer($dir, $version)) throw new RuntimeException($version . ' はZIPか署名済みmanifestがないため、一覧に載せられません。');
        $entries[] = am_signed_manifest($dir, $version);
    }
    $json = json_encode(array('schemaVersion' => 1, 'generatedAtUtc' => gmdate('Y-m-d\TH:i:s\Z'), 'versions' => $entries),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $temp = am_target($dir, '.versions.json.write-' . bin2hex(random_bytes(4)));
    if (@file_put_contents($temp, $json) === false || !@rename($temp, am_target($dir, AM_VERSIONS_FILE))) {
        @unlink($temp);
        throw new RuntimeException('versions.json を書き込めませんでした。ファイル権限を確認してください。');
    }
    return $versions;
}