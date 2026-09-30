<?php
declare(strict_types=1);

require_once __DIR__.'/database.php';

function routerNotificationBackoffMinutes(int $attempts): int{return match(true){$attempts<=1=>2,$attempts===2=>5,$attempts===3=>15,$attempts===4=>30,default=>60};}

function routerSendNotification(int $id): string
{
    $pdo=routerDb();$pdo->beginTransaction();try{$stmt=$pdo->prepare("SELECT * FROM delivery_notifications WHERE id=? LIMIT 1 FOR UPDATE");$stmt->execute([$id]);$notification=$stmt->fetch();if(!$notification){$pdo->rollBack();return 'not_found';}if($notification['status']==='sent'||$notification['status']==='skipped'){$pdo->rollBack();return $notification['status'];}if($notification['next_retry_at']&&strtotime((string)$notification['next_retry_at'])>time()+30){$pdo->rollBack();return 'processing';}$attempts=(int)$notification['attempts']+1;$pdo->prepare("UPDATE delivery_notifications SET attempts=?,next_retry_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE) WHERE id=?")->execute([$attempts,$id]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();return 'failed';}
    $phone=preg_replace('/\D+/','',(string)$notification['recipient']);if($phone===''){$pdo->prepare("UPDATE delivery_notifications SET status='skipped',provider_response='Cliente sem telefone',next_retry_at=NULL WHERE id=?")->execute([$id]);return 'skipped';}
    try{$root=dirname(__DIR__,2);$database=$root.'/config/database.php';$helper=$root.'/includes/whatsapp_helper.php';if(!is_file($database)||!is_file($helper))throw new RuntimeException('Provedor de WhatsApp não configurado.');require_once $database;require_once $helper;$result=sendWhatsappMessage($phone,(string)$notification['message'],null);$code=(int)(is_array($result)?($result['http_code']??0):0);$sent=is_array($result)?(!isset($result['error'])&&$code>=200&&$code<300):(bool)$result;$response=mb_substr(json_encode($result,JSON_UNESCAPED_UNICODE)?:'',0,2000);if($sent){$pdo->prepare("UPDATE delivery_notifications SET status='sent',attempts=?,provider_response=?,sent_at=NOW(),next_retry_at=NULL WHERE id=?")->execute([$attempts,$response,$id]);return 'sent';}throw new RuntimeException($response?:'O provedor não confirmou o envio.');}
    catch(Throwable $e){$retry=$attempts<(int)$notification['max_attempts']?date('Y-m-d H:i:s',time()+routerNotificationBackoffMinutes($attempts)*60):null;$pdo->prepare("UPDATE delivery_notifications SET status='failed',attempts=?,provider_response=?,next_retry_at=? WHERE id=?")->execute([$attempts,mb_substr($e->getMessage(),0,2000),$retry,$id]);return 'failed';}
}

function routerNotifyDeliveryStarted(array $route,array $stop,array $delivery): string
{
    $pdo=routerDb();$phone=preg_replace('/\D+/','',(string)($delivery['recipient_phone']??''));
    $name=trim((string)($delivery['recipient_name']??''))?:'cliente';
    $message='Olá, '.$name.'! Sua entrega'.(!empty($delivery['external_id'])?' '.$delivery['external_id']:'').' iniciou o percurso. O entregador está a caminho.';
    $insert=$pdo->prepare("INSERT IGNORE INTO delivery_notifications (account_id,route_id,route_stop_id,delivery_id,channel,event_type,recipient,message,status) VALUES (?,?,?,?, 'whatsapp','delivery_started',?,?,'pending')");
    $insert->execute([(int)$route['account_id'],(int)$route['id'],(int)$stop['id'],(int)$delivery['id'],$phone?:null,$message]);
    if($insert->rowCount()===0)return 'already_sent';
    $id=(int)$pdo->lastInsertId();
    return routerSendNotification($id);
}
