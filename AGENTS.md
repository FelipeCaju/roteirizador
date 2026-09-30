# Regras do repositório Roteirizador

## Continuidade da separação

- Leia `docs/HANDOFF_CODEX.md` e `docs/SEPARACAO_CLICADELIVERY.md` antes de alterar integrações.
- O objetivo é manter o Roteirizador independente do ClicaDelivery. Não crie imports de arquivos, sessões ou conexões ao banco de outro projeto.
- Integrações entre produtos devem usar API HTTP autenticada e webhooks assinados.
- Durante a transição, preserve compatibilidade e rollback até os testes ponta a ponta serem aprovados.

## Versionamento visível

- Toda mudança funcional, correção ou publicação deve atualizar `config/version.php`.
- O build segue `AAAAMMDD.N`, incrementando `N` a cada entrega no mesmo dia.
- Correção incrementa PATCH, funcionalidade compatível incrementa MINOR e mudança incompatível incrementa MAJOR.

## Banco de dados

- Toda mudança de schema ou dado obrigatório deve gerar um SQL novo em `database/migrations/AAAAMMDD_descricao.sql`.
- Migrations devem ser incrementais e idempotentes quando a versão suportar a sintaxe.
- Nunca altere uma migration que possa ter sido aplicada; crie outra corretiva.
- As migrations devem estar prontas para importação pelo phpMyAdmin, sem depender de Terminal em produção.
- Valide toda migration no banco local e documente nome, efeito e ordem de importação.

## Segurança

- Nunca grave segredos no Git.
- API Keys devem ser armazenadas somente como hash quando não precisarem ser recuperadas.
- Toda consulta operacional deve respeitar `account_id`.
- Operações mutáveis devem ser autenticadas, autorizadas e idempotentes quando expostas por API.
- Arquivos de evidência não podem ser servidos diretamente pelo servidor web.
