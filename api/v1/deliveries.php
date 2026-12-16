<?php
declare(strict_types=1);
require_once __DIR__.'/api.php';
require_once dirname(__DIR__,2).'/includes/deliveries.php';
require_once dirname(__DIR__,2).'/includes/integration_connections.php';
routerApiMethod('POST');
$client=routerApiClient();$input=routerApiInput();
$context=routerApiOperationalContext($client,$input);$operationalAccountId=(int)$context['account_id'];
$rows=isset($input['deliveries'])&&is_array($input['deliveries'])?$input['deliveries']:[$input];
if(count($rows)<1||count($rows)>100)routerApiError('invalid_batch','Envie entre 1 e 100 entregas.',422);
$idem=routerApiIdempotencyBegin($client,$input);$externalIds=array_values(array_unique(array_filter(array_map(fn($row)=>is_array($row)?trim((string)($row['external_id']??'')):'',$rows))));$existingCount=0;if($externalIds){$marks=implode(',',array_fill(0,count($externalIds),'?'));$countStmt=routerDb()->prepare("SELECT COUNT(*) FROM deliveries WHERE account_id=? AND source_api_client_id=? AND external_id IN ($marks)");$countStmt->execute(array_merge([$operationalAccountId,(int)$client['id']],$externalIds));$existingCount=(int)$countStmt->fetchColumn();}routerBillingAssertCapacity($operationalAccountId,'delivery',max(0,count($externalIds)-$existingCount),true);
$pdo=routerDb();$pdo->beginTransaction();$created=[];$validation=[];
try{
 foreach($rows as $index=>$row){
  if(!is_array($row)){$validation[(string)$index]=['Registro inválido.'];continue;}
  [$form,$errors]=routerDeliveryInput($row);$external=trim((string)($row['external_id']??''));$sourceLabel=trim((string)($row['source_label']??$row['source_account_name']??$row['source_account_external_id']??''));if($external==='')$errors[]='external_id é obrigatório.';if(strlen($sourceLabel)>160)$errors[]='source_label deve ter no máximo 160 caracteres.';if($errors){$validation[(string)$index]=$errors;continue;}
  $lookup=$pdo->prepare('SELECT id,status FROM deliveries WHERE account_id=? AND source_api_client_id=? AND external_id=? FOR UPDATE');$lookup->execute([$operationalAccountId,(int)$client['id'],$external]);$existing=$lookup->fetch();if($existing&&!in_array($existing['status'],['draft','ready','not_delivered'],true)){$validation[(string)$index]=['A entrega já está vinculada ou finalizada e não pode ser alterada.'];continue;}
  $stmt=$pdo->prepare("INSERT INTO deliveries(account_id,source_account_id,source_api_client_id,source_label,integration_connection_id,external_id,source,recipient_name,recipient_phone,postal_code,street,number,complement,district,city,state,address_text,reference_note,geocode_status,status) VALUES(?,?,?,?,?,?,'api',?,?,?,?,?,?,?,?,?,?,?,'pending','ready') ON DUPLICATE KEY UPDATE source_label=VALUES(source_label),recipient_name=VALUES(recipient_name),recipient_phone=VALUES(recipient_phone),postal_code=VALUES(postal_code),street=VALUES(street),number=VALUES(number),complement=VALUES(complement),district=VALUES(district),city=VALUES(city),state=VALUES(state),address_text=VALUES(address_text),reference_note=VALUES(reference_note),lat=NULL,lng=NULL,geocode_status='pending',status='ready'");$stmt->execute([$operationalAccountId,(int)$client['account_id'],(int)$client['id'],$sourceLabel!==''?$sourceLabel:null,$context['connection_id'],$external,$form['recipient_name']?:null,$form['recipient_phone']?:null,$form['postal_code'],$form['street'],$form['number'],$form['complement']?:null,$form['district']?:null,$form['city'],$form['state'],$form['address_text'],$form['reference_note']?:null]);$lookup->execute([$operationalAccountId,(int)$client['id'],$external]);$created[]=$lookup->fetch();
 }
 if($validation){$pdo->rollBack();routerApiError('validation_error','Existem entregas inválidas.',422,$validation);}
 $pdo->commit();routerApiIdempotencyRespond($idem,['ok'=>true,'data'=>['deliveries'=>$created]],201);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();routerApiError('delivery_write_failed','Não foi possível salvar as entregas.',500);}
