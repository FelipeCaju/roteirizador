<?php
declare(strict_types=1);

require_once __DIR__.'/includes/view.php';
require_once __DIR__.'/includes/billing_mp.php';
$user=routerRequireAuth();
if(!in_array($user['account_type'],['company','integration'],true)){http_response_code(403);exit('Documentação exclusiva para contas que usam a API.');}
routerPageStart('Documentação da API',$user);
$base=routerBillingPublicUrl('api/v1');
?>
<section class="page-heading"><div><p class="eyebrow">API V1</p><h1>Documentação de integração</h1><p>Use JSON, HTTPS e uma chave ativa da sua conta.</p></div><div class="form-actions"><a class="button ghost" href="<?= routerEscape(routerUrl('openapi.yaml')) ?>" download>Baixar OpenAPI 3.1</a><a class="button primary" href="<?= routerEscape(routerUrl('api_clients.php')) ?>">Gerenciar chaves</a></div></section>
<section class="panel api-docs"><p><strong>Contrato completo:</strong> baixe o OpenAPI 3.1 para consultar campos, exemplos, respostas e erros. Cada empresa usa uma chave própria; o sistema externo nunca acessa dados de outra conta.</p><h2>Autenticação</h2><pre><code>Authorization: Bearer rtr_SUA_CHAVE
Content-Type: application/json
Idempotency-Key: operacao-unica-123</code></pre><p>Use uma chave de idempotência em gravações. Repetições devolvem a primeira resposta; a mesma chave com outro conteúdo retorna conflito.</p><h2>Fluxo recomendado</h2><ol><li>Envie as entregas em <code>POST /deliveries.php</code>.</li><li>Calcule em <code>POST /route-plans/preview</code> usando <code>delivery_external_ids</code>.</li><li>Confirme em <code>POST /route-plans/confirm</code> e consulte a rota por <code>external_route_id</code>.</li><li>Inicie a rota e registre os eventos das paradas.</li><li>Consulte <code>GET /map-state</code> para acompanhamento.</li></ol><h2>Base URL</h2><pre><code><?= routerEscape($base) ?></code></pre><h2>Endpoints</h2><div class="endpoint-list"><?php foreach([['POST','deliveries.php','Cria ou atualiza até 100 entregas.'],['POST','route-plans/preview','Calcula e reserva entregas por IDs internos ou externos.'],['POST','route-plans/confirm','Confirma a rota calculada.'],['GET','route.php?external_route_id=...','Consulta rota, paradas e sequência.'],['GET','routes/active','Lista rotas planejadas e em andamento.'],['GET','map-state','Retorna rotas, geometria, paradas e posições.'],['POST','routes/{external_route_id}/start','Inicia a rota na data programada.'],['POST','couriers/{external_id}/location','Atualiza a posição do entregador.'],['POST','stops/{external_stop_id}/started','Inicia a próxima entrega e dispara o aviso.'],['POST','stops/{external_stop_id}/arrived','Registra chegada.'],['POST','stops/{external_stop_id}/delivered','Registra entrega.'],['POST','stops/{external_stop_id}/not_delivered','Registra falha; exige observation.']] as $e): ?><article><b><?= $e[0] ?></b><code><?= routerEscape($e[1]) ?></code><span><?= routerEscape($e[2]) ?></span></article><?php endforeach; ?></div><h2>Respostas</h2><pre><code>{"ok":true,"data":{}}
{"ok":false,"error":{"code":"validation_error","message":"..."}}</code></pre></section>
<?php routerPageEnd(); ?>
