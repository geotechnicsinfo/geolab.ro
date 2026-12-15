<?php
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

$u = gl_require_login();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gl_check_csrf();
    $old = (string)($_POST['veche'] ?? '');
    $new = (string)($_POST['noua'] ?? '');
    $rep = (string)($_POST['repeta'] ?? '');
    $accounts = gl_accounts();
    $a = $accounts[$u['nume']] ?? null;
    if (!$a || !password_verify($old, $a['hash'])) {
        $err = 'Parola actuală nu este corectă.';
    } elseif (mb_strlen($new) < 10) {
        $err = 'Parola nouă trebuie să aibă cel puțin 10 caractere.';
    } elseif ($new !== $rep) {
        $err = 'Cele două parole noi nu coincid.';
    } else {
        $accounts[$u['nume']]['hash'] = password_hash($new, PASSWORD_DEFAULT);
        $accounts[$u['nume']]['parola_schimbata'] = date('c');
        gl_save_accounts($accounts);
        gl_log('parola_schimbata');
        $msg = 'Parola a fost schimbată.';
    }
}

gl_layout_start('Parola', $u);
?>
<div class="pagehead"><h1>Schimbă parola</h1></div>
<?php if ($msg): ?><p class="ok" role="status"><?= h($msg) ?></p><?php endif; ?>
<?php if ($err): ?><p class="alert" role="alert"><?= h($err) ?></p><?php endif; ?>
<form method="post" class="form narrow">
  <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>">
  <input type="text" name="cont" value="<?= h($u['nume']) ?>" autocomplete="username" hidden>
  <label>Parola actuală <input type="password" name="veche" autocomplete="current-password" required></label>
  <label>Parola nouă (minimum 10 caractere) <input type="password" name="noua" autocomplete="new-password" minlength="10" required></label>
  <label>Repetă parola nouă <input type="password" name="repeta" autocomplete="new-password" minlength="10" required></label>
  <button type="submit" class="btn">Salvează</button>
</form>
<?php
gl_layout_end();
