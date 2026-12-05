<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/week_lib.php';   // wk_web_dir_ok
$sbx_T = mt_i18n_t(__DIR__ . '/lang');   // texts shown on the tile and the settings page

function sb_out($ok, $extra = []) {
    echo json_encode(array_merge(['ok' => $ok], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); sb_out(false, ['error' => 'method']); }

// CSRF: Unraid's own prepend script validates csrf_token and removes it from $_POST;
// if a token is still present check it, otherwise require an AJAX request.
$var  = @parse_ini_file('/var/local/emhttp/var.ini');
$tok  = is_array($var) ? (string)($var['csrf_token'] ?? '') : '';
$sent = (string)($_POST['csrf_token'] ?? '');
if ($sent !== '') {
    if ($tok === '' || !hash_equals($tok, $sent)) { http_response_code(403); sb_out(false, ['error' => 'csrf token mismatch']); }
} elseif (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest') {
    http_response_code(403);
    sb_out(false, ['error' => 'csrf: token removed and request is not AJAX']);
}

$dir   = '/boot/config/plugins/streambox';
$file  = $dir . '/settings.cfg';
$nfile = $dir . '/nicknames.json';

function sb_int($v, $min, $max, $def) { $i = (int)$v; return ($i < $min || $i > $max) ? $def : $i; }
function sb_bool($v) { return in_array(strtolower(trim((string)$v)), ['1', 'yes', 'true', 'on'], true) ? '1' : '0'; }

$host = trim((string)($_POST['jf_host'] ?? '127.0.0.1'));
if (!preg_match('/^[A-Za-z0-9.\-]+$/', $host)) { $host = '127.0.0.1'; }

// the page does not get the saved key and webhooks: empty keeps the saved value, - removes it
$old = is_file($file) ? @parse_ini_file($file, false, INI_SCANNER_RAW) : [];
if (!is_array($old)) { $old = []; }
function sb_keep($name, $old) { $v = trim((string)($_POST[$name] ?? '')); return $v === '' ? (string)($old[$name] ?? '') : ($v === '-' ? '' : $v); }
$key = sb_keep('jf_key', $old);
if (!preg_match('/^[A-Za-z0-9._\-]{0,128}$/', $key)) { sb_out(false, ['error' => $sbx_T('save.err_key')]); }

$emKey = sb_keep('em_key', $old);
if (!preg_match('/^[A-Za-z0-9._\-]{0,128}$/', $emKey)) { sb_out(false, ['error' => $sbx_T('save.err_em_key')]); }
$emHost = trim((string)($_POST['em_host'] ?? '127.0.0.1'));
if (!preg_match('/^[A-Za-z0-9.\-]+$/', $emHost)) { $emHost = '127.0.0.1'; }

$pxTok = sb_keep('px_token', $old);
if ($pxTok !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,64}$/', $pxTok)) { sb_out(false, ['error' => $sbx_T('save.err_px_token')]); }
$pxHost = trim((string)($_POST['px_host'] ?? '127.0.0.1'));
if (!preg_match('/^[A-Za-z0-9.\-]+$/', $pxHost)) { $pxHost = '127.0.0.1'; }
$pxDir = rtrim(trim(str_replace(["\r", "\n", "\0", '"'], '', (string)($_POST['px_dir'] ?? '/mnt/cache/docker/plex'))), '/');
if (!preg_match('#^/mnt/.+#', $pxDir) || strpos($pxDir, '..') !== false) { sb_out(false, ['error' => $sbx_T('save.err_px_dir')]); }

$url = trim(str_replace(["\r", "\n", "\0"], '', (string)($_POST['jf_url'] ?? '')));
if ($url !== '' && !preg_match('#^https?://[^\s"<>]+$#i', $url)) { sb_out(false, ['error' => $sbx_T('save.err_url')]); }

$sockHost = trim((string)($_POST['socket_host'] ?? ''));
if ($sockHost !== '' && !preg_match('/^[A-Za-z0-9.\-]+$/', $sockHost)) { sb_out(false, ['error' => $sbx_T('save.err_socket')]); }

$hookRe = '#^https://(?:discord|discordapp)\.com/api/webhooks/\d{15,25}/[A-Za-z0-9_\-]{20,120}$#';
$dcm = sb_keep('dc_movies', $old);
$dcs = sb_keep('dc_series', $old);
if ($dcm !== '' && !preg_match($hookRe, $dcm)) { sb_out(false, ['error' => $sbx_T('save.err_hook_movies')]); }
if ($dcs !== '' && !preg_match($hookRe, $dcs)) { sb_out(false, ['error' => $sbx_T('save.err_hook_series')]); }

$dcw = sb_keep('dc_weekly', $old);
if ($dcw !== '' && !preg_match($hookRe, $dcw)) { sb_out(false, ['error' => $sbx_T('save.err_hook_weekly')]); }
$dch = sb_keep('dc_hu', $old);   // Hungarian descriptions: their own channel (the owner's private system channel)
if ($dch !== '' && !preg_match($hookRe, $dch)) { sb_out(false, ['error' => $sbx_T('save.err_hook_hu')]); }

// IMDb emojis (item 206): the pasted Discord message ("<:imdb:123><:imdb51:456>...") or the stored "name:id,..." form; empty keeps
// the saved list, a single - removes it. Only the names imdb and imdb51 .. imdb89 are kept.
$imIn = trim((string)($_POST['dc_imdb'] ?? ''));
if ($imIn === '') { $dci = (string)($old['dc_imdb'] ?? ''); }
elseif ($imIn === '-') { $dci = ''; }
else {
    preg_match_all('/(imdb(?:[5-8][0-9])?):(\d{15,25})/', $imIn, $mm, PREG_SET_ORDER);
    $em = [];
    foreach ($mm as $x) { $n = $x[1]; if ($n === 'imdb' || ((int)substr($n, 4) >= 51 && (int)substr($n, 4) <= 89)) { $em[$n] = $n . ':' . $x[2]; } }
    if (!isset($em['imdb'])) { sb_out(false, ['error' => $sbx_T('save.err_imdb')]); }
    $dci = implode(',', $em);
}

$sonKey = sb_keep('son_key', $old);
if (!preg_match('/^[A-Za-z0-9]{0,64}$/', $sonKey)) { sb_out(false, ['error' => $sbx_T('save.err_son_key')]); }
$sonUrl = rtrim(trim(str_replace(["\r", "\n", "\0", '"'], '', (string)($_POST['son_url'] ?? ''))), '/');
if ($sonUrl !== '' && !preg_match('#^https?://[A-Za-z0-9.\-]+(:\d{1,5})?(/[^\s"<>]*)?$#i', $sonUrl)) { sb_out(false, ['error' => $sbx_T('save.err_son_url')]); }
$wkWebDir = rtrim(trim((string)($_POST['wk_web_dir'] ?? '/mnt/cache/docker/streambox/web')), '/');
if (!wk_web_dir_ok($wkWebDir)) { sb_out(false, ['error' => $sbx_T('save.err_dir')]); }
$wkDelay = (string)($_POST['wk_delay'] ?? 'series');
if (!in_array($wkDelay, ['series', 'idx', 'all'], true)) { $wkDelay = 'series'; }

$oldNotify = is_array($old) ? sb_bool($old['notify'] ?? '0') : '0';
$newNotify = sb_bool($_POST['notify'] ?? '0');

$new = [
    'jf_host'     => $host,
    'jf_port'     => (string)sb_int($_POST['jf_port'] ?? 8096, 1, 65535, 8096),
    'jf_key'      => $key,
    'jf_url'      => $url,
    'em_on'       => sb_bool($_POST['em_on'] ?? '0'),
    'em_host'     => $emHost,
    'em_port'     => (string)sb_int($_POST['em_port'] ?? 8097, 1, 65535, 8097),
    'em_key'      => $emKey,
    'px_on'       => sb_bool($_POST['px_on'] ?? '0'),
    'px_host'     => $pxHost,
    'px_port'     => (string)sb_int($_POST['px_port'] ?? 32400, 1, 65535, 32400),
    'px_token'    => $pxTok,
    'px_dir'      => $pxDir,
    'streams_max' => (string)sb_int($_POST['streams_max'] ?? 8, 1, 30, 8),
    'added_rows'  => (string)sb_int($_POST['added_rows'] ?? 5, 0, 20, 5),
    'show_load'   => sb_bool($_POST['show_load'] ?? '1'),
    'socket_host' => $sockHost,
    'socket_id'   => (string)sb_int($_POST['socket_id'] ?? 0, 0, 3, 0),
    'notify'        => $newNotify,
    'dc_movies'     => $dcm,
    'dc_series'     => $dcs,
    'notify_settle' => (string)sb_int($_POST['notify_settle'] ?? 5, 1, 60, 5),
    'notify_wait'   => (string)sb_int($_POST['notify_wait'] ?? 30, 1, 240, 30),
    'weekly'        => sb_bool($_POST['weekly'] ?? '0'),
    'dc_weekly'     => $dcw,
    'dc_hu'         => $dch,
    'dc_imdb'       => $dci,
    'weekly_day'    => (string)sb_int($_POST['weekly_day'] ?? 5, 0, 6, 5),
    'weekly_hour'   => (string)sb_int($_POST['weekly_hour'] ?? 18, 0, 23, 18),
    'wk_show'       => (string)sb_int($_POST['wk_show'] ?? 1, 0, 2, 1),
    'wk_src'        => ((string)($_POST['wk_src'] ?? '') === 'own') ? 'own' : 'seedbox',
    'son_url'       => $sonUrl,
    'son_key'       => $sonKey,
    'wk_delay'      => $wkDelay,
    'wk_late'       => (string)sb_int($_POST['wk_late'] ?? 2, 1, 48, 2),
    'wk_dc'         => sb_bool($_POST['wk_dc'] ?? '0'),
    'wk_web'        => sb_bool($_POST['wk_web'] ?? '0'),
    'wk_web_dir'    => $wkWebDir,
    'wk_web_view'   => ((string)($_POST['wk_web_view'] ?? '') === 'row') ? 'row' : 'grid',
    'jx_on'         => sb_bool($_POST['jx_on'] ?? '0'),
    'jx_badge'      => ((string)($_POST['jx_badge'] ?? '') === 'poster') ? 'poster' : 'title',
    'hu_on'         => sb_bool($_POST['hu_on'] ?? '1'),
    'hu_mode'       => ((string)($_POST['hu_mode'] ?? '') === 'auto') ? 'auto' : 'suggest',
    'hu_ov'         => sb_bool($_POST['hu_ov'] ?? '1'),
    'hu_ti'         => sb_bool($_POST['hu_ti'] ?? '1'),
    'hu_mv'         => sb_bool($_POST['hu_mv'] ?? '1'),
    'hu_wait'       => (string)sb_int($_POST['hu_wait'] ?? 12, 0, 168, 12),
    'hu_lim'        => (string)sb_int($_POST['hu_lim'] ?? 30, 1, 200, 30),
];

$text = '';
foreach ($new as $k => $v) { $text .= $k . '="' . $v . '"' . "\n"; }

// Nicknames: {key: nickname}; key = Jellyfin user id, 'em:<Emby user id>' or 'px:<Plex account id>'. Only the servers whose
// list was on the page (nick_srv[]) are rewritten: the nicknames of a server that did not answer stay as they were.
$map = [];
$in  = $_POST['nick'] ?? [];
$shownSrv = array_values(array_intersect(['jf', 'em', 'px'], (array)($_POST['nick_srv'] ?? [])));
function sb_nick_srv($k) { return strpos($k, 'em:') === 0 ? 'em' : (strpos($k, 'px:') === 0 ? 'px' : 'jf'); }
$oldN = is_file($nfile) ? json_decode((string)@file_get_contents($nfile), true) : [];
if (is_array($oldN)) {
    foreach ($oldN as $k => $v) { if (!in_array(sb_nick_srv((string)$k), $shownSrv, true) && is_string($v) && $v !== '') { $map[(string)$k] = $v; } }
}
if (is_array($in)) {
    foreach ($in as $id => $v) {
        $id = (string)$id;
        if (!preg_match('/^(?:em:)?[0-9a-fA-F\-]{32,36}$|^px:[0-9]{1,12}$/', $id)) { continue; }
        if (!in_array(sb_nick_srv($id), $shownSrv, true)) { continue; }
        $v = trim(preg_replace('/[\x00-\x1f"\\\\]/u', '', (string)$v));
        if ($v === '') { continue; }
        if (preg_match('/^.{1,24}/us', $v, $m)) { $v = $m[0]; }
        $map[$id] = $v;
    }
}

if (!is_dir($dir)) { @mkdir($dir, 0755, true); }

function sb_write($path, $data) {
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $data) === false) { return false; }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        $ok = @file_put_contents($path, $data);
        @unlink($tmp);
        if ($ok === false) { return false; }
    }
    @chmod($path, 0600);
    return true;
}

if (!sb_write($file, $text)) { sb_out(false, ['error' => $sbx_T('save.err_write')]); }
// only touch the nickname list when at least one server's nickname list was part of the form
if ($shownSrv && !sb_write($nfile, json_encode((object)$map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))) {
    sb_out(false, ['error' => $sbx_T('save.err_nick')]);
}
@unlink('/tmp/streambox_added.json');
@unlink('/tmp/streambox_px_meta.json');
@unlink('/tmp/streambox_week.json');
@unlink('/tmp/streambox_delay.json');
// switched on again: start counting from now, do not announce what was added while it was off
if ($oldNotify !== '1' && $newNotify === '1') { @unlink($dir . '/notify_state.json'); }

$shown = $new;
unset($shown['jf_key'], $shown['em_key'], $shown['px_token'], $shown['son_key'], $shown['dc_movies'], $shown['dc_series'], $shown['dc_weekly'], $shown['dc_hu'], $shown['dc_imdb']);
sb_out(true, ['saved' => $shown, 'nicknames' => count($map)]);
