<?php
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

$u = gl_require_admin();
$flash = '';
$err = '';
$shownPassword = null; // [cont, parolă] afișate o singură dată

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    gl_check_csrf();
    $act = (string)($_POST['actiune'] ?? '');
    $accounts = gl_accounts();
    $clients = gl_clients();
    $name = strtolower(trim((string)($_POST['cont'] ?? '')));
    $date = trim((string)($_POST['expira'] ?? ''));
    $date = preg_match('~^\d{4}-\d{2}-\d{2}$~', $date) ? $date : null;

    switch ($act) {
        case 'cont_nou':
            $client = strtolower(trim((string)($_POST['client'] ?? '')));
            $clientName = trim((string)($_POST['client_nume'] ?? ''));
            if (!preg_match('~^[a-z0-9][a-z0-9._-]{2,31}$~', $name)) {
                $err = 'Numele de cont: 3–32 caractere, litere mici, cifre, punct, cratimă.';
            } elseif (isset($accounts[$name])) {
                $err = 'Contul există deja.';
            } elseif (!gl_valid_slug($client)) {
                $err = 'Codul clientului: litere mici, cifre și cratimă (de exemplu geosond).';
            } else {
                $pass = gl_new_password();
                $accounts[$name] = [
                    'rol' => 'client',
                    'client' => $client,
                    'hash' => password_hash($pass, PASSWORD_DEFAULT),
                    'activ' => true,
                    'expira' => $date,
                    'creat' => date('c'),
                ];
                gl_save_accounts($accounts);
                if ($clientName !== '' || !isset($clients[$client])) {
                    $clients[$client] = $clientName !== '' ? $clientName : ($clients[$client] ?? $client);
                    gl_save_clients($clients);
                }
                @mkdir(gl_reports_dir() . '/' . $client, 0755, true);
                gl_log('cont_creat', ['pentru' => $name, 'client' => $client]);
                $shownPassword = [$name, $pass];
            }
            break;

        case 'reseteaza':
            if (isset($accounts[$name]) && $name !== $u['nume']) {
                $pass = gl_new_password();
                $accounts[$name]['hash'] = password_hash($pass, PASSWORD_DEFAULT);
                gl_save_accounts($accounts);
                gl_log('parola_resetata', ['pentru' => $name]);
                $shownPassword = [$name, $pass];
            }
            break;

        case 'comuta':
            if (isset($accounts[$name]) && $name !== $u['nume']) {
                $accounts[$name]['activ'] = empty($accounts[$name]['activ']);
                gl_save_accounts($accounts);
                gl_log($accounts[$name]['activ'] ? 'cont_activat' : 'cont_dezactivat', ['pentru' => $name]);
                $flash = 'Contul ' . $name . ' este acum ' . ($accounts[$name]['activ'] ? 'activ.' : 'inactiv.');
            }
            break;

        case 'expirare':
            if (isset($accounts[$name])) {
                $accounts[$name]['expira'] = $date;
                gl_save_accounts($accounts);
                gl_log('expirare_schimbata', ['pentru' => $name, 'expira' => $date]);
                $flash = 'Data de expirare pentru ' . $name . ' a fost salvată.';
            }
            break;

        case 'sterge':
            if (isset($accounts[$name]) && $name !== $u['nume'] && ($_POST['confirm'] ?? '') === 'da') {
                unset($accounts[$name]);
                gl_save_accounts($accounts);
                gl_log('cont_sters', ['pentru' => $name]);
                $flash = 'Contul ' . $name . ' a fost șters.';
            } elseif (($_POST['confirm'] ?? '') !== 'da') {
                $err = 'Bifează confirmarea ca să ștergi contul.';
            }
            break;

        case 'client_nume':
            $client = (string)($_POST['client'] ?? '');
            if (gl_valid_slug($client)) {
                $clients[$client] = trim((string)($_POST['client_nume'] ?? '')) ?: $client;
                gl_save_clients($clients);
                $flash = 'Numele clientului a fost salvat.';
            }
            break;

        case 'lucrare':
            $client = strtolower(trim((string)($_POST['client'] ?? '')));
            $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
            if (!gl_valid_slug($client) || !gl_valid_slug($slug)) {
                $err = 'Codurile clientului și ale lucrării: litere mici, cifre și cratimă.';
                break;
            }
            $dir = gl_reports_dir() . "/$client/$slug";
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                $err = 'Nu pot crea folderul lucrării.';
                break;
            }
            $meta = gl_read_json("$dir/_lucrare.json", []);
            foreach (['titlu', 'locatie', 'stadiu', 'descriere'] as $k) {
                $meta[$k] = trim((string)($_POST[$k] ?? ''));
            }
            $d = trim((string)($_POST['data'] ?? ''));
            $meta['data'] = preg_match('~^\d{4}-\d{2}-\d{2}$~', $d) ? $d : '';
            gl_write_json("$dir/_lucrare.json", $meta);
            @chmod("$dir/_lucrare.json", 0644);
            gl_log('lucrare_salvata', ['client' => $client, 'lucrare' => $slug]);
            $flash = 'Lucrarea ' . ($meta['titlu'] ?: $slug) . ' a fost salvată.';
            break;
    }
}

$accounts = gl_accounts();
$clients = gl_clients();
$works = gl_works(null);
$filter = (string)($_GET['cont'] ?? '');
$log = gl_log_tail(400);
if ($filter !== '') {
    $log = array_values(array_filter($log, fn($r) => ($r['cont'] ?? '') === $filter || ($r['incercare'] ?? '') === $filter || ($r['pentru'] ?? '') === $filter));
}
$log = array_slice($log, 0, 200);
$evNames = [
    'login' => 'Autentificare', 'login_gresit' => 'Parolă greșită', 'login_inactiv' => 'Cont inactiv sau expirat', 'login_blocat' => 'Blocat (prea multe încercări)',
    'logout' => 'Ieșire', 'vizualizare' => 'A deschis', 'acces_refuzat' => 'Acces refuzat',
    'parola_schimbata' => 'Și-a schimbat parola', 'parola_resetata' => 'Parolă resetată', 'cont_creat' => 'Cont creat',
    'cont_activat' => 'Cont activat', 'cont_dezactivat' => 'Cont dezactivat', 'cont_sters' => 'Cont șters',
    'expirare_schimbata' => 'Expirare schimbată', 'lucrare_salvata' => 'Lucrare salvată', 'admin_creat' => 'Administrator creat',
];

gl_layout_start('Administrare', $u);
?>
<div class="pagehead"><h1>Administrare</h1></div>

<?php if ($shownPassword): ?>
  <div class="secret" role="status">
    <p>Parola pentru contul <b><?= h($shownPassword[0]) ?></b>. O vezi acum o singură dată; trimite-o clientului.</p>
    <p class="pw"><?= h($shownPassword[1]) ?></p>
    <p>Adresa de intrare: <b>https://geolab.ro/client/</b></p>
  </div>
<?php endif; ?>
<?php if ($flash): ?><p class="ok" role="status"><?= h($flash) ?></p><?php endif; ?>
<?php if ($err): ?><p class="alert" role="alert"><?= h($err) ?></p><?php endif; ?>

<section class="block">
  <h2>Conturi</h2>
  <table class="list">
    <thead><tr><th>Cont</th><th>Client</th><th>Stare</th><th>Expiră</th><th>Ultima intrare</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($accounts as $name => $a): $self = $name === $u['nume']; ?>
      <tr>
        <td><b><?= h($name) ?></b><?= ($a['rol'] ?? '') === 'admin' ? ' <span class="tag">admin</span>' : '' ?></td>
        <td><?= h(($a['client'] ?? '') !== '' ? gl_client_name($a['client']) : '—') ?></td>
        <td><?= gl_account_usable($a) ? 'activ' : '<span class="off">' . (empty($a['activ']) ? 'inactiv' : 'expirat') . '</span>' ?></td>
        <td><?= h($a['expira'] ?? '') ?: '—' ?></td>
        <td><?= !empty($a['ultima']) ? h(date('d.m.Y H:i', strtotime($a['ultima']))) : '—' ?></td>
        <td class="actions">
          <a href="?cont=<?= h(rawurlencode($name)) ?>#jurnal">jurnal</a>
          <?php if (!$self): ?>
          <details><summary>modifică</summary>
            <form method="post"><input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="cont" value="<?= h($name) ?>">
              <button name="actiune" value="reseteaza">Parolă nouă</button>
              <button name="actiune" value="comuta"><?= empty($a['activ']) ? 'Activează' : 'Dezactivează' ?></button>
            </form>
            <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="cont" value="<?= h($name) ?>">
              <label>Expiră <input type="date" name="expira" value="<?= h($a['expira'] ?? '') ?>"></label>
              <button name="actiune" value="expirare">Salvează</button>
            </form>
            <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="cont" value="<?= h($name) ?>">
              <label class="check"><input type="checkbox" name="confirm" value="da"> confirm</label>
              <button name="actiune" value="sterge" class="danger">Șterge contul</button>
            </form>
          </details>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <details class="add"><summary>Cont nou</summary>
    <form method="post" class="form grid">
      <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="actiune" value="cont_nou">
      <label>Nume cont <input name="cont" placeholder="geosond" required></label>
      <label>Cod client <input name="client" placeholder="geosond" required list="clienti"></label>
      <label>Numele firmei <input name="client_nume" placeholder="GEOSOND SA"></label>
      <label>Expiră (opțional) <input type="date" name="expira"></label>
      <datalist id="clienti"><?php foreach ($clients as $c => $n): ?><option value="<?= h($c) ?>"><?= h($n) ?></option><?php endforeach; ?></datalist>
      <button type="submit" class="btn">Creează contul</button>
    </form>
    <p class="hint">Parola se generează automat și apare o singură dată. Codul clientului este numele folderului cu rapoartele lui.</p>
  </details>
</section>

<section class="block">
  <h2>Lucrări</h2>
  <table class="list">
    <thead><tr><th>Client</th><th>Lucrare</th><th>Stadiu</th><th>Data</th><th>Actualizat</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($works as $w): ?>
      <tr>
        <td><?= h(gl_client_name($w['client'])) ?></td>
        <td><a href="<?= h(gl_url('r/' . $w['client'] . '/' . $w['slug'] . '/')) ?>"><?= h($w['titlu']) ?></a><br><small><?= h($w['client'] . '/' . $w['slug']) ?></small></td>
        <td><?= h($w['stadiu']) ?></td>
        <td><?= h($w['data']) ?></td>
        <td><?= h(date('d.m.Y H:i', $w['actualizat'])) ?></td>
        <td class="actions">
          <details><summary>modifică</summary>
            <form method="post" class="form grid">
              <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="actiune" value="lucrare">
              <input type="hidden" name="client" value="<?= h($w['client']) ?>"><input type="hidden" name="slug" value="<?= h($w['slug']) ?>">
              <label>Titlu <input name="titlu" value="<?= h($w['titlu']) ?>"></label>
              <label>Locație <input name="locatie" value="<?= h($w['locatie']) ?>"></label>
              <label>Stadiu <input name="stadiu" value="<?= h($w['stadiu']) ?>" list="stadii"></label>
              <label>Data <input type="date" name="data" value="<?= h($w['data']) ?>"></label>
              <label class="wide">Descriere <input name="descriere" value="<?= h($w['descriere']) ?>"></label>
              <button type="submit" class="btn">Salvează</button>
            </form>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <datalist id="stadii"><option value="În lucru"><option value="Rezultate parțiale"><option value="Finalizat"></datalist>

  <details class="add"><summary>Lucrare nouă</summary>
    <form method="post" class="form grid">
      <input type="hidden" name="csrf" value="<?= h(gl_csrf()) ?>"><input type="hidden" name="actiune" value="lucrare">
      <label>Cod client <input name="client" required list="clienti"></label>
      <label>Cod lucrare <input name="slug" placeholder="romanesti" required></label>
      <label>Titlu <input name="titlu" required></label>
      <label>Locație <input name="locatie"></label>
      <label>Stadiu <input name="stadiu" value="În lucru" list="stadii"></label>
      <label>Data <input type="date" name="data" value="<?= h(date('Y-m-d')) ?>"></label>
      <label class="wide">Descriere <input name="descriere"></label>
      <button type="submit" class="btn">Creează lucrarea</button>
    </form>
    <p class="hint">Creează folderul <code>~/rapoarte/&lt;client&gt;/&lt;lucrare&gt;/</code>; fișierele raportului se urcă apoi acolo.</p>
  </details>
</section>

<section class="block" id="jurnal">
  <h2>Jurnal de acces<?= $filter !== '' ? ': ' . h($filter) . ' <a class="small" href="?#jurnal">toate</a>' : '' ?></h2>
  <table class="list log">
    <thead><tr><th>Când</th><th>Cont</th><th>Ce</th><th>Detalii</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($log as $r): ?>
      <tr>
        <td><?= h(date('d.m.Y H:i:s', strtotime((string)$r['t']))) ?></td>
        <td><?= h((string)($r['cont'] ?? $r['incercare'] ?? '')) ?></td>
        <td><?= h($evNames[$r['ev']] ?? (string)$r['ev']) ?></td>
        <td><?= h(trim(implode(' ', array_filter([
            isset($r['lucrare']) ? ($r['client'] . '/' . $r['lucrare']) : null,
            $r['fisier'] ?? null, $r['cale'] ?? null,
            isset($r['pentru']) ? ('cont ' . $r['pentru']) : null,
        ])))) ?></td>
        <td><?= h((string)($r['ip'] ?? '')) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$log): ?><tr><td colspan="5">Nicio înregistrare.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>
<?php
gl_layout_end();
