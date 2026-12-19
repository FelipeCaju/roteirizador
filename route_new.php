<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
require_once __DIR__ . '/includes/clicadelivery.php';
require_once __DIR__ . '/includes/billing.php';
$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);

$accountId = (int) $user['account_id'];
$form = [
    'origin_label' => '', 'origin_postal_code' => '', 'origin_street' => '', 'origin_number' => '', 'origin_district' => '',
    'origin_city' => '', 'origin_state' => '', 'origin_source' => '', 'origin_delivery_id' => '', 'destination_mode' => '',
    'destination_label' => '', 'destination_postal_code' => '', 'destination_street' => '', 'destination_district' => '',
    'destination_number' => '', 'destination_city' => '', 'destination_state' => '', 'courier_id' => '', 'courier_can_reorder' => '0', 'scheduled_for' => date('Y-m-d'),
];
$selected = [];
$conflicted = [];
$errors = [];
$editJobId = (int) ($_POST['job_id'] ?? $_GET['edit'] ?? 0);
$editJob = null;
$companyAddressStmt = routerDb()->prepare('SELECT postal_code, street, number, district, city, state, latitude, longitude FROM account_addresses WHERE account_id=? LIMIT 1');
$companyAddressStmt->execute([$accountId]);
$companyAddress = $companyAddressStmt->fetch() ?: ['postal_code'=>'', 'street'=>'', 'number'=>'', 'district'=>'', 'city'=>'', 'state'=>''];
$companyAddressReady = $companyAddress['street'] !== '' && $companyAddress['number'] !== '' && $companyAddress['city'] !== '' && $companyAddress['state'] !== '';
$defaultsStmt = routerDb()->prepare('SELECT * FROM account_route_defaults WHERE account_id=? LIMIT 1');
$defaultsStmt->execute([$accountId]);
$routeDefaults = $defaultsStmt->fetch() ?: null;
if ($editJobId === 0 && $routeDefaults) {
    $defaultOrigin = json_decode((string)($routeDefaults['origin_fields_json'] ?? ''), true) ?: [];
    $defaultDestination = json_decode((string)($routeDefaults['destination_fields_json'] ?? ''), true) ?: [];
    if ($routeDefaults['origin_mode'] === 'company' && $companyAddressReady) {
        $form = array_merge($form, ['origin_source'=>'company', 'origin_label'=>$user['account_name']]);
    } elseif ($routeDefaults['origin_mode'] === 'custom') {
        $form = array_merge($form, ['origin_source'=>'custom', 'origin_label'=>(string)($routeDefaults['origin_label'] ?? ''), 'origin_postal_code'=>(string)($defaultOrigin['postal_code'] ?? ''), 'origin_street'=>(string)($defaultOrigin['street'] ?? ''), 'origin_number'=>(string)($defaultOrigin['number'] ?? ''), 'origin_district'=>(string)($defaultOrigin['district'] ?? ''), 'origin_city'=>(string)($defaultOrigin['city'] ?? ''), 'origin_state'=>(string)($defaultOrigin['state'] ?? '')]);
    }
    if (in_array((string)$routeDefaults['destination_mode'], ['last_stop','return_to_origin','custom'], true)) {
        $form = array_merge($form, ['destination_mode'=>(string)$routeDefaults['destination_mode'], 'destination_label'=>(string)($routeDefaults['destination_label'] ?? ''), 'destination_postal_code'=>(string)($defaultDestination['postal_code'] ?? ''), 'destination_street'=>(string)($defaultDestination['street'] ?? ''), 'destination_number'=>(string)($defaultDestination['number'] ?? ''), 'destination_district'=>(string)($defaultDestination['district'] ?? ''), 'destination_city'=>(string)($defaultDestination['city'] ?? ''), 'destination_state'=>(string)($defaultDestination['state'] ?? '')]);
    }
}
if($editJobId===0&&!empty($_GET['delivery_ids'])){$requested=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)$_GET['delivery_ids'])))));if($requested){$marks=implode(',',array_fill(0,count($requested),'?'));$pick=routerDb()->prepare("SELECT id FROM deliveries WHERE account_id=? AND status='ready' AND id IN ($marks)");$pick->execute(array_merge([$accountId],$requested));$selected=array_map('intval',array_column($pick->fetchAll(),'id'));}}

function routerRouteAddressFields(?string $address): array
{
    $fields = ['postal_code'=>'','street'=>'','number'=>'','city'=>'','state'=>''];
    if (!$address) return $fields;
    if (preg_match('/^(.*),\s*([^,]+),\s*([^,]+)\s*-\s*([A-Z]{2})(?:,\s*CEP\s*(\d{8}))?$/u', trim($address), $match)) {
        return ['street'=>trim($match[1]),'number'=>trim($match[2]),'city'=>trim($match[3]),'state'=>$match[4],'postal_code'=>$match[5]??''];
    }
    return $fields;
}

if ($editJobId > 0) {
    $stmt = routerDb()->prepare("SELECT rj.*, r.status AS execution_status FROM route_jobs rj LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rj.id=? AND rj.account_id=? LIMIT 1");
    $stmt->execute([$editJobId, $accountId]);
    $editJob = $stmt->fetch();
    if (!$editJob) { http_response_code(404); exit('Rota não encontrada.'); }
    if ((int)$editJob['created_by'] !== (int)$user['id']) { http_response_code(403); exit('Somente quem criou esta rota pode editá-la.'); }
    if (in_array((string)($editJob['execution_status']??''), ['in_progress','completed'], true)) { http_response_code(409); exit('Esta rota já saiu para entrega e não pode mais ser editada.'); }
    if ($editJob['status'] === 'cancelled' || ($editJob['execution_status']??'') === 'cancelled') { http_response_code(409); exit('Uma rota cancelada não pode ser editada.'); }
    $payload = json_decode((string)($editJob['request_json']??''), true) ?: [];
    $origin = $payload['origin']['fields'] ?? routerRouteAddressFields($editJob['origin_address']);
    $destination = $payload['destination']['fields'] ?? routerRouteAddressFields($editJob['destination_address']);
    $form = array_merge($form, [
        'origin_label'=>(string)$editJob['origin_label'],'origin_postal_code'=>(string)($origin['postal_code']??''),'origin_street'=>(string)($origin['street']??''),'origin_number'=>(string)($origin['number']??''),'origin_district'=>(string)($origin['district']??''),'origin_city'=>(string)($origin['city']??''),'origin_state'=>(string)($origin['state']??''),'origin_source'=>(string)($payload['origin']['source']??'custom'),'origin_delivery_id'=>(string)($payload['origin']['delivery_id']??''),
        'destination_mode'=>(string)$editJob['destination_mode'],'destination_label'=>(string)($editJob['destination_label']??''),'destination_postal_code'=>(string)($destination['postal_code']??''),'destination_street'=>(string)($destination['street']??''),'destination_district'=>(string)($destination['district']??''),'destination_number'=>(string)($destination['number']??''),'destination_city'=>(string)($destination['city']??''),'destination_state'=>(string)($destination['state']??''),'courier_id'=>(string)($payload['courier_id']??''),'courier_can_reorder'=>!empty($payload['courier_can_reorder'])?'1':'0','scheduled_for'=>(string)$editJob['scheduled_for'],
    ]);
    $stmt = routerDb()->prepare('SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=?');
    $stmt->execute([$editJobId]);
    $selected = array_map('intval', array_column($stmt->fetchAll(), 'delivery_id'));
    $extraSelected=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)($_GET['delivery_ids']??''))))));
    if($extraSelected){$marks=implode(',',array_fill(0,count($extraSelected),'?'));$extra=routerDb()->prepare("SELECT id FROM deliveries d WHERE d.account_id=? AND d.status='ready' AND d.id IN ($marks) AND NOT EXISTS (SELECT 1 FROM route_job_deliveries x JOIN route_jobs j ON j.id=x.route_job_id LEFT JOIN routes r ON r.route_job_id=j.id WHERE x.delivery_id=d.id AND j.status NOT IN ('cancelled','failed') AND (r.id IS NULL OR r.status NOT IN ('completed','cancelled')))");$extra->execute(array_merge([$accountId],$extraSelected));$selected=array_values(array_unique(array_merge($selected,array_map('intval',array_column($extra->fetchAll(),'id')))));}
    if($selected){$marks=implode(',',array_fill(0,count($selected),'?'));$conflictStmt=routerDb()->prepare("SELECT DISTINCT rjd.delivery_id FROM route_job_deliveries rjd JOIN route_jobs rj ON rj.id=rjd.route_job_id LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rjd.route_job_id<>? AND rjd.delivery_id IN ($marks) AND rj.status NOT IN ('cancelled','failed') AND (r.id IS NULL OR r.status NOT IN ('completed','cancelled'))");$conflictStmt->execute(array_merge([$editJobId],$selected));$conflicted=array_map('intval',array_column($conflictStmt->fetchAll(),'delivery_id'));}
}

$deliverySql = "SELECT d.id,d.recipient_name,d.address_text,d.recipient_phone FROM deliveries d WHERE d.account_id=? AND ((d.status='ready' AND NOT EXISTS (SELECT 1 FROM route_job_deliveries ax JOIN route_jobs aj ON aj.id=ax.route_job_id LEFT JOIN routes ar ON ar.route_job_id=aj.id WHERE ax.delivery_id=d.id AND aj.status NOT IN ('cancelled','failed') AND (ar.id IS NULL OR ar.status NOT IN ('completed','cancelled'))))";
$deliveryArgs = [$accountId];
if ($selected) { $deliverySql .= ' OR d.id IN (' . implode(',', array_fill(0,count($selected),'?')) . ')'; $deliveryArgs = array_merge($deliveryArgs,$selected); }
$deliverySql .= ') ORDER BY d.id DESC';
$deliveryStmt = routerDb()->prepare($deliverySql);$deliveryStmt->execute($deliveryArgs);$deliveries=$deliveryStmt->fetchAll();
$courierStmt = routerDb()->prepare("SELECT id, name, phone FROM couriers WHERE account_id = ? AND status = 'active' ORDER BY name");
$courierStmt->execute([$accountId]);$couriers=$courierStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if($editJobId===0)routerBillingAssertCapacity($accountId,'route');
    routerVerifyCsrf();
    foreach (array_keys($form) as $key) {
        $form[$key] = trim((string) ($_POST[$key] ?? $form[$key]));
    }
    $form['courier_can_reorder']=isset($_POST['courier_can_reorder'])?'1':'0';
    $form['origin_state'] = strtoupper($form['origin_state']);
    $form['destination_state'] = strtoupper($form['destination_state']);
    $selected = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['delivery_ids'] ?? [])))));
    if (!$selected) $errors[] = 'Selecione pelo menos uma entrega.';
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$form['scheduled_for'])||($editJobId===0&&$form['scheduled_for']<date('Y-m-d')))$errors[]='Escolha uma data válida para a rota.';
    if (!in_array($form['origin_source'], ['company', 'delivery', 'custom'], true)) $errors[] = 'Escolha uma origem válida.';
    if ($form['origin_source'] === 'custom' && ($form['origin_street'] === '' || !preg_match('/^\d+$/', $form['origin_number']) || $form['origin_city'] === '' || !preg_match('/^[A-Z]{2}$/', $form['origin_state']))) $errors[] = 'Preencha a outra origem completa e use somente números no campo número.';
    if ($form['origin_source'] === 'custom' && $form['origin_postal_code'] !== '' && !preg_match('/^\d{8}$/', $form['origin_postal_code'])) $errors[] = 'O CEP da outra origem deve conter exatamente 8 números.';
    if (!in_array($form['destination_mode'], ['last_stop', 'return_to_origin', 'custom'], true)) $errors[] = 'Escolha um destino final válido.';
    if ($form['destination_mode'] === 'custom' && ($form['destination_street'] === '' || !preg_match('/^\d+$/', $form['destination_number']) || $form['destination_city'] === '' || !preg_match('/^[A-Z]{2}$/', $form['destination_state']))) $errors[] = 'Preencha o destino final personalizado e use somente números no campo número.';
    if ($form['destination_mode'] === 'custom' && $form['destination_postal_code'] !== '' && !preg_match('/^\d{8}$/', $form['destination_postal_code'])) $errors[] = 'O CEP do destino deve conter exatamente 8 números.';

    $validDeliveryIds = [];
    if ($selected) {
        $marks = implode(',', array_fill(0, count($selected), '?'));
        $availability = $editJobId > 0 ? "(d.status='ready' OR d.id IN (SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=?))" : "d.status='ready'";
        $otherRoute = $editJobId > 0 ? "AND NOT EXISTS (SELECT 1 FROM route_job_deliveries ox JOIN route_jobs oj ON oj.id=ox.route_job_id LEFT JOIN routes oroute ON oroute.route_job_id=oj.id WHERE ox.delivery_id=d.id AND ox.route_job_id<>? AND oj.status NOT IN ('cancelled','failed') AND (oroute.id IS NULL OR oroute.status NOT IN ('completed','cancelled')))" : '';
        $check = routerDb()->prepare("SELECT d.id FROM deliveries d WHERE d.account_id = ? AND $availability $otherRoute AND d.id IN ($marks)");
        $check->execute(array_merge([$accountId], $editJobId > 0 ? [$editJobId,$editJobId] : [], $selected));
        $validDeliveryIds = array_map('intval', array_column($check->fetchAll(), 'id'));
        if (count($validDeliveryIds) !== count($selected)) $errors[] = 'Uma ou mais entregas não estão disponíveis nesta conta.';
    }
    if ($form['origin_source'] === 'company') {
        if (!$companyAddressReady) $errors[] = 'Cadastre o endereço da empresa em Configurações antes de usá-lo como origem.';
        else $form = array_merge($form, ['origin_label'=>$user['account_name'], 'origin_postal_code'=>(string)$companyAddress['postal_code'], 'origin_street'=>(string)$companyAddress['street'], 'origin_number'=>(string)$companyAddress['number'], 'origin_district'=>(string)$companyAddress['district'], 'origin_city'=>(string)$companyAddress['city'], 'origin_state'=>(string)$companyAddress['state']]);
    } elseif ($form['origin_source'] === 'delivery') {
        $deliveryOriginId = (int) $form['origin_delivery_id'];
        if (!$deliveryOriginId || !in_array($deliveryOriginId, $validDeliveryIds, true)) $errors[] = 'Escolha uma das entregas selecionadas como origem.';
        else {
            $originDelivery = routerDb()->prepare('SELECT recipient_name, postal_code, street, number, district, city, state FROM deliveries WHERE id=? AND account_id=? LIMIT 1');
            $originDelivery->execute([$deliveryOriginId, $accountId]);
            $originData = $originDelivery->fetch();
            if (!$originData || !$originData['street'] || !$originData['number'] || !$originData['city'] || !$originData['state']) $errors[] = 'A entrega escolhida não possui endereço completo.';
            else $form = array_merge($form, ['origin_label'=>(string)($originData['recipient_name'] ?: 'Endereço da entrega'), 'origin_postal_code'=>(string)($originData['postal_code'] ?? ''), 'origin_street'=>(string)$originData['street'], 'origin_number'=>(string)$originData['number'], 'origin_district'=>(string)($originData['district'] ?? ''), 'origin_city'=>(string)$originData['city'], 'origin_state'=>(string)$originData['state']]);
        }
    }
    $courierId = $form['courier_id'] !== '' ? (int) $form['courier_id'] : null;
    if ($courierId) {
        $check = routerDb()->prepare("SELECT id FROM couriers WHERE id = ? AND account_id = ? AND status = 'active'");
        $check->execute([$courierId, $accountId]);
        if (!$check->fetchColumn()) $errors[] = 'O entregador selecionado não pertence a esta conta.';
    }

    if (!$errors) {
        $originAddress = implode(', ', array_filter([$form['origin_street'] . ', ' . $form['origin_number'], $form['origin_district'], $form['origin_city'] . ' - ' . $form['origin_state'], $form['origin_postal_code'] ? 'CEP ' . preg_replace('/\D+/', '', $form['origin_postal_code']) : '']));
        $destinationAddress = null;
        if ($form['destination_mode'] === 'custom') {
            $destinationAddress = implode(', ', array_filter([$form['destination_street'] . ', ' . $form['destination_number'], $form['destination_district'], $form['destination_city'] . ' - ' . $form['destination_state'], $form['destination_postal_code'] ? 'CEP ' . preg_replace('/\D+/', '', $form['destination_postal_code']) : '']));
        }
        $originFields=['postal_code'=>$form['origin_postal_code'],'street'=>$form['origin_street'],'number'=>$form['origin_number'],'district'=>$form['origin_district'],'city'=>$form['origin_city'],'state'=>$form['origin_state']];
        $destinationFields=['postal_code'=>$form['destination_postal_code'],'street'=>$form['destination_street'],'number'=>$form['destination_number'],'district'=>$form['destination_district'],'city'=>$form['destination_city'],'state'=>$form['destination_state']];
        $payload = ['delivery_ids' => $validDeliveryIds, 'courier_id' => $courierId, 'courier_can_reorder'=>$form['courier_can_reorder']==='1', 'scheduled_for'=>$form['scheduled_for'], 'origin' => ['source'=>$form['origin_source'], 'delivery_id'=>$form['origin_source']==='delivery' ? (int)$form['origin_delivery_id'] : null, 'label' => $form['origin_label'], 'address' => $originAddress, 'fields'=>$originFields], 'destination' => ['mode' => $form['destination_mode'], 'label' => $form['destination_label'], 'address' => $destinationAddress, 'fields'=>$destinationFields]];
        $pdo = routerDb();
        $pdo->beginTransaction();
        try {
            $marks = implode(',', array_fill(0, count($validDeliveryIds), '?'));
            $availability = $editJobId > 0 ? "(d.status='ready' OR d.id IN (SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=?))" : "d.status='ready'";
            $otherRoute = $editJobId > 0 ? "AND NOT EXISTS (SELECT 1 FROM route_job_deliveries ox JOIN route_jobs oj ON oj.id=ox.route_job_id LEFT JOIN routes oroute ON oroute.route_job_id=oj.id WHERE ox.delivery_id=d.id AND ox.route_job_id<>? AND oj.status NOT IN ('cancelled','failed') AND (oroute.id IS NULL OR oroute.status NOT IN ('completed','cancelled')))" : '';
            $lock = $pdo->prepare("SELECT d.id FROM deliveries d WHERE d.account_id = ? AND $availability $otherRoute AND d.id IN ($marks) FOR UPDATE");
            $lock->execute(array_merge([$accountId], $editJobId > 0 ? [$editJobId,$editJobId] : [], $validDeliveryIds));
            if (count($lock->fetchAll()) !== count($validDeliveryIds)) {
                throw new RuntimeException('Uma das entregas acabou de ser vinculada a outra rota.');
            }
            if ($editJobId > 0) {
                $planned=$pdo->prepare("SELECT id FROM routes WHERE route_job_id=? AND account_id=? AND status='planned' FOR UPDATE");$planned->execute([$editJobId,$accountId]);$plannedRouteId=(int)($planned->fetchColumn()?:0);
                if($plannedRouteId){$pdo->prepare('DELETE FROM route_stops WHERE route_id=? AND account_id=?')->execute([$plannedRouteId,$accountId]);$pdo->prepare("DELETE FROM routes WHERE id=? AND account_id=? AND status='planned'")->execute([$plannedRouteId,$accountId]);}
                $oldStmt=$pdo->prepare('SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=? FOR UPDATE');$oldStmt->execute([$editJobId]);$oldIds=array_map('intval',array_column($oldStmt->fetchAll(),'delivery_id'));
                $pdo->prepare('DELETE FROM route_job_deliveries WHERE route_job_id=?')->execute([$editJobId]);
                $removed=array_values(array_diff($oldIds,$validDeliveryIds));
                if($removed){$removedMarks=implode(',',array_fill(0,count($removed),'?'));$release=$pdo->prepare("UPDATE deliveries d SET d.status='ready' WHERE d.account_id=? AND d.status='routed' AND d.id IN ($removedMarks) AND NOT EXISTS (SELECT 1 FROM route_job_deliveries x JOIN route_jobs j ON j.id=x.route_job_id LEFT JOIN routes r ON r.route_job_id=j.id WHERE x.delivery_id=d.id AND j.status<>'cancelled' AND (r.id IS NULL OR r.status NOT IN ('completed','cancelled')))");$release->execute(array_merge([$accountId],$removed));}
                $stmt=$pdo->prepare("UPDATE route_jobs SET status='draft',scheduled_for=?,origin_label=?,origin_address=?,origin_lat=NULL,origin_lng=NULL,destination_mode=?,destination_label=?,destination_address=?,destination_lat=NULL,destination_lng=NULL,total_distance_km=0,total_duration_min=0,request_json=?,response_json=NULL,error_message=NULL WHERE id=? AND account_id=?");
                $stmt->execute([$form['scheduled_for'],$form['origin_label']?:'Origem',$originAddress,$form['destination_mode'],$form['destination_label']?:null,$destinationAddress,json_encode($payload,JSON_UNESCAPED_UNICODE),$editJobId,$accountId]);
                $jobId=$editJobId;
            } else {
                $stmt = $pdo->prepare("INSERT INTO route_jobs (account_id, external_reference, status, scheduled_for, origin_label, origin_address, destination_mode, destination_label, destination_address, request_json, created_by) VALUES (?, ?, 'draft', ?, ?, ?, ?, ?, ?, ?, ?)");
                $reference = 'ui-' . $accountId . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
                $stmt->execute([$accountId, $reference, $form['scheduled_for'], $form['origin_label'] ?: 'Origem', $originAddress, $form['destination_mode'], $form['destination_label'] ?: null, $destinationAddress, json_encode($payload, JSON_UNESCAPED_UNICODE), (int) $user['id']]);
                $jobId = (int) $pdo->lastInsertId();
            }
            $link = $pdo->prepare("INSERT INTO route_job_deliveries (route_job_id, delivery_id) VALUES (?, ?)");
            foreach ($validDeliveryIds as $deliveryId) $link->execute([$jobId, $deliveryId]);
            $reserve = $pdo->prepare("UPDATE deliveries SET status='routed' WHERE account_id=? AND id IN ($marks)");
            $reserve->execute(array_merge([$accountId], $validDeliveryIds));
            $pdo->commit();if(!empty($oldIds))routerClicaUnassignDeliveries($oldIds);
            header('Location: ' . routerUrl('route_view.php?id=' . $jobId . '&' . ($editJobId > 0 ? 'updated=1' : 'created=1')));
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('[roteirizador route draft] ' . $e->getMessage());
            $errors[] = 'Não foi possível salvar o lote. Tente novamente.';
        }
    }
}

routerPageStart($editJobId > 0 ? 'Editar rota' : 'Nova rota', $user);
?>
<section class="page-heading"><div><p class="eyebrow"><?= $editJobId > 0 ? 'EDITANDO LOTE #'.(int)$editJobId : 'PLANEJAMENTO' ?></p><h1><?= $editJobId > 0 ? 'Editar rota' : 'Montar nova rota' ?></h1><p><?= $editJobId > 0 ? 'Altere o planejamento antes de o entregador iniciar o percurso.' : 'Selecione as entregas, o ponto inicial e onde o percurso deverá terminar.' ?></p></div></section>
<?php if(isset($_GET['created'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega adicionada','Selecione todas as entregas que devem entrar nesta rota.'));</script><?php endif; ?>
<?php if(isset($_GET['delivery_updated'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega atualizada','Você voltou para a edição desta rota.'));</script><?php endif; ?>
<?php if(isset($_GET['synced'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Pedidos sincronizados','<?= (int)$_GET['synced'] ?> pedido(s) elegível(is) encontrado(s) no ClicaDelivery. Os que já estão reservados permanecem na rota atual.'));</script><?php endif; ?>
<?php if(isset($_GET['removed'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega removida','A alteração foi salva e a entrega já foi liberada quando disponível.'));</script><?php endif; ?>
<?php if(isset($_GET['remove_error'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('warning','Não foi possível remover','A rota deve manter uma entrega e não pode ter iniciado.'));</script><?php endif; ?>
<?php if ($errors): ?><div class="alert"><ul><?php foreach ($errors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if($conflicted): ?><section class="alert-card warning"><div class="alert-icon"><i class="fa-solid fa-triangle-exclamation"></i></div><div><h2>Vínculos duplicados encontrados</h2><p><?= count($conflicted) ?> entrega(s) deste lote também pertencem a outra rota ativa. Retire essas seleções antes de salvar.</p></div></section><?php endif; ?>
<?php if (!$deliveries): ?><div class="notice">Você ainda não possui entregas prontas. <a href="<?= routerEscape(routerUrl('delivery_new.php')) ?>">Cadastre uma entrega primeiro.</a></div><?php endif; ?>
<form class="route-form wizard" method="post" novalidate>
<input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>">
<?php if($editJobId > 0): ?><input type="hidden" name="job_id" value="<?= $editJobId ?>"><?php endif; ?>
<section class="panel wizard-step active" data-step="1"><div class="section-title"><span>1</span><div><h2>Entregas</h2><p>Selecione quantas entregas quiser. Pedidos já vinculados a outra rota não aparecem aqui.</p></div></div><div class="panel-toolbar"><button id="toggle-all-deliveries" class="button ghost" type="button"><i class="fa-regular fa-square-check"></i> Selecionar todas</button><a class="button secondary" href="<?= routerEscape(routerUrl('delivery_new.php')) ?>"><i class="fa-solid fa-plus"></i> Cadastrar mais entregas</a></div>
<div class="select-list"><?php foreach ($deliveries as $delivery): $isSelected=in_array((int)$delivery['id'],$selected,true); ?><div class="select-card-row"><label class="select-card"><input type="checkbox" name="delivery_ids[]" value="<?= (int)$delivery['id'] ?>" <?= $isSelected ? 'checked' : '' ?>><span><strong><?= routerEscape($delivery['recipient_name'] ?: 'Entrega #' . $delivery['id']) ?></strong><small><?= routerEscape($delivery['address_text']) ?></small></span></label><?php if($editJobId>0): ?><a class="button small quick-edit" data-delivery-id="<?= (int)$delivery['id'] ?>" <?= !$isSelected?'hidden':'' ?> href="<?= routerEscape(routerUrl('delivery_new.php?edit='.(int)$delivery['id'].'&return_route='.$editJobId)) ?>" aria-label="Editar <?= routerEscape($delivery['recipient_name']?:'entrega') ?>"><i class="fa-solid fa-pen"></i> Editar</a><?php endif; ?></div><?php endforeach; ?></div><div class="wizard-actions"><span class="selection-count">0 entregas selecionadas</span><button type="button" class="wizard-next">Próximo <i class="fa-solid fa-arrow-right"></i></button></div></section>
<section class="panel wizard-step" data-step="2" hidden><div class="section-title"><span>2</span><div><h2>Agenda e entregador</h2><p>Rotas futuras ficam visíveis, mas só podem ser iniciadas na data programada.</p></div></div><div class="form-grid compact"><label>Data da rota<input type="date" name="scheduled_for" <?= $editJobId===0?'min="'.date('Y-m-d').'"':'' ?> required value="<?= routerEscape($form['scheduled_for']) ?>"></label><label class="wide">Entregador<select name="courier_id"><option value="">Definir depois</option><?php foreach($couriers as $courier): ?><option value="<?= (int)$courier['id'] ?>" <?= (string)$courier['id'] === $form['courier_id'] ? 'selected' : '' ?>><?= routerEscape($courier['name']) ?></option><?php endforeach; ?></select><span>Não encontrou? <a href="<?= routerEscape(routerUrl('couriers.php')) ?>">Cadastrar entregador</a></span></label><label class="choice wide"><input type="checkbox" name="courier_can_reorder" value="1" <?= $form['courier_can_reorder']==='1'?'checked':'' ?>><span><strong>Permitir que o entregador altere a sequência</strong><small>A alteração será registrada aqui e um novo link do Google Maps será gerado.</small></span></label></div><div class="wizard-actions"><button type="button" class="button ghost wizard-back"><i class="fa-solid fa-arrow-left"></i> Voltar</button><button type="button" class="wizard-next">Próximo <i class="fa-solid fa-arrow-right"></i></button></div></section>
<section class="panel wizard-step" data-step="3" hidden><div class="section-title"><span>3</span><div><h2>Ponto inicial</h2><p>Escolha de onde o entregador deve sair.</p></div></div><div class="choice-grid">
<label class="choice"><input type="radio" name="origin_source" value="company" <?= $form['origin_source']==='company'?'checked':'' ?>><span><strong>Endereço da empresa</strong><small><?= $companyAddressReady ? routerEscape($companyAddress['street'].', '.$companyAddress['number'].' · '.$companyAddress['city'].'/'.$companyAddress['state']) : 'Cadastre o endereço em Configurações.' ?></small></span></label>
<label class="choice"><input type="radio" name="origin_source" value="delivery" <?= $form['origin_source']==='delivery'?'checked':'' ?>><span><strong>Endereço de uma entrega</strong><small>Escolha uma das entregas selecionadas no passo 1.</small></span></label>
<label class="choice"><input type="radio" name="origin_source" value="custom" <?= $form['origin_source']==='custom'?'checked':'' ?>><span><strong>Outra origem</strong><small>Informe manualmente outro ponto de saída.</small></span></label></div>
<div id="delivery-origin" class="form-grid compact" hidden><label class="full">Entrega de origem<select name="origin_delivery_id"><option value="">Selecione uma entrega</option><?php foreach($deliveries as $delivery): ?><option value="<?= (int)$delivery['id'] ?>" <?= (string)$delivery['id']===$form['origin_delivery_id']?'selected':'' ?>><?= routerEscape(($delivery['recipient_name']?:'Entrega #'.$delivery['id']).' — '.$delivery['address_text']) ?></option><?php endforeach; ?></select><span>A entrega escolhida também permanece na rota.</span></label></div>
<div id="custom-origin" class="form-grid compact" hidden><label>Nome do local <span>opcional</span><input name="origin_label" placeholder="Empresa, casa..." value="<?= routerEscape($form['origin_label']) ?>"></label><label>CEP <span>opcional</span><div class="input-action"><input name="origin_postal_code" inputmode="numeric" data-numeric maxlength="8" pattern="[0-9]{8}" value="<?= routerEscape($form['origin_postal_code']) ?>"><button class="icon-button cep-lookup" data-prefix="origin" type="button" title="Buscar CEP" aria-label="Buscar CEP da outra origem"><i class="fa-solid fa-magnifying-glass"></i></button></div></label><label class="wide">Logradouro<input name="origin_street" value="<?= routerEscape($form['origin_street']) ?>"></label><label>Bairro <span>opcional</span><input name="origin_district" value="<?= routerEscape($form['origin_district']) ?>"></label><label>Número<input name="origin_number" inputmode="numeric" data-numeric pattern="[0-9]+" value="<?= routerEscape($form['origin_number']) ?>"></label><label>Cidade<input name="origin_city" value="<?= routerEscape($form['origin_city']) ?>"></label><label>UF<input maxlength="2" name="origin_state" value="<?= routerEscape($form['origin_state']) ?>"></label></div><div class="wizard-actions"><button type="button" class="button ghost wizard-back"><i class="fa-solid fa-arrow-left"></i> Voltar</button><button type="button" class="wizard-next">Próximo <i class="fa-solid fa-arrow-right"></i></button></div></section>
<section class="panel wizard-step" data-step="4" hidden><div class="section-title"><span>4</span><div><h2>Destino final</h2><p>Esse ponto não será tratado como uma entrega.</p></div></div><div class="choice-grid">
<label class="choice"><input type="radio" name="destination_mode" value="last_stop" <?= $form['destination_mode']==='last_stop'?'checked':'' ?>><span><strong>Última entrega</strong><small>Encerrar após entregar o último pedido.</small></span></label>
<label class="choice"><input type="radio" name="destination_mode" value="return_to_origin" <?= $form['destination_mode']==='return_to_origin'?'checked':'' ?>><span><strong>Retornar à origem</strong><small>Voltar à empresa ou ponto inicial.</small></span></label>
<label class="choice"><input type="radio" name="destination_mode" value="custom" <?= $form['destination_mode']==='custom'?'checked':'' ?>><span><strong>Outro destino</strong><small>Informar um local final diferente.</small></span></label></div>
<div id="custom-destination" class="form-grid compact custom-destination"><label>Nome do local <span>opcional</span><input name="destination_label" value="<?= routerEscape($form['destination_label']) ?>"></label><label>CEP <span>opcional</span><div class="input-action"><input name="destination_postal_code" inputmode="numeric" data-numeric maxlength="8" pattern="[0-9]{8}" value="<?= routerEscape($form['destination_postal_code']) ?>"><button class="icon-button cep-lookup" data-prefix="destination" type="button" title="Buscar CEP" aria-label="Buscar CEP do destino final"><i class="fa-solid fa-magnifying-glass"></i></button></div></label><label class="wide">Logradouro<input name="destination_street" value="<?= routerEscape($form['destination_street']) ?>"></label><label>Bairro <span>opcional</span><input name="destination_district" value="<?= routerEscape($form['destination_district']) ?>"></label><label>Número<input name="destination_number" inputmode="numeric" data-numeric pattern="[0-9]+" value="<?= routerEscape($form['destination_number']) ?>"></label><label>Cidade<input name="destination_city" value="<?= routerEscape($form['destination_city']) ?>"></label><label>UF<input maxlength="2" name="destination_state" value="<?= routerEscape($form['destination_state']) ?>"></label></div><div class="wizard-actions"><button type="button" class="button ghost wizard-back"><i class="fa-solid fa-arrow-left"></i> Voltar</button><button type="submit" <?= !$deliveries ? 'disabled' : '' ?>><i class="fa-solid fa-route"></i> <?= $editJobId > 0 ? 'Salvar alterações e recalcular' : 'Salvar e preparar cálculo' ?></button></div></section>
</form>
<script>
const routeForm=document.querySelector('.route-form'),steps=[...document.querySelectorAll('.wizard-step')],radios=document.querySelectorAll('[name="destination_mode"]'),custom=document.getElementById('custom-destination'),originRadios=document.querySelectorAll('[name="origin_source"]'),customOrigin=document.getElementById('custom-origin'),deliveryOrigin=document.getElementById('delivery-origin');let currentStep=1;
function toggleDestination(){const selected=document.querySelector('[name="destination_mode"]:checked');custom.hidden=!selected||selected.value!=='custom'}
function syncDeliveryOrigin(){const select=routeForm.elements.origin_delivery_id,selectedIds=new Set([...document.querySelectorAll('[name="delivery_ids[]"]:checked')].map(input=>input.value));let selectedStillAvailable=false;[...select.options].forEach((option,index)=>{if(index===0)return;const available=selectedIds.has(option.value);option.hidden=!available;option.disabled=!available;if(available&&option.value===select.value)selectedStillAvailable=true;});if(select.value&&!selectedStillAvailable)select.value='';}
function toggleOrigin(){const selected=document.querySelector('[name="origin_source"]:checked'),source=selected?selected.value:'';customOrigin.hidden=source!=='custom';deliveryOrigin.hidden=source!=='delivery';syncDeliveryOrigin()}
function showStep(number){currentStep=Math.max(1,Math.min(4,number));steps.forEach(step=>{const active=Number(step.dataset.step)===currentStep;step.hidden=!active;step.classList.toggle('active',active)});window.scrollTo({top:0,behavior:'smooth'});updateCount()}
function updateCount(){const inputs=[...document.querySelectorAll('[name="delivery_ids[]"]')],selectedIds=inputs.filter(input=>input.checked).map(input=>input.value),count=selectedIds.length,label=document.querySelector('.selection-count'),toggle=document.getElementById('toggle-all-deliveries');if(label)label.textContent=count+' '+(count===1?'entrega selecionada':'entregas selecionadas');if(toggle){const all=inputs.length>0&&count===inputs.length;toggle.innerHTML=all?'<i class="fa-regular fa-square"></i> Desmarcar todas':'<i class="fa-regular fa-square-check"></i> Selecionar todas';}document.querySelectorAll('.quick-edit[data-delivery-id]').forEach(link=>{const selected=selectedIds.includes(link.dataset.deliveryId);link.hidden=!selected;if(selected)link.href='<?= routerEscape(routerUrl('delivery_new.php')) ?>?edit='+encodeURIComponent(link.dataset.deliveryId)+'&return_route=<?= $editJobId ?>&return_delivery_ids='+encodeURIComponent(selectedIds.join(','));});}
function validateStep(number){if(number===1&&!document.querySelector('[name="delivery_ids[]"]:checked')){Swal.fire({icon:'warning',title:'Selecione uma entrega',text:'Escolha pelo menos um pedido para continuar.'});return false}if(number===2){const scheduled=routeForm.elements.scheduled_for.value,today=new Date().toLocaleDateString('en-CA');if(!scheduled||(!<?= $editJobId>0?'true':'false' ?>&&scheduled<today)){Swal.fire({icon:'warning',title:'Data inválida',text:'Escolha uma data válida para continuar.'});routeForm.elements.scheduled_for.focus();return false}}if(number===3){const selected=document.querySelector('[name="origin_source"]:checked'),source=selected?selected.value:'';if(!source){Swal.fire({icon:'warning',title:'Escolha o ponto inicial',text:'Selecione de onde o entregador deve sair.'});return false}if(source==='delivery'){const deliveryId=routeForm.elements.origin_delivery_id.value;if(!deliveryId||!document.querySelector('[name="delivery_ids[]"][value="'+deliveryId+'"]:checked')){Swal.fire({icon:'warning',title:'Escolha uma entrega selecionada',text:'A origem deve ser uma das entregas escolhidas no passo 1.'});return false}}if(source==='custom'){for(const name of ['origin_street','origin_number','origin_city','origin_state']){const input=routeForm.elements[name];if(!input.value.trim()){input.focus();Swal.fire({icon:'warning',title:'Outra origem incompleta',text:'Preencha logradouro, número, cidade e UF.'});return false}}if(!/^\d+$/.test(routeForm.elements.origin_number.value)){Swal.fire({icon:'warning',title:'Número inválido',text:'Use somente algarismos no número do endereço.'});return false}}}if(number===4&&!document.querySelector('[name="destination_mode"]:checked')){Swal.fire({icon:'warning',title:'Escolha o destino final',text:'Selecione como a rota deve terminar.'});return false}return true}
document.querySelectorAll('.wizard-next').forEach(button=>button.addEventListener('click',()=>{if(validateStep(currentStep))showStep(currentStep+1)}));document.querySelectorAll('.wizard-back').forEach(button=>button.addEventListener('click',()=>showStep(currentStep-1)));document.querySelectorAll('[name="delivery_ids[]"]').forEach(input=>input.addEventListener('change',()=>{updateCount();syncDeliveryOrigin()}));document.getElementById('toggle-all-deliveries').addEventListener('click',()=>{const inputs=[...document.querySelectorAll('[name="delivery_ids[]"]')],all=inputs.length>0&&inputs.every(input=>input.checked);inputs.forEach(input=>input.checked=!all);updateCount();syncDeliveryOrigin();});radios.forEach(r=>r.addEventListener('change',toggleDestination));originRadios.forEach(r=>r.addEventListener('change',toggleOrigin));toggleDestination();toggleOrigin();updateCount();syncDeliveryOrigin();
document.querySelectorAll('.cep-lookup').forEach(button=>button.addEventListener('click',async()=>{const prefix=button.dataset.prefix,input=routeForm.elements[prefix+'_postal_code'],cep=input.value.replace(/\D/g,'');if(cep.length!==8){return Swal.fire({icon:'warning',title:'CEP incompleto',text:'Informe os 8 números do CEP.'})}button.disabled=true;button.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i>';try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/cep.php')) ?>?cep='+cep),json=await response.json();if(!json.ok)throw new Error(json.error?.message||'CEP não encontrado.');const d=json.data;routeForm.elements[prefix+'_street'].value=d.street||'';const district=routeForm.elements[prefix+'_district'];if(district&&!district.value.trim())district.value=d.district||'';routeForm.elements[prefix+'_city'].value=d.city||'';routeForm.elements[prefix+'_state'].value=d.state||'';routerToast('success','Endereço localizado','Agora informe o número.')}catch(error){Swal.fire({icon:'error',title:'Não foi possível consultar',text:error.message})}finally{button.disabled=false;button.innerHTML='<i class="fa-solid fa-magnifying-glass"></i>'}}));
routeForm.addEventListener('submit',event=>{if(!validateStep(1)||!validateStep(3)||!validateStep(4)){event.preventDefault()}});
</script>
<?php routerPageEnd(); ?>
