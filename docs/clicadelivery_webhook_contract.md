# Contrato de eventos para ClicaDelivery

O Roteirizador envia eventos somente quando `ROTEIRIZADOR_CLICADELIVERY_API_URL`, `ROTEIRIZADOR_CLICADELIVERY_API_KEY` e `ROTEIRIZADOR_WEBHOOK_SECRET` estiverem configurados no seu `.env`.

O consumidor deve expor `POST {ROTEIRIZADOR_CLICADELIVERY_API_URL}/api/roteirizador/events`, exigir HTTPS e responder `2xx` somente depois de aceitar o evento para processamento idempotente.

## Autenticação e verificação

- `Authorization: Bearer <ROTEIRIZADOR_CLICADELIVERY_API_KEY>` autentica a chamada.
- `Idempotency-Key` identifica uma tentativa de entrega; o consumidor deve persistir e ignorar repetidos.
- `X-Roteirizador-Event` informa o tipo do evento.
- `X-Roteirizador-Signature` é `sha256=<HMAC-SHA256 do corpo bruto>` usando `ROTEIRIZADOR_WEBHOOK_SECRET`.

Não aceite o evento se a assinatura for inválida. A chave de API e o segredo de assinatura devem ser diferentes e nunca podem chegar ao navegador.

## Corpo JSON

```json
{
  "event": "route.assigned",
  "occurred_at": "2026-11-05T09:00:00-03:00",
  "data": {}
}
```

Eventos emitidos: `route.assigned`, `route.status_changed`, `delivery.outcome` e `delivery.released`. Todos incluem `account_id`; os eventos de entrega usam `external_delivery_id`, e os de rota usam `external_route_id`.
