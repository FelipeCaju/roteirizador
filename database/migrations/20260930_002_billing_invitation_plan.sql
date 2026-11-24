-- Migration 002. Roteirizador 1.6.0 / build 20260930.1
-- Importe após as migrations de 20260929.
-- Vincula cada novo convite ao plano escolhido pelo administrador.
ALTER TABLE billing_invitations
  ADD COLUMN IF NOT EXISTS plan_id BIGINT UNSIGNED NULL AFTER audience,
  ADD KEY IF NOT EXISTS idx_billing_invitation_plan (plan_id);

-- A integridade do plano é validada pela aplicação nesta migration incremental.
-- O schema completo de novas instalações inclui a chave estrangeira.
