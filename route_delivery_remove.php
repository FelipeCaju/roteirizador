<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';require_once __DIR__.'/includes/clicadelivery.php';$user=routerRequireAuth();routerRequireRole($user,['platform_admin','manager','autonomous']);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
routerVerifyCsrf();$accountId=(int)$user['account_id'];$jobId=(int)($_POST['job_id']??0);$deliveryId=(int)($_POST['delivery_id']??0);$pdo=routerDb();$pdo->beginTransaction();
try{
    $job=$pdo->prepare("SELECT rj.id,rj.status,r.id route_id,r.status route_status FROM route_jobs rj LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rj.id=? AND rj.account_id=? LIMIT 1 FOR UPDATE");$job->execute([$jobId,$accountId]);$route=$job->fetch();
    if(!$route||$route['status']==='cancelled'||in_array((string)($route['route_status']??''),['in_progress','completed','cancelled'],true))throw new RuntimeException('Esta rota não pode mais ser editada.');
    $all=$pdo->prepare('SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=? FOR UPDATE');$all->execute([$jobId]);$allDeliveryIds=array_map('intval',array_column($all->fetchAll(),'delivery_id'));if(count($allDeliveryIds)<=1)throw new RuntimeException('A rota precisa manter pelo menos uma entrega.');
    $delete=$pdo->prepare('DELETE FROM route_job_deliveries WHERE route_job_id=? AND delivery_id=?');$delete->execute([$jobId,$deliveryId]);if($delete->rowCount()!==1)throw new RuntimeException('A entrega não pertence a esta rota.');
    if(!empty($route['route_id'])){$pdo->prepare('DELETE FROM route_stops WHERE route_id=? AND account_id=?')->execute([(int)$route['route_id'],$accountId]);$pdo->prepare("DELETE FROM routes WHERE id=? AND account_id=? AND status='planned'")->execute([(int)$route['route_id'],$accountId]);}
    $pdo->prepare("UPDATE route_jobs SET status='draft',total_distance_km=0,total_duration_min=0,response_json=NULL,error_message=NULL WHERE id=? AND account_id=?")->execute([$jobId,$accountId]);
    $release=$pdo->prepare("UPDATE deliveries d SET d.status='ready' WHERE d.id=? AND d.account_id=? AND d.status='routed' AND NOT EXISTS (SELECT 1 FROM route_job_deliveries x JOIN route_jobs j ON j.id=x.route_job_id LEFT JOIN routes r ON r.route_job_id=j.id WHERE x.delivery_id=d.id AND j.status<>'cancelled' AND (r.id IS NULL OR r.status NOT IN ('completed','cancelled')))");$release->execute([$deliveryId,$accountId]);
    $pdo->commit();if(!empty($route['route_id']))routerClicaUnassignDeliveries($allDeliveryIds);header('Location: '.routerUrl('route_new.php?edit='.$jobId.'&removed=1'));exit;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();header('Location: '.routerUrl('route_new.php?edit='.$jobId.'&remove_error=1'));exit;}
