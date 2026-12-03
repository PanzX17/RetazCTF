-- ============================================================================
-- Kancil Database Migration 0002: Katalog Tantangan, Bilik (Stub), Kiriman Flag,
-- Hint Dibuka, serta Skor dan Lencana (MySQL / MariaDB LAMPP)
-- Acuan: docs/perancangan.md Bagian 4, 6, dan 9
-- ============================================================================

-- 1. Tantangan (challenges)
CREATE TABLE IF NOT EXISTS challenges (
  id VARCHAR(64) PRIMARY KEY,
  version VARCHAR(32) NOT NULL,
  title VARCHAR(160) NOT NULL,
  summary VARCHAR(280) NOT NULL,
  owasp_category VARCHAR(120) NOT NULL,
  skill_level VARCHAR(32) NOT NULL CHECK (skill_level IN ('Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli')),
  descriptor_path VARCHAR(255) NOT NULL,
  descriptor_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'published' CHECK (status IN ('draft', 'review', 'published')),
  base_points INT NOT NULL CHECK (base_points >= 0),
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Bilik / Lab Instances (Stub di Fase 2; hanya menyimpan hash flag SHA-256)
CREATE TABLE IF NOT EXISTS lab_instances (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  state VARCHAR(32) NOT NULL DEFAULT 'running' CHECK (
    state IN ('requested', 'provisioning', 'running', 'expiring', 'killed', 'failed')
  ),
  node_id VARCHAR(64) NOT NULL DEFAULT 'stub-node-local',
  fake_address VARCHAR(255) NOT NULL,
  flag_hash CHAR(64) NOT NULL,
  expires_at DATETIME(3) NOT NULL,
  terminated_reason VARCHAR(120) NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_lab_instances_user_challenge (user_id, challenge_id, state),
  INDEX idx_lab_instances_flag_hash (flag_hash),
  CONSTRAINT fk_lab_instances_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lab_instances_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Kiriman Flag (flag_submissions; menyimpan hash flag yang dikirim, bukan plaintext)
CREATE TABLE IF NOT EXISTS flag_submissions (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  instance_id CHAR(36) NULL,
  submitted_flag_hash CHAR(64) NOT NULL,
  verdict VARCHAR(32) NOT NULL CHECK (
    verdict IN ('correct', 'incorrect', 'foreign_flag', 'rate_limited')
  ),
  attempt_in_window INT NOT NULL DEFAULT 1,
  delay_ms INT NOT NULL DEFAULT 0,
  ip_hash CHAR(64) NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_flag_submissions_rate_window (user_id, challenge_id, created_at),
  CONSTRAINT fk_flag_submissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_flag_submissions_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE,
  CONSTRAINT fk_flag_submissions_instance FOREIGN KEY (instance_id) REFERENCES lab_instances(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Hint Dibuka (hint_unlocks)
CREATE TABLE IF NOT EXISTS hint_unlocks (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  hint_level TINYINT NOT NULL CHECK (hint_level IN (1, 2, 3)),
  correlation_id CHAR(36) NOT NULL,
  unlocked_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_hint_unlocks_user_challenge_level (user_id, challenge_id, hint_level),
  CONSTRAINT fk_hint_unlocks_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_hint_unlocks_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Skor Tantangan per Pengguna (user_scores; S = P * (1 - d_hint) + A)
CREATE TABLE IF NOT EXISTS user_scores (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  challenge_id VARCHAR(64) NOT NULL,
  base_points INT NOT NULL CHECK (base_points >= 0),
  highest_hint_level TINYINT NOT NULL DEFAULT 0 CHECK (highest_hint_level IN (0, 1, 2, 3)),
  hint_deduction_ratio DECIMAL(5, 4) NOT NULL DEFAULT 0.0000,
  code_analysis_points INT NOT NULL DEFAULT 0 CHECK (code_analysis_points >= 0),
  final_score INT NOT NULL CHECK (final_score >= 0),
  solved_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  correlation_id CHAR(36) NOT NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_user_scores_user_challenge (user_id, challenge_id),
  CONSTRAINT fk_user_scores_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_scores_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Lencana Penguasaan per Pengguna (user_badges)
CREATE TABLE IF NOT EXISTS user_badges (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  badge_code VARCHAR(64) NOT NULL,
  badge_name VARCHAR(120) NOT NULL,
  challenge_id VARCHAR(64) NULL,
  correlation_id CHAR(36) NOT NULL,
  awarded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_user_badges_user_code (user_id, badge_code),
  CONSTRAINT fk_user_badges_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_badges_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

