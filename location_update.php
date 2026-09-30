<?php
declare(strict_types=1);
require_once __DIR__.'/includes/execution.php';$user=routerRequireAuth();header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);echo json_encode(['ok'=>false]);exit;}
$data=json_decode((string)file_get_contents('php://input'),true)?:$_POST;
if(!hash_equals(routerCsrfToken(),(string)($data['csrf_token']??''))){http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Sessão expirada.']);exit;}
$routeId=(int)($data['route_id']??0);$lat=filter_var($data['lat']??null,FILTER_VALIDATE_FLOAT);$lng=filter_var($data['lng']??null,FILTER_VALIDATE_FLOAT);
if($lat===false||$lng===false||$lat < -90||$lat > 90||$lng < -180||$lng > 180){http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Localização inválida.']);exit;}
$route=routerExecutionRoute($routeId,$user);if(!$route){http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Rota indisponível.']);exit;}$canShare=$user['role']==='autonomous'||($user['role']==='courier'&&(int)($route['courier_user_id']??0)===(int)$user['id']);if(!$canShare||$route['status']!=='in_progress'||empty($route['courier_id'])){http_response_code(403);echo json_encode(['ok'=>false,'message'=>'Rota indisponível.']);exit;}
$accuracy=isset($data['accuracy'])?max(0,min(999999,(float)$data['accuracy'])):null;$heading=isset($data['heading'])&&$data['heading']!==null?max(0,min(360,(float)$data['heading'])):null;$speed=isset($data['speed'])&&$data['speed']!==null?max(0,min(500,(float)$data['speed']*3.6)):null;
$stmt=routerDb()->prepare("INSERT INTO courier_locations (account_id,courier_id,lat,lng,accuracy_m,heading,speed_kmh,captured_at) VALUES (?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),accuracy_m=VALUES(accuracy_m),heading=VALUES(heading),speed_kmh=VALUES(speed_kmh),captured_at=VALUES(captured_at),received_at=NOW()");$stmt->execute([(int)$user['account_id'],(int)$route['courier_id'],$lat,$lng,$accuracy,$heading,$speed]);
echo json_encode(['ok'=>true,'received_at'=>date('H:i:s')]);
