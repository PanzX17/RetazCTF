-- ============================================================================
-- Kancil Database Migration 0005: Dashboard Dosen, SOC, dan Auto-Ban (Fase 6)
-- Acuan: docs/perancangan.md Bagian 6, 9, 10, 11, dan 12
-- ============================================================================

-- 1. Modifikasi tabel classes untuk toggle papan peringkat per kelas
ALTER TABLE classes ADD COLUMN IF NOT EXISTS leaderboard_enabled TINYINT(1) NOT NULL DEFAULT 1;

-- 2. Modifikasi tabel users untuk alasan dan durasi penangguhan/suspensi akun sementara
ALTER TABLE users ADD COLUMN IF NOT EXISTS suspension_reason VARCHAR(255) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS suspended_until DATETIME(3) NULL;

-- 3. Tabel Pelanggaran dan Banding (account_appeals)
CREATE TABLE IF NOT EXISTS account_appeals (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  reason TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
  reviewer_id CHAR(36) NULL,
  resolution_notes TEXT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  resolved_at DATETIME(3) NULL,
  INDEX idx_account_appeals_user_status (user_id, status),
  INDEX idx_account_appeals_status (status),
  INDEX idx_account_appeals_correlation (correlation_id),
  CONSTRAINT fk_appeals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appeals_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Daftar Putih IP (ip_allowlist)
CREATE TABLE IF NOT EXISTS ip_allowlist (
  id CHAR(36) PRIMARY KEY,
  ip_or_cidr VARCHAR(64) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL,
  created_by CHAR(36) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_ip_allowlist_corr (correlation_id),
  CONSTRAINT fk_ip_allowlist_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Metrik Sistem Terpusat (system_metrics)
CREATE TABLE IF NOT EXISTS system_metrics (
  id CHAR(36) PRIMARY KEY,
  metric_name VARCHAR(64) NOT NULL,
  user_id CHAR(36) NULL,
  metric_value DOUBLE NOT NULL,
  dimensions_json LONGTEXT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_system_metrics_name_time (metric_name, created_at),
  INDEX idx_system_metrics_corr (correlation_id),
  CONSTRAINT fk_system_metrics_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

