-- =============================================================================
-- 0007_soc_cases_and_signals.sql (MySQL / MariaDB LAMPP)
-- Skema Sub-Fase 8b: SOC & Manajemen Kasus Keamanan Kancil
-- Entitas: cases, dan penambahan relasi case_id pada security_events
-- =============================================================================

CREATE TABLE IF NOT EXISTS cases (
  id CHAR(36) PRIMARY KEY,
  case_number VARCHAR(32) NOT NULL UNIQUE,
  user_id CHAR(36) NOT NULL,
  type VARCHAR(64) NOT NULL,
  severity VARCHAR(16) NOT NULL DEFAULT 'medium' CHECK (severity IN ('low', 'medium', 'high', 'critical')),
  status VARCHAR(20) NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'investigating', 'resolved', 'banned')),
  title VARCHAR(255) NOT NULL,
  description TEXT NOT NULL,
  evidence_metadata LONGTEXT NOT NULL,
  admin_notes TEXT NULL,
  resolved_by CHAR(36) NULL,
  resolved_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_cases_user_id (user_id),
  INDEX idx_cases_status (status),
  INDEX idx_cases_type (type),
  INDEX idx_cases_severity (severity),
  INDEX idx_cases_created_at (created_at),
  CONSTRAINT fk_cases_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_cases_resolver FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE security_events 
  ADD COLUMN IF NOT EXISTS case_id CHAR(36) NULL AFTER user_id;

CREATE INDEX idx_security_events_case_id ON security_events (case_id);

