# Plano de separação do ClicaDelivery

Atualizado em 05/10/2026.

## Arquitetura alvo

```text
ClicaDelivery -- API HTTPS --> Roteirizador
ClicaDelivery <-- webhooks HMAC -- Roteirizador
```

Cada produto possui repositório, banco, usuário SQL, `.env`, versão, storage, logs, cron, backup e deploy próprios.

## Contrato de integração

O ClicaDelivery é consumidor do contrato canônico definido em [API e integrações do Roteirizador](integracao_api_multissistemas.md). Este documento não redefine rotas, payloads, credenciais ou regras de API.

## Checklist mestre

### Projeto e configuração

- [x] Criar cópia independente sem remover a instalação atual.
- [x] Criar versão e `.env.example` próprios.
- [ ] Remover o fallback temporário para o `.env` pai.
- [ ] Ajustar URL base e documentação para `/roteirizador`.
- [ ] Criar repositório Git independente e configurar remoto.

### Bancos

- [x] Manter banco próprio `roteirizador_dev`.
- [ ] Garantir usuário SQL exclusivo do Roteirizador.
- [x] Criar migrations incrementais versionadas (20260929_001_api_provisioning_sso_webhooks.sql).
- [ ] Proibir acesso do Roteirizador ao banco do ClicaDelivery.
- [ ] Proibir acesso do ClicaDelivery ao banco do Roteirizador.

### API necessária

- [x] Entregas, entregadores, preview, confirmação, consulta, mapa, localização e eventos básicos.
- [x] Provisionamento de conta por identificador externo.
- [x] SSO de gestor e entregador emitido por API.
- [ ] Cancelamento e interrupção de rota.
- [ ] Troca de entregador e liberação de parada.
- [ ] Histórico, relatórios e eventos por API.
- [ ] Evidência por upload autenticado e download protegido.
- [ ] Correção de coordenadas por API.

### Integração de retorno

- [ ] Criar outbox transacional de webhooks.
- [ ] Assinar webhooks com HMAC e timestamp.
- [ ] Criar idempotência e proteção contra replay no consumidor.
- [ ] Implementar eventos de rota, parada e entregador.
- [ ] Criar retentativa, auditoria, reenvio e reconciliação.

### ClicaDelivery

- [ ] Criar cliente HTTP centralizado.
- [ ] Criar um recurso de plano específico para o Roteirizador no catálogo do ClicaDelivery.
- [ ] Exibir menus e atalhos somente quando o plano efetivo possuir esse recurso.
- [ ] Revalidar o recurso no servidor antes de provisionar, sincronizar, emitir SSO ou consultar rotas.
- [ ] Bloquear também o acesso do motoboy quando a empresa vinculada não possuir o recurso.
- [ ] Ao perder o recurso, bloquear novas operações sem apagar o histórico existente.
- [ ] Sincronizar pedidos e motoboys por API.
- [ ] Abrir painel por SSO emitido pela API.
- [ ] Consumir mapa, localização e eventos por API.
- [ ] Receber webhooks e atualizar pedidos localmente.
- [ ] Manter apenas IDs externos e `routing_provider` em `orders`.
- [ ] Remover imports e conexões diretas ao Roteirizador.

### Serviços auxiliares

- [ ] Configurar Mercado Pago diretamente no Roteirizador.
- [ ] Remover leitura de `platform_settings` do ClicaDelivery.
- [ ] Abstrair WhatsApp; autônomos usam provedor próprio e integrações podem receber evento.
- [ ] Separar backup, cron, logs e monitoramento.

### Qualidade e publicação

- [ ] Atualizar OpenAPI com todos os endpoints e webhooks.
- [ ] Criar testes de contrato, isolamento, concorrência e idempotência.
- [ ] Testar SSO, evidências, cobrança e webhooks.
- [ ] Testar com consumidor fictício independente.
- [ ] Testar empresa ClicaDelivery com recurso ativo, sem recurso, expirado e removido por exceção individual.
- [ ] Executar homologação paralela antes de remover a pasta legada.

## Decisões preservadas da documentação existente

- `orders`, usuários, motoboys e histórico comercial continuam pertencendo ao ClicaDelivery.
- O direito de uso das empresas integradas é decidido pelo plano efetivo do ClicaDelivery; o Roteirizador apenas recebe esse direito pela integração autenticada.
- Planos próprios do Roteirizador continuam valendo para autônomos e consumidores externos da API.
- Rotas, paradas, geocodificação, geometria, localização logística e eventos pertencem ao Roteirizador.
- ClicaDelivery mantém `routing_provider`, `external_route_id`, `external_route_stop_id` e `route_sequence` como referências.
- API Key nunca é enviada ao navegador.
- Operações de escrita utilizam `Idempotency-Key`.
- Fora do ambiente local, toda comunicação utiliza HTTPS.
- Webhooks devem ser verificáveis, idempotentes e repetíveis.

## Diário

### 09/12/2026 — acompanhamento público independente

- Criada a migration aditiva `20261209_007_route_tracking_links.sql` para links públicos de acompanhamento de rotas.
- O token é aleatório e armazenado somente como hash; ele não é API key e não cria conexão com o ClicaDelivery.
- O acompanhamento exibe andamento e localização recente somente enquanto a rota estiver planejada ou em execução. Rotas concluídas ou canceladas deixam de ser acessíveis pelo link.
- A devolução futura do link ao ClicaDelivery ou a outro consumidor será feita pela API HTTP e, para atualizações, por webhooks assinados.

### 29/09/2026 — preparação da extração

- A instalação operacional foi movida para `C:\xampp82\htdocs\roteirizador`.
- Nenhum arquivo foi removido do ClicaDelivery.
- Criadas configuração de versão, exemplo de ambiente e documentação de retomada próprias.
- Mantida compatibilidade temporária com a instalação interna.

### 29/09/2026 — API administrativa de transição

- Criada a migration `20260929_001_api_provisioning_sso_webhooks.sql`; ela adiciona a permissão explícita de provisionamento, identidades externas e a estrutura de outbox.
- Adicionados endpoints autenticados para provisionar contas/gestores/entregadores e emitir SSO descartável.
- Nenhuma conexão, sessão ou import do ClicaDelivery foi adicionada.
