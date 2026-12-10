<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/public_tracking.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
$state = routerPublicTrackingState((string) ($_GET['token'] ?? ''));
if (!$state) { http_response_code(404); echo json_encode(['ok'=>false]); exit; }
echo json_encode(['ok'=>true, 'data'=>$state], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
