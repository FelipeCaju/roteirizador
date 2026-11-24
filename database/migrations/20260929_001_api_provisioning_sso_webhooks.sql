-- Migration 001. Roteirizador 1.2.0 / build 20260929.3
-- Importe após database/schema.sql. Esta migration é idempotente em MySQL 8.0.29+.
-- Efeito: permite credenciais de provisionamento, mapeia identidades externas,
-- cria tokens SSO emitidos por API e prepara a outbox transacional de webhooks.

ALTER TABLE api_clients
  ADD COLUMN IF NOT EXISTS can_provision TINYINT(1) NOT NULL DEFAULT 0 AFTER rate_limit_per_minute;

CREATE TABLE IF NOT EXISTS integration_subjects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(40) NOT NULL,
  subject_type ENUM('manager','courier') NOT NULL,
  external_subject_id VARCHAR(100) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  courier_id BIGINT UNSIGNED NULL,
  metadata_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_integration_subject (account_id,provider,subject_type,external_subject_id),
  KEY idx_integration_subject_user (user_id),
  KEY idx_integration_subject_courier (courier_id),
  CONSTRAINT fk_integration_subject_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_integration_subject_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_integration_subject_courier FOREIGN KEY (courier_id) REFERENCES couriers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_endpoints (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  url VARCHAR(2048) NOT NULL,
  secret_hash CHAR(64) NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  event_types_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_webhook_endpoints_account (account_id,status),
  CONSTRAINT fk_webhook_endpoints_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  webhook_endpoint_id BIGINT UNSIGNED NOT NULL,
  event_id CHAR(36) NOT NULL,
  event_type VARCHAR(100) NOT NULL,
  payload_json LONGTEXT NOT NULL,
  status ENUM('pending','processing','delivered','failed') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delivered_at DATETIME NULL,
  last_error VARCHAR(2000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_webhook_outbox_event_endpoint (webhook_endpoint_id,event_id),
  KEY idx_webhook_outbox_dispatch (status,next_attempt_at),
  CONSTRAINT fk_webhook_outbox_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_webhook_outbox_endpoint FOREIGN KEY (webhook_endpoint_id) REFERENCES webhook_endpoints(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
