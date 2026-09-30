ALTER TABLE orders ADD COLUMN IF NOT EXISTS routing_provider VARCHAR(40) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS external_route_id VARCHAR(100) NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS external_route_stop_id VARCHAR(100) NULL;
ALTER TABLE orders ADD INDEX IF NOT EXISTS idx_orders_external_route (routing_provider, external_route_id);
