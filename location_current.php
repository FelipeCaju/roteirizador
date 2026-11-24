<?php
declare(strict_types=1);
require_once __DIR__.'/includes/execution.php';$user=routerRequireAuth();header('Content-Type: application/json; charset=utf-8');$routeId=(int)($_GET['route_id']??0);$route=routerExecutionRoute($routeId,$user);
if(!$route){http_response_code(404);echo json_encode(['ok'=>false]);exit;}
if(empty($route['courier_id'])){echo json_encode(['ok'=>true,'location'=>null]);exit;}
$stmt=routerDb()->prepare('SELECT lat,lng,accuracy_m,speed_kmh,heading,captured_at,received_at FROM courier_locations WHERE account_id=? AND courier_id=?');$stmt->execute([(int)$user['account_id'],(int)$route['courier_id']]);$location=$stmt->fetch()?:null;
$fresh=$location&&strtotime((string)$location['received_at'])>=time()-120;
echo json_encode(['ok'=>true,'location'=>$location,'location_fresh'=>$fresh],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
