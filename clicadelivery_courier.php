<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = routerRequireAuth();
if ($user['role'] !== 'courier' || empty($user['is_clicadelivery'])) {
    $_SESSION['router_flash'] = [
        'icon' => 'error',
        'title' => 'Acesso não permitido',
        'text' => 'Você não tem permissão para realizar esta ação.',
    ];
    header('Location: ' . routerUrl('dashboard.php'));
    exit;
}

$pdo = routerDb();
$courier = $pdo->prepare(
    "SELECT c.id, c.external_id
       FROM couriers c
      WHERE c.account_id=? AND c.user_id=? AND c.status='active'
      LIMIT 1"
);
$courier->execute([(int)$user['account_id'], (int)$user['id']]);
$courier = $courier->fetch();
if (!$courier || !preg_match('/^clicadelivery-user-(\d+)$/', (string)$courier['external_id'], $match)) {
    $_SESSION['router_flash'] = ['icon'=>'error','title'=>'Vínculo não encontrado','text'=>'Este entregador não está vinculado ao ClicaDelivery.'];
    header('Location: ' . routerUrl('dashboard.php'));
    exit;
}

$raw = bin2hex(random_bytes(32));
$pdo->prepare(
    "INSERT INTO sso_tokens(user_id,token_hash,redirect_path,expires_at)
     VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 2 MINUTE))"
)->execute([(int)$user['id'], hash('sha256', $raw), 'clica_motoboy:' . (int)$match[1]]);

header('Location: ' . dirname(routerBasePath()) . '/pages/roteirizador_motoboy_entrar.php?token=' . rawurlencode($raw));
exit;
