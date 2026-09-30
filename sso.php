<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';$token=(string)($_GET['token']??'');
if(!preg_match('/^[a-f0-9]{64}$/',$token)){http_response_code(403);exit('Acesso inválido.');}
$pdo=routerDb();$pdo->beginTransaction();
try{$stmt=$pdo->prepare('SELECT id,user_id,redirect_path FROM sso_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>=NOW() LIMIT 1 FOR UPDATE');$stmt->execute([hash('sha256',$token)]);$sso=$stmt->fetch();if(!$sso)throw new RuntimeException('Acesso expirado.');$pdo->prepare('UPDATE sso_tokens SET used_at=NOW() WHERE id=?')->execute([(int)$sso['id']]);$pdo->commit();session_regenerate_id(true);$_SESSION['router_user_id']=(int)$sso['user_id'];$redirect=ltrim((string)$sso['redirect_path'],'/');if(str_contains($redirect,'..')||!preg_match('/^[a-zA-Z0-9_\.\-\?=&,]+$/',$redirect))$redirect='dashboard.php';header('Location: '.routerUrl($redirect));exit;}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code(403);exit('Este acesso expirou. Volte ao ClicaDelivery e tente novamente.');}
