-- =============================================================================
-- 0020_supervisor.sql (MySQL / MariaDB LAMPP)
-- P5 sub-tahap 5.4 (Pengawas, peran 6): hasil pindai anomali perilaku dan usulan untuk admin.
--
-- supervisor_scans     : satu baris per pindai. narrative adalah ringkasan AI (boleh NULL bila AI mati);
--                        hanya berisi pseudonim dan angka.
-- supervisor_proposals : usulan untuk ditinjau admin. Pengawas tidak bertindak: status hanya diubah admin.
--                        evidence_json hanya angka dan kode, tanpa isi percakapan, nama, atau email.
-- =============================================================================

CREATE TABLE IF NOT EXISTS supervisor_scans (
  id CHAR(36) PRIMARY KEY,
  created_by CHAR(36) NULL,
  window_hours SMALLINT UNSIGNED NOT NULL,
  cohort_size INT UNSIGNED NOT NULL,
  narrative VARCHAR(700) NULL,
  provider VARCHAR(32) NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_supervisor_scans_created (created_at),
  CONSTRAINT fk_supervisor_scans_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS supervisor_proposals (
  id CHAR(36) PRIMARY KEY,
  scan_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  research_pseudonym VARCHAR(40) NOT NULL,
  kind VARCHAR(32) NOT NULL,
  method VARCHAR(16) NOT NULL,
  severity VARCHAR(8) NOT NULL CHECK (severity IN ('low', 'medium', 'high')),
  evidence_json JSON NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'baru' CHECK (status IN ('baru', 'ditinjau', 'diabaikan')),
  decided_by CHAR(36) NULL,
  decided_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_supervisor_proposals_status_created (status, created_at),
  INDEX idx_supervisor_proposals_user_kind (user_id, kind, created_at),
  CONSTRAINT fk_supervisor_proposals_scan FOREIGN KEY (scan_id) REFERENCES supervisor_scans(id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_proposals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_supervisor_proposals_decider FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
