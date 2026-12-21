-- Autorizaciones de acceso al panel: 1 dispositivo por cuenta (excepto superadmin).
-- Ejecutar en phpMyAdmin. No modifica tablas existentes.

CREATE TABLE IF NOT EXISTS panel_access_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  device_id VARCHAR(64) NOT NULL,
  device_label VARCHAR(180) NULL,
  wait_token VARCHAR(80) NOT NULL,
  session_token VARCHAR(80) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  decided_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NULL DEFAULT NULL,
  decided_at TIMESTAMP NULL DEFAULT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY panel_access_wait_token_unique (wait_token),
  KEY panel_access_user_status (user_id, status),
  KEY panel_access_session_token (session_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS panel_active_sessions (
  user_id BIGINT UNSIGNED NOT NULL,
  request_id INT UNSIGNED NOT NULL,
  device_id VARCHAR(64) NOT NULL,
  session_token VARCHAR(80) NOT NULL,
  updated_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (user_id),
  KEY panel_active_sessions_token (session_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
