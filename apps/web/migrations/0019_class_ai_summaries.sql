-- =============================================================================
-- 0019_class_ai_summaries.sql (MySQL / MariaDB LAMPP)
-- P5 sub-tahap 5.3 (Asisten dosen): ringkasan kelas dari AI dan draf umpan balik.
--
-- class_ai_summaries : satu baris per ringkasan yang dibuat dosen. result_json hanya memuat pseudonim riset,
--                      id tantangan, dan teks ringkas hasil validasi skema. Tidak ada nama, email, isi penjelasan,
--                      isi percakapan, jawaban, atau flag.
-- feedback_drafts    : draf umpan balik per mahasiswa. Berstatus 'draf' sampai dosen memutuskan. AI tidak pernah
--                      mengubah status (keputusan #13).
-- =============================================================================

CREATE TABLE IF NOT EXISTS class_ai_summaries (
  id CHAR(36) PRIMARY KEY,
  class_id CHAR(36) NOT NULL,
  created_by CHAR(36) NULL,
  result_json JSON NOT NULL,
  provider VARCHAR(32) NOT NULL,
  model VARCHAR(80) NULL,
  prompt_version VARCHAR(40) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_class_ai_summaries_class_created (class_id, created_at),
  CONSTRAINT fk_class_ai_summaries_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_ai_summaries_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS feedback_drafts (
  id CHAR(36) PRIMARY KEY,
  summary_id CHAR(36) NOT NULL,
  class_id CHAR(36) NOT NULL,
  student_id CHAR(36) NOT NULL,
  body VARCHAR(500) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'draf' CHECK (status IN ('draf', 'disetujui', 'ditolak')),
  decided_by CHAR(36) NULL,
  decided_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_feedback_drafts_summary (summary_id),
  INDEX idx_feedback_drafts_class_status (class_id, status),
  CONSTRAINT fk_feedback_drafts_summary FOREIGN KEY (summary_id) REFERENCES class_ai_summaries(id) ON DELETE CASCADE,
  CONSTRAINT fk_feedback_drafts_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_feedback_drafts_student FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_feedback_drafts_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
