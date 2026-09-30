<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/database.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $started=microtime(true);
    routerDb()->query('SELECT 1');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true, 'data' => ['service' => 'roteirizador', 'version' => 'v1', 'status' => 'healthy', 'checked_at' => date(DATE_ATOM), 'latency_ms' => (int)round((microtime(true)-$started)*1000)]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => ['code' => 'service_unavailable', 'message' => 'Serviço indisponível.']], JSON_UNESCAPED_UNICODE);
}
