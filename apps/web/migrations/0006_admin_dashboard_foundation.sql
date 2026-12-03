-- =============================================================================
-- 0006_admin_dashboard_foundation.sql (MySQL / MariaDB LAMPP)
-- Skema fondasi Fase 8a Dashboard Admin Kancil
-- Entitas: admin_audit (tabel berantai hash, append-only)
-- =============================================================================

CREATE TABLE IF NOT EXISTS admin_audit (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  prev_hash CHAR(64) NOT NULL,
  current_hash CHAR(64) NOT NULL,
  correlation_id CHAR(36) NOT NULL,
  actor_id CHAR(36) NOT NULL,
  actor_email VARCHAR(255) NOT NULL,
  operational_mode VARCHAR(20) NOT NULL DEFAULT 'harian',
  action VARCHAR(100) NOT NULL,
  target_type VARCHAR(64) NOT NULL,
  target_id VARCHAR(128) NULL,
  details_sanitized LONGTEXT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_agent_sanitized VARCHAR(500) NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  INDEX idx_admin_audit_created_at (created_at),
  INDEX idx_admin_audit_actor_id (actor_id),
  INDEX idx_admin_audit_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Imutabilitas admin_audit: menolak UPDATE dan DELETE
DROP TRIGGER IF EXISTS trg_prevent_admin_audit_update;
CREATE TRIGGER trg_prevent_admin_audit_update
BEFORE UPDATE ON admin_audit
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log admin_audit bersifat tetap (immutable) dan tidak dapat diubah atau dihapus.';

DROP TRIGGER IF EXISTS trg_prevent_admin_audit_delete;
CREATE TRIGGER trg_prevent_admin_audit_delete
BEFORE DELETE ON admin_audit
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Log admin_audit bersifat tetap (immutable) dan tidak dapat diubah atau dihapus.';

