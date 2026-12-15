<?php
/**
 * Servește fișierele rapoartelor din ~/rapoarte/<client>/<lucrare>/...
 * numai pentru un cont autentificat al acelui client (sau administratorul).
 * Adresa: /client/r/<client>/<lucrare>/<cale>
 */
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
$path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
$prefix = gl_base() . '/r/';
if (!str_starts_with($path, $prefix)) {
    gl_not_found();
}
$rest = substr($path, strlen($prefix));

if (!preg_match('~^(' . GL_SLUG . ')/(' . GL_SLUG . ')(/.*)?$~', $rest, $m)) {
    gl_not_found();
}
[$client, $work] = [$m[1], $m[2]];
$sub = $m[3] ?? '';

// fără bară la final, adresele relative din raport nu ar funcționa
if ($sub === '') {
    header('Location: ' . $prefix . $client . '/' . $work . '/', true, 301);
    exit;
}

$u = gl_require_login();
if (($u['rol'] ?? '') !== 'admin' && ($u['client'] ?? '') !== $client) {
    gl_log('acces_refuzat', ['cale' => $rest]);
    gl_not_found();
}

// fiecare segment: fără .., fără fișiere ascunse sau interne (încep cu . sau _)
$segments = explode('/', ltrim($sub, '/'));
$isDirRequest = str_ends_with($sub, '/');
if ($isDirRequest) {
    array_pop($segments);
}
foreach ($segments as $s) {
    if ($s === '' || $s[0] === '.' || $s[0] === '_' || str_contains($s, "\0") || str_contains($s, '\\')) {
        gl_not_found();
    }
}

$base = realpath(gl_reports_dir() . "/$client/$work");
if ($base === false) {
    gl_not_found();
}
$file = $base . ($segments ? '/' . implode('/', $segments) : '');
if (is_dir($file)) {
    if (!$isDirRequest) {
        header('Location: ' . $prefix . $client . '/' . $work . $sub . '/', true, 301);
        exit;
    }
    $file .= '/index.html';
}
$real = realpath($file);
if ($real === false || !is_file($real) || !str_starts_with($real, $base . '/')) {
    gl_not_found();
}

$types = [
    'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8', 'geojson' => 'application/geo+json; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8', 'xml' => 'application/xml; charset=utf-8',
    'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon',
    'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf',
    'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg',
    'pdf' => 'application/pdf', 'zip' => 'application/zip',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xls' => 'application/vnd.ms-excel',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'dxf' => 'application/dxf', 'dwg' => 'application/acad', 'kml' => 'application/vnd.google-earth.kml+xml',
    'glb' => 'model/gltf-binary', 'gltf' => 'model/gltf+json', 'bin' => 'application/octet-stream',
    'wasm' => 'application/wasm',
];
$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
$type = $types[$ext] ?? 'application/octet-stream';

// jurnal: deschiderea paginilor și descărcarea documentelor (nu fiecare imagine)
$partial = isset($_SERVER['HTTP_RANGE']) && !preg_match('~^bytes=0-~', (string)$_SERVER['HTTP_RANGE']);
if (!$partial && in_array($ext, ['html', 'htm', 'pdf', 'zip', 'xlsx', 'xls', 'docx', 'dxf', 'dwg', 'csv', 'txt', 'mp4', 'kml'], true)) {
    gl_log('vizualizare', ['client' => $client, 'lucrare' => $work, 'fisier' => substr($real, strlen($base) + 1)]);
}
session_write_close(); // nu ținem sesiunea blocată cât se trimite fișierul

$size = (int)filesize($real);
$mtime = (int)filemtime($real);
$etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';

// rapoartele încarcă hărți (OpenStreetMap, Esri) care cer să știe site-ul de origine;
// se trimite doar domeniul (https://geolab.ro), nu și calea raportului
gl_headers('strict-origin-when-cross-origin');
header('Content-Type: ' . $type);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);
header('Accept-Ranges: bytes');
$static = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'woff2', 'woff', 'ttf', 'mp4', 'webm', 'glb', 'bin'], true);
header('Cache-Control: private, ' . ($static ? 'max-age=86400' : 'no-cache'));
if (in_array($ext, ['zip', 'xlsx', 'xls', 'docx', 'dxf', 'dwg'], true)) {
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(basename($real)));
}

$inm = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
$ims = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
if (($inm !== '' && trim($inm) === $etag) || ($inm === '' && $ims !== '' && strtotime($ims) >= $mtime)) {
    http_response_code(304);
    exit;
}

$start = 0;
$end = $size - 1;
if (isset($_SERVER['HTTP_RANGE']) && preg_match('~^bytes=(\d*)-(\d*)$~', trim($_SERVER['HTTP_RANGE']), $r) && ($r[1] !== '' || $r[2] !== '')) {
    if ($r[1] === '') {          // ultimii N octeți
        $start = max(0, $size - (int)$r[2]);
    } else {
        $start = (int)$r[1];
        $end = $r[2] === '' ? $size - 1 : min((int)$r[2], $size - 1);
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$length = $end - $start + 1;
header('Content-Length: ' . $length);
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}

while (ob_get_level()) {
    ob_end_clean();
}
$fh = fopen($real, 'rb');
fseek($fh, $start);
$left = $length;
while ($left > 0 && !feof($fh)) {
    $chunk = fread($fh, (int)min(65536, $left));
    if ($chunk === false) {
        break;
    }
    echo $chunk;
    $left -= strlen($chunk);
    flush();
}
fclose($fh);
