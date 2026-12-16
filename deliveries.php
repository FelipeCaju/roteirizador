<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
$user = routerRequireAuth();

$filter = (string) ($_GET['filter'] ?? 'all');
$filters = [
    'all' => ['label' => 'Todas', 'where' => "d.status <> 'cancelled'"],
    'available' => ['label' => 'Disponíveis', 'where' => "d.status = 'ready'"],
    'in_route' => ['label' => 'Em rota', 'where' => "d.status IN ('routed','in_progress')"],
];
if (!isset($filters[$filter])) $filter = 'all';
$stmt = routerDb()->prepare("SELECT d.*,c.name AS api_client_name,source_account.name AS source_account_name,
    (SELECT rj.id FROM route_job_deliveries rjd JOIN route_jobs rj ON rj.id=rjd.route_job_id LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rjd.delivery_id=d.id AND rj.account_id=d.account_id AND rj.status<>'cancelled' AND (r.id IS NULL OR r.status IN ('planned','in_progress')) ORDER BY rj.id DESC LIMIT 1) AS active_route_job_id,
    (SELECT rj.scheduled_for FROM route_job_deliveries rjd JOIN route_jobs rj ON rj.id=rjd.route_job_id LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rjd.delivery_id=d.id AND rj.account_id=d.account_id AND rj.status<>'cancelled' AND (r.id IS NULL OR r.status IN ('planned','in_progress')) ORDER BY rj.id DESC LIMIT 1) AS active_route_scheduled_for
    FROM deliveries d LEFT JOIN api_clients c ON c.id=d.source_api_client_id LEFT JOIN accounts source_account ON source_account.id=d.source_account_id WHERE d.account_id = ? AND " . $filters[$filter]['where'] . ' ORDER BY d.id DESC LIMIT 100');
$stmt->execute([(int) $user['account_id']]);
$deliveries = $stmt->fetchAll();

routerPageStart('Entregas', $user);
?>
<section class="page-heading"><div><p class="eyebrow">ENDEREÇOS</p><h1>Entregas</h1><p>Pedidos digitados, importados ou recebidos por integração aparecem aqui.</p></div>
<?php if (in_array($user['role'], ['platform_admin','manager','autonomous'], true)): ?><div class="heading-actions"><a class="button ghost" href="<?= routerEscape(routerUrl('route_new.php')) ?>"><i class="fa-solid fa-route"></i> Montar rota</a><a class="button secondary" href="<?= routerEscape(routerUrl('xml_import.php')) ?>"><i class="fa-solid fa-file-import"></i> Importar XML</a><a class="button primary" href="<?= routerEscape(routerUrl('delivery_new.php')) ?>"><i class="fa-solid fa-plus"></i> Cadastrar entregas</a></div><?php endif; ?></section>
<?php if (isset($_GET['created'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega cadastrada','O endereço está pronto para entrar em uma rota.'));</script><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega atualizada','Os dados serão localizados novamente no próximo cálculo.'));</script><?php endif; ?>
<?php if (isset($_GET['released'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega disponibilizada','Ela já pode ser selecionada em uma nova rota.'));</script><?php endif; ?>
<?php if (isset($_GET['release_error'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('error','Não foi possível disponibilizar','Somente entregas marcadas como não entregues podem voltar para a fila.'));</script><?php endif; ?>
<?php if (isset($_GET['xml_imported'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','XML importado','<?= (int)$_GET['xml_imported'] ?> entrega(s) foram adicionadas sem duplicação.'));</script><?php endif; ?>
<nav class="filter-tabs" aria-label="Filtrar entregas">
<?php foreach ($filters as $key => $definition): ?>
  <a class="<?= $filter === $key ? 'active' : '' ?>" href="<?= routerEscape(routerUrl('deliveries.php' . ($key === 'all' ? '' : '?filter=' . $key))) ?>"><?= routerEscape($definition['label']) ?></a>
<?php endforeach; ?>
</nav>
<?php if (!$deliveries): ?>
<section class="empty-state"><div class="map-icon">⌖</div><h2>Nenhuma entrega <?= $filter === 'all' ? 'cadastrada' : strtolower($filters[$filter]['label']) ?></h2><p><?= $filter === 'all' ? 'Cadastre o primeiro endereço para começar uma rota.' : 'Altere o filtro para consultar as demais entregas.' ?></p></section>
<?php else: ?>
<section class="delivery-list">
<?php foreach ($deliveries as $delivery): ?>
  <article class="delivery-card">
    <div class="delivery-number">#<?= (int) $delivery['id'] ?></div>
    <div class="delivery-main"><h2><?= routerEscape($delivery['recipient_name'] ?: 'Destinatário não informado') ?></h2><p><?= routerEscape($delivery['address_text']) ?></p><div class="delivery-meta"><small>Recebida em <?= routerEscape(date('d/m/Y \à\s H:i',strtotime((string)$delivery['created_at']))) ?></small><?php if ($delivery['recipient_phone']): ?><small>WhatsApp: <?= routerEscape($delivery['recipient_phone']) ?></small><?php endif; ?><?php if(!empty($delivery['source_api_client_id'])): ?><small><i class="fa-solid fa-plug"></i> Cliente externo: <?= routerEscape($delivery['source_label'] ?: $delivery['source_account_name'] ?: $delivery['api_client_name'] ?: 'Integração') ?></small><?php endif; ?></div><?php if($delivery['source']==='clicadelivery'&&!empty($delivery['external_id'])): ?><a class="linked-order" href="<?= routerEscape(routerUrl('delivery_view.php?id='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-receipt"></i> Abrir pedido <?= routerEscape($delivery['external_id']) ?></a><?php endif; ?></div>
    <div class="delivery-actions"><?php $canManage=in_array($user['role'],['platform_admin','manager','autonomous'],true);$pastRoute=!empty($delivery['active_route_scheduled_for'])&&$delivery['active_route_scheduled_for']<date('Y-m-d');$canEdit=in_array($delivery['status'],['draft','ready','not_delivered'],true)||($pastRoute&&in_array($delivery['status'],['routed','in_progress'],true)); ?><span class="badge <?= routerEscape($delivery['status']) ?>"><?= routerEscape(['ready'=>'Disponível','routed'=>'Em rota','in_progress'=>'Em percurso','delivered'=>'Entregue','not_delivered'=>'Não entregue','draft'=>'Rascunho'][$delivery['status']] ?? $delivery['status']) ?></span><?php if($canManage&&$canEdit): ?><a class="button small ghost" href="<?= routerEscape(routerUrl('delivery_new.php?edit='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-pen"></i> Editar</a><?php if(!in_array($delivery['status'],['routed','in_progress'],true)): ?><a class="button small ghost" href="<?= routerEscape(routerUrl('delivery_location.php?id='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-map-pin"></i> Corrigir local</a><?php endif; ?><?php endif; ?><?php if($canManage&&!empty($delivery['active_route_job_id'])&&in_array($delivery['status'],['routed','in_progress'],true)): ?><form method="post" action="<?= routerEscape(routerUrl('route_cancel.php')) ?>" onsubmit="return confirm('Cancelar toda a rota? Apenas as entregas ainda não finalizadas voltarão para a fila.')"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="job_id" value="<?= (int)$delivery['active_route_job_id'] ?>"><input type="hidden" name="return_to" value="deliveries"><button class="button small danger-button" type="submit"><i class="fa-solid fa-ban"></i> Cancelar rota</button></form><?php endif; ?><?php if ($delivery['status'] === 'not_delivered' && $canManage): ?><form method="post" action="<?= routerEscape(routerUrl('delivery_release.php')) ?>"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="delivery_id" value="<?= (int)$delivery['id'] ?>"><button class="button small secondary" type="submit"><i class="fa-solid fa-rotate-left"></i> Disponibilizar novamente</button></form><?php endif; ?></div>
  </article>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php routerPageEnd(); ?>
