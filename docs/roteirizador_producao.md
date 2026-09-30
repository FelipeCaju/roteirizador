# Checklist de produção do Roteirizador

## Infraestrutura

- Usar HTTPS e manter `APP_DEBUG=false`.
- Criar banco próprio e usuário SQL com acesso apenas ao banco do Roteirizador.
- Preencher `ROTEIRIZADOR_DB_HOST`, `ROTEIRIZADOR_DB_NAME`, `ROTEIRIZADOR_DB_USER` e `ROTEIRIZADOR_DB_PASS` no `.env`.
- Importar `roteirizador/database/schema.sql` em instalação nova.
- Em base antiga, aplicar `clicadelivery_integration.sql` no banco do ClicaDelivery e `notification_retry.sql` no banco do Roteirizador, quando aplicável.
- Aplicar `billing.sql` e `api_events.sql` em instalações anteriores aos planos e eventos públicos da API.
- Aplicar `security_operations.sql` em instalações anteriores à proteção de login e aos eventos operacionais.
- Configurar o Access Token global do Mercado Pago no painel do ClicaDelivery; sem ele o administrador pode montar planos e liberar cortesias, mas o checkout pago permanece indisponível.
- Garantir escrita do PHP somente em `roteirizador/storage/evidence`; o acesso HTTP direto à pasta deve permanecer bloqueado.

## Rotinas

- Agendar `php roteirizador/cron/notifications_retry.php` a cada minuto.
- Rodar `php tests/run_all.php` após cada publicação.
- Monitorar `GET api/v1/health.php`; qualquer HTTP 503 deve gerar alerta.
- Executar `php roteirizador/tools/diagnose.php` periodicamente para validar banco, tabelas, armazenamento e extensões.
- Monitorar eventos `error` e `critical` em `system_events`; falhas 5xx da API possuem `request_id` para correlação.
- Validar com `php roteirizador/tools/backup.php --check` e agendar diariamente `php roteirizador/tools/backup.php --output=/diretorio/fora-do-site`.
- A rotina exporta os dois bancos, compacta, inclui evidências e gera manifesto com SHA-256. Copiar o resultado para outro servidor.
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
3. Descompacte `clicadelivery.sql.gz` e `roteirizador.sql.gz`.
4. Restaure primeiro o ClicaDelivery e depois o Roteirizador com um usuário administrativo temporário do MySQL.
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
