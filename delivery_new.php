<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';
require_once __DIR__ . '/includes/deliveries.php';
require_once __DIR__ . '/includes/billing.php';
$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);

$deliveryId=(int)($_GET['edit']??0);$editing=null;if($deliveryId){$editStmt=routerDb()->prepare("SELECT * FROM deliveries WHERE id=? AND account_id=? AND status IN ('draft','ready','not_delivered') LIMIT 1");$editStmt->execute([$deliveryId,(int)$user['account_id']]);$editing=$editStmt->fetch()?:null;if(!$editing){http_response_code(404);exit('Entrega não disponível para edição.');}}
[$form] = routerDeliveryInput($editing?:[]);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    routerVerifyCsrf();
    [$form, $errors] = routerDeliveryInput($_POST);
    if (!$errors) {
        if($editing){$stmt=routerDb()->prepare("UPDATE deliveries SET recipient_name=?,recipient_phone=?,postal_code=?,street=?,number=?,complement=?,district=?,city=?,state=?,address_text=?,reference_note=?,lat=NULL,lng=NULL,geocode_status='pending' WHERE id=? AND account_id=?");$stmt->execute([$form['recipient_name']?:null,$form['recipient_phone']?:null,$form['postal_code'],$form['street'],$form['number'],$form['complement']?:null,$form['district']?:null,$form['city'],$form['state'],$form['address_text'],$form['reference_note']?:null,$deliveryId,(int)$user['account_id']]);header('Location: '.routerUrl('deliveries.php?updated=1'));exit;}
        routerBillingAssertCapacity((int)$user['account_id'],'delivery');
        $stmt = routerDb()->prepare(
            "INSERT INTO deliveries
             (account_id, source, recipient_name, recipient_phone, postal_code, street, number,
              complement, district, city, state, address_text, reference_note, geocode_status, status, created_by)
             VALUES (?, 'manual', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'ready', ?)"
        );
        $stmt->execute([
            (int) $user['account_id'], $form['recipient_name'] ?: null, $form['recipient_phone'] ?: null,
            $form['postal_code'], $form['street'], $form['number'], $form['complement'] ?: null,
            $form['district'] ?: null, $form['city'], $form['state'], $form['address_text'],
            $form['reference_note'] ?: null, (int) $user['id'],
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

routerPageStart($editing?'Editar entrega':'Cadastrar entrega', $user);
?>
<section class="page-heading"><div><p class="eyebrow"><?= $editing?'EDITAR ENTREGA':'NOVA ENTREGA' ?></p><h1><?= $editing?'Editar entrega #'.(int)$deliveryId:'Cadastrar endereço' ?></h1><p>O CEP é opcional; informe número, cidade e UF para localizar corretamente a parada.</p></div></section>
<?php if(isset($_GET['created'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entrega adicionada','Cadastre a próxima entrega do lote.'));</script><?php endif; ?>
<?php if ($errors): ?><div class="alert"><strong>Revise os dados:</strong><ul><?php foreach ($errors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form class="panel form-grid" method="post">
  <input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>">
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
  <label class="full">Referência ou observação <span>opcional</span><textarea name="reference_note" rows="3"><?= routerEscape($form['reference_note']) ?></textarea></label>
  <div class="form-actions full multi-actions"><a class="button ghost" href="<?= routerEscape(routerUrl('deliveries.php')) ?>">Cancelar</a><button class="button secondary-action" type="submit" name="next_action" value="add_another"><i class="fa-solid fa-plus"></i> Salvar e adicionar outra</button><button type="submit" name="next_action" value="route"><i class="fa-solid fa-route"></i> Salvar e montar rota</button></div>
</form>
<script>
document.getElementById('lookup-cep').addEventListener('click',async function(){const button=this,cep=document.getElementById('postal_code').value.replace(/\D/g,'');if(cep.length!==8){return Swal.fire({icon:'warning',title:'CEP incompleto',text:'Informe os 8 números do CEP.'});}button.disabled=true;button.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i>';try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/cep.php')) ?>?cep='+cep);const json=await response.json();if(!json.ok)throw new Error(json.error?.message||'CEP não encontrado.');const d=json.data;document.querySelector('[name="street"]').value=d.street||'';document.querySelector('[name="district"]').value=d.district||'';document.querySelector('[name="city"]').value=d.city||'';document.querySelector('[name="state"]').value=d.state||'';routerToast('success','Endereço localizado','Confira o número e o complemento.');}catch(error){Swal.fire({icon:'error',title:'Não foi possível consultar',text:error.message});}finally{button.disabled=false;button.innerHTML='<i class="fa-solid fa-magnifying-glass"></i>';}});
</script>
<?php routerPageEnd(); ?>
