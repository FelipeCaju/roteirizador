# Guia de integração — Roteirizador API

Este é o guia único para qualquer empresa, ERP, loja, marketplace ou aplicativo que queira enviar entregas ao Roteirizador. A integração é sempre servidor a servidor, usando HTTPS e JSON.

> O sistema parceiro envia e atualiza entregas. O operador do Roteirizador escolhe as entregas, calcula a rota e executa o percurso dentro do próprio Roteirizador.

## 1. O que o parceiro recebe

O administrador do Roteirizador fornece por canal seguro:

- URL base da API, por exemplo `https://roteirizador.exemplo.com.br/api/v1`;
- uma API key exclusiva da empresa, iniciada por `rtr_`;
- `integration_connection_id`, somente quando a empresa que envia as entregas for diferente da empresa ou entregador que fará a operação;
- limite de requisições e ambiente (homologação ou produção).

Guarde a API key apenas no backend. Nunca envie a chave ao navegador, aplicativo móvel, logs, chamados ou banco de dados do cliente sem cifragem.

## 2. Visão do fluxo

```text
Sistema parceiro --POST /deliveries.php--> Roteirizador / Entregas
                                                |
                                      operador seleciona e cria rota
                                                |
Sistema parceiro <-- webhook assinado ----------+
```

O parceiro não cria rota, não escolhe entregador, não calcula a sequência e não acessa o banco do Roteirizador. O Roteirizador é responsável pela geocodificação, cálculo, seleção manual das entregas pelo operador e execução da rota.

## 3. Cabeçalhos e idempotência

Toda escrita usa estes cabeçalhos:

```http
Authorization: Bearer rtr_SUA_API_KEY
Content-Type: application/json
Idempotency-Key: chave-estavel-da-operacao
```

Use uma `Idempotency-Key` de 8 a 120 caracteres. Repita a mesma chave somente para reenviar exatamente o mesmo conteúdo. Quando os dados do pedido mudarem, gere outra chave; uma boa estratégia é combinar o ID externo do pedido com um hash do payload.

Exemplo:

```text
delivery:pedido-1001:sha256-do-payload
```

## 4. Enviar ou atualizar uma entrega

```http
POST /api/v1/deliveries.php
```

Exemplo para uma empresa que opera as próprias entregas:

```json
{
  "external_id": "pedido-1001",
  "source_label": "Bar do Lau",
  "recipient_name": "Maria Silva",
  "recipient_phone": "19999999999",
  "postal_code": "13500000",
  "street": "Rua Exemplo",
  "number": "100",
  "complement": "Casa",
  "district": "Centro",
  "city": "Rio Claro",
  "state": "SP",
  "reference_note": "Pedir no portão"
}
```

Campos obrigatórios: `external_id`, `postal_code`, `street`, `number`, `city` e `state`.

| Campo | Regra |
| --- | --- |
| `external_id` | Identificador estável e único do pedido na conta operacional. Use prefixo se houver mais de um parceiro. |
| `source_label` | Nome legível da loja, filial ou origem comercial. É mostrado no card da entrega, por exemplo `Bar do Lau`. |
| `recipient_name` / `recipient_phone` | Dados do destinatário, quando disponíveis. Telefone deve conter DDD. |
| `postal_code` | CEP com 8 números. |
| `street`, `number`, `city`, `state` | Endereço do destinatário. `number` deve conter somente algarismos e `state` deve ser a UF com duas letras. |
| `complement`, `district`, `reference_note` | Opcionais. |

O mesmo `external_id` atualiza a entrega enquanto ela estiver disponível ou não entregue. Depois que o operador a coloca em rota, inicia ou finaliza a entrega, ela não pode ser sobrescrita pelo parceiro.

Resposta de sucesso:

```json
{
  "ok": true,
  "data": {
    "deliveries": [{"id": 123, "status": "ready"}]
  }
}
```

`ready` significa que a entrega está disponível na tela **Entregas** do Roteirizador. O Roteirizador geocodifica e valida o endereço quando o operador for calcular a rota. Se um endereço não puder ser localizado, o lote falha e as entregas voltam automaticamente para a fila para correção.

### Envio em lote

Envie até 100 itens por chamada:

```json
{
  "deliveries": [
    {"external_id":"pedido-1001","source_label":"Bar do Lau","postal_code":"13500000","street":"Rua A","number":"10","city":"Rio Claro","state":"SP"},
    {"external_id":"pedido-1002","source_label":"Bar do Lau","postal_code":"13500000","street":"Rua B","number":"20","city":"Rio Claro","state":"SP"}
  ]
}
```

## 5. Operação em outra conta

Use este modo somente se uma empresa envia pedidos, mas outra empresa ou um entregador autônomo irá operá-los no Roteirizador.

O administrador cria a conexão operacional e informa o ID autorizado. Inclua-o no mesmo nível do payload:

```json
{
  "integration_connection_id": 12,
  "external_id": "pedido-1001",
  "source_label": "Bar do Lau",
  "postal_code": "13500000",
  "street": "Rua Exemplo",
  "number": "100",
  "city": "Rio Claro",
  "state": "SP"
}
```

Nunca envie `account_id`. O Roteirizador valida a conexão, determina a conta operacional e impede que uma credencial envie entregas para uma conta não autorizada.

## 6. Cadastrar o webhook

Cadastre o webhook uma vez por API key e atualize-o se a URL ou o segredo mudar:

```http
POST /api/v1/webhooks/subscription
```

```json
{
  "url": "https://sistema.exemplo.com/api/webhooks/roteirizador",
  "secret": "segredo-aleatorio-com-pelo-menos-24-caracteres"
}
```

A URL deve usar HTTPS e o segredo deve ter ao menos 24 caracteres. Gere um segredo diferente por empresa/credencial, guarde-o cifrado no backend e nunca o exponha no navegador.

O Roteirizador armazena o segredo cifrado e envia eventos apenas das entregas criadas por aquela API key.

## 7. Eventos recebidos

| Evento | Quando ocorre | Informação principal |
| --- | --- | --- |
| `delivery.route_started` | O operador iniciou a rota que contém a entrega. | Inclui `tracking_url` individual. |
| `delivery.en_route` | O entregador iniciou a parada daquela entrega. | Inclui a sequência da parada. |
| `delivery.delivered` | A entrega foi concluída. | `delivery_external_id`. |
| `delivery.not_delivered` | A entrega não foi concluída. | Pode incluir `observation`. |

Exemplo de corpo:

```json
{
  "id": "id-unico-do-evento",
  "type": "delivery.route_started",
  "occurred_at": "2026-12-18T15:30:00Z",
  "data": {
    "delivery_external_id": "pedido-1001",
    "route_id": 45,
    "tracking_url": "https://roteirizador.exemplo.com.br/delivery_tracking.php?token=..."
  }
}
```

O `tracking_url` é individual: mostra somente o andamento daquela entrega, não as demais paradas da rota. Envie-o ao cliente no evento `delivery.route_started`, para que ele possa acompanhar desde a saída do entregador.

## 8. Validar a assinatura do webhook

O Roteirizador envia:

```http
Content-Type: application/json
X-Router-Event: delivery.delivered
X-Router-Event-Id: id-unico-do-evento
X-Router-Timestamp: 1766071800
X-Router-Signature: sha256=<hmac>
```

Para validar:

1. Leia o corpo bruto, sem convertê-lo antes da validação.
2. Rejeite timestamps fora de uma janela curta, por exemplo cinco minutos.
3. Calcule `HMAC-SHA256(timestamp + "." + corpo_bruto, segredo)`.
4. Compare o resultado de forma segura com o valor após `sha256=` em `X-Router-Signature`.
5. Deduplicate `X-Router-Event-Id` ou o campo `id` do corpo antes de aplicar o evento.
6. Responda `2xx` somente depois de persistir o evento e atualizar o pedido local.

O Roteirizador tenta novamente falhas após 1, 5, 15, 60 e 240 minutos. Após seis tentativas, o evento fica registrado como falha para auditoria. O administrador do Roteirizador deve manter o processador de webhooks agendado uma vez por minuto:

```text
php /caminho/do/roteirizador/tools/dispatch_webhooks.php
```

## 9. Cancelar uma entrega

Enquanto ela ainda não tiver sido vinculada a uma rota ou iniciada:

```http
DELETE /api/v1/deliveries/{external_delivery_id}
```

Envie também `Authorization` e `Idempotency-Key`. O retorno `409 delivery_unavailable` significa que a entrega já está em operação e não pode ser cancelada pela API.

## 10. Tratamento de respostas

| HTTP | Ação esperada |
| --- | --- |
| `201` / `200` | Operação concluída. Persista referências e o estado retornado. |
| `401` | API key ausente, inválida ou revogada. Não tente novamente sem corrigir a credencial. |
| `403` | Conexão operacional não permitida ou conta indisponível. |
| `409` | Conflito de estado ou de idempotência. Não repita com a mesma chave e conteúdo diferente. |
| `422` | Dados inválidos. Corrija os campos informados em `error.details`. |
| `429` | Limite excedido. Aguarde o cabeçalho `Retry-After`. |
| `5xx` | Falha temporária. Reenvie com a mesma `Idempotency-Key` e registre `X-Request-Id` para suporte. |

## 11. Regras obrigatórias

- Não acesse o banco, arquivos, sessões ou funções internas do Roteirizador.
- Não envie `account_id` para escolher a conta operacional.
- Não envie API key, segredo de webhook ou dados sensíveis ao frontend.
- Toda alteração de pedido deve ser enviada pelo backend do parceiro.
- Use IDs externos estáveis e idempotência em toda escrita.
- Use somente HTTPS em produção.

## 12. Checklist de homologação

1. Cadastre uma API key para a empresa correta.
2. Cadastre o webhook e valide uma chamada assinada no receptor.
3. Envie uma entrega com endereço completo e `source_label`.
4. Confirme que ela aparece em **Entregas** com o nome da origem correto.
5. No Roteirizador, selecione a entrega e calcule a rota.
6. Inicie a rota e confira o evento `delivery.route_started` e o link individual.
7. Inicie a parada, conclua-a e confira os eventos `delivery.en_route` e `delivery.delivered`.
8. Repita uma chamada com a mesma `Idempotency-Key` e payload; ela não pode criar duplicidade.

Para a descrição completa dos endpoints técnicos, use o arquivo OpenAPI fornecido pelo administrador junto deste guia.
