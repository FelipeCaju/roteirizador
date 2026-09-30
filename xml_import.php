<?php
declare(strict_types=1);
require_once __DIR__.'/includes/view.php';
require_once __DIR__.'/includes/xml.php';
require_once __DIR__.'/includes/billing.php';
$user=routerRequireAuth();routerRequireRole($user,['platform_admin','manager','autonomous']);$errors=[];$preview=[];$token='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    routerVerifyCsrf();$action=(string)($_POST['action']??'preview');
    if($action==='import'){
        $token=(string)($_POST['preview_token']??'');$batch=$_SESSION['xml_preview'][$token]??null;
        if(!$batch||(int)$batch['account_id']!==(int)$user['account_id'])$errors[]='A prévia expirou. Envie os arquivos novamente.';
        if($batch&&(int)$batch['account_id']===(int)$user['account_id'])routerBillingAssertCapacity((int)$user['account_id'],'delivery',count(array_filter($batch['items'],fn($item)=>!$item['errors'])));
        else{$pdo=routerDb();$pdo->beginTransaction();try{$insert=$pdo->prepare("INSERT IGNORE INTO deliveries(account_id,external_id,source,recipient_name,recipient_phone,postal_code,street,number,complement,district,city,state,address_text,geocode_status,status,created_by) VALUES(?,?,'xml',?,?,?,?,?,?,?,?,?,?,'pending','ready',?)");$imported=0;foreach($batch['items'] as $item){if($item['errors'])continue;$insert->execute([(int)$user['account_id'],$item['external_id'],$item['name']?:null,$item['phone']?:null,$item['postal_code'],$item['street'],$item['number'],$item['complement']?:null,$item['district']?:null,$item['city'],$item['state'],$item['address_text'],(int)$user['id']]);$imported+=$insert->rowCount();}$pdo->commit();unset($_SESSION['xml_preview'][$token]);header('Location: '.routerUrl('deliveries.php?xml_imported='.$imported));exit;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$errors[]='Não foi possível importar as entregas.';}}
    }else{
        $files=$_FILES['xml_files']??null;
        if(!$files||!is_array($files['name']??null))$errors[]='Selecione pelo menos um arquivo XML.';
        elseif(count($files['name'])>50)$errors[]='Envie no máximo 50 arquivos por vez.';
        else foreach((array)$files['name'] as $index=>$filename){
            $item=['file'=>(string)$filename,'external_id'=>'','name'=>'','phone'=>'','postal_code'=>'','street'=>'','number'=>'','complement'=>'','district'=>'','city'=>'','state'=>'','address_text'=>'','errors'=>[]];
            if(($files['error'][$index]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($files['size'][$index]??0)>2*1024*1024){$item['errors'][]='Arquivo inválido ou maior que 2 MB.';$preview[]=$item;continue;}
            $content=file_get_contents($files['tmp_name'][$index]);$preview[]=routerParseNfeXml($content===false?'':$content,(string)$filename);
        }
        if($preview){$token=bin2hex(random_bytes(16));$_SESSION['xml_preview'][$token]=['account_id'=>(int)$user['account_id'],'items'=>$preview,'created_at'=>time()];}
    }
}
routerPageStart('Importar XML',$user);$valid=count(array_filter($preview,fn($item)=>!$item['errors']));
?>
<section class="page-heading"><div><p class="eyebrow">IMPORTAÇÃO DE NF-E</p><h1>Importar entregas por XML</h1><p>O sistema extrai destinatário, telefone, CEP, número e endereço sem armazenar o XML fiscal.</p></div></section>
<?php if($errors): ?><section class="alert-card danger"><div class="alert-icon"><i class="fa-solid fa-triangle-exclamation"></i></div><div><h2>Não foi possível continuar</h2><ul><?php foreach($errors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div></section><?php endif; ?>
<?php if(!$preview): ?><form class="panel upload-panel" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="preview"><label>Arquivos XML <span>até 50 arquivos, 2 MB cada</span><input type="file" name="xml_files[]" accept=".xml,text/xml,application/xml" multiple required></label><div class="form-actions"><a class="button ghost" href="<?= routerEscape(routerUrl('deliveries.php')) ?>">Cancelar</a><button type="submit"><i class="fa-solid fa-file-import"></i> Analisar arquivos</button></div></form><?php else: ?><section class="panel"><div class="section-title"><span><?= $valid ?></span><div><h2>Entregas prontas para importar</h2><p><?= count($preview)-$valid ?> arquivo(s) precisam de correção e serão ignorados.</p></div></div><div class="xml-preview-list"><?php foreach($preview as $item): ?><article class="xml-preview <?= $item['errors']?'invalid':'valid' ?>"><div><strong><?= routerEscape($item['name']?:$item['file']) ?></strong><p><?= routerEscape($item['address_text']?:'Endereço não identificado') ?></p><?php if($item['phone']): ?><small>Telefone: <?= routerEscape($item['phone']) ?></small><?php endif; ?></div><?php if($item['errors']): ?><ul><?php foreach($item['errors'] as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul><?php else: ?><span class="badge ready">Pronta</span><?php endif; ?></article><?php endforeach; ?></div></section><form class="form-actions" method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="import"><input type="hidden" name="preview_token" value="<?= routerEscape($token??'') ?>"><a class="button ghost" href="<?= routerEscape(routerUrl('xml_import.php')) ?>">Enviar novamente</a><button type="submit" <?= !$valid?'disabled':'' ?>><i class="fa-solid fa-check"></i> Importar <?= $valid ?> entrega(s)</button></form><?php endif; ?>
<?php routerPageEnd(); ?>
