-- ============================================================================
-- Kancil Database Migration 0004: Analisis Kode dan Verifikasi Patch (Fase 5)
-- Acuan: docs/perancangan.md Bagian 4, 6, 9, dan 11
-- ============================================================================

CREATE TABLE IF NOT EXISTS challenge_patches (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  submission_type VARCHAR(32) NOT NULL DEFAULT 'patch' CHECK (submission_type IN ('patch', 'line_explanation')),
  target_file VARCHAR(255) NOT NULL,
  vulnerable_line INT NULL,
  explanation TEXT NULL,
  patch_diff MEDIUMTEXT NULL,
  exploit_passed TINYINT(1) NOT NULL DEFAULT 0,
  functional_passed TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(32) NOT NULL DEFAULT 'failed' CHECK (status IN ('passed', 'failed', 'rejected')),
  feedback TEXT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_challenge_patches_user_challenge (user_id, challenge_id, status),
  INDEX idx_challenge_patches_corr (correlation_id),
  CONSTRAINT fk_challenge_patches_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_challenge_patches_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

