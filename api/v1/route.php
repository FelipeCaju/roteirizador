<?php
declare(strict_types=1);

require_once __DIR__.'/api.php';
require_once dirname(__DIR__,2).'/includes/integration_connections.php';

routerApiMethod('GET');
$client = routerApiClient();
$id = (int) ($_GET['id'] ?? 0);
$external = trim((string) ($_GET['external_route_id'] ?? ''));
if (!$id && $external === '') routerApiError('validation_error', 'Informe id ou external_route_id.', 422);

$context = routerApiRouteContext($client, (int) ($_GET['integration_connection_id'] ?? 0));
$where = 'r.account_id=? AND '.($id ? 'r.id=?' : 'r.external_route_id=?');
$params = [(int) $context['account_id'], $id ?: $external];
if ($context['connection_id'] !== null) {
    $where .= ' AND EXISTS (SELECT 1 FROM route_stops xrs JOIN deliveries xd ON xd.id=xrs.delivery_id WHERE xrs.route_id=r.id AND xd.source_api_client_id=? AND xd.integration_connection_id=?)';
    $params[] = (int) $client['id'];
    $params[] = (int) $context['connection_id'];
}
$stmt = routerDb()->prepare('SELECT r.*,c.external_id courier_external_id,c.name courier_name FROM routes r LEFT JOIN couriers c ON c.id=r.courier_id WHERE '.$where.' LIMIT 1');
$stmt->execute($params);
$route = $stmt->fetch();
if (!$route) routerApiError('route_not_found', 'Rota não encontrada.', 404);

$stopWhere = 'rs.route_id=?';
$stopParams = [(int) $route['id']];
if ($context['connection_id'] !== null) {
    // Uma rota operacional pode conter pedidos de mais de uma origem. A origem vê só os seus.
    $stopWhere .= ' AND d.source_api_client_id=? AND d.integration_connection_id=?';
    $stopParams[] = (int) $client['id'];
    $stopParams[] = (int) $context['connection_id'];
}
$stops = routerDb()->prepare('SELECT rs.external_stop_id,rs.sequence_no,rs.status,rs.eta,rs.started_at,rs.delivered_at,rs.failed_at,rs.failure_observation,d.external_id delivery_external_id,d.recipient_name,d.recipient_phone,d.address_text,d.lat,d.lng FROM route_stops rs JOIN deliveries d ON d.id=rs.delivery_id WHERE '.$stopWhere.' ORDER BY rs.sequence_no');
$stops->execute($stopParams);

$location = null;
if ($route['courier_id']) {
    $loc = routerDb()->prepare('SELECT lat,lng,accuracy_m,heading,speed_kmh,captured_at,received_at FROM courier_locations WHERE courier_id=?');
    $loc->execute([(int) $route['courier_id']]);
    $location = $loc->fetch() ?: null;
}
routerApiRespond(['ok'=>true,'data'=>['route'=>['id'=>(int)$route['id'],'external_route_id'=>$route['external_route_id'],'status'=>$route['status'],'scheduled_for'=>$route['scheduled_for'],'courier'=>['external_id'=>$route['courier_external_id'],'name'=>$route['courier_name']],'distance_km'=>(float)$route['total_distance_km'],'duration_min'=>(int)$route['total_duration_min'],'navigation_url'=>$route['navigation_url'],'stops'=>$stops->fetchAll(),'courier_location'=>$location]]]);
