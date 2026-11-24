-- Migration 003. Roteirizador 1.13.0 / build 20261001.3
-- Importe após 20260930_002_billing_invitation_plan.sql.
-- Armazena o endereço operacional da conta sem depender de outros produtos.
CREATE TABLE IF NOT EXISTS account_addresses (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  postal_code VARCHAR(8) NULL,
  street VARCHAR(180) NULL,
  number VARCHAR(30) NULL,
  complement VARCHAR(120) NULL,
  district VARCHAR(120) NULL,
  city VARCHAR(120) NULL,
  state CHAR(2) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_account_addresses_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
