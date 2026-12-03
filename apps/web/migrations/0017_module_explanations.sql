-- =============================================================================
-- 0017_module_explanations.sql (MySQL / MariaDB LAMPP)
-- Sub-tahap 8 (layar Jelaskan): penjelasan 3 sampai 5 kalimat yang ditulis mahasiswa sendiri.
--
-- Hanya bertambah: tiap pengiriman adalah versi baru (user_id, challenge_id, version), versi terakhir
-- yang dipakai, maksimal 5 versi (ditegakkan aplikasi). Isi penjelasan hanya tersimpan di sini dan tidak
-- pernah ditulis ke learning_events atau log. Tabel ini dirancang untuk dibaca Evaluator dan dosen di P5
-- (dengan pencatatan akses, keputusan #19); belum ada pembaca di tahap ini.
-- =============================================================================

CREATE TABLE IF NOT EXISTS module_explanations (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  version INT UNSIGNED NOT NULL,
  explanation TEXT NOT NULL,
  char_count INT UNSIGNED NOT NULL,
  sentence_count TINYINT UNSIGNED NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_module_explanations_version (user_id, challenge_id, version),
  INDEX idx_module_explanations_challenge (challenge_id, created_at),
  CONSTRAINT fk_module_explanations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_module_explanations_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
