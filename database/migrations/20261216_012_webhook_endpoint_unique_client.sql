-- Garante uma única inscrição de webhook por API key consumidora.
-- Importar depois de 20261216_011_delivery_tracking_webhooks.sql.
ALTER TABLE webhook_endpoints
  ADD UNIQUE KEY IF NOT EXISTS uq_webhook_endpoint_client (api_client_id);
