<?php
declare(strict_types=1);
require_once __DIR__.'/includes/view.php';
$user=routerRequireAuth();
routerRequireRole($user,['platform_admin']);
$pdo=routerDb();
$newKey=$_SESSION['new_admin_api_key']??null;
unset($_SESSION['new_admin_api_key']);

if($_SERVER['REQUEST_METHOD']==='POST'){
    routerVerifyCsrf();
    $action=(string)($_POST['action']??'');
    $accountId=(int)($_POST['account_id']??0);
    $accountStmt=$pdo->prepare("SELECT id FROM accounts WHERE id=? AND type IN ('company','integration') AND status='active' LIMIT 1");
    $accountStmt->execute([$accountId]);
    if(!$accountStmt->fetch()){
        $_SESSION['router_flash']=['icon'=>'error','title'=>'Cliente inválido','text'=>'Selecione uma empresa ou conta de integração ativa.'];
        header('Location: '.routerUrl('admin_api.php'));
        exit;
    }
    if($action==='revoke'){
        $clientId=(int)($_POST['client_id']??0);
        $stmt=$pdo->prepare("UPDATE api_clients SET status='blocked' WHERE id=? AND account_id=? AND status='active'");
        $stmt->execute([$clientId,$accountId]);
        $_SESSION['router_flash']=['icon'=>'success','title'=>'Chave revogada','text'=>'A credencial não pode mais acessar a API.'];
        header('Location: '.routerUrl('admin_api.php'));
        exit;
    }
    if($action==='create'){
        $name=trim((string)($_POST['name']??''));
        $limit=max(10,min(600,(int)($_POST['rate_limit']??60)));
        if($name===''){
            $_SESSION['router_flash']=['icon'=>'error','title'=>'Nome obrigatório','text'=>'Informe o sistema que usará esta credencial.'];
            header('Location: '.routerUrl('admin_api.php'));
            exit;
        }
        $raw='rtr_'.rtrim(strtr(base64_encode(random_bytes(32)),'+/','_-'),'=');
        $stmt=$pdo->prepare("INSERT INTO api_clients(account_id,name,api_key_prefix,api_key_hash,status,rate_limit_per_minute) VALUES(?,?,?,?,'active',?)");
        $stmt->execute([$accountId,$name,substr($raw,0,16),hash('sha256',$raw),$limit]);
        $_SESSION['new_admin_api_key']=$raw;
        $_SESSION['router_flash']=['icon'=>'success','title'=>'API key criada','text'=>'Copie a chave exibida abaixo agora; ela não será mostrada novamente.'];
        header('Location: '.routerUrl('admin_api.php'));
        exit;
    }
}

$accounts=$pdo->query("SELECT id,name,type FROM accounts WHERE type IN ('company','integration') AND status='active' ORDER BY name")->fetchAll();
$clients=$pdo->query("SELECT c.id,c.account_id,c.name,c.api_key_prefix,c.status,c.rate_limit_per_minute,c.last_used_at,c.created_at,a.name AS account_name FROM api_clients c JOIN accounts a ON a.id=c.account_id WHERE a.type IN ('company','integration') ORDER BY a.name,c.id DESC")->fetchAll();
routerPageStart('API e integrações',$user);
?>
<section class="page-heading"><div><p class="eyebrow">PLATAFORMA</p><h1>API e integrações</h1><p>Conecte ERPs, lojas e aplicativos externos sem compartilhar banco, sessão ou senha.</p></div><a class="button ghost" href="<?= routerEscape(routerUrl('openapi.yaml')) ?>" download><i class="fa-solid fa-download"></i> Baixar OpenAPI</a></section>
<?php if($newKey): ?><section class="alert-card warning api-key-reveal"><div class="alert-icon"><i class="fa-solid fa-key"></i></div><div><h2>Copie esta API key agora</h2><p>Ela foi vinculada ao cliente selecionado e não será exibida novamente.</p><code><?= routerEscape($newKey) ?></code></div></section><?php endif; ?>
<section class="panel"><div class="section-title"><span><i class="fa-solid fa-key"></i></span><div><h2>Credenciais dos clientes</h2><p>Crie uma chave por sistema consumidor, vinculada à empresa correta.</p></div></div><?php if(!$accounts): ?><p>Nenhuma empresa ou conta de integração ativa está disponível.</p><?php else: ?><form method="post" class="form-grid compact"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="create"><label class="wide">Cliente<select name="account_id" required><?php foreach($accounts as $account): ?><option value="<?= (int)$account['id'] ?>"><?= routerEscape($account['name']) ?> · <?= routerEscape($account['type']) ?></option><?php endforeach; ?></select></label><label>Nome da integração<input name="name" required placeholder="ClicaDelivery homologação"></label><label>Limite por minuto<input name="rate_limit" type="number" min="10" max="600" value="60" required></label><div class="form-actions full"><button type="submit"><i class="fa-solid fa-key"></i> Gerar API key</button></div></form><?php endif; ?></section>
<section class="panel api-clients-list"><div class="section-title"><span><?= count($clients) ?></span><div><h2>Chaves cadastradas</h2><p>Somente o prefixo é armazenado e exibido. Revogue credenciais que não devem mais ser usadas.</p></div></div><?php if(!$clients): ?><p>Nenhuma chave cadastrada.</p><?php endif; ?><?php foreach($clients as $client): ?><article><div><strong><?= routerEscape($client['account_name']) ?> · <?= routerEscape($client['name']) ?></strong><small><?= routerEscape($client['api_key_prefix']) ?>… · <?= (int)$client['rate_limit_per_minute'] ?>/min · último uso <?= $client['last_used_at']?date('d/m/Y H:i',strtotime($client['last_used_at'])):'nunca' ?></small></div><span class="badge <?= $client['status']==='active'?'ready':'cancelled' ?>"><?= $client['status']==='active'?'Ativa':'Revogada' ?></span><?php if($client['status']==='active'): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="revoke"><input type="hidden" name="account_id" value="<?= (int)$client['account_id'] ?>"><input type="hidden" name="client_id" value="<?= (int)$client['id'] ?>"><button class="button small danger-button" type="submit">Revogar</button></form><?php endif; ?></article><?php endforeach; ?></section>
<section class="panel api-docs"><div class="section-title"><span><i class="fa-solid fa-plug"></i></span><div><h2>Como um cliente se conecta</h2><p>O sistema externo recebe uma API key da conta de integração e usa HTTPS com JSON.</p></div></div><ol><li>Crie ou provisione a conta de integração do cliente.</li><li>Gere uma API key exclusiva para o sistema consumidor; ela só é mostrada na criação.</li><li>Sincronize o entregador por <code>provider</code> + <code>external_courier_id</code>.</li><li>Envie entregas por identificador externo, calcule a prévia e confirme a rota.</li><li>Consulte a rota, mapa e eventos; use webhooks assinados para receber atualizações.</li></ol></section>
<section class="panel api-docs"><div class="section-title"><span><i class="fa-solid fa-shield-halved"></i></span><div><h2>Regras de segurança</h2><p>O Roteirizador é independente dos demais produtos.</p></div></div><ul><li>Nunca conecte outro sistema diretamente ao banco do Roteirizador.</li><li>Nunca compartilhe login, senha, sessão, CPF ou API key no navegador.</li><li>Toda escrita usa <code>Idempotency-Key</code>.</li><li>Use API HTTP autenticada e webhooks assinados para o retorno de eventos.</li></ul></section>
<section class="panel"><div class="section-title"><span><i class="fa-solid fa-route"></i></span><div><h2>Acompanhamento público</h2><p>Quem criou uma rota ativa pode gerar um link seguro para o cliente acompanhar o progresso.</p></div></div><p>O link não exige login e fica inválido quando a rota é concluída ou cancelada. Ele não exibe telefone, evidência, credenciais ou dados comerciais.</p></section>
<?php routerPageEnd(); ?>
