-- =============================================================================
-- 0009_admin_recovery.sql (MySQL / MariaDB LAMPP)
-- Skema Fase 8d: perangkat TOTP kedua dan kode pemulihan sekali pakai admin.
-- Pemulihan hanya lewat artisan di server; tidak ada jalur web "lupa".
-- =============================================================================

CREATE TABLE IF NOT EXISTS admin_totp_devices (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  label VARCHAR(60) NOT NULL,
  secret_encrypted TEXT NOT NULL,
  last_used_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_admin_totp_devices_user (user_id),
  CONSTRAINT fk_admin_totp_devices_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_recovery_codes (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_admin_recovery_code_hash (code_hash),
  INDEX idx_admin_recovery_codes_user (user_id, used_at),
  CONSTRAINT fk_admin_recovery_codes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
