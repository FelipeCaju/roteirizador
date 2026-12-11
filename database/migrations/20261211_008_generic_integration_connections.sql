-- Integrações genéricas: separa a conta de origem da conta operacional.
-- Importar depois da migration 007.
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
  KEY idx_integration_connection_operational (operational_account_id, status),
  CONSTRAINT fk_integration_connection_source FOREIGN KEY (source_account_id) REFERENCES accounts(id),
  CONSTRAINT fk_integration_connection_operational FOREIGN KEY (operational_account_id) REFERENCES accounts(id),
  CONSTRAINT fk_integration_connection_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_integration_connection_revoker FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE deliveries
  ADD COLUMN IF NOT EXISTS source_account_id BIGINT UNSIGNED NULL AFTER account_id,
  ADD COLUMN IF NOT EXISTS source_api_client_id BIGINT UNSIGNED NULL AFTER source_account_id,
  ADD COLUMN IF NOT EXISTS integration_connection_id BIGINT UNSIGNED NULL AFTER source_api_client_id,
  ADD KEY IF NOT EXISTS idx_deliveries_source_client (source_api_client_id, external_id),
  ADD CONSTRAINT fk_deliveries_source_account FOREIGN KEY (source_account_id) REFERENCES accounts(id),
  ADD CONSTRAINT fk_deliveries_source_client FOREIGN KEY (source_api_client_id) REFERENCES api_clients(id),
  ADD CONSTRAINT fk_deliveries_connection FOREIGN KEY (integration_connection_id) REFERENCES integration_connections(id);
