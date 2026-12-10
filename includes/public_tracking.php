<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

function routerTrackingTokenIsValid(string $token): bool
{
    return (bool) preg_match('/^[a-f0-9]{64}$/', $token);
}

function routerPublicTrackingState(string $token, bool $recordAccess = false): ?array
{
    if (!routerTrackingTokenIsValid($token)) return null;
    $pdo = routerDb();
    $stmt = $pdo->prepare("SELECT rtl.id AS tracking_link_id, r.id AS route_id, r.account_id, r.status AS route_status,
        r.scheduled_for, r.origin_lat, r.origin_lng, r.destination_mode, r.destination_lat, r.destination_lng,
        r.total_distance_km, r.total_duration_min, r.geometry_json, c.name AS courier_name, c.id AS courier_id
        FROM route_tracking_links rtl
        JOIN routes r ON r.id=rtl.route_id AND r.account_id=rtl.account_id
        LEFT JOIN couriers c ON c.id=r.courier_id AND c.account_id=r.account_id
        WHERE rtl.token_hash=? AND rtl.status='active' AND (rtl.expires_at IS NULL OR rtl.expires_at>NOW())
          AND r.status IN ('planned','in_progress') LIMIT 1");
    $stmt->execute([hash('sha256', $token)]);
    $route = $stmt->fetch();
    if (!$route) return null;
    if ($recordAccess) {
        $pdo->prepare('UPDATE route_tracking_links SET last_accessed_at=NOW() WHERE id=? AND account_id=?')->execute([(int) $route['tracking_link_id'], (int) $route['account_id']]);
    }
    $stopsStmt = $pdo->prepare("SELECT rs.sequence_no, rs.status, rs.started_at, rs.arrived_at, rs.delivered_at, rs.failed_at,
        rs.failure_reason, rs.failure_observation, d.recipient_name, d.address_text, d.lat, d.lng
        FROM route_stops rs JOIN deliveries d ON d.id=rs.delivery_id AND d.account_id=rs.account_id
        WHERE rs.route_id=? AND rs.account_id=? ORDER BY rs.sequence_no");
    $stopsStmt->execute([(int) $route['route_id'], (int) $route['account_id']]);
    $stops = $stopsStmt->fetchAll();
    $location = null;
    if (!empty($route['courier_id'])) {
        $locationStmt = $pdo->prepare('SELECT lat,lng,accuracy_m,received_at FROM courier_locations WHERE courier_id=? AND account_id=? LIMIT 1');
        $locationStmt->execute([(int) $route['courier_id'], (int) $route['account_id']]);
        $location = $locationStmt->fetch() ?: null;
    }
    $geometry = json_decode((string) ($route['geometry_json'] ?? ''), true);
    return [
        'route' => [
            'id' => (int) $route['route_id'], 'status' => $route['route_status'], 'scheduled_for' => $route['scheduled_for'],
            'distance_km' => (float) $route['total_distance_km'], 'duration_min' => (int) $route['total_duration_min'],
            'courier_name' => $route['courier_name'] ?: 'Entregador',
            'origin' => $route['origin_lat'] !== null ? ['lat' => (float) $route['origin_lat'], 'lng' => (float) $route['origin_lng']] : null,
            'destination' => $route['destination_lat'] !== null ? ['lat' => (float) $route['destination_lat'], 'lng' => (float) $route['destination_lng']] : null,
            'destination_mode' => $route['destination_mode'], 'geometry' => is_array($geometry) ? $geometry : [],
        ],
        'stops' => array_map(static fn(array $stop): array => [
            'sequence_no' => (int) $stop['sequence_no'], 'status' => $stop['status'], 'recipient_name' => $stop['recipient_name'] ?: 'Destinatário não informado',
            'address_text' => $stop['address_text'], 'lat' => $stop['lat'] !== null ? (float) $stop['lat'] : null, 'lng' => $stop['lng'] !== null ? (float) $stop['lng'] : null,
            'started_at' => $stop['started_at'], 'arrived_at' => $stop['arrived_at'], 'delivered_at' => $stop['delivered_at'], 'failed_at' => $stop['failed_at'],
            'failure_reason' => $stop['failure_reason'], 'failure_observation' => $stop['failure_observation'],
        ], $stops),
        'location' => $location ? ['lat' => (float) $location['lat'], 'lng' => (float) $location['lng'], 'accuracy_m' => $location['accuracy_m'] !== null ? (float) $location['accuracy_m'] : null, 'received_at' => $location['received_at']] : null,
    ];
}
