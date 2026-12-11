<?php
declare(strict_types=1);

require_once __DIR__.'/includes/auth.php';

$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin']);
$path = __DIR__.'/docs/guia_integracao_parceiros.md';
if (!is_file($path)) { http_response_code(404); exit('Guia não encontrado.'); }
header('Content-Type: text/markdown; charset=utf-8');
header('Content-Disposition: attachment; filename="guia-integracao-roteirizador.md"');
header('Cache-Control: no-store');
readfile($path);
