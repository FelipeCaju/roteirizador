<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
routerVerifyCsrf();
$jobId = (int) ($_POST['job_id'] ?? 0);
$pdo = routerDb();
$stmt = $pdo->prepare("SELECT r.id,r.account_id,r.scheduled_for FROM routes r JOIN route_jobs rj ON rj.id=r.route_job_id
    WHERE rj.id=? AND r.account_id=? AND rj.created_by=? AND r.status IN ('planned','in_progress') LIMIT 1");
$stmt->execute([$jobId, (int) $user['account_id'], (int) $user['id']]);
$route = $stmt->fetch();
if (!$route) { $_SESSION['router_flash']=['icon'=>'error','title'=>'Link indisponível','text'=>'Somente quem criou uma rota ativa pode criar o link de acompanhamento.']; header('Location: '.routerUrl('route_view.php?id='.$jobId)); exit; }
try {
    $token = bin2hex(random_bytes(32));
    $sql = "INSERT INTO route_tracking_links(account_id,route_id,token_hash,status,expires_at,created_by)
        VALUES(?,?,?,'active',?,?) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),status='active',expires_at=VALUES(expires_at),created_by=VALUES(created_by),revoked_at=NULL";
    $pdo->prepare($sql)->execute([(int) $route['account_id'], (int) $route['id'], hash('sha256', $token), null, (int) $user['id']]);
    $_SESSION['route_tracking_link'] = routerAbsoluteUrl('route_tracking.php?token='.$token);
    $_SESSION['router_flash']=['icon'=>'success','title'=>'Link de acompanhamento criado','text'=>'Copie o link e envie ao cliente. Ele deixa de funcionar ao encerrar ou cancelar a rota.'];
} catch (Throwable $e) {
    error_log('[route tracking create] '.$e->getMessage());
    $_SESSION['router_flash']=['icon'=>'error','title'=>'Não foi possível criar o link','text'=>'Importe a migration 20261209_007_route_tracking_links.sql e tente novamente.'];
}
header('Location: '.routerUrl('route_view.php?id='.$jobId));
