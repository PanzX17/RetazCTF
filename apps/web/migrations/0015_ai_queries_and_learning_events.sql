-- =============================================================================
-- 0015_ai_queries_and_learning_events.sql (MySQL / MariaDB LAMPP)
-- T-16: dua tabel data riset sesuai docs/05-peran-ai.md bagian 7 dan .agents/rules/ai.md.
--
-- ai_queries      : satu baris per panggilan (atau penolakan guard) AI. TIDAK menyimpan isi
--                   percakapan, prompt, jawaban, flag, atau biaya. Isi pesan tetap hanya di ai_messages.
-- learning_events : jejak pembelajaran ter-pseudonim. `payload_json` hanya berisi bidang
--                   daftar putih (tidak pernah flag, jawaban, atau isi pesan).
-- =============================================================================

CREATE TABLE IF NOT EXISTS ai_queries (
  id CHAR(36) PRIMARY KEY,
  role VARCHAR(32) NOT NULL,
  provider VARCHAR(32) NOT NULL,
  model VARCHAR(80) NULL,
  prompt_version VARCHAR(40) NOT NULL,
  tokens_in INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_out INT UNSIGNED NOT NULL DEFAULT 0,
  guard_result VARCHAR(40) NOT NULL,
  guard_reason VARCHAR(80) NULL,
  user_id CHAR(36) NULL,
  challenge_id VARCHAR(64) NULL,
  latency_ms INT UNSIGNED NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_ai_queries_created_at (created_at),
  INDEX idx_ai_queries_user_created (user_id, created_at),
  INDEX idx_ai_queries_role_created (role, created_at),
  INDEX idx_ai_queries_guard_result (guard_result),
  CONSTRAINT fk_ai_queries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learning_events (
  id CHAR(36) PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  research_pseudonym VARCHAR(40) NOT NULL,
  event_type VARCHAR(40) NOT NULL,
  challenge_id VARCHAR(64) NULL,
  task_id VARCHAR(80) NULL,
  payload_json JSON NULL,
  correlation_id CHAR(36) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_learning_events_user_created (user_id, created_at),
  INDEX idx_learning_events_type_created (event_type, created_at),
  INDEX idx_learning_events_challenge (challenge_id, created_at),
  CONSTRAINT fk_learning_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
