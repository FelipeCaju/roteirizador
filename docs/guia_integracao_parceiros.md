# Guia de integração — Roteirizador API

Este guia é destinado à equipe técnica de qualquer sistema que envia pedidos para o Roteirizador. A integração é HTTP/JSON; não use acesso ao banco, arquivos, sessões ou credenciais de outro produto.

## 1. Informações que o parceiro recebe

O administrador do Roteirizador fornece, por canal seguro:

- URL base da API;
- API key da conta de origem;
- `integration_connection_id`, somente quando as entregas forem executadas por outra conta operacional;
- limites de requisição e ambiente (homologação ou produção).

Guarde a API key exclusivamente no backend. Nunca envie a chave para navegador, aplicativo móvel, logs ou tickets.

## 2. Cabeçalhos

Toda chamada autenticada usa:

```http
Authorization: Bearer rtr_SUA_CHAVE
Content-Type: application/json
Idempotency-Key: identificador-estavel-da-operacao
```

Uma `Idempotency-Key` deve ser reutilizada apenas ao repetir exatamente a mesma operação.

## 3. Escolha da operação

Se o sistema envia entregas para a própria conta operacional, não informe `integration_connection_id`.

Se envia entregas para empresa ou entregador autônomo parceiro, informe a conexão autorizada em todas as etapas do fluxo. Nunca envie `account_id` do operador: o Roteirizador determina o destino pela conexão.

Antes da prévia, envie o entregador para a mesma conta operacional usando `POST /api/v1/couriers` e o mesmo `integration_connection_id`. O identificador `external_id` do entregador deve ser estável no sistema parceiro.

## 4. Enviar uma entrega

```http
POST /api/v1/deliveries.php
```

```json
{
  "integration_connection_id": 12,
  "external_id": "order-1001",
  "source_label": "Bar do Lau",
  "recipient_name": "Maria Silva",
  "recipient_phone": "19999999999",
  "postal_code": "13500000",
  "street": "Rua Exemplo",
  "number": "100",
  "city": "Rio Claro",
  "state": "SP"
}
```

`external_id` é o identificador estável do pedido no sistema parceiro. `source_label` é o nome legível da loja, filial ou origem comercial do pedido, exibido no card da entrega. Ele pode ser atualizado enquanto a entrega estiver disponível; entregas já roteirizadas ou concluídas não podem ser sobrescritas.

## Roteirização e retorno de eventos

O sistema externo envia e atualiza entregas. Ele não cria nem inicia rotas: o operador do Roteirizador seleciona as entregas na tela **Rotas**. Para receber atualizações, cadastre um webhook HTTPS:

```http
POST /api/v1/webhooks/subscription
```

```json
{"url":"https://sistema.exemplo.com/webhooks/roteirizador","secret":"segredo-com-no-minimo-24-caracteres"}
```

O Roteirizador envia somente entregas criadas por aquela API key, com `X-Router-Event-Id`, `X-Router-Timestamp` e `X-Router-Signature: sha256=<HMAC do timestamp.corpo>`. Eventos: `delivery.route_started` (inclui `tracking_url` individual), `delivery.en_route`, `delivery.delivered` e `delivery.not_delivered`.

O administrador do Roteirizador deve agendar `php tools/dispatch_webhooks.php` a cada minuto no servidor. As falhas são reenviadas após 1, 5, 15, 60 e 240 minutos; após seis tentativas, ficam registradas como falha para auditoria.

## 5. Fluxos avançados

```http
POST /api/v1/route-plans/preview
```

```json
{
  "integration_connection_id": 12,
  "external_reference": "route-batch-20261211-1",
  "courier_external_id": "courier-18",
  "delivery_external_ids": ["order-1001", "order-1002"],
  "origin": {"label": "Loja", "address": "Rua A, 10, Rio Claro - SP", "lat": -22.411, "lng": -47.561},
  "destination": {"mode": "return_to_origin"},
  "scheduled_for": "2026-12-12"
}
```

A resposta retorna `route_job_id`, a sequência calculada, distância, duração e geometria. Em `origin`, `lat` e `lng` são opcionais, mas devem ser enviados juntos quando o parceiro já possuir coordenadas confiáveis; eles têm prioridade sobre a geocodificação do endereço. Sem coordenadas, o Roteirizador geocodifica o endereço e, em caso de falha, responde `geocode_failed` com o motivo seguro por item (`not_found`, `insufficient_precision`, `provider_not_configured` ou `provider_unavailable_or_rejected`).

## 6. Confirmar a rota

Para uma conexão entre contas:

```http
POST /api/v1/route-plans/confirm-external
```

```json
{"integration_connection_id":12,"route_job_id":345}
```

Para a própria conta operacional, use `POST /api/v1/route-plans/confirm` com `route_job_id`.

## 7. Consultar resultado

Use `GET /api/v1/route.php?external_route_id=...&integration_connection_id=12` para operação por conexão; para a própria conta, omita o segundo parâmetro. Cada parada retornada contém `external_stop_id`, `sequence_no` e `delivery_external_id`, que devem ser persistidos pelo consumidor. Em operação por conexão, a resposta contém somente as entregas daquela API key e conexão. A especificação completa está em `openapi.yaml`.

## 8. Segurança e suporte

- Trate HTTP 401/403 como problema de credencial ou conexão autorizada.
- Trate HTTP 409 como conflito de estado ou idempotência.
- Respeite `Retry-After` em HTTP 429.
- Registre `X-Request-Id` em falhas 5xx para suporte.
- Webhooks genéricos ainda estão em evolução; até sua ativação, consulte o status pela API.
