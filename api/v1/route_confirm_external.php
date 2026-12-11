<?php
declare(strict_types=1);

require_once __DIR__.'/api.php';
require_once dirname(__DIR__,2).'/includes/integration_connections.php';
require_once dirname(__DIR__,2).'/includes/clicadelivery.php';

routerApiMethod('POST');
$client = routerApiClient();
$input = routerApiInput();
$context = routerApiOperationalContext($client, $input);
$jobId = (int)($input['route_job_id'] ?? 0);
if ($jobId <= 0) routerApiError('validation_error', 'Informe route_job_id.', 422);
$idem = routerApiIdempotencyBegin($client, $input);
$pdo = routerDb();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("SELECT * FROM route_jobs WHERE id=? AND account_id=? AND api_client_id=? AND status='previewed' FOR UPDATE");
    $stmt->execute([$jobId, (int)$context['account_id'], (int)$client['id']]);
    $job = $stmt->fetch();
    if (!$job) { $pdo->rollBack(); routerApiError('route_job_unavailable', 'Prévia não encontrada ou já confirmada.', 409); }
    $result = json_decode((string)$job['response_json'], true) ?: [];
    $request = json_decode((string)$job['request_json'], true) ?: [];
    $accountId = (int)$job['account_id'];
    $external = 'route-'.$accountId.'-'.$jobId.'-'.bin2hex(random_bytes(4));
    $insert = $pdo->prepare("INSERT INTO routes(route_job_id,account_id,courier_id,external_route_id,status,scheduled_for,origin_lat,origin_lng,destination_mode,destination_lat,destination_lng,total_distance_km,total_duration_min,stops_count,geometry_json,navigation_url) VALUES(?,?,?,?,'planned',?,?,?,?,?,?,?,?,?,?,?)");
    $insert->execute([$jobId,$accountId,!empty($request['courier_id'])?(int)$request['courier_id']:null,$external,$job['scheduled_for'],$job['origin_lat'],$job['origin_lng'],$job['destination_mode'],$job['destination_lat'],$job['destination_lng'],$job['total_distance_km'],$job['total_duration_min'],count($result['stops']??[]),json_encode($result['geometry']??[]),$result['navigation_url']??null]);
    $routeId=(int)$pdo->lastInsertId();
    $stop=$pdo->prepare("INSERT INTO route_stops(route_id,account_id,delivery_id,external_stop_id,sequence_no,status,distance_from_prev_km,duration_from_prev_min) VALUES(?,?,?,?,?,'pending',?,?)");
    foreach(($result['stops']??[]) as $index=>$item) $stop->execute([$routeId,$accountId,(int)$item['delivery_id'],'stop-'.$accountId.'-'.$routeId.'-'.($index+1),$index+1,$item['distance_from_prev_km']??0,(int)round((float)($item['duration_from_prev_min']??0))]);
    $pdo->prepare("UPDATE route_jobs SET status='confirmed',confirmed_at=NOW() WHERE id=?")->execute([$jobId]);
    $pdo->commit();
    routerClicaAssignRoute($routeId);
    routerApiIdempotencyRespond($idem,['ok'=>true,'data'=>['route_id'=>$routeId,'external_route_id'=>$external,'status'=>'planned']],201);
} catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); routerApiError('route_confirm_failed','Não foi possível confirmar a rota.',500); }
