<?php
declare(strict_types=1);
require_once __DIR__.'/includes/view.php';
$pdo=routerDb();$token=trim((string)($_GET['token']??$_POST['token']??''));
$stmt=$pdo->prepare('SELECT * FROM billing_invitations WHERE token_hash=? AND expires_at>=NOW() AND uses_count<max_uses LIMIT 1');$stmt->execute([hash('sha256',$token)]);$invite=$stmt->fetch();
if(!$invite){http_response_code(410);routerPageStart('Convite expirado');echo '<section class="auth-card"><h1>Este convite não está disponível</h1><p>Peça um novo link ao administrador.</p></section>';routerPageEnd();exit;}
$planId=(int)($invite['plan_id']??0);$stmt=$pdo->prepare('SELECT * FROM billing_plans WHERE id=? AND audience=? AND is_active=1');$stmt->execute([$planId,$invite['audience']]);$plan=$stmt->fetch();$errors=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    routerVerifyCsrf();$name=trim((string)($_POST['name']??''));$accountName=trim((string)($_POST['account_name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$phone=preg_replace('/\D+/','',(string)($_POST['phone']??''));$password=(string)($_POST['password']??'');
    if($name===''||$accountName==='')$errors[]='Informe seu nome e o nome da conta.';if(!filter_var($email,FILTER_VALIDATE_EMAIL))$errors[]='Informe um e-mail válido.';if(strlen($password)<8)$errors[]='A senha precisa ter pelo menos 8 caracteres.';if(!$plan)$errors[]='O plano deste convite não está disponível.';
    if(!$errors){$pdo->beginTransaction();try{
        $lock=$pdo->prepare('SELECT id FROM billing_invitations WHERE id=? AND expires_at>=NOW() AND uses_count<max_uses FOR UPDATE');$lock->execute([(int)$invite['id']]);if(!$lock->fetch())throw new RuntimeException('Convite esgotado.');
        $exists=$pdo->prepare('SELECT COUNT(*) FROM users WHERE email=?');$exists->execute([$email]);if($exists->fetchColumn())throw new RuntimeException('Este e-mail já está cadastrado.');
        $type=$invite['audience']==='api'?'integration':'autonomous';$pdo->prepare("INSERT INTO accounts(name,type,phone,status) VALUES(?,?,?,'active')")->execute([$accountName,$type,$phone?:null]);$accountId=(int)$pdo->lastInsertId();
        $role=$type==='autonomous'?'autonomous':'manager';$pdo->prepare("INSERT INTO users(account_id,name,email,phone,password_hash,role,status) VALUES(?,?,?,?,?,?,'active')")->execute([$accountId,$name,$email,$phone?:null,password_hash($password,PASSWORD_DEFAULT),$role]);$userId=(int)$pdo->lastInsertId();
        $trial=(int)$plan['trial_days'];$status=$trial>0?'trial':((float)$plan['price']<=0?'active':'pending');$sql='INSERT INTO billing_subscriptions(account_id,plan_id,status,price_paid,starts_at,trial_ends_at,ends_at) VALUES(?,?,?,0,NOW(),'.($status==='trial'?'DATE_ADD(NOW(),INTERVAL ? DAY),NULL':($status==='active'?'NULL,DATE_ADD(NOW(),INTERVAL ? DAY)':'NULL,NULL')).')';$params=[$accountId,(int)$plan['id'],$status];if($status!=='pending')$params[]=$status==='trial'?$trial:(int)$plan['duration_days'];$pdo->prepare($sql)->execute($params);
        $pdo->prepare('UPDATE billing_invitations SET uses_count=uses_count+1 WHERE id=?')->execute([(int)$invite['id']]);$pdo->commit();session_regenerate_id(true);$_SESSION['router_user_id']=$userId;header('Location: '.routerUrl($status==='pending'?'billing_checkout.php':'dashboard.php?welcome=1'));exit;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$errors[]=$e->getMessage();}}
}
routerPageStart('Criar acesso');
?>
<section class="signup-shell">
  <div class="signup-intro"><div class="auth-brand"><img class="logo-mark" src="<?= routerEscape(routerUrl('assets/images/track7-icon.png')) ?>" alt="Ícone Track7"><strong class="brand-wordmark">Track<span>7</span></strong></div><p class="eyebrow"><?= $invite['audience']==='api'?'INTEGRAÇÃO POR API':'ROTEIRIZAÇÃO AUTÔNOMA' ?></p><h1>Crie seu acesso</h1><p>O convite já possui um plano definido pelo administrador.</p></div>
  <section class="auth-card signup-card"><h2>Criar acesso</h2>
    <?php if($errors): ?><div class="alert"><?= routerEscape(implode(' ',$errors)) ?></div><?php endif; ?>
    <?php if(!$plan): ?><div class="notice">O plano deste convite não está disponível. Peça um novo convite ao administrador.</div>
    <?php else: ?><form method="post" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>">
      <input type="hidden" name="token" value="<?= routerEscape($token) ?>">
      <label>Seu nome<input name="name" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" value="<?= routerEscape($_POST['name']??'') ?>"></label>
      <label>Empresa ou nome da conta<input name="account_name" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" value="<?= routerEscape($_POST['account_name']??'') ?>"></label>
      <label>E-mail<input type="email" name="email" required autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" value="<?= routerEscape($_POST['email']??'') ?>"></label>
      <label>WhatsApp<input name="phone" data-numeric autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" value="<?= routerEscape($_POST['phone']??'') ?>"></label>
      <label>Senha<span class="password-field"><input id="signup-password" type="password" name="password" minlength="8" required autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')"><button type="button" class="password-toggle" data-password-toggle="signup-password" aria-label="Mostrar senha"><i class="fa-solid fa-eye"></i></button></span></label>
      <div class="notice"><strong>Plano selecionado: <?= routerEscape($plan['name']) ?></strong><br><?= (int)$plan['trial_days']>0?(int)$plan['trial_days'].' dias grátis · ':'' ?>R$ <?= number_format((float)$plan['price'],2,',','.') ?></div>
      <button type="submit">Criar acesso</button>
    </form><?php endif; ?>
  </section>
</section>
<?php routerPageEnd(); ?>
