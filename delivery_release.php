<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/clicadelivery.php';
$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}
routerVerifyCsrf();

$deliveryId = (int) ($_POST['delivery_id'] ?? 0);
$stmt = routerDb()->prepare(
    "UPDATE deliveries SET status = 'ready'
     WHERE id = ? AND account_id = ? AND status = 'not_delivered'"
);
$stmt->execute([$deliveryId, (int) $user['account_id']]);
if($stmt->rowCount())routerClicaUnassignDeliveries([$deliveryId],true);

header('Location: ' . routerUrl('deliveries.php?' . ($stmt->rowCount() ? 'released=1' : 'release_error=1')));
exit;
