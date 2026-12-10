-- Pacote de instalação nova para cPanel - Roteirizador 1.19.2 / build 20261124.2
-- Importe este arquivo uma única vez em um banco MySQL vazio pelo phpMyAdmin.
-- Ele reúne database/schema.sql e as migrations 001 a 004 na ordem correta.

SET NAMES utf8mb4;
SET time_zone = '-03:00';

CREATE TABLE IF NOT EXISTS accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  type ENUM('autonomous','company','integration') NOT NULL,
  document VARCHAR(30) NULL,
  phone VARCHAR(30) NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_accounts_type_status (type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('platform_admin','manager','courier','autonomous') NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_account_role (account_id, role, status),
  CONSTRAINT fk_users_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS couriers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  external_id VARCHAR(100) NULL,
  name VARCHAR(160) NOT NULL,
  phone VARCHAR(30) NULL,
  vehicle_type VARCHAR(40) NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_couriers_external (account_id, external_id),
  UNIQUE KEY uq_couriers_user (user_id),
  KEY idx_couriers_account_status (account_id, status),
  CONSTRAINT fk_couriers_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_couriers_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS system_settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_system_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS api_clients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  api_key_prefix VARCHAR(16) NOT NULL,
  api_key_hash CHAR(64) NOT NULL,
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  rate_limit_per_minute INT UNSIGNED NOT NULL DEFAULT 60,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_api_key_hash (api_key_hash),
  KEY idx_api_clients_account (account_id, status),
  CONSTRAINT fk_api_clients_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client_apps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  external_app_id VARCHAR(80) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_client_apps_client (api_client_id),
  CONSTRAINT fk_client_apps_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_rate_limits (
  api_client_id BIGINT UNSIGNED NOT NULL,
  window_started_at DATETIME NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (api_client_id),
  CONSTRAINT fk_api_rate_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_integrations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  provider VARCHAR(40) NOT NULL,
  external_account_id VARCHAR(100) NOT NULL,
  metadata_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_account_integration (provider, external_account_id),
  KEY idx_account_integrations_account (account_id),
  CONSTRAINT fk_account_integrations_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sso_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  redirect_path VARCHAR(500) NOT NULL DEFAULT 'dashboard.php',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sso_token_hash (token_hash),
  KEY idx_sso_tokens_expiry (expires_at, used_at),
  CONSTRAINT fk_sso_tokens_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deliveries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  external_id VARCHAR(100) NULL,
  source ENUM('manual','xml','clicadelivery','api') NOT NULL DEFAULT 'manual',
  recipient_name VARCHAR(160) NULL,
  recipient_phone VARCHAR(30) NULL,
  postal_code VARCHAR(12) NULL,
  street VARCHAR(190) NULL,
  number VARCHAR(30) NULL,
  complement VARCHAR(120) NULL,
  district VARCHAR(120) NULL,
  city VARCHAR(120) NULL,
  state CHAR(2) NULL,
  address_text TEXT NULL,
  reference_note VARCHAR(255) NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  geocode_status ENUM('pending','found','not_found','manual') NOT NULL DEFAULT 'pending',
  status ENUM('draft','ready','routed','in_progress','delivered','not_delivered','cancelled') NOT NULL DEFAULT 'draft',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_deliveries_external (account_id, external_id),
  KEY idx_deliveries_account_status (account_id, status),
  KEY idx_deliveries_postal_code (postal_code),
  CONSTRAINT fk_deliveries_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_deliveries_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS route_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  api_client_id BIGINT UNSIGNED NULL,
  external_reference VARCHAR(120) NULL,
  status ENUM('draft','processing','previewed','confirmed','failed','cancelled') NOT NULL DEFAULT 'draft',
  scheduled_for DATE NOT NULL,
  origin_label VARCHAR(180) NULL,
  origin_address TEXT NULL,
  origin_lat DECIMAL(10,7) NULL,
  origin_lng DECIMAL(10,7) NULL,
  destination_mode ENUM('last_stop','return_to_origin','custom') NOT NULL DEFAULT 'last_stop',
  destination_label VARCHAR(180) NULL,
  destination_address TEXT NULL,
  destination_lat DECIMAL(10,7) NULL,
  destination_lng DECIMAL(10,7) NULL,
  engine VARCHAR(40) NOT NULL DEFAULT 'osrm',
  total_distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_duration_min INT UNSIGNED NOT NULL DEFAULT 0,
  request_json LONGTEXT NULL,
  response_json LONGTEXT NULL,
  error_message TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  KEY idx_route_jobs_account_status (account_id, status),
  CONSTRAINT fk_route_jobs_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_route_jobs_api_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id),
  CONSTRAINT fk_route_jobs_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS route_job_deliveries (
  route_job_id BIGINT UNSIGNED NOT NULL,
  delivery_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (route_job_id, delivery_id),
  KEY idx_route_job_deliveries_delivery (delivery_id),
  CONSTRAINT fk_route_job_deliveries_job FOREIGN KEY (route_job_id) REFERENCES route_jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_route_job_deliveries_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS routes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_job_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  courier_id BIGINT UNSIGNED NULL,
  external_route_id VARCHAR(80) NOT NULL,
  status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  scheduled_for DATE NOT NULL,
  origin_lat DECIMAL(10,7) NULL,
  origin_lng DECIMAL(10,7) NULL,
  destination_mode ENUM('last_stop','return_to_origin','custom') NOT NULL DEFAULT 'last_stop',
  destination_lat DECIMAL(10,7) NULL,
  destination_lng DECIMAL(10,7) NULL,
  total_distance_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_duration_min INT UNSIGNED NOT NULL DEFAULT 0,
  stops_count INT UNSIGNED NOT NULL DEFAULT 0,
  geometry_json LONGTEXT NULL,
  navigation_url TEXT NULL,
  access_token_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  UNIQUE KEY uq_external_route (account_id, external_route_id),
  KEY idx_routes_account_status (account_id, status),
  KEY idx_routes_courier_status (courier_id, status),
  CONSTRAINT fk_routes_job FOREIGN KEY (route_job_id) REFERENCES route_jobs(id),
  CONSTRAINT fk_routes_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_routes_courier FOREIGN KEY (courier_id) REFERENCES couriers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS route_stops (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  delivery_id BIGINT UNSIGNED NOT NULL,
  external_stop_id VARCHAR(100) NOT NULL,
  sequence_no INT UNSIGNED NOT NULL,
  status ENUM('pending','in_progress','arrived','delivered','not_delivered','skipped','cancelled') NOT NULL DEFAULT 'pending',
  distance_from_prev_km DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_from_prev_min INT UNSIGNED NOT NULL DEFAULT 0,
  eta DATETIME NULL,
  started_at DATETIME NULL,
  arrived_at DATETIME NULL,
  delivered_at DATETIME NULL,
  failed_at DATETIME NULL,
  failure_reason VARCHAR(60) NULL,
  failure_observation TEXT NULL,
  outcome_lat DECIMAL(10,7) NULL,
  outcome_lng DECIMAL(10,7) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_external_stop (account_id, external_stop_id),
  UNIQUE KEY uq_route_sequence (route_id, sequence_no),
  KEY idx_route_stops_delivery (delivery_id),
  CONSTRAINT fk_route_stops_route FOREIGN KEY (route_id) REFERENCES routes(id),
  CONSTRAINT fk_route_stops_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_route_stops_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delivery_evidence (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  route_stop_id BIGINT UNSIGNED NOT NULL,
  uploaded_by BIGINT UNSIGNED NULL,
  original_name VARCHAR(255) NOT NULL,
  storage_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_evidence_stop (route_stop_id),
  CONSTRAINT fk_evidence_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_evidence_stop FOREIGN KEY (route_stop_id) REFERENCES route_stops(id),
  CONSTRAINT fk_evidence_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courier_locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  courier_id BIGINT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  accuracy_m DECIMAL(8,2) NULL,
  heading DECIMAL(8,2) NULL,
  speed_kmh DECIMAL(8,2) NULL,
  captured_at DATETIME NOT NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_courier_current (courier_id),
  KEY idx_courier_locations_account_received (account_id, received_at),
  CONSTRAINT fk_locations_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_locations_courier FOREIGN KEY (courier_id) REFERENCES couriers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS route_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  route_id BIGINT UNSIGNED NULL,
  route_stop_id BIGINT UNSIGNED NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  api_client_id BIGINT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  payload_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_route_events_route (route_id, created_at),
  KEY idx_route_events_account (account_id, created_at),
  CONSTRAINT fk_events_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_events_route FOREIGN KEY (route_id) REFERENCES routes(id),
  CONSTRAINT fk_events_stop FOREIGN KEY (route_stop_id) REFERENCES route_stops(id),
  CONSTRAINT fk_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id),
  CONSTRAINT fk_events_api_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delivery_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  route_id BIGINT UNSIGNED NOT NULL,
  route_stop_id BIGINT UNSIGNED NOT NULL,
  delivery_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('whatsapp','webhook') NOT NULL DEFAULT 'whatsapp',
  event_type VARCHAR(60) NOT NULL,
  recipient VARCHAR(40) NULL,
  message TEXT NOT NULL,
  status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts INT UNSIGNED NOT NULL DEFAULT 5,
  next_retry_at DATETIME NULL,
  provider_response TEXT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_delivery_notification_event (route_stop_id, event_type, channel),
  KEY idx_delivery_notifications_account_status (account_id, status),
  KEY idx_delivery_notifications_retry (status, next_retry_at),
  CONSTRAINT fk_notifications_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_notifications_route FOREIGN KEY (route_id) REFERENCES routes(id),
  CONSTRAINT fk_notifications_stop FOREIGN KEY (route_stop_id) REFERENCES route_stops(id),
  CONSTRAINT fk_notifications_delivery FOREIGN KEY (delivery_id) REFERENCES deliveries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS geocode_cache (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NULL,
  address_hash CHAR(64) NOT NULL,
  address_text TEXT NOT NULL,
  city_hint VARCHAR(160) NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  provider VARCHAR(40) NOT NULL,
  confidence DECIMAL(5,2) NULL,
  status ENUM('found','not_found','error') NOT NULL DEFAULT 'found',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_geocode_address (account_id, address_hash),
  CONSTRAINT fk_geocode_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS idempotency_keys (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_client_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL,
  request_hash CHAR(64) NOT NULL,
  response_status SMALLINT UNSIGNED NULL,
  response_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  UNIQUE KEY uq_idempotency_client_key (api_client_id, idempotency_key),
  KEY idx_idempotency_expiry (expires_at),
  CONSTRAINT fk_idempotency_client FOREIGN KEY (api_client_id) REFERENCES api_clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_plans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  audience ENUM('autonomous','company_addon','api') NOT NULL,
  description TEXT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_days INT UNSIGNED NOT NULL DEFAULT 30,
  trial_days INT UNSIGNED NOT NULL DEFAULT 0,
  max_deliveries_month INT UNSIGNED NULL,
  max_routes_month INT UNSIGNED NULL,
  api_requests_minute INT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_billing_plans_audience (audience,is_active,sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_subscriptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id BIGINT UNSIGNED NOT NULL,
  plan_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','trial','active','past_due','cancelled','expired') NOT NULL DEFAULT 'pending',
  price_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  trial_ends_at DATETIME NULL,
  ends_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_billing_subscriptions_account (account_id,status,ends_at),
  CONSTRAINT fk_billing_subscription_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_billing_subscription_plan FOREIGN KEY (plan_id) REFERENCES billing_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_invitations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL,
  audience ENUM('autonomous','api') NOT NULL,
  plan_id BIGINT UNSIGNED NULL,
  label VARCHAR(160) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  max_uses INT UNSIGNED NOT NULL DEFAULT 1,
  uses_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_billing_invitation_token (token_hash),
  KEY idx_billing_invitation_plan (plan_id),
  CONSTRAINT fk_billing_invitation_user FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_billing_invitation_plan FOREIGN KEY (plan_id) REFERENCES billing_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS billing_payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subscription_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  provider ENUM('mercadopago') NOT NULL DEFAULT 'mercadopago',
  external_payment_id VARCHAR(100) NULL,
  external_preference_id VARCHAR(100) NULL,
  status ENUM('created','pending','approved','rejected','cancelled','refunded') NOT NULL DEFAULT 'created',
  amount DECIMAL(10,2) NOT NULL,
  checkout_url TEXT NULL,
  provider_payload LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_billing_payment_external (provider,external_payment_id),
  KEY idx_billing_payments_subscription (subscription_id,status),
  CONSTRAINT fk_billing_payment_subscription FOREIGN KEY (subscription_id) REFERENCES billing_subscriptions(id),
  CONSTRAINT fk_billing_payment_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_login_attempts (
  identifier_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (identifier_hash,ip_hash),
  KEY idx_auth_login_cleanup (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  severity ENUM('info','warning','error','critical') NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  account_id BIGINT UNSIGNED NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  context_json LONGTEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_system_events_monitor (severity,created_at),
  KEY idx_system_events_type (event_type,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migration 001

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

-- Migration 002

-- Migration 002. Roteirizador 1.6.0 / build 20260930.1
-- Importe após as migrations de 20260929.
-- Vincula cada novo convite ao plano escolhido pelo administrador.
ALTER TABLE billing_invitations
  ADD COLUMN IF NOT EXISTS plan_id BIGINT UNSIGNED NULL AFTER audience,
  ADD KEY IF NOT EXISTS idx_billing_invitation_plan (plan_id);

-- A integridade do plano é validada pela aplicação nesta migration incremental.
-- O schema completo de novas instalações inclui a chave estrangeira.

-- Migration 003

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

-- Migration 004

-- Migration 004. Roteirizador 1.16.0 / build 20261005.3
-- Importe após 20261001_003_account_profile_address.sql.
-- Guarda configurações globais cifradas do provedor de WhatsApp do Roteirizador.
CREATE TABLE IF NOT EXISTS system_settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
  updated_by BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_system_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
