# Documento canônico — API e integrações do Roteirizador

Atualizado em 10/12/2026.

Este é o único documento humano normativo para regras, arquitetura, segurança, identidade, onboarding e evolução da API do Roteirizador. O arquivo `openapi.yaml` é a especificação técnica versionada dos endpoints e schemas. Documentos de outros projetos podem apenas apontar para estes dois artefatos; não devem redefinir o contrato.

## Regra arquitetural obrigatória

O Roteirizador é o provedor canônico da integração logística. Seu contrato HTTP, OpenAPI, regras de identidade, isolamento por empresa e modelo de eventos são a fonte de verdade.

- ClicaDelivery, ERP e qualquer outro consumidor devem se adaptar ao contrato publicado pelo Roteirizador.
- Não adaptar o Roteirizador a rotas, verbos, campos, banco, sessão ou convenções internas de um consumidor específico.
- Evoluções genéricas e compatíveis do contrato podem ser feitas no Roteirizador quando beneficiarem todos os consumidores; alterações incompatíveis exigem versão, migração de contrato e período de compatibilidade.
- Integrações usam exclusivamente API HTTP autenticada e webhooks assinados. Nunca usam banco compartilhado, importação de arquivos PHP, sessão ou `.env` de outro projeto.
- Antes de implementar qualquer item que fuja desta regra, registrar o desvio, explicar impacto, risco e alternativa, e obter aprovação explícita.

Esta regra prevalece sobre premissas documentadas por qualquer consumidor.

## Regra de escopo das alterações

Implementar somente o que foi solicitado de forma explícita pelo responsável do produto.

- Não criar, remover, exibir, ocultar ou mover menus, botões, telas, permissões, campos ou comportamentos como efeito colateral de uma tarefa.
- Não alterar o fluxo de um perfil de usuário quando o pedido estiver restrito a outro perfil.
- Se a solução depender de mudança adicional, apresentar antes o motivo, impacto, alternativas e a menor alteração necessária; só implementar depois de aprovação explícita.
- Quando algo não puder ser feito dentro do pedido, informar essa limitação em vez de executar uma mudança diferente para tentar contorná-la.
- Após identificar que uma alteração saiu do escopo, interromper novas mudanças correlatas, corrigir apenas o desvio e registrar a decisão.

## Pedido registrado

Preparar o Roteirizador para receber solicitações de outros aplicativos que escolhem uma empresa, um entregador e entregas, enviam esses dados para cálculo e recebem a rota otimizada.

O Roteirizador será o produto responsável pela inteligência logística. Cada aplicativo externo continua dono de usuários, pedidos e operação comercial.

## Decisão de identidade do entregador

Não usar e-mail ou CPF como chave operacional.

- E-mail pode mudar e não é um identificador confiável entre produtos.
- CPF é dado pessoal sensível e não deve circular em cada requisição.
- Cada aplicativo consumidor deve fornecer seu próprio identificador estável: external_courier_id.
- O vínculo oficial deverá ser: account_id + provider + external_courier_id para courier_id.

E-mail ou CPF podem ser usados apenas para conferência inicial, mediante regra explícita; nunca como chave da rota.

## Fluxo alvo

~~~text
Sistema externo
  -> autentica com API key
  -> identifica empresa/conta provisionada
  -> sincroniza entregador por external_courier_id
  -> envia entregas por external_id
  -> pede prévia e confirmação de rota
  <- recebe rota, sequência, paradas, geometria e navegação
~~~

Toda escrita deve usar Idempotency-Key para impedir duplicação em reenvios.

## Origem e operação logística

Uma credencial identifica a **conta de origem**. Quando essa conta executa as próprias entregas, ela não precisa informar conexão adicional. Quando ela envia pedidos para outra empresa ou para um autônomo, o administrador cria uma conexão ativa entre a origem e a **conta operacional**.

O consumidor informa `integration_connection_id` em `POST /couriers`, `POST /deliveries.php`, `POST /route-plans/preview`, `POST /route-plans/confirm-external` e em `GET /route.php`. O identificador não é um `account_id`: o servidor valida que a conexão pertence à conta autenticada e decide internamente a conta operacional. Assim, um consumidor nunca pode escolher livremente a fila de outro operador.

Cada entrega registra a origem, a credencial e a conexão usada. O identificador externo é único dentro da credencial de origem, permitindo que parceiros diferentes usem a mesma numeração de pedido sem colisão.

## Estado encontrado

Já existem:

- API keys armazenadas em hash, status, rate limit e account_id em api_clients;
- autenticação HTTP em api/v1/api.php;
- rate limit e idempotência;
- entregadores com external_id e account_id;
- entregas com external_id;
- provisionamento de contas, gestores e entregadores em api/v1/provision.php;
- prévia em api/v1/route_preview.php;
- confirmação em api/v1/route_confirm.php;
- consulta de rota, rotas ativas, mapa, eventos de parada e localização;
- menu master para documentação de API e integrações.

## Painel master

O menu é visível apenas para `platform_admin`:

~~~text
Gestão > API e integrações
~~~

O painel deve permitir:

1. consultar documentação e exemplos;
2. criar, identificar e revogar API keys;
3. vincular a credencial a uma conta;
4. visualizar provider e identificadores externos vinculados;
5. consultar logs, falhas e limites;
6. mostrar a chave somente no momento da criação.

## Contratos mínimos

### Sincronização de entregador

~~~json
{
  "provider": "erp-exemplo",
  "external_courier_id": "courier-123",
  "name": "Nome do entregador",
  "phone": "19999999999",
  "vehicle_type": "motorcycle",
  "status": "active"
}
~~~

### Prévia de rota

~~~json
{
  "external_reference": "rota-externa-456",
  "courier_external_id": "courier-123",
  "delivery_external_ids": ["order-101", "order-102"],
  "origin": {"label": "Base", "address": "Rua, número, cidade - UF"},
  "destination": {"mode": "return_to_origin"},
  "scheduled_for": "2026-12-09"
}
~~~

Para aplicativos externos, preferir `delivery_external_ids` em vez de IDs internos do Roteirizador. A prévia resolve esses IDs somente dentro da conta autenticada.

Para a origem, o consumidor sempre envia o endereço legível e pode incluir `lat` e `lng` confiáveis. Quando o par é informado e está dentro dos limites geográficos válidos, ele tem prioridade e a prévia não depende da precisão retornada pelo geocodificador. Quando a geocodificação for necessária, uma falha retorna detalhes seguros por item: motivo, provedor, precisão, `location_type` e `partial_match` quando existirem; a resposta não expõe chaves, dados internos ou conteúdo bruto do provedor.

## Contrato canônico do Roteirizador

O Roteirizador define o contrato; ClicaDelivery, ERP e demais consumidores devem adaptar somente seus clientes HTTP a ele.

- Cada empresa roteirizada possui uma API key própria e limitada à sua `account_id`.
- Uma credencial de provisionamento é separada e serve somente para criar ou atualizar a conta e as identidades externas.
- Uma empresa do tipo `company` também pode possuir API key; isso permite que o entregador use a interface do Roteirizador e que o sistema externo envie pedidos para a mesma empresa.
- O consumidor deve usar `POST /api/v1/route-plans/preview` com `delivery_external_ids` e `courier_external_id`.
- A confirmação retorna `external_route_id`; o consumidor consulta `GET /api/v1/route.php?external_route_id=...` para obter as paradas. Cada parada sempre informa `external_stop_id`, `sequence_no` e `delivery_external_id`.
- Para operação por conexão, a consulta inclui o mesmo `integration_connection_id`. O Roteirizador valida a conexão e devolve exclusivamente as paradas originadas pela API key e conexão autenticadas, mesmo se a rota operacional tiver pedidos de outras origens.
- O contrato completo e versionado está em `openapi.yaml`; integrações não devem assumir verbos, URLs ou campos não publicados nele.

### Onboarding de um novo sistema consumidor

1. O administrador provisiona a empresa com uma credencial de provisionamento separada.
2. O administrador master do Roteirizador autoriza e entrega a credencial própria da empresa ao responsável técnico do consumidor.
3. A API key é guardada somente no servidor do sistema consumidor, associada àquela empresa.
4. O consumidor sincroniza entregadores e entregas pelos identificadores externos estáveis e chama a prévia por `delivery_external_ids`.

Assim, um ERP, ClicaDelivery ou outro aplicativo não recebe permissão para visualizar ou alterar dados de outra empresa.

## Próximas etapas

1. Concluir CRUD master seguro de credenciais e vínculo conta/API key.
2. Padronizar respostas, erros e paginação nos endpoints restantes.
3. Implementar outbox transacional, webhooks genéricos assinados e retentativas.
4. Adicionar testes de contrato, auditoria e homologação ponta a ponta com consumidor fictício.

## Acompanhamento público de uma rota

Clientes de sistemas integrados poderão acompanhar uma rota sem possuir login no Roteirizador. O Roteirizador gerará um link por rota, que exibirá somente o necessário para a entrega: progresso das paradas, horários, motivo de não entrega e posição recente do entregador quando ele estiver compartilhando localização.

- O link contém token aleatório de 256 bits; somente seu hash é persistido em `route_tracking_links`.
- O token não é API key, não substitui autenticação e não concede acesso a outras rotas ou à conta.
- O link é aceito apenas enquanto a rota estiver `planned` ou `in_progress` e não estiver revogado.
- Rotas concluídas ou canceladas ficam indisponíveis automaticamente, mesmo se alguém mantiver o endereço do link.
- Evidências, telefone do destinatário, CPF, senha e dados comerciais não serão exibidos nesse acompanhamento público.
- A futura API poderá devolver esse link ao sistema consumidor após a confirmação da rota; webhooks assinados continuarão sendo o meio de notificação ativa de eventos.

### Instalação e teste local

1. Importe `database/migrations/20261209_007_route_tracking_links.sql` no banco usado pela instalação local do Roteirizador.
2. Entre com o usuário que criou uma rota confirmada e ativa.
3. Abra a rota e use **Gerar link de acompanhamento**.
4. Abra o link em janela anônima: ele deve mostrar somente a rota, paradas, status e localização recente.
5. Ao concluir ou cancelar a rota, atualize essa janela: o link deve responder como indisponível.

O teste não exige nenhuma alteração no banco, sessão ou arquivos do ClicaDelivery.

## Restrições obrigatórias

- Nenhum sistema externo acessa o banco do Roteirizador diretamente.
- Nenhum projeto compartilha arquivos, sessão ou .env com outro.
- Integração somente por API HTTP autenticada e webhooks assinados.
- Toda operação deve respeitar account_id.
- CPF, senha e API key nunca devem aparecer em documentação, logs ou navegador.

## Webhooks

O modelo alvo é genérico, por conta e independente do consumidor. A assinatura, URL de destino, eventos, tentativas e auditoria serão definidos no próprio Roteirizador antes de qualquer consumidor depender deles. Até essa etapa estar concluída, um consumidor deve consultar a rota pela API em vez de assumir um formato de webhook específico.
