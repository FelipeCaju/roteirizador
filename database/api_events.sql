-- Aplicar somente em instalações anteriores aos eventos feitos pela API pública.
ALTER TABLE route_events
  ADD COLUMN api_client_id BIGINT UNSIGNED NULL AFTER actor_user_id,
  ADD CONSTRAINT fk_events_api_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id);
