<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
routerLogout();
header('Location: ' . routerUrl('login.php'));
exit;
