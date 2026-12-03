-- ============================================================================
-- Kancil Migration 0010: Skema Tantangan Deklaratif, Tugas, Petunjuk,
-- Progres Tugas Mahasiswa, dan Pembukaan Petunjuk (Fase 9a)
-- ============================================================================

-- 1. Tabel tasks (daftar tugas berurutan di dalam sebuah modul tantangan)
CREATE TABLE IF NOT EXISTS tasks (
  id VARCHAR(64) PRIMARY KEY,
  challenge_id VARCHAR(64) NOT NULL,
  task_number INT NOT NULL,
  question TEXT NOT NULL,
  type VARCHAR(32) NOT NULL CHECK (type IN ('flag', 'angka_acak', 'teks')),
  base_points INT NOT NULL DEFAULT 50 CHECK (base_points >= 0),
  expected_answer_hash CHAR(64) NULL,
  salt_param VARCHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_tasks_challenge_order (challenge_id, task_number),
  CONSTRAINT fk_tasks_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel hints (3 petunjuk bertingkat per tugas, isi hanya dikirim setelah dibuka)
CREATE TABLE IF NOT EXISTS hints (
  id VARCHAR(64) PRIMARY KEY,
  task_id VARCHAR(64) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  hint_level TINYINT NOT NULL CHECK (hint_level IN (1, 2, 3)),
  content TEXT NOT NULL,
  deduction_percent INT NOT NULL DEFAULT 10 CHECK (deduction_percent >= 0 AND deduction_percent <= 100),
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_hints_task_level (task_id, hint_level),
  INDEX idx_hints_challenge (challenge_id),
  CONSTRAINT fk_hints_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  CONSTRAINT fk_hints_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel task_progress (status penyelesaian tiap tugas per pengguna)
CREATE TABLE IF NOT EXISTS task_progress (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  task_id VARCHAR(64) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'completed')),
  attempts_count INT NOT NULL DEFAULT 0 CHECK (attempts_count >= 0),
  awarded_points INT NOT NULL DEFAULT 0 CHECK (awarded_points >= 0),
  completed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_task_progress_user_task (user_id, task_id),
  INDEX idx_task_progress_user_challenge (user_id, challenge_id),
  CONSTRAINT fk_task_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_progress_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_progress_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel hint_openings (pencatatan audit pembukaan petunjuk beserta nilai sebelum & sesudah)
CREATE TABLE IF NOT EXISTS hint_openings (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  hint_id VARCHAR(64) NOT NULL,
  task_id VARCHAR(64) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  points_before INT NOT NULL CHECK (points_before >= 0),
  points_after INT NOT NULL CHECK (points_after >= 0),
  deduction_applied INT NOT NULL CHECK (deduction_applied >= 0),
  opened_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_hint_openings_user_hint (user_id, hint_id),
  INDEX idx_hint_openings_user_task (user_id, task_id),
  CONSTRAINT fk_hint_openings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_hint_openings_hint FOREIGN KEY (hint_id) REFERENCES hints(id) ON DELETE CASCADE,
  CONSTRAINT fk_hint_openings_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  CONSTRAINT fk_hint_openings_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

