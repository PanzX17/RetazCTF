-- =============================================================================
-- 0012_email_verification.sql (MySQL / MariaDB LAMPP)
-- T-11: verifikasi kepemilikan email untuk akun yang mendaftar sendiri.
-- Hanya hash token yang disimpan. Kolom users.email_verified_at ditambah oleh
-- migrasi PHP pembungkusnya (Schema::hasColumn), lalu akun lama diberi nilai awal.
-- =============================================================================

CREATE TABLE IF NOT EXISTS email_verification_tokens (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  used_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_email_verification_token_hash (token_hash),
  INDEX idx_email_verification_user (user_id, used_at),
  CONSTRAINT fk_email_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
