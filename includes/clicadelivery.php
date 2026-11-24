<?php
declare(strict_types=1);

/* Compatibility names only: integrations use signed HTTP, never shared code or DB. */
require_once __DIR__ . '/database.php';

function routerClicaPublish(string $event, array $payload): void
{
    $base = rtrim((string) routerEnv('ROTEIRIZADOR_CLICADELIVERY_API_URL', ''), '/');
    $key = (string) routerEnv('ROTEIRIZADOR_CLICADELIVERY_API_KEY', '');
    $secret = (string) routerEnv('ROTEIRIZADOR_WEBHOOK_SECRET', '');
    if ($base === '' || $key === '' || $secret === '' || !function_exists('curl_init')) return;
    $body = json_encode(['event'=>$event, 'occurred_at'=>date(DATE_ATOM), 'data'=>$payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) return;
    $requestId = bin2hex(random_bytes(16));
    $curl = curl_init($base . '/api/roteirizador/events');
    if ($curl === false) return;
    curl_setopt_array($curl, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$body, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>12, CURLOPT_HTTPHEADER=>[
        'Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer '.$key,
        'Idempotency-Key: '.$requestId, 'X-Roteirizador-Event: '.$event,
        'X-Roteirizador-Signature: sha256='.hash_hmac('sha256', $body, $secret),
    ]]);
    curl_exec($curl); $status=(int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE); $error=curl_error($curl); curl_close($curl);
    if ($status < 200 || $status >= 300) error_log('[router integration] event='.$event.' http='.$status.' error='.$error);
}

function routerClicaAssignRoute(int $routeId, bool $remainingOnly=false): void
{
    $stmt=routerDb()->prepare('SELECT r.account_id,r.external_route_id,c.external_id courier_external FROM routes r LEFT JOIN couriers c ON c.id=r.courier_id WHERE r.id=? LIMIT 1'); $stmt->execute([$routeId]); $route=$stmt->fetch(); if (!$route) return;
    $stops=routerDb()->prepare("SELECT rs.external_stop_id,rs.sequence_no,d.external_id FROM route_stops rs JOIN deliveries d ON d.id=rs.delivery_id WHERE rs.route_id=?".($remainingOnly?" AND rs.status IN ('pending','in_progress')":'').' ORDER BY rs.sequence_no'); $stops->execute([$routeId]);
    routerClicaPublish('route.assigned', ['account_id'=>(int)$route['account_id'], 'external_route_id'=>$route['external_route_id'], 'courier_external_id'=>$route['courier_external'], 'stops'=>$stops->fetchAll()]);
}

function routerClicaRouteStatus(int $routeId, string $status): void
{
    $stmt=routerDb()->prepare('SELECT account_id,external_route_id FROM routes WHERE id=? LIMIT 1'); $stmt->execute([$routeId]); $route=$stmt->fetch();
    if ($route) routerClicaPublish('route.status_changed', ['account_id'=>(int)$route['account_id'], 'external_route_id'=>$route['external_route_id'], 'status'=>$status]);
}

function routerClicaDeliveryOutcome(int $deliveryId, string $outcome): void
{
    $stmt=routerDb()->prepare('SELECT account_id,external_id FROM deliveries WHERE id=? LIMIT 1'); $stmt->execute([$deliveryId]); $delivery=$stmt->fetch();
    if ($delivery) routerClicaPublish('delivery.outcome', ['account_id'=>(int)$delivery['account_id'], 'external_delivery_id'=>$delivery['external_id'], 'outcome'=>$outcome]);
}

function routerClicaUnassignDeliveries(array $deliveryIds, bool $makeReady=false): void
{
    $deliveryIds=array_values(array_filter(array_map('intval', $deliveryIds))); if (!$deliveryIds) return;
    $marks=implode(',', array_fill(0, count($deliveryIds), '?')); $stmt=routerDb()->prepare("SELECT account_id,external_id FROM deliveries WHERE id IN ($marks)"); $stmt->execute($deliveryIds);
    foreach ($stmt->fetchAll() as $delivery) routerClicaPublish('delivery.released', ['account_id'=>(int)$delivery['account_id'], 'external_delivery_id'=>$delivery['external_id'], 'make_ready'=>$makeReady]);
}
