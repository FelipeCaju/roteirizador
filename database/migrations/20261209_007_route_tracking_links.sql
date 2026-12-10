-- Acompanhamento público de rota por link seguro.
-- Importar uma única vez, depois das migrations 001 a 006.
-- Não altera tabelas existentes e não expõe tokens em texto puro.

CREATE TABLE IF NOT EXISTS route_tracking_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  route_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  status ENUM('active','revoked','expired') NOT NULL DEFAULT 'active',
  expires_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  revoked_at DATETIME NULL,
  last_accessed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_route_tracking_route (route_id),
  UNIQUE KEY uq_route_tracking_token (token_hash),
  KEY idx_route_tracking_lookup (token_hash, status, expires_at),
  KEY idx_route_tracking_account (account_id, status),
  CONSTRAINT fk_route_tracking_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_route_tracking_route FOREIGN KEY (route_id) REFERENCES routes(id),
  CONSTRAINT fk_route_tracking_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
