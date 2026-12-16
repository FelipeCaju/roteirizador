<?php
declare(strict_types=1);

require_once __DIR__.'/database.php';
require_once __DIR__.'/system_settings.php';

function routerNotificationBackoffMinutes(int $attempts): int{return match(true){$attempts<=1=>2,$attempts===2=>5,$attempts===3=>15,$attempts===4=>30,default=>60};}

function routerSendNotification(int $id): string
{
    $pdo=routerDb();$pdo->beginTransaction();try{$stmt=$pdo->prepare("SELECT * FROM delivery_notifications WHERE id=? LIMIT 1 FOR UPDATE");$stmt->execute([$id]);$notification=$stmt->fetch();if(!$notification){$pdo->rollBack();return 'not_found';}if($notification['status']==='sent'||$notification['status']==='skipped'){$pdo->rollBack();return $notification['status'];}if($notification['next_retry_at']&&strtotime((string)$notification['next_retry_at'])>time()+30){$pdo->rollBack();return 'processing';}$attempts=(int)$notification['attempts']+1;$pdo->prepare("UPDATE delivery_notifications SET attempts=?,next_retry_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE) WHERE id=?")->execute([$attempts,$id]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();return 'failed';}
    $phone=preg_replace('/\D+/','',(string)$notification['recipient']);if($phone===''){$pdo->prepare("UPDATE delivery_notifications SET status='skipped',provider_response='Cliente sem telefone',next_retry_at=NULL WHERE id=?")->execute([$id]);return 'skipped';}
    try{$result=routerEvolutionSendText($phone,(string)$notification['message']);$code=(int)($result['http_code']??0);$response=mb_substr(json_encode($result['body']??[],JSON_UNESCAPED_UNICODE)?:'',0,2000);if($code>=200&&$code<300){$pdo->prepare("UPDATE delivery_notifications SET status='sent',attempts=?,provider_response=?,sent_at=NOW(),next_retry_at=NULL WHERE id=?")->execute([$attempts,$response,$id]);return 'sent';}throw new RuntimeException($response?:'A Evolution API não confirmou o envio.');}
    catch(Throwable $e){$retry=$attempts<(int)$notification['max_attempts']?date('Y-m-d H:i:s',time()+routerNotificationBackoffMinutes($attempts)*60):null;$pdo->prepare("UPDATE delivery_notifications SET status='failed',attempts=?,provider_response=?,next_retry_at=? WHERE id=?")->execute([$attempts,mb_substr($e->getMessage(),0,2000),$retry,$id]);return 'failed';}
}

/** Remove URLs copiadas do Manager/Swagger e devolve a raiz REST. */
function routerEvolutionBaseUrl(string $url): string
{
    $url=rtrim(trim($url),'/');
    $url=(string)preg_replace('#/(?:manager|swagger)(?:/.*)?$#i','',$url);
    return rtrim($url,'/');
}

/** Uma sonda somente de leitura diferencia Evolution GO da API Node tradicional. */
function routerEvolutionIsGo(string $base,string $key): bool
{
    $curl=curl_init($base.'/server/ok');
    if($curl===false)return false;
    curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>['Accept: application/json','apikey: '.$key],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>5]);
    curl_exec($curl);$code=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    return $code>=200&&$code<300;
}

/** Verifica acesso à Evolution sem enviar mensagens ou expor credenciais. */
function routerEvolutionProbe(): array
{
    $base=routerEvolutionBaseUrl((string)(routerSystemSettingValue('evolution_api_url')?:routerEnv('ROTEIRIZADOR_EVOLUTION_API_URL','')));
    $key=(string)(routerSystemSettingValue('evolution_api_key')?:routerEnv('ROTEIRIZADOR_EVOLUTION_API_KEY',''));
    if($base===''||$key==='')return ['ok'=>false,'http_code'=>0,'error'=>'Configure a URL e uma chave da Evolution antes de testar.'];
    if(!function_exists('curl_init'))return ['ok'=>false,'http_code'=>0,'error'=>'Extensão cURL indisponível para a Evolution API.'];
    $curl=curl_init($base.'/server/ok');
    if($curl===false)return ['ok'=>false,'http_code'=>0,'error'=>'Não foi possível iniciar o teste de conexão.'];
    curl_setopt_array($curl,[CURLOPT_HTTPHEADER=>['Accept: application/json','apikey: '.$key],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10]);
    curl_exec($curl);$error=curl_error($curl);$code=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);
    if($error!=='')return ['ok'=>false,'http_code'=>0,'error'=>'Não foi possível conectar à Evolution API.'];
    if($code<200||$code>=300)return ['ok'=>false,'http_code'=>$code,'error'=>'A Evolution API respondeu, mas não aceitou a verificação de conexão.'];
    return ['ok'=>true,'http_code'=>$code,'error'=>''];
}

function routerEvolutionSendText(string $phone,string $message): array
{
    $base=routerEvolutionBaseUrl((string)(routerSystemSettingValue('evolution_api_url')?:routerEnv('ROTEIRIZADOR_EVOLUTION_API_URL','')));$key=(string)(routerSystemSettingValue('evolution_api_key')?:routerEnv('ROTEIRIZADOR_EVOLUTION_API_KEY',''));$instance=trim((string)(routerSystemSettingValue('evolution_instance')?:routerEnv('ROTEIRIZADOR_EVOLUTION_INSTANCE','')));
    if($base===''||$key==='')throw new RuntimeException('Evolution API não configurada no Roteirizador.');
    if(!function_exists('curl_init'))throw new RuntimeException('Extensão cURL indisponível para a Evolution API.');
    $recipient=preg_replace('/\D+/','',$phone);if((strlen($recipient)===10||strlen($recipient)===11)&&!str_starts_with($recipient,'55'))$recipient='55'.$recipient;
    $isGo=routerEvolutionIsGo($base,$key);
    if(!$isGo&&$instance==='')throw new RuntimeException('Informe o nome da instância para usar a Evolution API tradicional.');
    $url=$isGo?$base.'/send/text':$base.'/message/sendText/'.rawurlencode($instance);
    $payload=$isGo?['number'=>$recipient,'text'=>$message,'delay'=>1200]:['number'=>$recipient,'text'=>$message];
    $curl=curl_init($url);curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','apikey: '.$key],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20]);$raw=curl_exec($curl);if($raw===false){$error=curl_error($curl);curl_close($curl);throw new RuntimeException('Falha ao comunicar com a Evolution API: '.$error);}$code=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);return ['http_code'=>$code,'body'=>json_decode($raw,true)??['raw'=>mb_substr($raw,0,1000)]];
}

function routerNotifyDeliveryEvent(array $route,array $stop,array $delivery,string $event,?string $observation=null): string
{
    require_once __DIR__.'/integration_delivery_events.php';
    $pdo=routerDb();$phone=preg_replace('/\D+/','',(string)($delivery['recipient_phone']??''));
    $name=trim((string)($delivery['recipient_name']??''))?:'cliente';
    $reference=!empty($delivery['external_id'])?' '.$delivery['external_id']:'';
    $message=match($event){'delivery_started'=>'Olá, '.$name.'! Sua entrega'.$reference.' iniciou o percurso. O entregador está a caminho.','delivery_delivered'=>'Olá, '.$name.'! Confirmamos que sua entrega'.$reference.' foi realizada com sucesso.','delivery_not_delivered'=>'Olá, '.$name.'! Não foi possível realizar sua entrega'.$reference.'. Motivo informado: '.trim((string)$observation),default=>throw new InvalidArgumentException('Evento de notificação inválido.')};
    $insert=$pdo->prepare("INSERT IGNORE INTO delivery_notifications (account_id,route_id,route_stop_id,delivery_id,channel,event_type,recipient,message,status) VALUES (?,?,?,?, 'whatsapp',?,?,?,'pending')");
    $insert->execute([(int)$route['account_id'],(int)$route['id'],(int)$stop['id'],(int)$delivery['id'],$event,$phone?:null,$message]);
    if($insert->rowCount()===0)return 'already_sent';
    $id=(int)$pdo->lastInsertId();
    $webhookEvent=['delivery_delivered'=>'delivery.delivered','delivery_not_delivered'=>'delivery.not_delivered'][$event]??null;
    if($webhookEvent)routerIntegrationQueueDeliveryEvent((int)$route['id'],(int)$delivery['id'],$webhookEvent,$event==='delivery_not_delivered'?['observation'=>$observation]:[]);
    return routerSendNotification($id);
}

function routerNotifyDeliveryStarted(array $route,array $stop,array $delivery): string{return routerNotifyDeliveryEvent($route,$stop,$delivery,'delivery_started');}
