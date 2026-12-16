<?php
declare(strict_types=1);

require_once __DIR__.'/database.php';
require_once __DIR__.'/system_settings.php';

function routerIntegrationTrackingLink(int $accountId,int $deliveryId,int $routeId): string {
    $pdo=routerDb();$get=$pdo->prepare('SELECT token_hash FROM delivery_tracking_links WHERE account_id=? AND delivery_id=? AND route_id=? AND status=\'active\'');$get->execute([$accountId,$deliveryId,$routeId]);
    // Tokens are intentionally only returned at creation; callers keep the generated value within this transaction.
    $token=bin2hex(random_bytes(32));$pdo->prepare("INSERT INTO delivery_tracking_links(account_id,delivery_id,route_id,token_hash) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE status='active'")->execute([$accountId,$deliveryId,$routeId,hash('sha256',$token)]);
    return routerAbsoluteUrl('delivery_tracking.php?token='.$token);
}

function routerIntegrationQueueDeliveryEvent(int $routeId,int $deliveryId,string $event,array $extra=[]): void {
    $pdo=routerDb();$q=$pdo->prepare('SELECT d.account_id,d.external_id,d.source_api_client_id FROM deliveries d WHERE d.id=?');$q->execute([$deliveryId]);$delivery=$q->fetch();if(!$delivery||empty($delivery['source_api_client_id']))return;
    $clientId=(int)$delivery['source_api_client_id'];$endpoint=$pdo->prepare("SELECT * FROM webhook_endpoints WHERE api_client_id=? AND status='active' LIMIT 1");$endpoint->execute([$clientId]);$hook=$endpoint->fetch();if(!$hook)return;
    $payload=['id'=>bin2hex(random_bytes(16)),'type'=>$event,'occurred_at'=>gmdate('c'),'data'=>array_merge(['delivery_external_id'=>$delivery['external_id'],'route_id'=>$routeId],$extra)];
    $pdo->prepare("INSERT INTO webhook_outbox(account_id,webhook_endpoint_id,event_id,event_type,payload_json) VALUES(?,?,?,?,?)")->execute([(int)$delivery['account_id'],(int)$hook['id'],$payload['id'],$event,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    routerIntegrationDispatchWebhook((int)$pdo->lastInsertId());
}

function routerIntegrationDispatchWebhook(int $outboxId): void {
    $pdo=routerDb();$q=$pdo->prepare("SELECT o.*,e.url,e.secret_ciphertext FROM webhook_outbox o JOIN webhook_endpoints e ON e.id=o.webhook_endpoint_id WHERE o.id=? AND o.status='pending' LIMIT 1");$q->execute([$outboxId]);$row=$q->fetch();if(!$row||empty($row['secret_ciphertext']))return;
    try{$secret=routerDecryptSetting((string)$row['secret_ciphertext']);$body=(string)$row['payload_json'];$timestamp=(string)time();$signature=hash_hmac('sha256',$timestamp.'.'.$body,$secret);$curl=curl_init((string)$row['url']);curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Router-Event: '.$row['event_type'],'X-Router-Event-Id: '.$row['event_id'],'X-Router-Timestamp: '.$timestamp,'X-Router-Signature: sha256='.$signature]]);$raw=curl_exec($curl);$code=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);curl_close($curl);if($code>=200&&$code<300)$pdo->prepare("UPDATE webhook_outbox SET status='delivered',attempts=attempts+1,delivered_at=NOW(),last_error=NULL WHERE id=?")->execute([$outboxId]);else routerIntegrationRetryWebhook($outboxId,'HTTP '.$code);}catch(Throwable $e){routerIntegrationRetryWebhook($outboxId,'dispatch_failed');}
}

function routerIntegrationRetryWebhook(int $outboxId,string $error): void { $pdo=routerDb();$stmt=$pdo->prepare('SELECT attempts FROM webhook_outbox WHERE id=? FOR UPDATE');$stmt->execute([$outboxId]);$attempts=(int)($stmt->fetchColumn()?:0)+1;if($attempts>=6)$pdo->prepare("UPDATE webhook_outbox SET status='failed',attempts=?,last_error=? WHERE id=?")->execute([$attempts,$error,$outboxId]);else{$minutes=[1,5,15,60,240][$attempts-1]??240;$pdo->prepare("UPDATE webhook_outbox SET status='pending',attempts=?,next_attempt_at=DATE_ADD(NOW(),INTERVAL {$minutes} MINUTE),last_error=? WHERE id=?")->execute([$attempts,$error,$outboxId]);} }
