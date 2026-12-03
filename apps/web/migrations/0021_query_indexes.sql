-- =============================================================================
-- 0021_query_indexes.sql (MySQL / MariaDB LAMPP)
-- P6 T-33: indeks untuk kolom yang sering disaring, dan email dinormalkan ke huruf kecil.
--
-- users.email memakai collation utf8mb4_unicode_ci (tidak peka huruf besar), jadi `email = ?` sudah mencocokkan
-- tanpa memedulikan huruf dan memakai indeks unik. LOWER(email) = ? justru mematikan indeks itu. Kode kini membandingkan
-- kolom apa adanya; UPDATE di bawah menyeragamkan data lama agar tampilan dan ekspor konsisten.
-- =============================================================================

CREATE INDEX idx_sessions_expires_at ON sessions (expires_at);
CREATE INDEX idx_lab_instances_expires_at ON lab_instances (expires_at);
CREATE INDEX idx_lab_instances_state ON lab_instances (state);
CREATE INDEX idx_users_status ON users (status);
CREATE INDEX idx_security_events_created_at ON security_events (created_at);
CREATE INDEX idx_security_events_severity ON security_events (severity);
CREATE INDEX idx_ai_messages_created_at ON ai_messages (created_at);

UPDATE users SET email = LOWER(email) WHERE BINARY email <> LOWER(email);
