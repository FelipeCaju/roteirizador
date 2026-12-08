<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
$user = routerRequireAuth();

$stmt = routerDb()->prepare("SELECT * FROM deliveries WHERE account_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 100");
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
<?php if (!$deliveries): ?>
<section class="empty-state"><div class="map-icon">⌖</div><h2>Nenhuma entrega cadastrada</h2><p>Cadastre o primeiro endereço para começar uma rota.</p></section>
<?php else: ?>
<section class="delivery-list">
<?php foreach ($deliveries as $delivery): ?>
  <article class="delivery-card">
    <div class="delivery-number">#<?= (int) $delivery['id'] ?></div>
    <div class="delivery-main"><h2><?= routerEscape($delivery['recipient_name'] ?: 'Destinatário não informado') ?></h2><p><?= routerEscape($delivery['address_text']) ?></p><?php if ($delivery['recipient_phone']): ?><small>WhatsApp: <?= routerEscape($delivery['recipient_phone']) ?></small><?php endif; ?><?php if($delivery['source']==='clicadelivery'&&!empty($delivery['external_id'])): ?><a class="linked-order" href="<?= routerEscape(routerUrl('delivery_view.php?id='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-receipt"></i> Abrir pedido <?= routerEscape($delivery['external_id']) ?></a><?php endif; ?></div>
    <div class="delivery-actions"><span class="badge <?= routerEscape($delivery['status']) ?>"><?= routerEscape(['ready'=>'Disponível','routed'=>'Em rota','in_progress'=>'Em percurso','delivered'=>'Entregue','not_delivered'=>'Não entregue','draft'=>'Rascunho'][$delivery['status']] ?? $delivery['status']) ?></span><?php if(in_array($delivery['status'],['draft','ready','not_delivered'],true)&&in_array($user['role'],['platform_admin','manager','autonomous'],true)): ?><a class="button small ghost" href="<?= routerEscape(routerUrl('delivery_new.php?edit='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-pen"></i> Editar</a><a class="button small ghost" href="<?= routerEscape(routerUrl('delivery_location.php?id='.(int)$delivery['id'])) ?>"><i class="fa-solid fa-map-pin"></i> Corrigir local</a><?php endif; ?><?php if ($delivery['status'] === 'not_delivered' && in_array($user['role'], ['platform_admin','manager','autonomous'], true)): ?><form method="post" action="<?= routerEscape(routerUrl('delivery_release.php')) ?>"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="delivery_id" value="<?= (int)$delivery['id'] ?>"><button class="button small secondary" type="submit"><i class="fa-solid fa-rotate-left"></i> Disponibilizar novamente</button></form><?php endif; ?></div>
  </article>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php routerPageEnd(); ?>
