-- Rótulo humano da origem informado pelo consumidor da API.
-- Importar depois de 20261211_009_generic_integration_connections_compat.sql.
ALTER TABLE deliveries
  ADD COLUMN IF NOT EXISTS source_label VARCHAR(160) NULL AFTER source_api_client_id;
