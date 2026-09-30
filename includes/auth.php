<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('ROTEIRIZADORSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => routerBasePath() . '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function routerCsrfToken(): string
{
    if (empty($_SESSION['router_csrf'])) {
        $_SESSION['router_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['router_csrf'];
}

function routerVerifyCsrf(): void
{
    $provided = (string) ($_POST['csrf_token'] ?? '');
    if ($provided === '' || !hash_equals(routerCsrfToken(), $provided)) {
        http_response_code(403);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
}

function routerCurrentUser(): ?array
{
    $userId = (int) ($_SESSION['router_user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $stmt = routerDb()->prepare(
        "SELECT u.id, u.account_id, u.name, u.email, u.role, u.status,
                a.name AS account_name, a.type AS account_type, a.status AS account_status,
                EXISTS(SELECT 1 FROM account_integrations ai WHERE ai.account_id=a.id AND ai.provider='clicadelivery') AS is_clicadelivery
           FROM users u
           JOIN accounts a ON a.id = u.account_id
          WHERE u.id = ? LIMIT 1"
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active' || $user['account_status'] !== 'active') {
        routerLogout();
        return null;
    }
    return $user;
}

function routerRequireAuth(): array
{
    $user = routerCurrentUser();
    if (!$user) {
        header('Location: ' . routerUrl('login.php'));
        exit;
    }
    $now = time();
    $lastActivity = (int)($_SESSION['router_last_activity'] ?? $now);
    if ($now - $lastActivity > 43200) {
        routerLogout();
        header('Location: ' . routerUrl('login.php?expired=1'));
        exit;
    }
    $_SESSION['router_last_activity'] = $now;
    if($user['role']!=='platform_admin'){
        require_once __DIR__.'/billing.php';$allowed=['billing_portal.php','billing_checkout.php','billing_return.php','account.php','logout.php'];$script=basename((string)($_SERVER['SCRIPT_NAME']??''));if(!in_array($script,$allowed,true))routerBillingRequireAccount((int)$user['account_id'],(string)$user['account_type']);
    }
    return $user;
}

function routerRequireRole(array $user, array $roles): void
{
    if (!in_array($user['role'], $roles, true)) {
        $_SESSION['router_flash'] = ['icon'=>'error','title'=>'Acesso não permitido','text'=>'Você não tem permissão para realizar esta ação.'];
        $fallback = routerUrl('dashboard.php');
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer !== '') {
            $parts = parse_url($referer);
            $currentHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            $refererHost = strtolower((string) ($parts['host'] ?? ''));
            $path = (string) ($parts['path'] ?? '');
            if (($refererHost === '' || $refererHost === $currentHost) && str_starts_with($path, rtrim(routerBasePath(), '/') . '/')) {
                $fallback = $path . (!empty($parts['query']) ? '?' . $parts['query'] : '');
            }
        }
        header('Location: ' . $fallback);
        exit;
    }
}

function routerAttemptLogin(string $email, string $password): bool
{
    $email = strtolower(trim($email));
    if (!routerLoginAttemptAllowed($email)) return false;
    $stmt = routerDb()->prepare(
        "SELECT u.id, u.password_hash, u.status, a.status AS account_status
           FROM users u JOIN accounts a ON a.id = u.account_id
          WHERE u.email = ? LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active' || $user['account_status'] !== 'active'
        || !password_verify($password, $user['password_hash'])) {
        routerRegisterLoginFailure($email);
        return false;
    }
    routerClearLoginFailures($email);
    session_regenerate_id(true);
    $_SESSION['router_user_id'] = (int) $user['id'];
    $_SESSION['router_last_activity'] = time();
    return true;
}

function routerAuthIpHash(): string
{
    return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'cli'));
}

function routerEnsureSecuritySchema(): void
{
    static $ready = false;
    if ($ready) return;
    $stmt=routerDb()->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('auth_login_attempts','system_events')");
    $stmt->execute();
    if((int)$stmt->fetchColumn()!==2){throw new RuntimeException('Banco do Roteirizador desatualizado. Importe roteirizador/database/schema.sql antes de iniciar o sistema.');}
    $ready = true;
}

function routerLoginAttemptAllowed(string $email): bool
{
    routerEnsureSecuritySchema();
    $stmt = routerDb()->prepare('SELECT blocked_until FROM auth_login_attempts WHERE identifier_hash=? AND ip_hash=?');
    $stmt->execute([hash('sha256',$email),routerAuthIpHash()]);
    $blocked = $stmt->fetchColumn();
    return !$blocked || strtotime((string)$blocked) <= time();
}

function routerRegisterLoginFailure(string $email): void
{
    routerEnsureSecuritySchema();
    $pdo = routerDb();
    $pdo->prepare("INSERT INTO auth_login_attempts(identifier_hash,ip_hash,attempts,window_started_at,blocked_until) VALUES(?,?,1,NOW(),NULL) ON DUPLICATE KEY UPDATE attempts=IF(window_started_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE),1,attempts+1),window_started_at=IF(window_started_at<DATE_SUB(NOW(),INTERVAL 15 MINUTE),NOW(),window_started_at),blocked_until=IF(attempts>=5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),blocked_until)")
        ->execute([hash('sha256',$email),routerAuthIpHash()]);
    $pdo->prepare("INSERT INTO system_events(severity,event_type,context_json) VALUES('warning','login_failed',?)")
        ->execute([json_encode(['identifier_hash'=>hash('sha256',$email),'ip_hash'=>routerAuthIpHash()],JSON_UNESCAPED_SLASHES)]);
}

function routerClearLoginFailures(string $email): void
{
    routerEnsureSecuritySchema();
    routerDb()->prepare('DELETE FROM auth_login_attempts WHERE identifier_hash=? AND ip_hash=?')->execute([hash('sha256',$email),routerAuthIpHash()]);
}

function routerLogout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
