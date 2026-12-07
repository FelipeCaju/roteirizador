-- Migration 006. Roteirizador 1.23.0 / build 20261207.1
-- Importe após 20261202_005_company_route_coordinates.sql.
-- Armazena os padrões de origem e destino de cada empresa.
CREATE TABLE IF NOT EXISTS account_route_defaults (
  account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  origin_mode ENUM('company','custom') NULL,
  origin_label VARCHAR(180) NULL,
  origin_address TEXT NULL,
  origin_fields_json TEXT NULL,
  destination_mode ENUM('last_stop','return_to_origin','custom') NULL,
  destination_label VARCHAR(180) NULL,
  destination_address TEXT NULL,
  destination_fields_json TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_account_route_defaults_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
