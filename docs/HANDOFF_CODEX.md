# Retomada da separação do Roteirizador

Atualizado em 05/10/2026.

## Objetivo

Transformar o Roteirizador em um projeto autônomo, utilizável pelo ClicaDelivery e por outros sistemas exclusivamente por API HTTP e webhooks assinados. Nenhum projeto poderá incluir arquivos PHP, compartilhar sessão ou acessar diretamente o banco do outro.

## Estado desta etapa

- A instalação operacional atual está em `C:\xampp82\htdocs\roteirizador`.
- A cópia anterior em `C:\xampp\htdocs\roteirizador` foi preservada em backup antes da remoção do XAMPP antigo.
- O Roteirizador passou a possuir `config/version.php` próprio.
- O carregador procura primeiro o `.env` do próprio Roteirizador e mantém fallback temporário para o `.env` pai apenas na instalação legada.
- Foi criado `.env.example` próprio, sem segredos.
- A correção do relatório por entregador está incluída na cópia.
- Versão desta preparação: `1.1.0`, build `20260929.2`.

## Regra de transição

Não remover a pasta interna nem o banco atual até que os testes de integração ponta a ponta sejam aprovados. Toda substituição deve ocorrer por etapas e possuir rollback simples por configuração.

## Regra comercial obrigatória do ClicaDelivery

- O vínculo do ClicaDelivery com o Roteirizador é um recurso pago do plano da empresa.
- Apenas empresas cujo plano efetivo no ClicaDelivery inclua explicitamente o Roteirizador podem ver o acesso, provisionar conta, sincronizar pedidos ou entregadores, emitir SSO e consultar rotas.
- A validação deve ocorrer no menu e novamente no servidor; ocultar o link não é autorização suficiente.
- Motoboys só podem abrir o Roteirizador quando estiverem vinculados a uma empresa com o recurso ativo.
- Cancelamento, expiração ou remoção do recurso deve bloquear novos acessos e sincronizações sem apagar histórico de rotas.
- O Roteirizador deve receber do ClicaDelivery uma autorização/entitlement pela API e nunca consultar o banco ou o plano interno do ClicaDelivery.
- Contas autônomas e clientes externos da API continuam usando os planos próprios do Roteirizador.

## Acoplamentos que ainda precisam ser eliminados

1. `includes/clicadelivery.php` abre o banco do ClicaDelivery e atualiza pedidos.
2. Páginas do ClicaDelivery abrem o banco do Roteirizador para provisionar contas, usuários, entregadores, entregas e SSO.
3. `includes/billing_mp.php` lê o Access Token do Mercado Pago no ClicaDelivery.
4. `includes/notifications.php` usa o banco e o helper de WhatsApp do ClicaDelivery.
5. `tools/backup.php` inclui os dois bancos.
6. O SSO de gestor e entregador depende da tabela compartilhada `sso_tokens`.
7. URLs e documentação ainda assumem `/clicadelivery/roteirizador`.

## Próxima fase recomendada

1. Abrir `C:\xampp82\htdocs\roteirizador` como projeto no Codex.
2. Conferir este arquivo e `docs/SEPARACAO_CLICADELIVERY.md`.
3. Inicializar o repositório Git somente quando solicitado pelo usuário ou depois que a URL do GitHub for informada.
4. Tornar a cópia independente executável em `http://localhost/roteirizador`.
5. Criar migrations incrementais para credenciais de consumidores, SSO por API e outbox de webhooks.
6. Implementar primeiro os endpoints administrativos de provisionamento e SSO.
7. Depois implementar webhooks e substituir `includes/clicadelivery.php`.
8. Por último alterar o ClicaDelivery para consumir exclusivamente a API.
9. Antes de remover o módulo legado, validar o gate de plano no menu, endpoints, sincronização automática e acesso do motoboy.

## Critério de conclusão

Execute buscas por referências cruzadas. A separação só estará concluída quando nenhum arquivo importar código ou credenciais do outro projeto e quando o Roteirizador passar nos testes usando um consumidor fictício que não seja o ClicaDelivery.
