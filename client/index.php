<?php
declare(strict_types=1);
define('GL_PORTAL', true);
require __DIR__ . '/_lib/core.php';

$u = gl_require_login();
$admin = ($u['rol'] ?? '') === 'admin';
$works = gl_works($admin ? null : (string)$u['client']);

gl_layout_start('Lucrările mele', $u);
?>
<div class="pagehead">
  <h1><?= $admin ? 'Toate lucrările' : 'Lucrările mele' ?></h1>
  <p class="lead"><?= $admin ? 'Vezi lucrările tuturor clienților.' : h(gl_client_name((string)$u['client'])) ?></p>
</div>

<?php if (!$works): ?>
  <p class="empty">Încă nu există lucrări publicate în contul tău. Rezultatele apar aici pe măsură ce sunt gata.</p>
<?php else: ?>
  <?php
  $groups = [];
  foreach ($works as $w) {
      $groups[$w['client']][] = $w;
  }
  ?>
  <?php foreach ($groups as $client => $list): ?>
    <?php if ($admin): ?><h2 class="client"><?= h(gl_client_name($client)) ?></h2><?php endif; ?>
    <div class="works">
      <?php foreach ($list as $w):
          $url = gl_url('r/' . $w['client'] . '/' . $w['slug'] . '/');
          $done = stripos($w['stadiu'], 'final') !== false;
      ?>
        <a class="work" href="<?= h($url) ?>">
          <span class="state<?= $done ? ' done' : '' ?>"><?= h($w['stadiu'] ?: 'Publicat') ?></span>
          <h3><?= h($w['titlu']) ?></h3>
          <?php if ($w['locatie']): ?><p class="loc"><?= h($w['locatie']) ?></p><?php endif; ?>
          <?php if ($w['descriere']): ?><p><?= h($w['descriere']) ?></p><?php endif; ?>
          <p class="meta">
            <?php if ($w['data']): ?><span><?= h(gl_date_ro($w['data'])) ?></span><?php endif; ?>
            <span>Actualizat <?= h(gl_date_ro(date('Y-m-d', $w['actualizat']))) ?></span>
          </p>
          <span class="open">Deschide raportul</span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php
gl_layout_end();
