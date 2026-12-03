-- ==============================================================================
-- Kancil - Migrasi 0003: AI Gateway, Percakapan Pemandu, Ruang Tanya, dan Kuota
-- ==============================================================================

CREATE TABLE IF NOT EXISTS ai_conversations (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    user_id VARCHAR(36) NOT NULL,
    challenge_id VARCHAR(100) NULL,
    mode ENUM('tantangan', 'ruang_tanya') NOT NULL DEFAULT 'tantangan',
    status ENUM('active', 'closed') NOT NULL DEFAULT 'active',
    created_at DATETIME(3) NOT NULL,
    updated_at DATETIME(3) NOT NULL,
    INDEX idx_ai_conversations_user_challenge (user_id, challenge_id, mode),
    INDEX idx_ai_conversations_user_updated (user_id, updated_at),
    CONSTRAINT fk_ai_conv_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_conv_challenge FOREIGN KEY (challenge_id) REFERENCES challenges(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    conversation_id VARCHAR(36) NOT NULL,
    user_id VARCHAR(36) NOT NULL,
    role ENUM('user', 'assistant', 'system') NOT NULL,
    content TEXT NOT NULL,
    tokens_used INT NOT NULL DEFAULT 0,
    rejected_by_guardrail TINYINT(1) NOT NULL DEFAULT 0,
    rejection_reason VARCHAR(100) NULL,
    correlation_id VARCHAR(36) NULL,
    created_at DATETIME(3) NOT NULL,
    INDEX idx_ai_messages_conv_created (conversation_id, created_at),
    INDEX idx_ai_messages_user_created (user_id, created_at),
    CONSTRAINT fk_ai_msg_conv FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_msg_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_quotas (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    user_id VARCHAR(36) NOT NULL,
    quota_date DATE NOT NULL,
    tokens_used INT NOT NULL DEFAULT 0,
    messages_count INT NOT NULL DEFAULT 0,
    cost_estimate DECIMAL(10, 4) NOT NULL DEFAULT 0.0000,
    created_at DATETIME(3) NOT NULL,
    updated_at DATETIME(3) NOT NULL,
    UNIQUE KEY uq_ai_quota_user_date (user_id, quota_date),
    INDEX idx_ai_quotas_date (quota_date),
    CONSTRAINT fk_ai_quota_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

