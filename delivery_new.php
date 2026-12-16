<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
require_once __DIR__ . '/includes/deliveries.php';
require_once __DIR__ . '/includes/billing.php';
$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);

$deliveryId=(int)($_GET['edit']??0);$returnRouteId=(int)($_POST['return_route']??$_GET['return_route']??0);$returnSelection=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)($_POST['return_delivery_ids']??$_GET['return_delivery_ids']??''))))));$editing=null;$returnToRoute=false;$pastRouteEdit=false;if($deliveryId&&$returnRouteId>0){$returnCheck=routerDb()->prepare("SELECT 1 FROM route_jobs rj LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rj.id=? AND rj.account_id=? AND rj.created_by=? AND rj.status<>'cancelled' AND (r.id IS NULL OR r.status='planned') LIMIT 1");$returnCheck->execute([$returnRouteId,(int)$user['account_id'],(int)$user['id']]);$returnToRoute=(bool)$returnCheck->fetchColumn();if(!$returnToRoute)$returnRouteId=0;}if($deliveryId){$pastCheck=routerDb()->prepare("SELECT 1 FROM route_job_deliveries rjd JOIN route_jobs rj ON rj.id=rjd.route_job_id LEFT JOIN routes r ON r.route_job_id=rj.id LEFT JOIN route_stops rs ON rs.route_id=r.id AND rs.delivery_id=rjd.delivery_id WHERE rjd.delivery_id=? AND rj.account_id=? AND rj.status<>'cancelled' AND rj.scheduled_for<CURDATE() AND (r.id IS NULL OR r.status='planned' OR (r.status='in_progress' AND rs.status IN ('pending','in_progress','arrived'))) LIMIT 1");$pastCheck->execute([$deliveryId,(int)$user['account_id']]);$pastRouteEdit=(bool)$pastCheck->fetchColumn();$allowedStatuses=$returnToRoute?"('draft','ready','not_delivered','routed')":($pastRouteEdit?"('draft','ready','not_delivered','routed','in_progress')":"('draft','ready','not_delivered')");$editStmt=routerDb()->prepare("SELECT * FROM deliveries WHERE id=? AND account_id=? AND status IN $allowedStatuses LIMIT 1");$editStmt->execute([$deliveryId,(int)$user['account_id']]);$editing=$editStmt->fetch()?:null;if(!$editing){http_response_code(404);exit('Entrega não disponível para edição.');}}
[$form] = routerDeliveryInput($editing?:[]);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    routerVerifyCsrf();
    [$form, $errors] = routerDeliveryInput($_POST);
    if (!$errors) {
        $lat=filter_var(str_replace(',','.',(string)($_POST['lat']??'')),FILTER_VALIDATE_FLOAT);$lng=filter_var(str_replace(',','.',(string)($_POST['lng']??'')),FILTER_VALIDATE_FLOAT);$locationStatus=(string)($_POST['location_status']??'pending');$hasLocation=$lat!==false&&$lng!==false&&$lat>=-90&&$lat<=90&&$lng>=-180&&$lng<=180;$confirmedLocation=$hasLocation&&in_array($locationStatus,['found','manual'],true);
        if($locationStatus==='manual'&&!$hasLocation)$errors[]='Posicione o pino no mapa antes de salvar a localização manual.';
        if (!$errors && $editing){$stmt=routerDb()->prepare("UPDATE deliveries SET recipient_name=?,recipient_phone=?,postal_code=?,street=?,number=?,complement=?,district=?,city=?,state=?,address_text=?,reference_note=?,lat=?,lng=?,geocode_status=? WHERE id=? AND account_id=?");$stmt->execute([$form['recipient_name']?:null,$form['recipient_phone']?:null,$form['postal_code'],$form['street'],$form['number'],$form['complement']?:null,$form['district']?:null,$form['city'],$form['state'],$form['address_text'],$form['reference_note']?:null,$confirmedLocation?$lat:null,$confirmedLocation?$lng:null,$confirmedLocation?($locationStatus==='manual'?'manual':'found'):'pending',$deliveryId,(int)$user['account_id']]);header('Location: '.($returnToRoute?routerUrl('route_new.php?edit='.$returnRouteId.'&delivery_updated=1&delivery_ids='.implode(',',$returnSelection)):routerUrl('deliveries.php?updated=1')));exit;}
        if ($errors) { /* mantém o formulário aberto com a mensagem de validação */ }
        else {
        routerBillingAssertCapacity((int)$user['account_id'],'delivery');
        $stmt = routerDb()->prepare(
            "INSERT INTO deliveries
             (account_id, source, recipient_name, recipient_phone, postal_code, street, number,
              complement, district, city, state, address_text, reference_note, lat, lng, geocode_status, status, created_by)
             VALUES (?, 'manual', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ready', ?)"
        );
        $stmt->execute([
            (int) $user['account_id'], $form['recipient_name'] ?: null, $form['recipient_phone'] ?: null,
            $form['postal_code'], $form['street'], $form['number'], $form['complement'] ?: null,
            $form['district'] ?: null, $form['city'], $form['state'], $form['address_text'],
            $form['reference_note'] ?: null, $confirmedLocation?$lat:null, $confirmedLocation?$lng:null, $confirmedLocation?($locationStatus==='manual'?'manual':'found'):'pending', (int) $user['id'],
        ]);
        $next = (string) ($_POST['next_action'] ?? 'list');
        if ($next === 'add_another') {
            header('Location: ' . routerUrl('delivery_new.php?created=1'));
        } elseif ($next === 'route') {
            header('Location: ' . routerUrl('route_new.php?created=1'));
        } else {
            header('Location: ' . routerUrl('deliveries.php?created=1'));
        }
        exit;
        }
    }
}

routerPageStart($editing?'Editar entrega':'Cadastrar entrega', $user);
?>
<section class="page-heading"><div><p class="eyebrow"><?= $editing?'EDITAR ENTREGA':'NOVA ENTREGA' ?></p><h1><?= $editing?'Editar entrega #'.(int)$deliveryId:'Cadastrar endereço' ?></h1><p>O CEP é opcional; informe número, cidade e UF para localizar corretamente a parada.</p></div></section>
<?php if(isset($_GET['created'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega adicionada','Cadastre a próxima entrega do lote.'));</script><?php endif; ?>
<?php if ($errors): ?><div class="alert"><strong>Revise os dados:</strong><ul><?php foreach ($errors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="panel form-grid" method="post">
  <input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>">
  <?php if($returnToRoute): ?><input type="hidden" name="return_route" value="<?= $returnRouteId ?>"><input type="hidden" name="return_delivery_ids" value="<?= routerEscape(implode(',',$returnSelection)) ?>"><?php endif; ?>
  <h2 class="form-section">Destinatário</h2>
  <label>Nome <span>opcional</span><input name="recipient_name" value="<?= routerEscape($form['recipient_name']) ?>"></label>
  <label>Celular para notificações <span>opcional</span><input name="recipient_phone" inputmode="numeric" data-numeric maxlength="15" pattern="[0-9]{10,15}" placeholder="19999999999" value="<?= routerEscape($form['recipient_phone']) ?>"></label>
  <h2 class="form-section">Endereço</h2>
  <label>CEP <span>opcional</span><div class="input-action"><input id="postal_code" name="postal_code" inputmode="numeric" data-numeric maxlength="8" pattern="[0-9]{8}" placeholder="13500000" value="<?= routerEscape($form['postal_code']) ?>"><button id="lookup-cep" class="icon-button" type="button" title="Buscar CEP" aria-label="Buscar CEP"><i class="fa-solid fa-magnifying-glass"></i></button></div></label>
  <label class="wide">Logradouro<input name="street" required placeholder="Rua, avenida..." value="<?= routerEscape($form['street']) ?>"></label>
  <label>Número<input name="number" inputmode="numeric" data-numeric pattern="[0-9]+" required placeholder="100" value="<?= routerEscape($form['number']) ?>"></label>
  <label>Complemento <span>opcional</span><input name="complement" value="<?= routerEscape($form['complement']) ?>"></label>
  <label>Bairro <span>opcional</span><input name="district" value="<?= routerEscape($form['district']) ?>"></label>
  <label>Cidade<input name="city" required value="<?= routerEscape($form['city']) ?>"></label>
  <label>UF<input name="state" required maxlength="2" value="<?= routerEscape($form['state']) ?>"></label>
  <h2 class="form-section">Localização no mapa</h2>
  <div class="full location-confirmation">
    <p id="location-help">Preencha o endereço e use <strong>Localizar no mapa</strong>. Se houver dúvida, arraste o pino até o imóvel antes de salvar.</p>
    <button id="lookup-location" class="button ghost" type="button"><i class="fa-solid fa-location-crosshairs"></i> Localizar no mapa</button>
    <div id="delivery-location-map" hidden></div>
    <input type="hidden" id="delivery-lat" name="lat" value="<?= routerEscape((string)($editing['lat']??'')) ?>">
    <input type="hidden" id="delivery-lng" name="lng" value="<?= routerEscape((string)($editing['lng']??'')) ?>">
    <input type="hidden" id="location-status" name="location_status" value="<?= ($editing['geocode_status']??'') === 'manual' ? 'manual' : 'pending' ?>">
  </div>
  <label class="full">Referência ou observação <span>opcional</span><textarea name="reference_note" rows="3"><?= routerEscape($form['reference_note']) ?></textarea></label>
  <div class="form-actions full multi-actions"><a class="button ghost" href="<?= routerEscape(routerUrl('deliveries.php')) ?>">Cancelar</a><button class="button secondary-action" type="submit" name="next_action" value="add_another"><i class="fa-solid fa-plus"></i> Salvar e adicionar outra</button><button type="submit" name="next_action" value="route"><i class="fa-solid fa-route"></i> Salvar e montar rota</button></div>
</form>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
document.getElementById('lookup-cep').addEventListener('click',async function(){const button=this,cep=document.getElementById('postal_code').value.replace(/\D/g,'');if(cep.length!==8){return Swal.fire({icon:'warning',title:'CEP incompleto',text:'Informe os 8 números do CEP.'});}button.disabled=true;button.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i>';try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/cep.php')) ?>?cep='+cep);const json=await response.json();if(!json.ok)throw new Error(json.error?.message||'CEP não encontrado.');const d=json.data;document.querySelector('[name="street"]').value=d.street||'';document.querySelector('[name="district"]').value=d.district||'';document.querySelector('[name="city"]').value=d.city||'';document.querySelector('[name="state"]').value=d.state||'';routerToast('success','Endereço localizado','Confira o número e o complemento.');}catch(error){Swal.fire({icon:'error',title:'Não foi possível consultar',text:error.message});}finally{button.disabled=false;button.innerHTML='<i class="fa-solid fa-magnifying-glass"></i>';}});
let deliveryMap,deliveryMarker;const help=document.getElementById('location-help'),mapBox=document.getElementById('delivery-location-map'),latField=document.getElementById('delivery-lat'),lngField=document.getElementById('delivery-lng'),statusField=document.getElementById('location-status');function showMap(lat,lng){mapBox.hidden=false;if(!deliveryMap){deliveryMap=L.map('delivery-location-map').setView([lat,lng],17);L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:20,attribution:'&copy; OpenStreetMap'}).addTo(deliveryMap);deliveryMarker=L.marker([lat,lng],{draggable:true}).addTo(deliveryMap);const manual=point=>{deliveryMarker.setLatLng(point);latField.value=point.lat.toFixed(7);lngField.value=point.lng.toFixed(7);statusField.value='manual';help.innerHTML='<strong>Localização ajustada manualmente.</strong> O pino será usado como ponto exato desta entrega.'};deliveryMarker.on('dragend',()=>manual(deliveryMarker.getLatLng()));deliveryMap.on('click',event=>manual(event.latlng));}else{deliveryMap.setView([lat,lng],17);deliveryMarker.setLatLng([lat,lng]);setTimeout(()=>deliveryMap.invalidateSize(),0);}latField.value=Number(lat).toFixed(7);lngField.value=Number(lng).toFixed(7);}['street','number','district','city','state','postal_code'].forEach(name=>document.querySelector('[name="'+name+'"]').addEventListener('input',()=>{if(statusField.value==='pending')return;latField.value='';lngField.value='';statusField.value='pending';mapBox.hidden=true;help.innerHTML='<strong>O endereço foi alterado.</strong> Localize-o novamente no mapa antes de salvar.';}));document.getElementById('lookup-location').addEventListener('click',async function(){const button=this,data=new FormData();['street','number','district','city','state','postal_code'].forEach(name=>data.append(name,document.querySelector('[name="'+name+'"]').value));data.append('csrf_token','<?= routerEscape(routerCsrfToken()) ?>');button.disabled=true;button.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Localizando…';try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/delivery_geocode.php')) ?>',{method:'POST',body:data});const json=await response.json();if(!json.ok)throw new Error(json.error?.message||'Endereço não localizado.');const point=json.data;showMap(point.latitude,point.longitude);statusField.value=point.precision==='exact'?'found':'pending';if(point.precision==='exact'){help.innerHTML='<strong>Endereço localizado com precisão.</strong> Confira o pino; se necessário, arraste-o até a entrada correta.';routerToast('success','Localização encontrada','Confira o pino antes de salvar.');}else{help.innerHTML='<strong>Não foi possível confirmar o número com precisão.</strong> Arraste o pino até o imóvel correto para salvar esta entrega.';Swal.fire({icon:'warning',title:'Confira a localização',text:'O endereço foi encontrado de forma aproximada. Posicione o pino no imóvel correto antes de salvar.'});}}catch(error){showMap(-22.4107,-47.5608);statusField.value='pending';help.innerHTML='<strong>Não conseguimos confirmar este endereço.</strong> Clique no mapa ou arraste o pino até o imóvel correto para salvar.';Swal.fire({icon:'warning',title:'Localização precisa de confirmação',text:error.message+' Posicione o pino manualmente no mapa.'});}finally{button.disabled=false;button.innerHTML='<i class="fa-solid fa-location-crosshairs"></i> Localizar no mapa';}});
</script>
<?php routerPageEnd(); ?>
