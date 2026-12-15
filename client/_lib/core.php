<?php
/**
 * Portal clienți geolab.ro: funcții comune.
 *
 * Pe server:
 *   ~/geolab.ro/client/      codul (acest folder)
 *   ~/portal/                conturi.json, clienti.json, acces.log, throttle.json, sesiuni/
 *   ~/rapoarte/<client>/<lucrare>/   rapoartele (+ _lucrare.json cu titlu, stadiu, dată)
 */
declare(strict_types=1);

if (!defined('GL_PORTAL')) {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Europe/Bucharest');

const GL_IDLE = 7200;          // sesiune: 2 h fără activitate
const GL_MAX_AGE = 43200;      // sesiune: maximum 12 h
const GL_FAIL_WINDOW = 900;    // fereastra pentru încercări greșite: 15 min
const GL_FAIL_MAX_USER = 5;    // încercări greșite pe cont în fereastră
const GL_FAIL_MAX_IP = 15;     // încercări greșite pe IP în fereastră
const GL_SLUG = '[a-z0-9][a-z0-9-]{0,62}';

function gl_home(): string
{
    $h = getenv('GL_HOME');
    return $h !== false && $h !== '' ? rtrim($h, '/') : dirname(__DIR__, 3);
}

function gl_portal_dir(): string
{
    return gl_home() . '/portal';
}

function gl_reports_dir(): string
{
    return gl_home() . '/rapoarte';
}

function gl_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function gl_base(): string
{
    // calea portalului pe site, de ex. /client
    return getenv('GL_BASE') ?: '/client';
}

function gl_url(string $path = ''): string
{
    return gl_base() . '/' . ltrim($path, '/');
}

function gl_headers(string $referrer = 'same-origin'): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: ' . $referrer);
    header('X-Frame-Options: SAMEORIGIN');
}

function gl_page_headers(): void
{
    gl_headers();
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'");
}

function gl_ensure_dirs(): void
{
    foreach ([gl_portal_dir(), gl_portal_dir() . '/sesiuni'] as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0700, true);
        }
    }
}

/* ---------- fișiere JSON ---------- */

function gl_read_json(string $file, array $default = []): array
{
    if (!is_file($file)) {
        return $default;
    }
    $fh = fopen($file, 'rb');
    if (!$fh) {
        return $default;
    }
    flock($fh, LOCK_SH);
    $s = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $d = json_decode((string)$s, true);
    return is_array($d) ? $d : $default;
}

function gl_write_json(string $file, array $data): void
{
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Nu pot scrie ' . basename($file));
    }
    @chmod($tmp, 0600);
    rename($tmp, $file);
}

/* ---------- conturi și clienți ---------- */

function gl_accounts(): array
{
    return gl_read_json(gl_portal_dir() . '/conturi.json', ['conturi' => []])['conturi'] ?? [];
}

function gl_save_accounts(array $accounts): void
{
    ksort($accounts);
    gl_write_json(gl_portal_dir() . '/conturi.json', ['conturi' => $accounts]);
}

function gl_clients(): array
{
    return gl_read_json(gl_portal_dir() . '/clienti.json', ['clienti' => []])['clienti'] ?? [];
}

function gl_save_clients(array $clients): void
{
    ksort($clients);
    gl_write_json(gl_portal_dir() . '/clienti.json', ['clienti' => $clients]);
}

function gl_client_name(string $slug): string
{
    return gl_clients()[$slug] ?? $slug;
}

function gl_account_usable(?array $a): bool
{
    if (!$a || empty($a['activ'])) {
        return false;
    }
    if (!empty($a['expira']) && $a['expira'] < date('Y-m-d')) {
        return false;
    }
    return true;
}

function gl_new_password(): string
{
    // 3 grupe de câte 4 caractere, fără caractere ușor de confundat (0/O, 1/l/I)
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $out = [];
    for ($g = 0; $g < 3; $g++) {
        $s = '';
        for ($i = 0; $i < 4; $i++) {
            $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $out[] = $s;
    }
    return implode('-', $out);
}

/* ---------- jurnal ---------- */

function gl_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function gl_log(string $event, array $extra = []): void
{
    $row = array_merge([
        't' => date('c'),
        'ev' => $event,
        'cont' => $_SESSION['cont'] ?? null,
        'ip' => gl_ip(),
    ], $extra);
    $file = gl_portal_dir() . '/acces.log';
    $new = !is_file($file);
    @file_put_contents(
        $file,
        json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
        FILE_APPEND | LOCK_EX
    );
    if ($new) {
        @chmod($file, 0600);
    }
}

function gl_log_tail(int $n = 300): array
{
    $file = gl_portal_dir() . '/acces.log';
    if (!is_file($file)) {
        return [];
    }
    $size = filesize($file);
    $fh = fopen($file, 'rb');
    $chunk = min($size, 512 * 1024);
    fseek($fh, -$chunk, SEEK_END);
    $data = fread($fh, $chunk);
    fclose($fh);
    $lines = array_filter(explode("\n", (string)$data));
    if ($chunk < $size) {
        array_shift($lines); // prima linie poate fi tăiată
    }
    $rows = [];
    foreach (array_slice(array_reverse($lines), 0, $n) as $l) {
        $r = json_decode($l, true);
        if (is_array($r)) {
            $rows[] = $r;
        }
    }
    return $rows;
}

/* ---------- limitarea încercărilor de autentificare ---------- */

function gl_throttle_file(): string
{
    return gl_portal_dir() . '/throttle.json';
}

function gl_throttle_keys(string $user): array
{
    return ['ip:' . hash('sha256', gl_ip()), 'cont:' . strtolower($user)];
}

function gl_throttle_state(): array
{
    $t = gl_read_json(gl_throttle_file(), []);
    $cut = time() - GL_FAIL_WINDOW;
    foreach ($t as $k => $list) {
        $t[$k] = array_values(array_filter((array)$list, fn($ts) => $ts > $cut));
        if (!$t[$k]) {
            unset($t[$k]);
        }
    }
    return $t;
}

function gl_is_blocked(string $user): bool
{
    [$ipKey, $userKey] = gl_throttle_keys($user);
    $t = gl_throttle_state();
    return count($t[$ipKey] ?? []) >= GL_FAIL_MAX_IP || count($t[$userKey] ?? []) >= GL_FAIL_MAX_USER;
}

function gl_record_fail(string $user): void
{
    $t = gl_throttle_state();
    foreach (gl_throttle_keys($user) as $k) {
        $t[$k][] = time();
    }
    gl_write_json(gl_throttle_file(), $t);
}

function gl_clear_fails(string $user): void
{
    $t = gl_throttle_state();
    unset($t[gl_throttle_keys($user)[1]]);
    gl_write_json(gl_throttle_file(), $t);
}

/* ---------- sesiune ---------- */

function gl_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    gl_ensure_dirs();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)GL_MAX_AGE);
    session_save_path(gl_portal_dir() . '/sesiuni');
    session_name('GLCLIENT');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => gl_base() . '/',
        'secure' => gl_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Contul autentificat, sau null. Verifică la fiecare cerere că este încă activ și neexpirat. */
function gl_current(): ?array
{
    gl_session();
    $name = $_SESSION['cont'] ?? null;
    if (!$name) {
        return null;
    }
    $now = time();
    if ($now - (int)($_SESSION['start'] ?? 0) > GL_MAX_AGE || $now - (int)($_SESSION['seen'] ?? 0) > GL_IDLE) {
        gl_logout();
        return null;
    }
    $a = gl_accounts()[$name] ?? null;
    if (!gl_account_usable($a)) {
        gl_logout();
        return null;
    }
    $_SESSION['seen'] = $now;
    $a['nume'] = $name;
    return $a;
}

function gl_login(string $name): void
{
    gl_session();
    session_regenerate_id(true);
    $_SESSION = ['cont' => $name, 'start' => time(), 'seen' => time(), 'csrf' => bin2hex(random_bytes(16))];
}

function gl_logout(): void
{
    gl_session();
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}

function gl_require_login(): array
{
    $u = gl_current();
    if (!$u) {
        $next = $_SERVER['REQUEST_URI'] ?? gl_url('');
        header('Location: ' . gl_url('login.php') . '?next=' . rawurlencode($next));
        exit;
    }
    return $u;
}

function gl_require_admin(): array
{
    $u = gl_require_login();
    if (($u['rol'] ?? '') !== 'admin') {
        gl_not_found();
    }
    return $u;
}

function gl_csrf(): string
{
    gl_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function gl_check_csrf(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(gl_csrf(), $sent)) {
        http_response_code(400);
        exit('Formularul a expirat. Reîncarcă pagina și încearcă din nou.');
    }
}

function gl_safe_next(?string $next): string
{
    $next = (string)$next;
    // doar adrese din portal, fără alt domeniu
    if ($next !== '' && str_starts_with($next, gl_base() . '/') && !str_contains($next, '//') && !str_contains($next, '\\')) {
        return $next;
    }
    return gl_url('');
}

function gl_not_found(): never
{
    gl_headers();
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Nu există</title><p>Pagina nu există.</p>';
    exit;
}

/* ---------- lucrări ---------- */

function gl_valid_slug(string $s): bool
{
    return (bool)preg_match('~^' . GL_SLUG . '$~', $s);
}

/** Lucrările unui client (sau ale tuturor, dacă $client e null), cele mai noi primele. */
function gl_works(?string $client): array
{
    $root = gl_reports_dir();
    $out = [];
    $clients = $client === null ? (is_dir($root) ? scandir($root) : []) : [$client];
    foreach ($clients as $c) {
        if (!gl_valid_slug($c) || !is_dir("$root/$c")) {
            continue;
        }
        foreach (scandir("$root/$c") as $w) {
            if (!gl_valid_slug($w) || !is_dir("$root/$c/$w")) {
                continue;
            }
            $meta = gl_read_json("$root/$c/$w/_lucrare.json", []);
            $out[] = [
                'client' => $c,
                'slug' => $w,
                'titlu' => (string)($meta['titlu'] ?? $w),
                'locatie' => (string)($meta['locatie'] ?? ''),
                'stadiu' => (string)($meta['stadiu'] ?? ''),
                'data' => (string)($meta['data'] ?? ''),
                'descriere' => (string)($meta['descriere'] ?? ''),
                'actualizat' => gl_last_update("$root/$c/$w"),
            ];
        }
    }
    usort($out, fn($a, $b) => [$b['data'], $b['actualizat']] <=> [$a['data'], $a['actualizat']]);
    return $out;
}

function gl_last_update(string $dir): int
{
    $t = 0;
    foreach (['index.html', 'data.json', 'cpt.json'] as $f) {
        if (is_file("$dir/$f")) {
            $t = max($t, (int)filemtime("$dir/$f"));
        }
    }
    return $t ?: (int)filemtime($dir);
}

/* ---------- afișare ---------- */

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function gl_date_ro(string $iso): string
{
    $luni = ['', 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
    if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $iso, $m)) {
        return $iso;
    }
    return (int)$m[3] . ' ' . $luni[(int)$m[2]] . ' ' . $m[1];
}

function gl_layout_start(string $title, ?array $user = null): void
{
    gl_page_headers();
    header('Content-Type: text/html; charset=utf-8');
    $css = gl_url('portal.css') . '?v=' . @filemtime(__DIR__ . '/../portal.css');
    echo '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . h($title) . ' – BBCGEOTECHNIC</title>'
        . '<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">'
        . '<link rel="stylesheet" href="' . h($css) . '"></head><body>';
    echo '<header class="bar"><div class="wrap">'
        . '<a class="brand" href="/">BBCGEOTECHNIC<i></i></a>';
    echo '<nav>';
    echo '<a class="home" href="/"><svg viewBox="0 0 16 16" width="15" height="15" aria-hidden="true"><path d="M2 7.5 8 2.5l6 5M3.8 6.2V13.5h3.2v-4h2v4h3.2V6.2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/></svg>Acasă</a>';
    if ($user) {
        echo '<a href="' . h(gl_url('')) . '">Lucrările mele</a>';
        if (($user['rol'] ?? '') === 'admin') {
            echo '<a href="' . h(gl_url('admin.php')) . '">Administrare</a>';
        }
        echo '<a href="' . h(gl_url('parola.php')) . '">Parola</a>';
        echo '<form method="post" action="' . h(gl_url('logout.php')) . '"><input type="hidden" name="csrf" value="' . h(gl_csrf()) . '"><button type="submit">Ieșire</button></form>';
    }
    echo '</nav>';
    echo '</div></header><main class="wrap">';
}

function gl_layout_end(): void
{
    echo '</main><footer class="wrap"><span>© ' . date('Y') . ' BBCGEOTECHNIC S.R.L.</span><span>Laborator de analize și încercări în activitatea de construcții</span></footer></body></html>';
}
