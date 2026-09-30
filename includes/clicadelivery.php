<?php
declare(strict_types=1);
require_once __DIR__.'/database.php';

function routerClicaDb()
{
    $file=dirname(__DIR__,2).'/config/database.php';if(!is_file($file))return null;require_once $file;return function_exists('getDB')?getDB():null;
}
function routerClicaRestaurantId(int $accountId): int
{
    $stmt=routerDb()->prepare("SELECT external_account_id FROM account_integrations WHERE account_id=? AND provider='clicadelivery' LIMIT 1");$stmt->execute([$accountId]);return (int)($stmt->fetchColumn()?:0);
}
function routerClicaOrderId(string $externalId): int
{
    return preg_match('/^clicadelivery-order-(\d+)$/',$externalId,$m)?(int)$m[1]:0;
}
function routerClicaAssignRoute(int $routeId,bool $remainingOnly=false): void
{
    try{$pdo=routerDb();$stmt=$pdo->prepare("SELECT r.account_id,r.external_route_id,c.external_id courier_external FROM routes r LEFT JOIN couriers c ON c.id=r.courier_id WHERE r.id=? LIMIT 1");$stmt->execute([$routeId]);$route=$stmt->fetch();if(!$route||!routerClicaRestaurantId((int)$route['account_id']))return;$courierId=preg_match('/^clicadelivery-user-(\d+)$/',(string)$route['courier_external'],$m)?(int)$m[1]:null;$sql="SELECT rs.external_stop_id,rs.sequence_no,d.external_id FROM route_stops rs JOIN deliveries d ON d.id=rs.delivery_id WHERE rs.route_id=?".($remainingOnly?" AND rs.status IN ('pending','in_progress')":'')." ORDER BY rs.sequence_no";$stops=$pdo->prepare($sql);$stops->execute([$routeId]);$db=routerClicaDb();if(!$db)return;foreach($stops->fetchAll() as $stop){$orderId=routerClicaOrderId((string)$stop['external_id']);if($orderId)$db->query("UPDATE orders SET courier_id=?,routing_provider='roteirizador',external_route_id=?,external_route_stop_id=?,route_sequence=? WHERE id=? AND restaurant_id=?",[$courierId,$route['external_route_id'],$stop['external_stop_id'],(int)$stop['sequence_no'],$orderId,routerClicaRestaurantId((int)$route['account_id'])]);}}catch(Throwable $e){error_log('[router clica assign] '.$e->getMessage());}
}
function routerClicaRouteStatus(int $routeId,string $status): void
{
    try{$pdo=routerDb();$stmt=$pdo->prepare("SELECT r.account_id,d.external_id FROM route_stops rs JOIN routes r ON r.id=rs.route_id JOIN deliveries d ON d.id=rs.delivery_id WHERE r.id=?");$stmt->execute([$routeId]);$rows=$stmt->fetchAll();if(!$rows)return;$restaurantId=routerClicaRestaurantId((int)$rows[0]['account_id']);$db=routerClicaDb();if(!$db||!$restaurantId)return;foreach($rows as $row){$orderId=routerClicaOrderId((string)$row['external_id']);if($orderId)$db->query('UPDATE orders SET status=? WHERE id=? AND restaurant_id=?',[$status,$orderId,$restaurantId]);}}catch(Throwable $e){error_log('[router clica route status] '.$e->getMessage());}
}
function routerClicaDeliveryOutcome(int $deliveryId,string $outcome): void
{
    try{$stmt=routerDb()->prepare('SELECT account_id,external_id FROM deliveries WHERE id=?');$stmt->execute([$deliveryId]);$delivery=$stmt->fetch();if(!$delivery)return;$orderId=routerClicaOrderId((string)$delivery['external_id']);$restaurantId=routerClicaRestaurantId((int)$delivery['account_id']);$db=routerClicaDb();if($db&&$orderId&&$restaurantId)$db->query('UPDATE orders SET status=?,delivered_at=IF(?="delivered",NOW(),delivered_at) WHERE id=? AND restaurant_id=?',[$outcome==='delivered'?'delivered':'delivery_failed',$outcome,$orderId,$restaurantId]);}catch(Throwable $e){error_log('[router clica outcome] '.$e->getMessage());}
}
function routerClicaUnassignDeliveries(array $deliveryIds,bool $makeReady=false): void
{
    if(!$deliveryIds)return;try{$marks=implode(',',array_fill(0,count($deliveryIds),'?'));$stmt=routerDb()->prepare("SELECT account_id,external_id FROM deliveries WHERE id IN ($marks)");$stmt->execute(array_values(array_map('intval',$deliveryIds)));$db=routerClicaDb();if(!$db)return;foreach($stmt->fetchAll() as $delivery){$orderId=routerClicaOrderId((string)$delivery['external_id']);$restaurantId=routerClicaRestaurantId((int)$delivery['account_id']);if($orderId&&$restaurantId)$db->query("UPDATE orders SET courier_id=NULL,routing_provider=NULL,external_route_id=NULL,external_route_stop_id=NULL,route_sequence=NULL".($makeReady?",status='ready'":'')." WHERE id=? AND restaurant_id=? AND routing_provider='roteirizador'",[$orderId,$restaurantId]);}}catch(Throwable $e){error_log('[router clica unassign] '.$e->getMessage());}
}
