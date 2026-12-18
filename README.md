# Roteirizador

Serviço independente de roteirização usado pelo ClicaDelivery, por integrações externas e por entregadores autônomos.

## Ambiente local

- URL: `http://localhost/roteirizador/`
- Saúde: `http://localhost/roteirizador/api/v1/health.php`
- Banco padrão: `roteirizador_dev`

O serviço lê `ROTEIRIZADOR_DB_HOST`, `ROTEIRIZADOR_DB_NAME`, `ROTEIRIZADOR_DB_USER` e `ROTEIRIZADOR_DB_PASS` exclusivamente do seu próprio `.env`.

## Perfis

- `platform_admin`: administração do produto.
- `manager`: gestor de uma empresa.
- `courier`: entregador vinculado a uma empresa.
- `autonomous`: entregador autônomo, restrito à própria conta.

Todas as entidades operacionais possuem `account_id`. Consultas e APIs devem sempre restringir os dados à conta autenticada.

## Fluxo disponível

1. Cadastrar manualmente destinatário e endereço.
2. Selecionar entregas prontas.
3. Escolher entregador.
4. Escolher o ponto inicial: endereço cadastrado da empresa, endereço de uma entrega ou outra origem manual.
5. Encerrar na última entrega, retornar à origem ou informar outro destino.
6. Salvar o lote como rascunho para cálculo posterior.
7. Consultar CEP e preencher o endereço automaticamente.
8. Geocodificar os pontos com cache por conta.
9. Calcular a sequência e exibir mapa, distância, tempo e link do Google Maps.

Após salvar uma entrega, a interface permite adicionar outra imediatamente ou seguir para a montagem da rota. Na montagem, várias entregas podem ser selecionadas no mesmo lote.

O cálculo tenta usar matriz/geometria por vias e mantém fallback por Haversine quando o serviço externo está indisponível.
O fallback nunca é exibido como uma falsa rota por ruas: sem geometria viária, o mapa mostra apenas os pontos e um alerta operacional.

## Massa de teste do autônomo

Para preparar dez entregas públicas em Rio Claro na conta autônoma local:

```powershell
C:\xampp82\php\php.exe roteirizador\tools\seed_rio_claro.php
```

O comando é idempotente: pode ser executado novamente sem duplicar entregas. As coordenadas conferidas também são gravadas no cache para que nomes de ruas homônimas não levem o teste a outra cidade. Depois, acesse **Nova rota**, marque os dez locais e escolha o início e o encerramento do percurso.

Ao salvar um lote, suas entregas passam para `routed` e deixam de aparecer em outras seleções. Uma entrega somente volta para `ready` pelo comando **Disponibilizar novamente**, visível quando a tentativa estiver como `not_delivered`.

Uma rota pode ser editada por completo enquanto ainda estiver planejada: entregas, entregador, origem e destino. A edição devolve as entregas removidas à fila, reserva as adicionadas e exige novo cálculo. Depois que a execução passa para `in_progress`, a interface e o servidor bloqueiam alterações.

Cada rota possui uma data programada. Gestores e autônomos podem preparar e editar rotas futuras enquanto elas não começaram. O entregador vinculado visualiza somente as rotas confirmadas atribuídas a ele, inclusive as futuras, mas o início fica bloqueado até a data programada. Apenas o autônomo pode editar a própria rota; o perfil `courier` nunca recebe permissão de edição.

Depois do cálculo, **Confirmar rota** cria a rota operacional em `planned` e persiste suas paradas na ordem otimizada. A rota confirmada continua editável até o início; ao editar, o planejamento anterior é substituído com segurança e precisa ser confirmado novamente. Em **Configurações**, a conta mantém nome, CPF/CNPJ, telefone e endereço operacional; este endereço pode ser usado como ponto inicial.

## Migration de endereço da conta

Importe `database/migrations/20261001_003_account_profile_address.sql` após `20260930_002_billing_invitation_plan.sql`. Ela cria a tabela `account_addresses`, com um endereço operacional por conta, usado exclusivamente pelo Roteirizador. A migration é idempotente e foi validada no banco local `roteirizador_dev`.

Para a configuração administrativa da Evolution API, importe também `database/migrations/20261005_004_evolution_settings.sql` após a migration de endereço. Ela cria `system_settings`, onde a API key é armazenada cifrada. Antes de salvá-la na aba **WhatsApp** do administrador, defina `ROTEIRIZADOR_CONFIG_ENCRYPTION_KEY` no `.env` do Roteirizador; essa chave não pode ser perdida nem enviada ao Git.

Campos de CEP, número do imóvel e telefone aceitam somente algarismos na interface e são validados novamente no servidor. A tela operacional permite iniciar a rota, iniciar apenas a próxima parada, registrar entrega ou falha, exigir observação na falha e anexar foto/PDF opcional de até 10 MB.

Ao iniciar cada parada, o cliente com telefone cadastrado recebe uma mensagem de início do percurso. Cada tentativa fica auditada em `delivery_notifications` e a chave única impede envio duplicado. Durante uma rota ativa, o entregador/autônomo pode compartilhar a geolocalização do aparelho; o gestor consulta a última posição sem poder substituí-la.

Falhas temporárias de WhatsApp são reagendadas com intervalo crescente e podem ser acompanhadas ou reenviadas em **Avisos**. Em produção, execute `php roteirizador/cron/notifications_retry.php` a cada minuto. O processo respeita o máximo de cinco tentativas por mensagem.

As notificações de WhatsApp aceitam Evolution API tradicional e Evolution GO, configuradas no próprio Roteirizador. Na API tradicional, informe `ROTEIRIZADOR_EVOLUTION_API_URL`, `ROTEIRIZADOR_EVOLUTION_API_KEY` e `ROTEIRIZADOR_EVOLUTION_INSTANCE`; na GO, informe a URL raiz e o token individual da instância como `ROTEIRIZADOR_EVOLUTION_API_KEY` (a instância é dispensada). O sistema identifica GO pela sonda somente de leitura `/server/ok` e então envia por `/send/text`; a API tradicional mantém `/message/sendText/{instância}`. Cada parada pode avisar o início do percurso, a entrega realizada ou a não realização com a justificativa registrada. As credenciais não devem ser compartilhadas com outro projeto.

A API pública v1 é administrada pelo login master em **API e integrações**. O guia único para parceiros está em `docs/guia_integracao_parceiros.md` e a especificação técnica em `openapi.yaml`.

O acesso comercial usa planos separados para autônomos, adicional de empresas ClicaDelivery e consumidores da API. O administrador configura preço, duração, dias grátis, entregas/mês, rotas/mês e requisições/minuto em **Planos e convites**. Clientes novos de API e autônomos entram por link de convite; empresas já vinculadas escolhem o adicional dentro de **Plano**. Sem assinatura ou teste válido, a interface operacional e as chaves da API ficam bloqueadas.

O checkout reutiliza o Access Token global do Mercado Pago configurado no ClicaDelivery. A preferência oferece Pix/cartão no ambiente do Mercado Pago, e a ativação somente ocorre depois que o Roteirizador consulta o pagamento diretamente no provedor e confere referência e valor.

Antes de publicar, siga `Docs/roteirizador_producao.md`. Evidências nunca são servidas diretamente pela pasta de armazenamento: o download passa por autenticação, validação da conta e, para entregadores empresariais, validação da rota atribuída.

Ao editar uma rota, as entregas removidas voltam ao estado `ready` somente quando não pertencem a outra rota ativa. O salvamento valida vínculos concorrentes e mostra um alerta quando encontra dados antigos duplicados. Durante a execução, o mapa do planejamento consulta a posição corrente do entregador a cada 15 segundos e exibe um marcador azul em movimento.

Entregas sincronizadas do ClicaDelivery exibem **Abrir pedido** com nome, telefone/WhatsApp e endereço do cliente; entregas manuais não exibem esse acesso. Durante a execução, o link do Google Maps é regenerado apenas com paradas pendentes ou em andamento, retirando automaticamente as já finalizadas.

## Integração com o ClicaDelivery

O menu de roteirização do ClicaDelivery abre diretamente o serviço independente. A ponte provisiona a conta da empresa, sincroniza automaticamente todos os pedidos elegíveis e motoboys e cria um acesso SSO descartável de cinco minutos. A seleção e a distribuição dos pedidos acontecem somente no Roteirizador. O endereço da empresa é mantido nas Configurações do próprio Roteirizador e pode ser escolhido como origem. Confirmação, início, resultado e liberação da entrega são sincronizados de volta ao pedido original por `routing_provider` e `external_route_id`. O entregador vinculado acessa somente as próprias rotas pelo atalho exibido no painel de motoboy.

Antes de ativar em outra base do ClicaDelivery, execute `roteirizador/database/clicadelivery_integration.sql`.

## Importação XML

Em **Entregas → Importar XML**, gestores e autônomos podem analisar até 50 NF-e por lote. A prévia extrai nome, telefone, CEP, logradouro, número, complemento, bairro, cidade e UF. Arquivos incompletos são sinalizados e ignorados; notas válidas usam a chave da NF-e para impedir duplicação. O conteúdo fiscal não é armazenado.
