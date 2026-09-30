<?php
declare(strict_types=1);

require_once __DIR__.'/api.php';
routerApiMethod('POST');
$client=routerApiProvisioningClient();
$input=routerApiInput();
$provider=strtolower(trim((string)($input['provider']??'')));
$externalAccountId=trim((string)($input['external_account_id']??''));
$accountName=trim((string)($input['account_name']??''));
$manager=is_array($input['manager']??null)?$input['manager']:null;
$couriers=is_array($input['couriers']??null)?$input['couriers']:[];
if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,38}$/',$provider)||$externalAccountId===''||strlen($externalAccountId)>100||$accountName===''||strlen($accountName)>160||!$manager||trim((string)($manager['external_id']??''))===''||trim((string)($manager['name']??''))==='')routerApiError('validation_error','Informe provider, external_account_id, account_name e manager (external_id e name).',422);
if(count($couriers)>200)routerApiError('validation_error','Envie no máximo 200 entregadores por chamada.',422);
$idem=routerApiIdempotencyBegin($client,$input);
$pdo=routerDb();
try {
    $pdo->beginTransaction();
    $lookup=$pdo->prepare('SELECT account_id FROM account_integrations WHERE provider=? AND external_account_id=? FOR UPDATE');
    $lookup->execute([$provider,$externalAccountId]);$accountId=(int)$lookup->fetchColumn();
    if(!$accountId){$pdo->prepare("INSERT INTO accounts(name,type,status) VALUES(?,'company','active')")->execute([$accountName]);$accountId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO account_integrations(account_id,provider,external_account_id) VALUES(?,?,?)')->execute([$accountId,$provider,$externalAccountId]);}
    else $pdo->prepare('UPDATE accounts SET name=?,status=\'active\' WHERE id=?')->execute([$accountName,$accountId]);
    $upsertSubject=function(string $type,array $subject) use($pdo,$accountId,$provider): array {
        $external=trim((string)($subject['external_id']??''));$name=trim((string)($subject['name']??''));
        if($external===''||strlen($external)>100||$name===''||strlen($name)>160)throw new InvalidArgumentException('Identificador ou nome de usuário inválido.');
        $q=$pdo->prepare('SELECT * FROM integration_subjects WHERE account_id=? AND provider=? AND subject_type=? AND external_subject_id=? FOR UPDATE');$q->execute([$accountId,$provider,$type,$external]);$row=$q->fetch();
        if($type==='manager'){
            $userId=(int)($row['user_id']??0);if(!$userId){$email=strtolower(trim((string)($subject['email']??'')));if(!filter_var($email,FILTER_VALIDATE_EMAIL))$email='sso+'.substr(hash('sha256',$provider.'|'.$accountId.'|'.$external),0,32).'@invalid.local';$pdo->prepare("INSERT INTO users(account_id,name,email,password_hash,role,status) VALUES(?,?,?,?, 'manager','active')")->execute([$accountId,$name,$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);$userId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO integration_subjects(account_id,provider,subject_type,external_subject_id,user_id) VALUES(?,?,?,?,?)')->execute([$accountId,$provider,'manager',$external,$userId]);}else $pdo->prepare('UPDATE users SET name=?,status=\'active\' WHERE id=? AND account_id=?')->execute([$name,$userId,$accountId]);return ['external_id'=>$external,'user_id'=>$userId];
        }
        $courierId=(int)($row['courier_id']??0);$phone=preg_replace('/\D+/','',(string)($subject['phone']??''));$vehicle=(string)($subject['vehicle_type']??'motorcycle');if(!in_array($vehicle,['motorcycle','car','bike','other'],true))throw new InvalidArgumentException('Tipo de veículo inválido.');$status=(string)($subject['status']??'active');if(!in_array($status,['active','inactive'],true))throw new InvalidArgumentException('Status de entregador inválido.');if(!$courierId){$email='sso+'.substr(hash('sha256',$provider.'|'.$accountId.'|courier|'.$external),0,32).'@invalid.local';$pdo->prepare("INSERT INTO users(account_id,name,email,phone,password_hash,role,status) VALUES(?,?,?,?,?,'courier','active')")->execute([$accountId,$name,$email,$phone?:null,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);$userId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO couriers(account_id,user_id,external_id,name,phone,vehicle_type,status) VALUES(?,?,?,?,?,?,?)')->execute([$accountId,$userId,$provider.'-'.$external,$name,$phone?:null,$vehicle,$status]);$courierId=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO integration_subjects(account_id,provider,subject_type,external_subject_id,user_id,courier_id) VALUES(?,?,?,?,?,?)')->execute([$accountId,$provider,'courier',$external,$userId,$courierId]);}else $pdo->prepare('UPDATE couriers SET name=?,phone=?,vehicle_type=?,status=? WHERE id=? AND account_id=?')->execute([$name,$phone?:null,$vehicle,$status,$courierId,$accountId]);return ['external_id'=>$external,'courier_id'=>$courierId];
    };
    $managerData=$upsertSubject('manager',$manager);$courierData=[];foreach($couriers as $courier){if(!is_array($courier))throw new InvalidArgumentException('Entregador inválido.');$courierData[]=$upsertSubject('courier',$courier);} $pdo->commit();
    routerApiIdempotencyRespond($idem,['ok'=>true,'data'=>['account'=>['id'=>$accountId,'external_id'=>$externalAccountId,'provider'=>$provider],'manager'=>$managerData,'couriers'=>$courierData]],201);
}catch(InvalidArgumentException $e){if($pdo->inTransaction())$pdo->rollBack();routerApiError('validation_error',$e->getMessage(),422);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();routerApiError('provisioning_failed','Não foi possível provisionar a conta.',500);}
