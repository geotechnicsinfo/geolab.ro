<?php
/**
 * Crearea contului de administrator, o singură dată.
 * Funcționează numai cât există ~/portal/setup.token (valabil 48 h) și nu există niciun administrator.
 */
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

$tokenFile = gl_portal_dir() . '/setup.token';
$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$stored = is_file($tokenFile) ? trim((string)file_get_contents($tokenFile)) : '';
$fresh = $stored !== '' && time() - (int)filemtime($tokenFile) < 172800;
$hasAdmin = (bool)array_filter(gl_accounts(), fn($a) => ($a['rol'] ?? '') === 'admin');

if (!$fresh || $hasAdmin || $token === '' || !hash_equals($stored, $token)) {
    gl_not_found();
}

gl_session();
$err = '';
$name = 'johnny';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gl_check_csrf();
    $name = strtolower(trim((string)($_POST['cont'] ?? '')));
    $p1 = (string)($_POST['parola'] ?? '');
    $p2 = (string)($_POST['repeta'] ?? '');
    if (!preg_match('~^[a-z0-9][a-z0-9._-]{2,31}$~', $name)) {
        $err = 'Numele de cont: 3–32 caractere, litere mici, cifre, punct, cratimă.';
    } elseif (mb_strlen($p1) < 12) {
        $err = 'Parola trebuie să aibă cel puțin 12 caractere.';
    } elseif ($p1 !== $p2) {
        $err = 'Cele două parole nu coincid.';
    } else {
        $accounts = gl_accounts();
        $accounts[$name] = [
            'rol' => 'admin',
            'client' => '',
            'hash' => password_hash($p1, PASSWORD_DEFAULT),
            'activ' => true,
            'expira' => null,
            'creat' => date('c'),
        ];
        gl_save_accounts($accounts);
        @unlink($tokenFile);
        gl_login($name);
        gl_log('admin_creat');
        header('Location: ' . gl_url('admin.php'));
        exit;
    }
}

gl_layout_start('Configurare');
?>
<section class="login">
  <h1>Contul de administrator</h1>
  <p class="lead">Alege numele contului și parola cu care administrezi portalul. Pagina funcționează o singură dată.</p>
  <?php if ($err): ?><p class="alert" role="alert"><?= h($err) ?></p><?php endif; ?>
  <form method="post" class="form">
    <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>">
    <input type="hidden" name="t" value="<?= h($token) ?>">
    <label>Cont <input name="cont" value="<?= h($name) ?>" autocomplete="username" required></label>
    <label>Parolă (minimum 12 caractere) <input type="password" name="parola" autocomplete="new-password" minlength="12" required></label>
    <label>Repetă parola <input type="password" name="repeta" autocomplete="new-password" minlength="12" required></label>
    <button type="submit" class="btn">Creează contul</button>
  </form>
</section>
<?php
gl_layout_end();
