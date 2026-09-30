<?php
declare(strict_types=1);require_once __DIR__.'/includes/view.php';require_once __DIR__.'/includes/billing_mp.php';
$user=routerRequireAuth();$pdo=routerDb();$stmt=$pdo->prepare("SELECT s.*,p.name plan_name,p.price,p.duration_days FROM billing_subscriptions s JOIN billing_plans p ON p.id=s.plan_id WHERE s.account_id=? AND s.status='pending' ORDER BY s.id DESC LIMIT 1");$stmt->execute([(int)$user['account_id']]);$sub=$stmt->fetch();if(!$sub){header('Location: '.routerUrl('billing_portal.php'));exit;}
$error='';$billingEmail=(string)$user['email'];if(preg_match('/^clicadelivery-manager-(\d+)@internal\.local$/',$billingEmail,$match)){$source=routerClicaDb();$sourceUser=$source?$source->fetchOne('SELECT email FROM users WHERE id=? LIMIT 1',[(int)$match[1]]):null;if(!empty($sourceUser['email']))$billingEmail=(string)$sourceUser['email'];}
if($_SERVER['REQUEST_METHOD']==='POST'){
 routerVerifyCsrf();$token=routerBillingMpToken();
 if($token==='')$error='Mercado Pago ainda não foi configurado pelo administrador.';
 elseif(!filter_var($billingEmail,FILTER_VALIDATE_EMAIL))$error='Cadastre um e-mail válido antes do pagamento.';
 else{
  $payload=['items'=>[['title'=>'Roteirizador · '.$sub['plan_name'],'quantity'=>1,'currency_id'=>'BRL','unit_price'=>(float)$sub['price']]],'payer'=>['email'=>$billingEmail,'name'=>$user['name']],'external_reference'=>'router-sub-'.$sub['id'],'notification_url'=>routerBillingPublicUrl('payment_webhook.php'),'back_urls'=>['success'=>routerBillingPublicUrl('billing_return.php?result=success'),'failure'=>routerBillingPublicUrl('billing_return.php?result=failure'),'pending'=>routerBillingPublicUrl('billing_return.php?result=pending')],'auto_return'=>'approved','metadata'=>['router_subscription_id'=>(string)$sub['id'],'router_account_id'=>(string)$user['account_id']]];
  $response=routerBillingMpRequest('POST','https://api.mercadopago.com/checkout/preferences',$token,$payload,'router-preference-'.$sub['id']);$data=$response['data'];$url=(string)($data['init_point']??(str_starts_with($token,'TEST-')?($data['sandbox_init_point']??''):''));
  if($response['ok']&&$url!==''){$pdo->prepare("INSERT INTO billing_payments(subscription_id,account_id,provider,external_preference_id,status,amount,checkout_url,provider_payload) VALUES(?,?,'mercadopago',?,'created',?,?,?)")->execute([(int)$sub['id'],(int)$user['account_id'],(string)($data['id']??''),(float)$sub['price'],$url,json_encode($data,JSON_UNESCAPED_UNICODE)]);header('Location: '.$url);exit;}
  $error='Não foi possível abrir o Mercado Pago. Verifique a configuração e tente novamente.';
 }
}
routerPageStart('Pagamento',$user);
?>
<section class="auth-card billing-checkout"><div class="logo-mark"><i class="fa-solid fa-credit-card"></i></div><p class="eyebrow">PAGAMENTO SEGURO</p><h1><?= routerEscape($sub['plan_name']) ?></h1><p class="plan-checkout-price">R$ <?= number_format((float)$sub['price'],2,',','.') ?></p><p>O pagamento será concluído no Mercado Pago por Pix ou cartão. Após a aprovação, o acesso é liberado automaticamente por <?= (int)$sub['duration_days'] ?> dias.</p><?php if($error): ?><div class="alert"><?= routerEscape($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><button type="submit"><i class="fa-solid fa-lock"></i> Continuar no Mercado Pago</button></form><a class="button ghost" href="<?= routerEscape(routerUrl('billing_portal.php')) ?>">Voltar aos planos</a></section>
<?php routerPageEnd(); ?>
