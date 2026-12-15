<?php
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

gl_session();
$next = gl_safe_next($_GET['next'] ?? $_POST['next'] ?? null);

if (gl_current()) {
    header('Location: ' . $next);
    exit;
}

$error = '';
$userIn = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gl_check_csrf();
    $userIn = strtolower(trim((string)($_POST['cont'] ?? '')));
    $pass = (string)($_POST['parola'] ?? '');

    if (gl_is_blocked($userIn)) {
        gl_log('login_blocat', ['incercare' => $userIn]);
        $error = 'Prea multe încercări greșite. Încearcă din nou peste 15 minute.';
    } else {
        $accounts = gl_accounts();
        $a = $accounts[$userIn] ?? null;
        // verificăm parola și pentru conturi inexistente, ca timpul de răspuns să nu le trădeze
        $hash = $a['hash'] ?? '$2y$10$iqcfW8WMwfnHhllz1RZwtulehcynQFm3btKF92aag56w4yMJpkr8m';
        $passOk = password_verify($pass, $hash) && $a !== null;
        if ($passOk && gl_account_usable($a)) {
            gl_clear_fails($userIn);
            gl_login($userIn);
            if (password_needs_rehash($a['hash'], PASSWORD_DEFAULT)) {
                $accounts[$userIn]['hash'] = password_hash($pass, PASSWORD_DEFAULT);
            }
            $accounts[$userIn]['ultima'] = date('c');
            gl_save_accounts($accounts);
            gl_log('login');
            header('Location: ' . $next);
            exit;
        }
        gl_record_fail($userIn);
        gl_log($passOk ? 'login_inactiv' : 'login_gresit', ['incercare' => $userIn]);
        $error = $passOk
            ? 'Contul nu mai este activ. Contactează laboratorul dacă ai nevoie de acces.'
            : 'Numele de cont sau parola nu sunt corecte.';
    }
}

gl_layout_start('Autentificare');
?>
<section class="login">
  <h1>Zona clienților</h1>
  <p class="lead">Rezultatele lucrărilor executate de laboratorul BBCGEOTECHNIC, pe măsură ce apar.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= h($error) ?></p><?php endif; ?>
  <form method="post" action="<?= h(gl_url('login.php')) ?>" class="form">
    <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label>Cont <input name="cont" autocomplete="username" autocapitalize="none" spellcheck="false" required value="<?= h($userIn) ?>"></label>
    <label>Parolă <input name="parola" type="password" autocomplete="current-password" required></label>
    <button type="submit" class="btn">Intră</button>
  </form>
</section>
<?php
gl_layout_end();
