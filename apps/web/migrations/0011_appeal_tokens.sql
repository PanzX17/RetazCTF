-- =============================================================================
-- 0011_appeal_tokens.sql (MySQL / MariaDB LAMPP)
-- T-12: token banding sekali pakai untuk akun yang tidak punya sesi.
-- Hanya hash token yang disimpan; token mentah hanya ada di email ke pemilik akun.
-- =============================================================================

CREATE TABLE IF NOT EXISTS appeal_tokens (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  used_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_appeal_tokens_hash (token_hash),
  INDEX idx_appeal_tokens_user (user_id, used_at),
  CONSTRAINT fk_appeal_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
