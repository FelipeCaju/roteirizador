<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/clicadelivery.php';
$user=routerRequireAuth();
routerRequireRole($user,['platform_admin','manager','autonomous']);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
routerVerifyCsrf();
$jobId=(int)($_POST['job_id']??0);$accountId=(int)$user['account_id'];$pdo=routerDb();$deliveryIds=[];
try{
 $pdo->beginTransaction();
 $stmt=$pdo->prepare("SELECT rj.status job_status,r.id route_id,r.status route_status FROM route_jobs rj LEFT JOIN routes r ON r.route_job_id=rj.id WHERE rj.id=? AND rj.account_id=? LIMIT 1 FOR UPDATE");$stmt->execute([$jobId,$accountId]);$job=$stmt->fetch();
 if(!$job)throw new RuntimeException('Rota não encontrada.');
 if(in_array((string)($job['route_status']??''),['completed','cancelled'],true)||$job['job_status']==='cancelled')throw new RuntimeException('Esta rota já foi encerrada e não pode ser cancelada.');
 if(!empty($job['route_id'])){
  $ids=$pdo->prepare("SELECT delivery_id FROM route_stops WHERE route_id=? AND account_id=? AND status NOT IN ('delivered','not_delivered','skipped') FOR UPDATE");$ids->execute([(int)$job['route_id'],$accountId]);$deliveryIds=array_map('intval',array_column($ids->fetchAll(),'delivery_id'));
  $pdo->prepare("UPDATE route_stops SET status='cancelled',failure_reason='route_cancelled' WHERE route_id=? AND account_id=? AND status NOT IN ('delivered','not_delivered','skipped','cancelled')")->execute([(int)$job['route_id'],$accountId]);
  $pdo->prepare("UPDATE routes SET status='cancelled',cancelled_at=NOW() WHERE id=? AND account_id=? AND status IN ('planned','in_progress')")->execute([(int)$job['route_id'],$accountId]);
 }else{$ids=$pdo->prepare('SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=? FOR UPDATE');$ids->execute([$jobId]);$deliveryIds=array_map('intval',array_column($ids->fetchAll(),'delivery_id'));}
 $pdo->prepare("UPDATE route_jobs SET status='cancelled',cancelled_at=NOW() WHERE id=? AND account_id=?")->execute([$jobId,$accountId]);
 if($deliveryIds){$marks=implode(',',array_fill(0,count($deliveryIds),'?'));$pdo->prepare("UPDATE deliveries SET status='ready' WHERE account_id=? AND id IN ($marks) AND status IN ('routed','in_progress')")->execute(array_merge([$accountId],$deliveryIds));}
 $pdo->commit();routerClicaUnassignDeliveries($deliveryIds,true);
 $_SESSION['router_flash']=['icon'=>'success','title'=>'Rota cancelada','text'=>'As entregas não finalizadas voltaram a ficar disponíveis.'];
 header('Location: '.routerUrl(($_POST['return_to']??'')==='deliveries'?'deliveries.php':'routes.php'));exit;
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$_SESSION['router_flash']=['icon'=>'error','title'=>'Não foi possível cancelar','text'=>$e->getMessage()];header('Location: '.routerUrl(($_POST['return_to']??'')==='deliveries'?'deliveries.php':'routes.php'));exit;}

