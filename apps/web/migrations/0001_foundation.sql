-- =============================================================================
-- 0001_foundation.sql (MySQL / MariaDB LAMPP)
-- Skema fondasi Fase 1 Kancil (Bagian 9 Dokumen Perancangan)
-- Entitas: users, classes, class_join_tokens, class_memberships,
--          sessions, security_events, admin_audit_logs, rate_limits.
-- Seluruh entitas relevan membawa correlation_id.
-- =============================================================================

CREATE TABLE IF NOT EXISTS users (
  id CHAR(36) PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  full_name VARCHAR(255) NOT NULL,
  google_sub VARCHAR(255) UNIQUE,
  role VARCHAR(32) NOT NULL CHECK (role IN ('mahasiswa', 'dosen', 'asisten', 'admin')),
  status VARCHAR(32) NOT NULL DEFAULT 'pending_onboarding'
    CHECK (status IN ('pending_onboarding', 'active', 'suspended', 'banned')),
  skill_level VARCHAR(32) NOT NULL DEFAULT 'Pemula'
    CHECK (skill_level IN ('Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli')),
  tos_accepted_at DATETIME(3) NULL,
  research_consent TINYINT(1) NULL,
  research_consent_at DATETIME(3) NULL,
  research_pseudonym VARCHAR(128) UNIQUE,
  mfa_secret_encrypted TEXT NULL,
  mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_users_correlation_id (correlation_id),
  INDEX idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS classes (
  id CHAR(36) PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  period VARCHAR(60) NOT NULL,
  lecturer_id CHAR(36) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_classes_lecturer_id (lecturer_id),
  INDEX idx_classes_correlation_id (correlation_id),
  CONSTRAINT fk_classes_lecturer FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_join_tokens (
  id CHAR(36) PRIMARY KEY,
  class_id CHAR(36) NOT NULL,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  token_prefix VARCHAR(12) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  max_uses INT NULL,
  used_count INT NOT NULL DEFAULT 0,
  revoked_at DATETIME(3) NULL,
  created_by CHAR(36) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_class_join_tokens_class_id (class_id),
  INDEX idx_class_join_tokens_correlation_id (correlation_id),
  CONSTRAINT fk_tokens_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_tokens_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_memberships (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  class_id CHAR(36) NOT NULL,
  role_in_class VARCHAR(32) NOT NULL CHECK (role_in_class IN ('mahasiswa', 'dosen', 'asisten')),
  joined_via_token_id CHAR(36) NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_user_class (user_id, class_id),
  INDEX idx_class_memberships_user_id (user_id),
  INDEX idx_class_memberships_class_id (class_id),
  INDEX idx_class_memberships_correlation_id (correlation_id),
  CONSTRAINT fk_memberships_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_memberships_token FOREIGN KEY (joined_via_token_id) REFERENCES class_join_tokens(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
  id CHAR(36) PRIMARY KEY,
  token_hash VARCHAR(64) NOT NULL UNIQUE,
  user_id CHAR(36) NOT NULL,
  mfa_verified TINYINT(1) NOT NULL DEFAULT 0,
  expires_at DATETIME(3) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_sessions_user_id (user_id),
  INDEX idx_sessions_correlation_id (correlation_id),
  CONSTRAINT fk_sessions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_events (
  id CHAR(36) PRIMARY KEY,
  correlation_id CHAR(36) NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  source VARCHAR(64) NOT NULL,
  severity VARCHAR(16) NOT NULL CHECK (severity IN ('low', 'medium', 'high', 'critical')),
  user_id CHAR(36) NULL,
  ip_hash VARCHAR(64) NULL,
  metadata_sanitized LONGTEXT NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_security_events_correlation_id (correlation_id),
  INDEX idx_security_events_user_id (user_id),
  INDEX idx_security_events_event_type (event_type),
  CONSTRAINT fk_security_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_audit_logs (
  id CHAR(36) PRIMARY KEY,
  correlation_id CHAR(36) NOT NULL,
  actor_id CHAR(36) NOT NULL,
  action VARCHAR(80) NOT NULL,
  target_type VARCHAR(64) NOT NULL,
  target_id VARCHAR(128) NOT NULL,
  details_sanitized LONGTEXT NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_admin_audit_logs_correlation_id (correlation_id),
  INDEX idx_admin_audit_logs_actor_id (actor_id),
  CONSTRAINT fk_admin_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  rate_key VARCHAR(190) PRIMARY KEY,
  hit_count INT NOT NULL DEFAULT 1,
  reset_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_rate_limits_reset_at (reset_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Imutabilitas admin_audit_logs: menolak UPDATE dan DELETE
DROP TRIGGER IF EXISTS trg_prevent_admin_audit_logs_update;
CREATE TRIGGER trg_prevent_admin_audit_logs_update
BEFORE UPDATE ON admin_audit_logs
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log audit admin bersifat tetap (immutable) dan tidak dapat diubah atau dihapus.';

DROP TRIGGER IF EXISTS trg_prevent_admin_audit_logs_delete;
CREATE TRIGGER trg_prevent_admin_audit_logs_delete
BEFORE DELETE ON admin_audit_logs
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log audit admin bersifat tetap (immutable) dan tidak dapat diubah atau dihapus.';
