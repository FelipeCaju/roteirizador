# Estado atual do Roteirizador

Atualizado em 24/08/2026. Este é o documento operacional de referência. As análises anteriores são histórico e não definem qual módulo está ativo.

## Arquitetura vigente

- O Roteirizador fica em `/roteirizador`, com banco próprio (`roteirizador_dev`), autenticação, contas e perfis isolados.
- Empresas ClicaDelivery entram por SSO. Pedidos elegíveis são sincronizados automaticamente e gerentes da mesma empresa enxergam a mesma fila.
- Autônomos usam somente o Roteirizador e cadastram endereços manualmente ou importam XML.
- Clientes externos usam a API v1 após convite, cadastro e ativação de plano.
- O roteirizador antigo (`delivery_routes`/`delivery_route_stops`) está desativado para novas rotas. `ENABLE_LEGACY_ROUTER=1` só deve ser usado temporariamente para concluir operação antiga.

## Fluxo entregue

1. Entregas entram por ClicaDelivery, cadastro manual, XML ou API.
2. Uma entrega reservada deixa de aparecer para outra rota/gerente.
3. Gestor/autônomo escolhe entregas, entregador, origem, destino e data.
4. A rota é calculada sobre vias, exibida no mapa e confirmada.
5. Rotas futuras são visíveis ao entregador, mas só iniciam na data programada.
6. Antes da saída, toda a rota pode ser editada; entrega removida volta imediatamente à fila.
7. Rota planejada pode ser cancelada e libera todas as entregas.
8. Depois da saída, o planejamento é bloqueado. Em contingência, gestor/autônomo pode trocar o entregador entre paradas, retirar uma parada pendente ou interromper a rota; resultados registrados são preservados e paradas liberadas voltam à fila.
9. O entregador registra entrega ou falha, observação obrigatória na falha e evidência opcional.
10. Ao iniciar uma entrega, o WhatsApp do cliente entra na fila quando houver telefone.
11. O Google Maps recebe somente as paradas restantes.
12. A localização do entregador pode ser compartilhada durante a execução.

## Gestão e visualização

- **Olho de Deus:** consome o novo Roteirizador; mostra vias, paradas, progresso e última posição. Atualiza em 15 segundos sem recarregar.
- **Relatórios:** período, rotas, resultados, distância, tempo e consolidado por entregador.
- **Correção geográfica:** entrega não iniciada permite mover o marcador; a coordenada será usada no próximo cálculo.
- **Planos:** administrador define preço, gratuidade, duração, limites e público.
- **Origem da distribuição:** o ClicaDelivery identifica pedido livre, atribuição manual e pedido pertencente ao Roteirizador. A tela antiga não pode sobrescrever o entregador de um pedido roteirizado.

## Mapas em produção

Configuração opcional no `.env`:

```dotenv
ROTEIRIZADOR_OSRM_URLS=https://seu-osrm.exemplo
ROTEIRIZADOR_PHOTON_URL=https://seu-photon.exemplo
ROTEIRIZADOR_BRASILAPI_URL=https://brasilapi.com.br
ROTEIRIZADOR_HTTP_USER_AGENT=ClicaDelivery-Roteirizador/1.0 contato@seudominio.com
```

Servidores públicos padrão servem para desenvolvimento/contingência, não para SLA comercial. Em produção, use instância própria/contratada com monitoramento e redundância.

## Segurança e manutenção

- Mutações usam POST, CSRF, perfil e `account_id` no servidor.
- SSO tem token único/expirável; API guarda chave por hash e limita requisições.
- Evidências são validadas e baixadas por endpoint autenticado.
- Debugs, testes manuais expostos, patches soltos e guard alternativo foram removidos.
- Estrutura é versionada em `roteirizador/database`; requisições não devem alterar tabelas.
- Migrações do banco principal ficam em `database/migrations` e são aplicadas exclusivamente por `php tools/migrate.php`.
- Nenhuma requisição web que usa a conexão oficial pode alterar o schema: `config/database.php` neutraliza DDL e registra `DB_DDL_BLOCKED`. O núcleo do Roteirizador, autenticação do motoboy, localização, fila e gestão de pedidos já nem contêm DDL. O auditor impede regressões. Permanecem instruções históricas inertes em 206 arquivos/1.008 ocorrências, que devem apenas diminuir e cuja remoção textual exige homologação módulo a módulo.
- O cookie persistente do motoboy usa segredo aleatório, armazenamento por SHA-256, expiração e rotação; o formato previsível antigo foi invalidado.
- APIs novas e endpoints de localização usam `ok`, `data` e erro estruturado com `code`/`message`; campos planos compatíveis são mantidos durante a transição das telas antigas.

## Aceite externo restante

- celulares físicos e navegadores reais;
- carga/concorrência em volume real;
- Mercado Pago em produção;
- WhatsApp, Google Maps e geolocalização em aparelhos reais.

## Instalação em outra máquina

Siga `setup/local_clone/README.md`. Após importar os bancos, execute `C:\xampp82\php\php.exe tests\run_all.php` na raiz.
