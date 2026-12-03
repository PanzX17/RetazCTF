-- =============================================================================
-- 0018_explanation_evaluations.sql (MySQL / MariaDB LAMPP)
-- P5 sub-tahap 5.1 (Evaluator): saran skor AI dan keputusan dosen untuk satu versi penjelasan.
--
-- Satu baris per versi penjelasan (UNIQUE explanation_id). Kolom ai_* adalah SARAN: tidak pernah menjadi nilai
-- akhir dan tidak pernah ditampilkan ke mahasiswa sebagai angka. Kolom lecturer_* diisi dosen kelas dan hanya
-- keputusan itu yang berlaku. Keduanya dipakai menghitung Cohen's kappa. Umpan balik AI singkat adalah teks
-- formatif; isi penjelasan tetap hanya di module_explanations.
-- =============================================================================

CREATE TABLE IF NOT EXISTS explanation_evaluations (
  id CHAR(36) PRIMARY KEY,
  explanation_id CHAR(36) NOT NULL,
  ai_konsep TINYINT UNSIGNED NOT NULL CHECK (ai_konsep <= 2),
  ai_dampak TINYINT UNSIGNED NOT NULL CHECK (ai_dampak <= 2),
  ai_mitigasi TINYINT UNSIGNED NOT NULL CHECK (ai_mitigasi <= 2),
  ai_feedback VARCHAR(700) NOT NULL,
  provider VARCHAR(32) NOT NULL,
  model VARCHAR(80) NULL,
  prompt_version VARCHAR(40) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  lecturer_konsep TINYINT UNSIGNED NULL CHECK (lecturer_konsep IS NULL OR lecturer_konsep <= 2),
  lecturer_dampak TINYINT UNSIGNED NULL CHECK (lecturer_dampak IS NULL OR lecturer_dampak <= 2),
  lecturer_mitigasi TINYINT UNSIGNED NULL CHECK (lecturer_mitigasi IS NULL OR lecturer_mitigasi <= 2),
  lecturer_id CHAR(36) NULL,
  lecturer_decided_at DATETIME(3) NULL,
  UNIQUE KEY uq_explanation_evaluations_explanation (explanation_id),
  INDEX idx_explanation_evaluations_decided (lecturer_decided_at),
  CONSTRAINT fk_explanation_evaluations_explanation FOREIGN KEY (explanation_id) REFERENCES module_explanations(id) ON DELETE CASCADE,
  CONSTRAINT fk_explanation_evaluations_lecturer FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
