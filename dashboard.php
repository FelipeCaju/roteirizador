<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
$user = routerRequireAuth();
if($user['role']==='platform_admin'){header('Location: '.routerUrl('admin_billing.php'));exit;}
if($user['account_type']==='integration'){header('Location: '.routerUrl('api_clients.php'));exit;}

$stmt = routerDb()->prepare("SELECT status, COUNT(*) total FROM deliveries WHERE account_id = ? GROUP BY status");
$stmt->execute([(int) $user['account_id']]);
$counts = array_fill_keys(['draft', 'ready', 'routed', 'in_progress', 'delivered', 'not_delivered'], 0);
foreach ($stmt->fetchAll() as $row) {
    $counts[$row['status']] = (int) $row['total'];
}

routerPageStart('Painel', $user);
?>
<section class="hero">
  <div><p class="eyebrow"><?= routerEscape($user['account_type'] === 'autonomous' ? 'CONTA AUTÔNOMA' : 'CONTA EMPRESARIAL') ?></p>
  <h1>Olá, <?= routerEscape($user['name']) ?></h1>
  <p>Organize os endereços, calcule rotas e acompanhe cada entrega.</p></div>
  <a class="button primary" href="<?= routerEscape(routerUrl('route_new.php')) ?>">+ Nova rota</a>
</section>
<section class="stats">
  <article><span>Prontas</span><strong><?= $counts['ready'] ?></strong></article>
  <article><span>Em rota</span><strong><?= $counts['routed'] + $counts['in_progress'] ?></strong></article>
  <article><span>Entregues</span><strong><?= $counts['delivered'] ?></strong></article>
  <article><span>Não entregues</span><strong><?= $counts['not_delivered'] ?></strong></article>
</section>
<section class="empty-state">
  <div class="map-icon">⌖</div>
  <h2>Organize sua próxima rota</h2>
  <p>Cadastre os endereços das entregas e monte um lote com origem e destino final.</p>
  <a class="button secondary" href="<?= routerEscape(routerUrl('delivery_new.php')) ?>">Cadastrar entrega</a>
</section>
<?php routerPageEnd(); ?>
