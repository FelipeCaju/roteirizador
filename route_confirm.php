<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/clicadelivery.php';
$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Método não permitido.'); }
routerVerifyCsrf();

$accountId=(int)$user['account_id'];$jobId=(int)($_POST['job_id']??0);$pdo=routerDb();$pdo->beginTransaction();
try {
    $stmt=$pdo->prepare("SELECT * FROM route_jobs WHERE id=? AND account_id=? AND status='previewed' FOR UPDATE");$stmt->execute([$jobId,$accountId]);$job=$stmt->fetch();
    if(!$job)throw new RuntimeException('A rota precisa estar calculada antes da confirmação.');
    $exists=$pdo->prepare("SELECT id FROM routes WHERE route_job_id=? AND account_id=? LIMIT 1 FOR UPDATE");$exists->execute([$jobId,$accountId]);if($exists->fetchColumn())throw new RuntimeException('Esta rota já foi confirmada.');
    $result=json_decode((string)$job['response_json'],true);if(empty($result['stops'])||empty($result['road_geometry_available']))throw new RuntimeException('O traçado por ruas precisa estar disponível para confirmar.');
    $request=json_decode((string)$job['request_json'],true)?:[];$courierId=!empty($request['courier_id'])?(int)$request['courier_id']:null;
    if($courierId){$courier=$pdo->prepare("SELECT id FROM couriers WHERE id=? AND account_id=? AND status='active'");$courier->execute([$courierId,$accountId]);if(!$courier->fetchColumn())throw new RuntimeException('O entregador selecionado não está disponível.');}
    $externalRouteId='route-'.$accountId.'-'.$jobId.'-'.bin2hex(random_bytes(4));$token=bin2hex(random_bytes(24));
    $insert=$pdo->prepare("INSERT INTO routes (route_job_id,account_id,courier_id,external_route_id,status,scheduled_for,origin_lat,origin_lng,destination_mode,destination_lat,destination_lng,total_distance_km,total_duration_min,stops_count,geometry_json,navigation_url,access_token_hash) VALUES (?,?,?,?,'planned',?,?,?,?,?,?,?,?,?,?,?,?)");
    $insert->execute([$jobId,$accountId,$courierId,$externalRouteId,$job['scheduled_for'],$result['origin']['lat']??null,$result['origin']['lng']??null,$job['destination_mode'],$result['destination']['lat']??null,$result['destination']['lng']??null,$result['distance_km']??0,(int)round((float)($result['duration_min']??0)),count($result['stops']),json_encode($result['geometry']??[]),$result['navigation_url']??null,hash('sha256',$token)]);
    $routeId=(int)$pdo->lastInsertId();$stop=$pdo->prepare("INSERT INTO route_stops (route_id,account_id,delivery_id,external_stop_id,sequence_no,status,distance_from_prev_km,duration_from_prev_min) VALUES (?,?,?,?,?,'pending',?,?)");
    foreach($result['stops'] as $index=>$item){$stop->execute([$routeId,$accountId,(int)$item['delivery_id'],'stop-'.$accountId.'-'.$routeId.'-'.($index+1),$index+1,$item['distance_from_prev_km']??0,(int)round((float)($item['duration_from_prev_min']??0))]);}
    $pdo->prepare("UPDATE route_jobs SET status='confirmed',confirmed_at=NOW() WHERE id=? AND account_id=?")->execute([$jobId,$accountId]);$pdo->commit();routerClicaAssignRoute($routeId);
    header('Location: '.routerUrl('route_view.php?id='.$jobId.'&confirmed=1'));exit;
} catch(Throwable $e){$pdo->rollBack();error_log('[route confirm] '.$e->getMessage());header('Location: '.routerUrl('route_view.php?id='.$jobId.'&confirm_error=1'));exit;}
