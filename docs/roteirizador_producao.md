# Checklist de produção do Roteirizador

## Publicação em cPanel

1. Selecione PHP 8.1 ou superior, com `pdo_mysql`, `curl`, `openssl`, `fileinfo`, `mbstring` e `zip` habilitados.
2. Crie um banco MySQL e um usuário exclusivos do Roteirizador; não reutilize o banco ou usuário de outro produto.
3. No phpMyAdmin, importe primeiro `database/schema.sql` e depois as migrations, nesta ordem: `20260929_001_api_provisioning_sso_webhooks.sql`, `20260930_002_billing_invitation_plan.sql`, `20261001_003_account_profile_address.sql`, `20261005_004_evolution_settings.sql`, `20261202_005_company_route_coordinates.sql`, `20261207_006_route_defaults.sql` e `20261209_007_route_tracking_links.sql`. Para integrações genéricas, importe `20261211_008_generic_integration_connections.sql`; se ela falhar por incompatibilidade de chave estrangeira em uma base antiga, importe `20261211_009_generic_integration_connections_compat.sql` no lugar dela.
   Em uma base que já recebeu os arquivos com os nomes antigos, não os reimporte: a numeração foi acrescentada somente para orientar novas instalações.
4. Envie os arquivos para `public_html/roteirizador` (ou ajuste `APP_URL` se usar outro caminho), incluindo o `.htaccess`. Crie `.env` a partir de `.env.example`, com `APP_ENV=production`, `APP_DEBUG=false`, URL HTTPS e as credenciais do banco.
5. Dê permissão de escrita somente ao usuário PHP em `storage/evidence` e `storage/migration-backups`; mantenha `storage`, `config`, `database`, `includes` e `tools` bloqueados pelo `.htaccess`.
6. Configure o cron do cPanel a cada minuto: `/usr/local/bin/php /home/USUARIO/public_html/roteirizador/cron/notifications_retry.php`.
7. Após publicar, execute `tools/diagnose.php` pelo terminal do cPanel e verifique `https://seu-dominio/roteirizador/api/v1/health.php`.
8. Caso integre a outro produto, entregue o guia único `docs/guia_integracao_parceiros.md` e o OpenAPI; não conceda acesso SQL entre os produtos.
9. Para rastreamento, publique também `manifest.webmanifest`, `service-worker.js` e `assets/location-tracking.js`; o site precisa usar HTTPS para o navegador permitir PWA e geolocalização.
10. Para uma base nova, também está disponível o arquivo único `database/roteirizador_cpanel_instalacao_20261124.sql`, que reúne o schema e todas as migrations na ordem correta.

## Infraestrutura

- Usar HTTPS e manter `APP_DEBUG=false`.
- Criar banco próprio e usuário SQL com acesso apenas ao banco do Roteirizador.
- Preencher `ROTEIRIZADOR_DB_HOST`, `ROTEIRIZADOR_DB_NAME`, `ROTEIRIZADOR_DB_USER` e `ROTEIRIZADOR_DB_PASS` no `.env`.
- Importar `roteirizador/database/schema.sql` em instalação nova.
- Em base antiga, aplique somente as migrations que ainda não foram aplicadas; `clicadelivery_integration.sql` não faz parte da instalação independente.
- Aplicar `billing.sql` e `api_events.sql` em instalações anteriores aos planos e eventos públicos da API.
- Aplicar `security_operations.sql` em instalações anteriores à proteção de login e aos eventos operacionais.
- Configure `ROTEIRIZADOR_MP_ACCESS_TOKEN` no `.env` para habilitar checkout pago do Mercado Pago.
- Garantir escrita do PHP somente em `roteirizador/storage/evidence`; o acesso HTTP direto à pasta deve permanecer bloqueado.

## Rotinas

- Agendar `php roteirizador/cron/notifications_retry.php` a cada minuto.
- Rodar `php tests/run_all.php` após cada publicação.
- Monitorar `GET api/v1/health.php`; qualquer HTTP 503 deve gerar alerta.
- Executar `php roteirizador/tools/diagnose.php` periodicamente para validar banco, tabelas, armazenamento e extensões.
- Monitorar eventos `error` e `critical` em `system_events`; falhas 5xx da API possuem `request_id` para correlação.
- Validar com `php roteirizador/tools/backup.php --check` e agendar diariamente `php roteirizador/tools/backup.php --output=/diretorio/fora-do-site`.
- A rotina exporta somente o banco do Roteirizador, compacta, inclui evidências e gera manifesto com SHA-256. Copie o resultado para outro servidor.
- Manter, conforme capacidade e LGPD, ao menos 7 cópias diárias, 4 semanais e 6 mensais.

## Segurança operacional

- Criar uma API Key por integração e revogar chaves não utilizadas.
- Nunca registrar a chave completa em logs, chamados ou capturas de tela.
- Manter limite por minuto compatível com o volume do cliente.
- Revisar periodicamente contas, usuários, entregadores e integrações bloqueadas.
- Definir retenção para localização, evidências e dados pessoais antes da produção, conforme a política de privacidade/LGPD da operação.
- Confirmar o bloqueio de login por 15 minutos após cinco falhas na mesma combinação de usuário/IP.
- Importar `roteirizador/openapi.yaml` em um validador OpenAPI e publicar a mesma versão entregue aos clientes.

## Recuperação de desastre

1. Coloque o sistema em manutenção e preserve o banco atual antes de restaurar.
2. Confira os SHA-256 registrados no `manifest.json`.
3. Descompacte `roteirizador.sql.gz`.
4. Restaure o Roteirizador com um usuário administrativo temporário do MySQL.
5. Extraia `evidence.zip` em `roteirizador/storage/evidence`, preservando as subpastas.
6. Reaplique permissões: o PHP escreve em `storage`, mas o servidor web nunca serve os arquivos diretamente.
7. Execute `php roteirizador/tools/diagnose.php` e `php tests/run_all.php`.
8. Teste login, consulta de rota e download autenticado de evidência antes de retirar a manutenção.

Faça um ensaio de restauração em banco separado antes da produção e depois ao menos trimestralmente. Backup que nunca foi restaurado deve ser tratado como não validado.

## Teste de aceite

1. Entrar como gestor, criar uma entrega fictícia e montar uma rota.
2. Confirmar que a entrega reservada desaparece de outras seleções.
3. Editar a rota antes do início, remover uma entrega e confirmar que ela volta a ficar disponível.
4. Entrar como entregador e confirmar que apenas as rotas atribuídas aparecem.
5. Iniciar rota, iniciar parada e conferir o registro do aviso ao cliente.
6. Finalizar uma entrega e conferir que o novo link do Google Maps contém somente as paradas restantes.
7. Registrar uma falha com observação e evidência; abrir a evidência como gestor e como entregador atribuído.
8. Validar importação XML e uma integração usando API Key temporária.
9. Entrar como administrador do Roteirizador, criar um plano de cada público e gerar um convite de API.
10. Criar uma conta pelo convite, confirmar o teste grátis, gerar/revogar uma chave e abrir a documentação privada.
11. Em homologação do Mercado Pago, concluir um pagamento e confirmar a ativação pelo retorno e pelo webhook.
