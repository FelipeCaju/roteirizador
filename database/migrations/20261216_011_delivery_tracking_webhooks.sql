-- Webhooks por consumidor e links públicos individuais de entrega integrada.
-- Importar após 001, 007 e 009.
ALTER TABLE webhook_endpoints
  ADD COLUMN IF NOT EXISTS api_client_id BIGINT UNSIGNED NULL AFTER account_id,
  ADD COLUMN IF NOT EXISTS secret_ciphertext LONGTEXT NULL AFTER secret_hash,
  ADD KEY IF NOT EXISTS idx_webhook_endpoints_client (api_client_id,status);

CREATE TABLE IF NOT EXISTS delivery_tracking_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  delivery_id BIGINT UNSIGNED NOT NULL,
  route_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  status ENUM('active','revoked','expired') NOT NULL DEFAULT 'active',
  last_accessed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_delivery_tracking_delivery_route (delivery_id,route_id),
  UNIQUE KEY uq_delivery_tracking_token (token_hash),
  KEY idx_delivery_tracking_lookup (token_hash,status),
  KEY idx_delivery_tracking_route (route_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
