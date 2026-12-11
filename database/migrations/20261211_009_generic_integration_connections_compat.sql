-- Correção de compatibilidade para bases antigas em que a migration 008 falha
-- ao criar FKs por diferença histórica de tipo entre IDs.
-- Importe esta migration depois da 007 se a 008 falhou. Não altere a 008.
-- A integridade é validada pela API; esta tabela não impõe FKs incompatíveis.

CREATE TABLE IF NOT EXISTS integration_connections (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  source_account_id BIGINT UNSIGNED NOT NULL,
  operational_account_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  status ENUM('active','revoked') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NULL,
  revoked_by BIGINT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_integration_connection (source_account_id, operational_account_id),
  KEY idx_integration_connection_operational (operational_account_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE deliveries
  ADD COLUMN IF NOT EXISTS source_account_id BIGINT UNSIGNED NULL AFTER account_id,
  ADD COLUMN IF NOT EXISTS source_api_client_id BIGINT UNSIGNED NULL AFTER source_account_id,
  ADD COLUMN IF NOT EXISTS integration_connection_id BIGINT UNSIGNED NULL AFTER source_api_client_id,
  ADD KEY IF NOT EXISTS idx_deliveries_source_client (source_api_client_id, external_id);
