# Produto Roteirizador API

Data de criacao: 18/08/2026

## Regra de memoria para continuar este produto

Antes de qualquer decisao, codigo, banco, endpoint ou tela relacionada a este produto, ler nesta ordem:

1. `docs/analise_modulo_olho_de_deus_roteirizacao.md`
2. `docs/guia_finalizacao_modulo_olho_de_deus_roteirizacao.md`
3. `docs/produto_roteirizador_api.md`

Este arquivo passa a ser o guia mestre para transformar o modulo atual em um produto separado.

## Visao do produto final

O objetivo final e separar a inteligencia de roteirizacao em um produto proprio:

- **Roteirizador**: servico independente, acessado via API.
- **ClicaDelivery**: sistema cliente que consome a API do Roteirizador.
- **Outros sistemas**: tambem poderao consumir a API com chave propria.

O ClicaDelivery nao deve deixar de ter Olho de Deus, tela de entregas ou experiencia do motoboy. O que muda e a responsabilidade:

- ClicaDelivery continua cuidando de pedidos, lojas, clientes, motoboys, painel e operacao.
- Roteirizador passa a cuidar de calculo, otimizacao, coordenadas, rotas, paradas, eventos de rota e retorno padronizado via API.

## Decisao de arquitetura

Arquitetura recomendada: **servico separado com banco proprio e integracao por API HTTP**.

Motivos:

- permite outros sistemas usarem o mesmo roteirizador
- isola regra complexa de rotas fora do ClicaDelivery
- facilita evoluir precificacao, planos, limites e logs por cliente
- permite trocar motor de mapa/rota sem alterar todos os sistemas consumidores
- reduz acoplamento entre pedido e calculo logistico

## Divisao de responsabilidades

### O que fica no ClicaDelivery

O ClicaDelivery continua responsavel por:

- cadastro da loja/restaurante
- cadastro de clientes
- cadastro e login de motoboys
- criacao e gestao de pedidos
- status comercial/operacional do pedido
- painel de Operacao
- tela Olho de Deus como consumidor dos dados de rota
- app/tela do motoboy
- notificacoes para cliente, lojista e motoboy
- historico do pedido
- faturamento/plano do lojista dentro do ClicaDelivery

### O que sai do ClicaDelivery

Estas responsabilidades devem ser retiradas gradualmente do ClicaDelivery:

- calculo de matriz de distancia
- clusterizacao de entregas por motoboy
- ordenacao de paradas
- chamada direta ao OSRM
- chamada direta ao Nominatim para roteirizacao
- regra de fallback de distancia por Haversine
- persistencia principal de rota otimizada
- persistencia principal de paradas da rota
- controle principal de eventos da rota
- API de roteirizacao pensada apenas para sessao interna do ClicaDelivery

### O que nasce no Roteirizador

O Roteirizador sera responsavel por:

- receber pedidos/paradas de qualquer sistema
- receber origem da operacao
- receber veiculos/motoboys
- validar payload de entrada
- geocodificar enderecos quando necessario
- cachear coordenadas por cliente/endereco
- calcular rota otimizada
- gerar previa de rotas
- confirmar/criar rota
- registrar paradas
- registrar eventos da rota
- atualizar status de parada
- receber localizacao do entregador, se o sistema consumidor enviar
- expor estado de mapa por API
- expor historico de rotas
- autenticar sistemas consumidores por API key
- aplicar rate limit por cliente/aplicacao
- registrar logs de uso e falhas

## Produto separado: componentes

### 1. API publica do Roteirizador

Endpoints minimos:

- `POST /v1/route-plans/preview`
- `POST /v1/route-plans/confirm`
- `GET /v1/routes/{route_id}`
- `GET /v1/routes/active`
- `POST /v1/routes/{route_id}/start`
- `POST /v1/routes/{route_id}/cancel`
- `POST /v1/stops/{stop_id}/arrived`
- `POST /v1/stops/{stop_id}/delivered`
- `POST /v1/couriers/{external_courier_id}/location`
- `GET /v1/map-state`
- `GET /v1/routes/history`
- `POST /v1/geocode`

### 2. Banco proprio do Roteirizador

O Roteirizador deve ter banco proprio.

Nome sugerido para desenvolvimento local:

`roteirizador_dev`

Nome sugerido para producao:

`roteirizador`

Ele nao deve depender das tabelas internas do ClicaDelivery para funcionar.

### 3. Adaptador no ClicaDelivery

O ClicaDelivery deve ter uma camada pequena para falar com o Roteirizador.

Arquivos sugeridos no ClicaDelivery:

- `includes/roteirizador_client.php`
- `api/route_optimize.php`
- `api/route_confirm.php`
- `api/route_stop_update.php`
- `api/route_map_state.php`
- `pages/roteirizacao.php`
- `pages/mapa_entregas.php`
- `includes/courier_route_widget.php`

O arquivo `includes/roteirizador_client.php` deve concentrar:

- URL base da API
- API key
- montagem dos payloads
- tratamento de timeout
- tratamento de erro
- fallback temporario para motor local, se ainda existir

## Banco de dados: o que mover

### Tabelas atuais no ClicaDelivery

Hoje o modulo usa ou toca nestas tabelas:

- `orders`
- `delivery_routes`
- `delivery_route_stops`
- `courier_live_location`
- `restaurant_couriers`
- `users`
- `user_notifications`
- `order_status_history`

### Tabelas que devem sair como fonte principal

Estas tabelas devem deixar de ser a fonte principal da roteirizacao dentro do ClicaDelivery:

- `delivery_routes`
- `delivery_route_stops`
- `courier_live_location`

Elas podem permanecer temporariamente como espelho/cache durante a transicao.

### Tabelas que ficam no ClicaDelivery

Estas continuam pertencendo ao ClicaDelivery:

- `orders`
- `restaurant_couriers`
- `users`
- `user_notifications`
- `order_status_history`

Motivo:

- o pedido, o motoboy e a loja sao entidades do ClicaDelivery
- o Roteirizador nao deve conhecer senha, sessao, plano, cardapio ou cliente final em profundidade
- o Roteirizador precisa apenas de dados logisticos para calcular e acompanhar rota

### Colunas que podem continuar no ClicaDelivery

Manter em `orders`:

- `courier_id`
- `delivery_lat`
- `delivery_lng`
- `delivery_address`
- `delivery_fee`
- `status`

Manter temporariamente, mas revisar depois:

- `route_id`
- `route_sequence`

Nova abordagem recomendada:

- adicionar `external_route_id`
- adicionar `external_route_stop_id`
- adicionar `routing_provider`

Exemplo:

```sql
ALTER TABLE orders ADD COLUMN external_route_id VARCHAR(80) NULL;
ALTER TABLE orders ADD COLUMN external_route_stop_id VARCHAR(80) NULL;
ALTER TABLE orders ADD COLUMN routing_provider VARCHAR(40) NULL DEFAULT 'roteirizador_api';
```

Essas colunas permitem que o ClicaDelivery saiba qual rota externa representa aquele pedido.

## Banco proprio do Roteirizador

### Tabela `api_clients`

Clientes/sistemas autorizados a usar a API.

Campos sugeridos:

```sql
CREATE TABLE api_clients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  api_key_hash CHAR(64) NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  rate_limit_per_minute INT NOT NULL DEFAULT 60,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_api_key_hash (api_key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `client_apps`

Aplicacoes de um cliente, por exemplo ClicaDelivery, outro ERP, outro delivery.

```sql
CREATE TABLE client_apps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  external_app_id VARCHAR(80) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_client_apps_client (api_client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `route_jobs`

Registra cada solicitacao de previa/otimizacao.

```sql
CREATE TABLE route_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  external_reference VARCHAR(120) NULL,
  status ENUM('previewed','confirmed','failed','cancelled') NOT NULL DEFAULT 'previewed',
  origin_lat DECIMAL(10,7) NULL,
  origin_lng DECIMAL(10,7) NULL,
  origin_label VARCHAR(180) NULL,
  engine VARCHAR(40) NOT NULL DEFAULT 'osrm',
  total_distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_duration_min INT NOT NULL DEFAULT 0,
  request_json LONGTEXT NULL,
  response_json LONGTEXT NULL,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  KEY idx_route_jobs_client_status (api_client_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `routes`

Rotas confirmadas.

```sql
CREATE TABLE routes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_job_id BIGINT UNSIGNED NOT NULL,
  api_client_id BIGINT UNSIGNED NOT NULL,
  external_route_id VARCHAR(80) NOT NULL,
  external_courier_id VARCHAR(80) NOT NULL,
  courier_name VARCHAR(160) NULL,
  status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  origin_lat DECIMAL(10,7) NULL,
  origin_lng DECIMAL(10,7) NULL,
  total_distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_duration_min INT NOT NULL DEFAULT 0,
  stops_count INT NOT NULL DEFAULT 0,
  geometry_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  UNIQUE KEY uq_external_route (api_client_id, external_route_id),
  KEY idx_routes_client_status (api_client_id, status),
  KEY idx_routes_courier_status (api_client_id, external_courier_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `route_stops`

Paradas da rota.

```sql
CREATE TABLE route_stops (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_id BIGINT UNSIGNED NOT NULL,
  api_client_id BIGINT UNSIGNED NOT NULL,
  external_stop_id VARCHAR(80) NOT NULL,
  external_order_id VARCHAR(80) NOT NULL,
  sequence_no INT NOT NULL,
  status ENUM('pending','arrived','delivered','skipped','cancelled') NOT NULL DEFAULT 'pending',
  address TEXT NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  distance_from_prev_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_from_prev_min INT NOT NULL DEFAULT 0,
  eta DATETIME NULL,
  arrived_at DATETIME NULL,
  delivered_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_external_stop (api_client_id, external_stop_id),
  KEY idx_route_stops_route_seq (route_id, sequence_no),
  KEY idx_route_stops_order (api_client_id, external_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `courier_locations`

Ultima localizacao conhecida dos entregadores.

```sql
CREATE TABLE courier_locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  external_courier_id VARCHAR(80) NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  accuracy_m DECIMAL(8,2) NULL,
  heading DECIMAL(8,2) NULL,
  speed_kmh DECIMAL(8,2) NULL,
  captured_at DATETIME NOT NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courier_current (api_client_id, external_courier_id),
  KEY idx_courier_locations_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `geocode_cache`

Cache de enderecos.

```sql
CREATE TABLE geocode_cache (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NULL,
  address_hash CHAR(64) NOT NULL,
  address_text TEXT NOT NULL,
  city_hint VARCHAR(160) NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  provider VARCHAR(40) NOT NULL,
  confidence DECIMAL(5,2) NULL,
  status ENUM('found','not_found','error') NOT NULL DEFAULT 'found',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_geocode_address (api_client_id, address_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### Tabela `route_events`

Auditoria de eventos.

```sql
CREATE TABLE route_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  route_id BIGINT UNSIGNED NULL,
  route_stop_id BIGINT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  payload_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_route_events_route (route_id, created_at),
  KEY idx_route_events_client (api_client_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## Contrato da API

### Autenticacao

Todas as chamadas devem usar:

```http
Authorization: Bearer <API_KEY>
Content-Type: application/json
```

Opcionalmente, para idempotencia:

```http
Idempotency-Key: <chave-unica-da-operacao>
```

### Padrao de resposta de sucesso

```json
{
  "ok": true,
  "data": {}
}
```

### Padrao de resposta de erro

```json
{
  "ok": false,
  "error": {
    "code": "invalid_payload",
    "message": "Mensagem amigavel para o sistema consumidor.",
    "details": {}
  }
}
```

## Endpoint: gerar previa de rota

`POST /v1/route-plans/preview`

Entrada:

```json
{
  "external_reference": "clicadelivery-store-3-20260818-001",
  "origin": {
    "external_id": "store-3",
    "label": "7BOX SOLUTIONS",
    "address": "Avenida 1, Rio Claro, SP",
    "lat": -22.41139,
    "lng": -47.56139
  },
  "vehicles": [
    {
      "external_courier_id": "10",
      "name": "BRuna calanga",
      "max_stops": 5
    }
  ],
  "stops": [
    {
      "external_order_id": "7",
      "external_stop_id": "clicadelivery-order-7",
      "label": "Pedido PED-7",
      "address": "Rua tatalia, 100 - Bairro: Central, Rio Claro, SP",
      "lat": null,
      "lng": null,
      "amount": 54.9
    }
  ],
  "options": {
    "engine": "auto",
    "return_geometry": true,
    "max_stops_per_route": 5
  }
}
```

Saida:

```json
{
  "ok": true,
  "data": {
    "route_job_id": "job_1001",
    "engine": "osrm",
    "origin": {
      "lat": -22.41139,
      "lng": -47.56139
    },
    "routes": [
      {
        "external_route_id": "rt_1001_1",
        "external_courier_id": "10",
        "courier_name": "BRuna calanga",
        "distance_km": 8.5,
        "duration_min": 28,
        "geometry": {
          "type": "LineString",
          "coordinates": [[-47.56139, -22.41139], [-47.562, -22.412]]
        },
        "stops": [
          {
            "external_stop_id": "clicadelivery-order-7",
            "external_order_id": "7",
            "sequence": 1,
            "address": "Rua tatalia, 100 - Bairro: Central, Rio Claro, SP",
            "lat": -22.412,
            "lng": -47.562,
            "distance_from_prev_km": 2.1,
            "duration_from_prev_min": 7,
            "eta": "2026-08-18 15:30:00"
          }
        ]
      }
    ],
    "unresolved_stops": []
  }
}
```

## Endpoint: confirmar rota

`POST /v1/route-plans/confirm`

Entrada:

```json
{
  "route_job_id": "job_1001",
  "confirm_reference": "clicadelivery-confirm-abc123"
}
```

Saida:

```json
{
  "ok": true,
  "data": {
    "route_job_id": "job_1001",
    "routes": [
      {
        "external_route_id": "rt_1001_1",
        "status": "planned",
        "external_courier_id": "10",
        "stops_count": 3
      }
    ]
  }
}
```

## Endpoint: estado do mapa

`GET /v1/map-state?external_origin_id=store-3`

Saida:

```json
{
  "ok": true,
  "data": {
    "store": {
      "external_id": "store-3",
      "name": "7BOX SOLUTIONS",
      "lat": -22.41139,
      "lng": -47.56139
    },
    "routes": [
      {
        "external_route_id": "rt_1001_1",
        "status": "in_progress",
        "courier": {
          "external_courier_id": "10",
          "name": "BRuna calanga",
          "lat": -22.41,
          "lng": -47.56,
          "location_fresh": true,
          "updated_at": "2026-08-18 15:20:00"
        },
        "progress": {
          "delivered": 1,
          "total": 3,
          "next_sequence": 2
        },
        "geometry": {
          "type": "LineString",
          "coordinates": []
        },
        "stops": []
      }
    ],
    "unassigned_stops": []
  }
}
```

## Como o ClicaDelivery consumira o Roteirizador

### Configuracao no `.env`

Adicionar no ClicaDelivery:

```env
ROTEIRIZADOR_API_URL=http://localhost/roteirizador
ROTEIRIZADOR_API_KEY=chave_local_de_desenvolvimento
ROTEIRIZADOR_TIMEOUT_SECONDS=12
ROTEIRIZADOR_ENABLED=true
ROTEIRIZADOR_FALLBACK_LOCAL=true
```

### Fluxo no ClicaDelivery

1. `pages/roteirizacao.php` lista pedidos e motoboys do banco local.
2. Ao clicar em gerar rota, `api/route_optimize.php` monta payload para o Roteirizador.
3. `includes/roteirizador_client.php` chama `POST /v1/route-plans/preview`.
4. ClicaDelivery mostra a previa.
5. Ao confirmar, `api/route_confirm.php` chama `POST /v1/route-plans/confirm`.
6. ClicaDelivery grava nos pedidos:
   - `courier_id`
   - `external_route_id`
   - `external_route_stop_id`
   - `route_sequence`
   - `routing_provider`
7. App do motoboy consulta o estado da rota pelo ClicaDelivery ou diretamente pelo Roteirizador, dependendo da fase.
8. Olho de Deus consulta `api/route_map_state.php`, que por sua vez consulta o Roteirizador.

## O que documentar quando retirar algo do ClicaDelivery

Sempre registrar nesta secao quando algo for removido, substituido ou desativado.

Formato obrigatorio:

```text
Data:
Item retirado:
Arquivo/tabela original:
Motivo:
Substituido por:
Impacto:
Teste feito:
```

### Itens planejados para retirada

1. Motor local de otimizacao como fonte principal
   - Origem: `includes/route_optimizer.php`
   - Destino: Roteirizador API
   - Observacao: manter como fallback temporario ate a API estar estavel.

2. APIs internas de calculo como fonte principal
   - Origem: `api/route_optimize.php`
   - Origem: `api/route_confirm.php`
   - Destino: adaptadores que chamam o Roteirizador API.

3. Tabelas de rota como fonte principal
   - Origem: `delivery_routes`
   - Origem: `delivery_route_stops`
   - Destino: banco proprio do Roteirizador.
   - Observacao: no ClicaDelivery podem ficar como cache/compatibilidade ate remocao completa.

4. Localizacao do motoboy como fonte principal
   - Origem: `courier_live_location`
   - Destino: `courier_locations` no Roteirizador.
   - Observacao: ClicaDelivery pode continuar enviando localizacao para o Roteirizador.

## O que documentar quando criar algo no Roteirizador

Sempre registrar nesta secao quando algo novo for criado no Roteirizador.

Formato obrigatorio:

```text
Data:
Item criado:
Arquivo/tabela/endpoint:
Responsabilidade:
Consumidores:
Teste feito:
```

### Itens planejados para criacao

1. Banco `roteirizador_dev`
2. Tabela `api_clients`
3. Tabela `client_apps`
4. Tabela `route_jobs`
5. Tabela `routes`
6. Tabela `route_stops`
7. Tabela `courier_locations`
8. Tabela `geocode_cache`
9. Tabela `route_events`
10. Endpoint `POST /v1/route-plans/preview`
11. Endpoint `POST /v1/route-plans/confirm`
12. Endpoint `GET /v1/routes/active`
13. Endpoint `GET /v1/map-state`
14. Endpoint `POST /v1/couriers/{external_courier_id}/location`
15. Endpoint `POST /v1/stops/{stop_id}/arrived`
16. Endpoint `POST /v1/stops/{stop_id}/delivered`

## Como qualquer outro sistema usara o servico

### Passo 1 - Criar cliente de API

No painel/admin do Roteirizador, criar um cliente:

- nome do sistema
- API key
- limite por minuto
- status ativo

### Passo 2 - Sistema externo envia uma previa

O sistema externo precisa mandar:

- origem
- lista de entregas/paradas
- lista de motoboys/veiculos
- opcoes de rota

Exemplo generico:

```bash
curl -X POST "https://api.roteirizador.com/v1/route-plans/preview" \
  -H "Authorization: Bearer SUA_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "external_reference": "erp-123",
    "origin": {
      "external_id": "filial-1",
      "label": "Minha Loja",
      "address": "Rua Principal, 100, Rio Claro, SP",
      "lat": -22.41139,
      "lng": -47.56139
    },
    "vehicles": [
      { "external_courier_id": "motoboy-1", "name": "Entregador 1", "max_stops": 5 }
    ],
    "stops": [
      {
        "external_order_id": "pedido-99",
        "external_stop_id": "parada-99",
        "label": "Pedido 99",
        "address": "Rua 2, 200, Rio Claro, SP",
        "lat": null,
        "lng": null
      }
    ],
    "options": {
      "engine": "auto",
      "return_geometry": true,
      "max_stops_per_route": 5
    }
  }'
```

### Passo 3 - Sistema externo confirma

```bash
curl -X POST "https://api.roteirizador.com/v1/route-plans/confirm" \
  -H "Authorization: Bearer SUA_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "route_job_id": "job_1001",
    "confirm_reference": "erp-confirm-123"
  }'
```

### Passo 4 - Sistema externo acompanha

```bash
curl "https://api.roteirizador.com/v1/map-state?external_origin_id=filial-1" \
  -H "Authorization: Bearer SUA_API_KEY"
```

### Passo 5 - Sistema externo envia localizacao do entregador

```bash
curl -X POST "https://api.roteirizador.com/v1/couriers/motoboy-1/location" \
  -H "Authorization: Bearer SUA_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "lat": -22.412,
    "lng": -47.562,
    "accuracy_m": 12,
    "heading": 80,
    "speed_kmh": 32,
    "captured_at": "2026-08-18 15:20:00"
  }'
```

## Plano de migracao recomendado

### Fase 1 - Preparar contrato sem quebrar o ClicaDelivery

- Criar este guia de produto.
- Definir payloads oficiais.
- Definir tabelas do Roteirizador.
- Criar `includes/roteirizador_client.php` no ClicaDelivery.
- Manter `includes/route_optimizer.php` como fallback.

### Fase 2 - Criar Roteirizador minimo

- Criar projeto separado do Roteirizador.
- Criar banco `roteirizador_dev`.
- Criar autenticacao por API key.
- Criar endpoint de preview.
- Criar endpoint de confirmacao.
- Reaproveitar a logica atual do `includes/route_optimizer.php`, mas fora do ClicaDelivery.

### Fase 3 - Fazer ClicaDelivery consumir a API

- Alterar `api/route_optimize.php` para chamar o Roteirizador.
- Alterar `api/route_confirm.php` para confirmar no Roteirizador.
- Salvar no ClicaDelivery apenas os vinculos necessarios nos pedidos.
- Registrar tudo que foi retirado do ClicaDelivery neste arquivo.

### Fase 4 - Transformar Olho de Deus em consumidor do Roteirizador

- Criar `api/route_map_state.php` no ClicaDelivery.
- Essa API chama o Roteirizador e junta dados locais do pedido quando necessario.
- `pages/mapa_entregas.php` passa a consumir `api/route_map_state.php`.
- Remover reload completo de 60 segundos.
- Usar polling leve.

### Fase 5 - Motoboy e eventos

- Motoboy inicia rota.
- Motoboy marca chegada.
- Motoboy marca entrega.
- ClicaDelivery envia esses eventos ao Roteirizador.
- ClicaDelivery sincroniza status do pedido local.

### Fase 6 - Abrir para outros sistemas

- Documentar API publica.
- Criar exemplos de integracao.
- Criar chaves por sistema.
- Criar logs por cliente.
- Criar rate limit.

### Fase 7 - Retirar dependencias antigas

Depois que o Roteirizador estiver estavel:

- remover uso principal de `includes/route_optimizer.php`
- avaliar remocao ou congelamento de `delivery_routes`
- avaliar remocao ou congelamento de `delivery_route_stops`
- avaliar migracao de `courier_live_location`
- manter somente compatibilidade se ainda houver telas antigas usando dados locais

## Criterios de pronto do produto

O produto Roteirizador pode ser considerado pronto para uso por outros sistemas quando:

- [ ] Existe banco proprio do Roteirizador.
- [ ] Existe cadastro de cliente/API key.
- [ ] Preview de rota funciona sem depender do ClicaDelivery.
- [ ] Confirmacao de rota funciona sem depender do ClicaDelivery.
- [ ] Rotas e paradas sao salvas no banco do Roteirizador.
- [ ] Estado do mapa e retornado por API.
- [ ] Localizacao do entregador pode ser recebida por API.
- [ ] Eventos de parada sao salvos.
- [ ] API tem erros padronizados.
- [ ] API tem exemplos documentados.
- [ ] ClicaDelivery consome o Roteirizador por API.
- [ ] ClicaDelivery registra `external_route_id` nos pedidos.
- [ ] Olho de Deus usa estado vindo da API.
- [ ] App do motoboy sincroniza eventos com o Roteirizador.
- [ ] Outro sistema consegue gerar e confirmar rota usando apenas API key e JSON.

## Diario de extracao e criacao

### 18/08/2026 - Criacao do guia do produto Roteirizador API

Status:

- Criado o guia mestre `docs/produto_roteirizador_api.md`.
- Consolidada a decisao de produto: ClicaDelivery sera consumidor; Roteirizador sera produto separado via API.
- Nenhuma tabela foi removida.
- Nenhum codigo funcional foi alterado nesta etapa.

Itens retirados do ClicaDelivery:

- Nenhum nesta etapa.

Itens criados no Roteirizador:

- Nenhum codigo ainda.
- Apenas especificacao do produto, banco e API.

### 20/08/2026 - Nucleo isolado e autenticacao inicial

Status:

- Criado o projeto inicial em `roteirizador/`, executado separadamente do painel do ClicaDelivery.
- Criado o banco local `roteirizador_dev` com isolamento de dados por `account_id`.
- Criada autenticacao propria com sessao, cookie exclusivo, CSRF e perfis de acesso.
- Criada interface inicial de login e painel para conta autonoma.
- Criado endpoint `GET /roteirizador/api/v1/health.php`.
- Incluidos no schema destino final configuravel, resultado de entrega, motivo, observacao, coordenadas e evidencia opcional.

Arquivos/tabelas criados:

- Aplicacao: `roteirizador/`.
- Schema: `roteirizador/database/schema.sql`.
- Identidade: `accounts`, `users`, `couriers`.
- Entrada: `deliveries`.
- Integracao: `api_clients`, `client_apps`, `idempotency_keys`.
- Operacao: `route_jobs`, `routes`, `route_stops`, `route_events`.
- Rastreamento e apoio: `courier_locations`, `geocode_cache`, `delivery_evidence`.

Teste feito:

- Sintaxe PHP de todos os arquivos novos.
- Conexao ao banco e endpoint de saude.
- Login com sessao e CSRF.
- Bloqueio HTTP das pastas internas.
- Validacao visual da interface independente no navegador local.

Pendencias:

- Cadastro manual/importacao de entregas.
- Contrato autenticado da API publica.
- Geocodificacao e geracao de previa.
- Execucao da rota e notificacoes.

### 20/08/2026 - Cadastro manual e montagem de lote

Status:

- Criado cadastro manual de entrega com destinatario, celular, CEP, numero e endereco completo.
- Criada listagem de entregas isolada pela conta autenticada.
- Criado montador de lote com selecao de entregas e entregador.
- Criadas as tres formas de encerramento: ultima entrega, retorno a origem e destino personalizado.
- Criado vinculo `route_job_deliveries` para preservar as entregas escolhidas antes da otimizacao.
- Lotes sao salvos como `draft` e podem ser calculados na etapa seguinte.

Teste feito:

- Cadastro real de uma entrega na conta autonoma local.
- Criacao real de lote com retorno a origem.
- Validacao de CSRF, permissao de perfil, `account_id`, entregador e entregas selecionadas.
- Sintaxe PHP, suite existente e verificacao visual no navegador.

Pendencias:

- Consulta de CEP e geocodificacao.
- Calculo da sequencia otimizada e geometria.
- Confirmacao e execucao da rota.

### 20/08/2026 - Geocodificacao, calculo e padrao visual

Status:

- Roteirizador passou a reutilizar o CSS global e o padrao visual do ClicaDelivery.
- Padronizados cards, campos, botoes, badges, metricas, alertas e feedbacks SweetAlert2.
- Criada consulta autenticada de CEP com preenchimento automatico.
- Criada geocodificacao propria com Photon, fallback BrasilAPI e cache isolado por conta.
- Falhas de transporte nao sao mais armazenadas como endereco inexistente.
- Criado calculo de sequencia com matriz de vias e fallback Haversine.
- Destino final participa do percurso: ultima parada, retorno a origem ou destino personalizado.
- Criada previa com mapa Leaflet, sequencia numerada, distancia, tempo e link do Google Maps.
- Adicionado cachebuster para impedir CSS antigo no navegador.

Teste feito:

- CEP real consultado pela interface e campos preenchidos automaticamente.
- Enderecos invalidos exibidos em alerta operacional detalhado.
- Geocodificacao e rota calculadas com enderecos publicos de demonstracao.
- Validacao visual completa em desktop e viewport mobile.
- Suite PHP existente e sintaxe de todos os arquivos do Roteirizador.

Pendencias:

- Confirmacao da previa e criacao definitiva da rota/paradas.
- Tela de execucao do entregador.
- Eventos entregue/nao entregue, observacao e evidencia.
- Notificacoes e compartilhamento via WhatsApp.

### 20/08/2026 - Cadastro continuo e geometria viaria confiavel

Status:

- Cadastro manual passou a oferecer `Salvar e adicionar outra` e `Salvar e montar rota`.
- Tela de montagem deixa explicita a selecao de varias entregas no mesmo lote.
- Adicionado segundo servidor OSRM como contingencia.
- Cliente HTTP passou a enviar identificacao apropriada aos motores de rota.
- Geometria por ruas e identificacao do provedor sao registradas na previa.
- Quando a geometria viaria falha, o mapa nao desenha linha reta como se fosse rota real.
- Nesse caso a interface exibe alerta operacional e pede novo calculo antes da confirmacao.

Teste feito:

- Rota publica de demonstracao calculada pelo OSRM.
- Geometria GeoJSON retornada com 175 pontos de via.
- Distancia e duracao reais substituindo a estimativa do fallback.
- Botoes do cadastro continuo verificados na interface.

Integracao ClicaDelivery:

- A selecao atual de pedidos continua em `pages/roteirizacao.php`.
- Essa tela ainda usa o motor local legado e precisa ser adaptada para consumir a API nova.
- Nao considerar a integracao ClicaDelivery concluida ate que preview, confirmacao e vinculos externos usem o Roteirizador.

### 20/08/2026 - Massa autonoma de Rio Claro

Status:

- Criado seed idempotente com dez locais publicos de Rio Claro para a conta autonoma.
- Enderecos de teste possuem coordenadas conferidas e cacheadas, evitando resultados homonimos fora da cidade.
- Criado e recalculado o lote de demonstracao #3 com selecao simultanea das dez entregas.

Teste feito:

- Percurso de ida e retorno calculado pelo OSRM em 24,8 km e aproximadamente 51 minutos.
- Geometria viaria exibida no mapa, com dez paradas numeradas e link completo para o Google Maps.
- Selecao e isolamento da conta autonoma validados no navegador.

### 20/08/2026 - Reserva de pedidos e montagem em etapas

Status:

- Corrigida a inicializacao do banco no login principal antes do helper do Google, removendo o aviso de variavel indefinida.
- O login de entregador vinculado continua levando ao painel operacional das lojas; a mesma tela agora oferece entrada separada ao assinante autonomo do Roteirizador.
- Entregas vinculadas a um lote ativo sao reservadas transacionalmente e deixam de aparecer em novas selecoes.
- Entregas nao realizadas podem voltar para a fila pelo comando `Disponibilizar novamente` somente quando estiverem em `not_delivered`.
- A montagem da rota passou a usar quatro etapas: entregas, entregador, ponto inicial e destino final.
- Ponto inicial e destino personalizado ganharam consulta de CEP com preenchimento automatico.

### 20/08/2026 - Edicao antes da saida

Status:

- Lotes em rascunho, calculados ou planejados podem ser editados integralmente.
- A edicao permite trocar entregas, entregador, origem e destino final.
- Entregas removidas voltam para `ready`; novas entregas passam para `routed` na mesma transacao.
- O resultado anterior e descartado e a rota precisa ser calculada novamente.
- Rotas em `in_progress` ou `completed` sao bloqueadas tanto na interface quanto no servidor.

Teste feito:

- Lote #3 carregado com dez entregas pre-selecionadas, salvo e recalculado em 24,8 km.
- Estado `in_progress` simulado e tentativa de edicao rejeitada pelo servidor.

### 20/08/2026 - Confirmacao do planejamento

Status:

- Removidos os atalhos superiores entre etapas; a navegacao agora acontece apenas por `Proximo` e `Voltar`, respeitando as validacoes.
- O botao `Confirmar rota` passou a criar uma rota operacional em `planned`.
- Entregador, geometria, link de navegacao, distancia, duracao e paradas ordenadas sao persistidos na confirmacao.
- A rota confirmada permanece editavel ate o inicio efetivo da execucao.

Teste feito:

- Lote #3 confirmado com entregador e dez paradas persistidas.
- Interface passou a exibir `Rota confirmada` e `Aguardando inicio do entregador`.

### 20/08/2026 - Execucao inicial e validacao numerica

Status:

- CEP, telefone e numero do imovel passaram a aceitar somente algarismos, com validacao no navegador e no servidor.
- Adicionado formatador compartilhado para futuros campos monetarios em reais.
- Criada tela operacional responsiva do entregador.
- Implementados inicio da rota, bloqueio de edicao, inicio sequencial de parada e conclusao da entrega.
- Falha de entrega exige observacao e aceita evidencia opcional em JPEG, PNG, WebP ou PDF ate 10 MB.
- Evidencias sao armazenadas fora de acesso HTTP direto e registradas com hash SHA-256.

Teste feito:

- Entrada `12A-3` reduzida para `123` no campo numero.
- Rota #2 iniciada, primeira parada iniciada e entrega concluida; proxima parada liberada somente depois da conclusao.
- Tentativa de marcar `Nao entregue` sem observacao rejeitada.
- Estado do lote de demonstracao restaurado para `planned` depois do teste.

### 20/08/2026 - Pedido vinculado e navegacao restante

Status:

- Entregas com `source=clicadelivery` e `external_id` passaram a exibir acesso condicional ao pedido.
- Detalhe protegido por conta mostra referencia do pedido, nome, telefone/WhatsApp e endereco do cliente.
- Entregas manuais ou sem referencia externa nao exibem botao de pedido.
- Link operacional do Google Maps agora e montado apenas com paradas pendentes ou em andamento.
- Paradas entregues ou nao entregues permanecem no historico, mas saem da navegacao seguinte.

Teste feito:

- Pedido demonstrativo `PEDIDO-TESTE-001` aberto com nome e telefone do cliente.
- Uma parada foi simulada como concluida e o link do Google Maps caiu de dez para nove paradas.
- Rota demonstrativa restaurada para `planned` apos a verificacao.

### Rotas programadas e listagem operacional

- Criada a tela `Rotas`, com todas as rotas cadastradas da conta, data, entregador, quantidade de paradas, distancia e situacao.
- A criacao e a edicao passaram a exigir uma data programada igual ou posterior ao dia atual.
- Gestores e autonomos podem editar todos os dados enquanto a rota nao tiver iniciado.
- O entregador de empresa visualiza apenas rotas confirmadas atribuidas a ele e nao recebe permissao de edicao.
- Rotas futuras ficam visiveis ao entregador, mas o inicio e bloqueado na interface e no servidor ate a data programada.
- A rota demonstrativa #3 foi programada para o dia seguinte para validacao desse fluxo.
- O acesso ao pedido vinculado recebeu maior separacao visual em relacao ao telefone/WhatsApp do cliente.

### Notificacao de inicio e localizacao operacional

- O inicio de uma parada agora cria um evento operacional e tenta avisar o cliente pelo WhatsApp quando existe telefone cadastrado.
- Criada a tabela `delivery_notifications`, com auditoria de destinatario, mensagem, canal, resultado e resposta do provedor.
- Uma restricao unica impede que o mesmo aviso de inicio seja enviado duas vezes para a mesma parada.
- Falha no provedor de mensagens nao desfaz o inicio da entrega; o resultado fica registrado para acompanhamento e futura fila de reenvio.
- A tela operacional ganhou controle para o entregador/autonomo ativar ou pausar o compartilhamento da localizacao do aparelho.
- A posicao e atualizada no registro corrente de `courier_locations`, limitada a uma transmissao a cada 15 segundos pela interface.
- O gestor pode consultar a ultima posicao e abri-la no Google Maps, mas nao pode transmitir uma posicao em nome do entregador.
- As permissoes sao validadas novamente no endpoint, alem da interface.

### Liberacao de entregas e acompanhamento no mapa

- Corrigido o salvamento da edicao de rota, que possuia um parametro de conta ausente na consulta de bloqueio da rota operacional.
- Ao retirar uma entrega e salvar, ela retorna para `ready` quando nao existe outro planejamento ativo utilizando o mesmo registro.
- Se a entrega tambem estiver vinculada a outra rota ativa, ela permanece reservada e a edicao mostra um alerta explicando o conflito.
- A validacao e repetida dentro da transacao para impedir que duas rotas reservem a mesma entrega simultaneamente.
- Os vinculos duplicados antigos dos lotes de teste 3 e 4 foram corrigidos: o lote 3 manteve suas entregas e o lote 4 ficou com o pedido de teste disponivel para seu proprio planejamento.
- Criado endpoint autenticado para consultar a ultima localizacao do entregador vinculado.
- O mapa interno da rota ativa atualiza a posicao a cada 15 segundos e usa um marcador azul de motocicleta, sem recarregar a pagina.
- Removido o atalho duplicado `Nova rota` do menu superior; a criacao permanece centralizada na tela `Rotas`.
- A edicao ganhou a acao `Remover da rota` em cada entrega selecionada, salvando e liberando o pedido imediatamente sem percorrer as quatro etapas.
- A remocao rapida invalida o calculo anterior, preserva ao menos uma entrega e continua bloqueada depois do inicio da rota.
- O controle de remocao foi adaptado por dispositivo: icone circular compacto no desktop e acao textual abaixo do card no celular.

### Integracao bidirecional com o ClicaDelivery

- A tela legada de roteirização foi substituída por entrada direta no novo serviço independente. Ao abrir o módulo pelo ClicaDelivery, todos os pedidos elegíveis e entregadores ativos da empresa são sincronizados automaticamente; seleção, atribuição e planejamento acontecem exclusivamente no Roteirizador.
- Criadas contas empresariais isoladas e mapeadas por `account_integrations` para cada restaurante.
- Pedidos elegiveis e motoboys vinculados sao sincronizados sem duplicacao por identificador externo.
- A sincronizacao de pedidos tambem passou a ocorrer automaticamente na criacao pelo site, PDV, WhatsApp e iFood, e nas principais mudancas de status/pagamento. O servico central `includes/roteirizador_order_sync.php` valida o adicional empresarial ativo, tipo entrega, endereco, status e entregador antes de fazer o upsert idempotente. Entregas ja reservadas, iniciadas ou concluidas nunca sao sobrescritas pela sincronizacao.
- A API ganhou contrato OpenAPI 3.1, guia externo de onboarding, erros e repetição, cadastro idempotente de entregadores e cancelamento seguro de entregas livres. A operação ganhou `X-Request-Id`, registro de falhas 5xx, diagnóstico CLI, backup consistente dos dois bancos/evidências com manifesto SHA-256 e procedimento documentado de recuperação.
- O login independente passou a limitar tentativas por identificador/IP, bloquear por 15 minutos após cinco falhas, registrar os eventos sem armazenar e-mail ou IP em texto e expirar sessões inativas.
- O acesso do gestor usa token SSO descartavel, com expiracao de cinco minutos e uso unico.
- O ponto inicial recebe automaticamente nome, CEP, cidade, UF e endereco da empresa.
- Enderecos de pedidos sem cidade passam a receber a cidade/UF da loja como contexto de geocodificacao.
- O painel do entregador ganhou acesso SSO proprio; o cadastro e vinculado ao motoboy da empresa e mantem permissao somente de leitura/operacao.
- A confirmacao atribui o motoboy e os identificadores externos ao pedido original; inicio e resultado atualizam o status no ClicaDelivery.
- Editar uma rota confirmada remove a atribuicao antiga; liberar uma tentativa nao entregue devolve o pedido original para `ready`.
- Criada migracao `roteirizador/database/clicadelivery_integration.sql` para as colunas de rastreamento externo em `orders`.

### Importacao de NF-e em XML

- Criada interface para envio de ate 50 arquivos XML por lote, limitada a 2 MB por arquivo.
- A pre-visualizacao extrai destinatario, telefone, CEP, logradouro, numero, complemento, bairro, cidade e UF.
- Somente enderecos completos e com numero estritamente numerico podem ser confirmados.
- Arquivos invalidos aparecem com os motivos e sao ignorados sem bloquear as notas validas do mesmo lote.
- A chave da NF-e vira identificador externo e impede importacao duplicada.
- O XML fiscal e processado apenas em memoria e nao e armazenado.
- `DOCTYPE` e entidades externas sao bloqueados; o parser utiliza `LIBXML_NONET`.
- Adicionados sete testes automatizados para extracao, validacao e protecao contra XXE.

Proxima acao recomendada:

- Criar o projeto separado do Roteirizador ou definir em qual pasta/repositorio ele vai nascer.
- Depois disso, iniciar pela criacao do banco `roteirizador_dev` e do endpoint `POST /v1/route-plans/preview`.
