<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/auth.php';
require_once dirname(__DIR__, 2) . '/includes/optimizer.php';

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok'=>false, 'error'=>['message'=>'Método não permitido.']]);
    exit;
}
$user = routerCurrentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok'=>false, 'error'=>['message'=>'Autenticação necessária.']]);
    exit;
}
try {
    routerVerifyCsrf();
    $street = trim((string) ($_POST['street'] ?? ''));
    $number = trim((string) ($_POST['number'] ?? ''));
    $district = trim((string) ($_POST['district'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $state = strtoupper(trim((string) ($_POST['state'] ?? '')));
    $postalCode = preg_replace('/\D+/', '', (string) ($_POST['postal_code'] ?? ''));
    if ($street === '' || $number === '' || $city === '' || !preg_match('/^[A-Z]{2}$/', $state)) {
        http_response_code(422);
        echo json_encode(['ok'=>false, 'error'=>['message'=>'Preencha logradouro, número, cidade e UF antes de localizar.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $address = implode(', ', array_filter([$street . ', ' . $number, $district, $city . ' - ' . $state, $postalCode !== '' ? 'CEP ' . $postalCode : '']));
    $point = routerGeocode((int) $user['account_id'], $address);
    if (!$point) {
        http_response_code(422);
        echo json_encode(['ok'=>false, 'error'=>['message'=>'Não foi possível localizar esse endereço automaticamente.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok'=>true, 'data'=>['latitude'=>$point['lat'], 'longitude'=>$point['lng'], 'address'=>$address]], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok'=>false, 'error'=>['message'=>'Não foi possível localizar agora.']], JSON_UNESCAPED_UNICODE);
}
