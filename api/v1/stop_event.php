<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once dirname(__DIR__, 2) . '/includes/clicadelivery.php';
require_once dirname(__DIR__, 2) . '/includes/notifications.php';

routerApiMethod('POST');
$client = routerApiClient();
$input = routerApiInput();
$accountId = (int) $client['account_id'];
$external = trim((string) ($input['external_stop_id'] ?? ''));
$event = (string) ($input['event'] ?? '');
$observation = trim((string) ($input['observation'] ?? ''));
if ($external === '' || !in_array($event, ['started', 'arrived', 'delivered', 'not_delivered'], true) || ($event === 'not_delivered' && $observation === '')) routerApiError('validation_error', 'Informe external_stop_id, evento válido e observação quando não entregue.', 422);

$idem = routerApiIdempotencyBegin($client, $input);
$pdo = routerDb();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT rs.*,r.status route_status,r.account_id,d.external_id delivery_external_id,d.recipient_name,d.recipient_phone FROM route_stops rs JOIN routes r ON r.id=rs.route_id AND r.account_id=rs.account_id JOIN deliveries d ON d.id=rs.delivery_id WHERE rs.external_stop_id=? AND rs.account_id=? FOR UPDATE');
    $stmt->execute([$external, $accountId]);
    $stop = $stmt->fetch();
    if (!$stop || $stop['route_status'] !== 'in_progress') throw new DomainException('stop_unavailable');
    $notification = null;
    if ($event === 'started') {
        if ($stop['status'] !== 'pending') throw new DomainException('invalid_transition');
        $active = $pdo->prepare("SELECT COUNT(*) FROM route_stops WHERE route_id=? AND status IN ('in_progress','arrived')");
        $active->execute([(int) $stop['route_id']]);
        $next = $pdo->prepare("SELECT id FROM route_stops WHERE route_id=? AND status='pending' ORDER BY sequence_no LIMIT 1");
        $next->execute([(int) $stop['route_id']]);
        if ((int) $active->fetchColumn() > 0 || (int) $next->fetchColumn() !== (int) $stop['id']) throw new DomainException('invalid_transition');
        $pdo->prepare("UPDATE route_stops SET status='in_progress',started_at=NOW() WHERE id=?")->execute([(int) $stop['id']]);
        $pdo->prepare("UPDATE deliveries SET status='in_progress' WHERE id=? AND account_id=?")->execute([(int) $stop['delivery_id'], $accountId]);
        $eventType = 'delivery_started';
    } elseif ($event === 'arrived') {
        if ($stop['status'] !== 'in_progress') throw new DomainException('invalid_transition');
        $pdo->prepare("UPDATE route_stops SET status='arrived',arrived_at=NOW() WHERE id=?")->execute([(int) $stop['id']]);
        $eventType = 'delivery_arrived';
    } else {
        if (!in_array($stop['status'], ['in_progress', 'arrived'], true)) throw new DomainException('invalid_transition');
        $time = $event === 'delivered' ? 'delivered_at' : 'failed_at';
        $pdo->prepare("UPDATE route_stops SET status=?,failure_observation=?,{$time}=NOW() WHERE id=?")->execute([$event, $observation ?: null, (int) $stop['id']]);
        $pdo->prepare('UPDATE deliveries SET status=? WHERE id=? AND account_id=?')->execute([$event, (int) $stop['delivery_id'], $accountId]);
        $eventType = $event === 'delivered' ? 'delivery_delivered' : 'delivery_not_delivered';
        $pending = $pdo->prepare("SELECT COUNT(*) FROM route_stops WHERE route_id=? AND status IN ('pending','in_progress','arrived')");
        $pending->execute([(int) $stop['route_id']]);
        if ((int) $pending->fetchColumn() === 0) $pdo->prepare("UPDATE routes SET status='completed',completed_at=NOW() WHERE id=? AND account_id=?")->execute([(int) $stop['route_id'], $accountId]);
    }
    $pdo->prepare('INSERT INTO route_events(account_id,route_id,route_stop_id,api_client_id,event_type,payload_json) VALUES(?,?,?,?,?,?)')->execute([$accountId, (int) $stop['route_id'], (int) $stop['id'], (int) $client['id'], $eventType, json_encode(['observation'=>$observation ?: null], JSON_UNESCAPED_UNICODE)]);
    $pdo->commit();
    $route = ['id'=>(int) $stop['route_id'], 'account_id'=>$accountId];
    $delivery = ['id'=>(int) $stop['delivery_id'], 'external_id'=>$stop['delivery_external_id'], 'recipient_name'=>$stop['recipient_name'], 'recipient_phone'=>$stop['recipient_phone']];
    if ($event === 'started') $notification = routerNotifyDeliveryStarted($route, ['id'=>(int) $stop['id']], $delivery);
    elseif ($event !== 'arrived') {
        routerClicaDeliveryOutcome((int) $stop['delivery_id'], $event);
        $notification = routerNotifyDeliveryEvent($route, ['id'=>(int) $stop['id']], $delivery, $event === 'delivered' ? 'delivery_delivered' : 'delivery_not_delivered', $observation);
    }
    routerApiIdempotencyRespond($idem, ['ok'=>true, 'data'=>array_filter(['external_stop_id'=>$external, 'status'=>$event, 'route_id'=>(int) $stop['route_id'], 'notification'=>$notification])], 200);
} catch (DomainException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    routerApiIdempotencyAbort($idem);
    routerApiError($e->getMessage(), $e->getMessage() === 'stop_unavailable' ? 'Parada indisponível.' : 'Transição de status inválida.', 409);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    routerApiIdempotencyAbort($idem);
    routerApiError('stop_event_failed', 'Não foi possível registrar o evento.', 500);
}
