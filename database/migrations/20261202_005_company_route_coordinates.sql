-- Migration 005. Roteirizador 1.21.0 / build 20261202.4
-- Importe após 20261005_004_evolution_settings.sql.
-- Coordenadas verificadas por empresa, usadas como origem/destino de retorno das rotas.
ALTER TABLE account_addresses
  ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL AFTER state,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL AFTER latitude,
  ADD COLUMN IF NOT EXISTS coordinates_source VARCHAR(40) NULL AFTER longitude,
  ADD COLUMN IF NOT EXISTS coordinates_verified_at DATETIME NULL AFTER coordinates_source;
