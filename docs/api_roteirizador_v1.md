# API pública do Roteirizador v1

Base local: `http://localhost/roteirizador/api/v1`

Crie e revogue chaves em **Roteirizador > Integrações API**. A chave é exibida uma única vez e deve ser enviada assim:

```http
Authorization: Bearer rtr_SUA_CHAVE
Content-Type: application/json
```

Todas as respostas usam `{"ok":true,"data":{...}}` ou `{"ok":false,"error":{"code":"...","message":"..."}}`. Cada chave possui limite próprio por minuto.

A chave só funciona enquanto a assinatura ou o período gratuito da conta estiver vigente. Para operações de escrita, envie `Idempotency-Key`; uma repetição segura devolve a resposta original e uma reutilização com payload diferente retorna HTTP 409.

O contrato técnico oficial está em `roteirizador/openapi.yaml` no padrão OpenAPI 3.1. Ele pode ser importado no Swagger Editor, Postman, Insomnia e geradores de SDK. A URL de produção é informada no convite/portal; nunca fixe a URL local no sistema do cliente.

## Provisionamento e SSO administrativo

Antes de usar `POST /admin/provision` e `POST /admin/sso`, importe a migration `database/migrations/20260929_api_provisioning_sso_webhooks.sql`. Uma chave de integração só pode usar esses endpoints quando `api_clients.can_provision` estiver ativado pelo administrador do banco. A chave permanece armazenada apenas como hash.

`/admin/provision` recebe o `provider`, o identificador estável da conta externa, o gestor e até 200 entregadores. A repetição com a mesma `Idempotency-Key` é segura. `/admin/sso` emite uma URL de uso único, válida de 60 a 600 segundos, para uma identidade que já tenha sido provisionada. Essa URL deve ser redirecionada pelo servidor consumidor, nunca exposta em logs ou enviada a terceiros.

## Início rápido

1. Receba o convite privado, crie a conta e escolha o plano ou período grátis.
2. Em **Integrações API**, gere uma chave. Ela aparece uma única vez.
3. Consulte `GET /health.php` sem autenticação.
4. Cadastre entregadores em `POST /couriers` quando for atribuí-los às rotas.
5. Envie entregas, calcule a prévia e confirme a rota.
6. Guarde `external_route_id` e os `external_stop_id` retornados.
7. Registre início da rota, posição e eventos das paradas.

Use um `external_id` estável do seu próprio sistema. Não envie CPF, dados de pagamento, itens da nota ou outros dados que não sejam necessários à operação logística.

## Endpoints

- `GET health.php`: disponibilidade do serviço (não exige chave).
- `POST deliveries.php`: cria ou atualiza uma entrega disponível, ou um lote em `deliveries` (máximo 100). Exige `external_id`, endereço e número numérico.
- `DELETE deliveries/{external_delivery_id}`: cancela uma entrega ainda livre ou não entregue; não altera entrega reservada, iniciada ou concluída.
- `POST couriers`: cria, atualiza, ativa ou inativa um entregador.
- `POST route_preview.php`: recebe `delivery_ids`, `origin`, `destination` e `scheduled_for`; calcula a ordem e reserva as entregas.
- `POST route_confirm.php`: confirma a prévia pelo `route_job_id`.
- `GET route.php?id=123`: devolve rota, paradas, link de navegação e última localização.
- `POST location.php`: recebe `courier_external_id`, `lat`, `lng` e, opcionalmente, precisão, direção, velocidade e horário.
- `GET map-state`: retorna rotas ativas, geometria, progresso, paradas e localização atual.
- `GET routes/active`: lista resumida das rotas planejadas e em andamento.
- `POST routes/{external_route_id}/start`: inicia uma rota na data programada.
- `POST stops/{external_stop_id}/started|arrived|delivered|not_delivered`: registra a evolução da parada; falha exige `observation`.

## Exemplo mínimo

```bash
curl -X POST "http://localhost/roteirizador/api/v1/deliveries.php" \
  -H "Authorization: Bearer rtr_SUA_CHAVE" \
  -H "Content-Type: application/json" \
  -d '{"external_id":"pedido-100","recipient_name":"Cliente","postal_code":"13500000","street":"Rua 1","number":"100","district":"Centro","city":"Rio Claro","state":"SP"}'
```

Depois use o `id` retornado:

```bash
curl -X POST "http://localhost/roteirizador/api/v1/route_preview.php" \
  -H "Authorization: Bearer rtr_SUA_CHAVE" \
  -H "Content-Type: application/json" \
  -d '{"external_reference":"rota-100","delivery_ids":[44],"origin":{"label":"Empresa","address":"Rua 1, 1, Rio Claro - SP"},"destination":{"mode":"last_stop"},"scheduled_for":"2026-08-21"}'
```

Confirme a rota somente após validar a prévia:

```bash
curl -X POST "http://localhost/clicadelivery/roteirizador/api/v1/route_confirm.php" \
  -H "Authorization: Bearer rtr_SUA_CHAVE" \
  -H "Content-Type: application/json" \
  -d '{"route_job_id":123}'
```

Entregas já reservadas, em andamento ou finalizadas não podem ser sobrescritas nem incluídas simultaneamente em outra rota. Uma chave acessa somente os dados da própria conta.

## Idempotência, repetição e concorrência

Envie uma chave diferente em cada operação de escrita, por exemplo `pedido-100-criar-v1`. Se houver timeout, repita o mesmo corpo e a mesma chave. A resposta original fica disponível por 24 horas. Não reutilize a chave com outro JSON. Em conflitos HTTP 409, consulte o recurso antes de decidir se deve criar uma nova operação.

Para HTTP 429, aguarde o número de segundos de `Retry-After`. Para HTTP 500/503, faça novas tentativas com espera progressiva, por exemplo 2, 5, 15 e 30 segundos. Não repita erros 401 ou 422 sem corrigir autenticação ou dados.

## Códigos HTTP e erros

| HTTP | Significado | Ação recomendada |
|---|---|---|
| 200/201/202 | Operação aceita | Persistir os identificadores retornados |
| 401 | Chave inválida, revogada ou conta inativa | Conferir assinatura e gerar/ativar chave |
| 402 | Assinatura ou limite do plano | Regularizar o plano |
| 404 | Recurso não existe nesta conta | Conferir o identificador externo |
| 409 | Reserva, transição ou idempotência em conflito | Consultar o estado atual; não repetir cegamente |
| 422 | Validação | Corrigir os campos indicados em `details` |
| 429 | Limite por minuto | Respeitar `Retry-After` |
| 500/503 | Falha temporária | Guardar `X-Request-Id`/`request_id` e tentar com backoff |

## Segurança e operação

- Use exclusivamente HTTPS fora do ambiente local.
- Armazene a chave em cofre de segredos/variável de ambiente, nunca em JavaScript público ou aplicativo distribuído.
- Crie uma chave por aplicação/ambiente e revogue-a quando deixar de ser usada.
- Os dados são isolados por conta; identificadores de outra conta retornam não encontrado ou indisponível.
- Não registre a chave completa em logs. Ao abrir suporte, informe horário, endpoint, código do erro e `X-Request-Id`.
- Datas programadas usam o fuso `America/Sao_Paulo`; timestamps de integração devem preferir ISO 8601 com fuso.

## Limitações da v1

- Lotes de entrega possuem no máximo 100 itens por chamada.
- O Google Maps pode dividir navegação com muitas paradas; a API mantém a sequência completa na rota.
- A posição representa a última localização recebida e não substitui um serviço de rastreamento em segundo plano do sistema operacional.
- A API v1 não recebe o XML fiscal; o cliente deve extrair e enviar apenas os campos logísticos.
