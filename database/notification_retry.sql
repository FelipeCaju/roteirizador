-- Aplicar somente em instalações criadas antes da fila de retentativas.
ALTER TABLE delivery_notifications
  ADD COLUMN attempts INT UNSIGNED NOT NULL DEFAULT 0 AFTER status,
  ADD COLUMN max_attempts INT UNSIGNED NOT NULL DEFAULT 5 AFTER attempts,
  ADD COLUMN next_retry_at DATETIME NULL AFTER max_attempts,
  ADD INDEX idx_delivery_notifications_retry (status, next_retry_at);
