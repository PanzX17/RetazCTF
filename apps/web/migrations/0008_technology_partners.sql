-- =============================================================================
-- 0008_technology_partners.sql (MySQL / MariaDB LAMPP)
-- Skema Pengelolaan Logo Mitra & Standar Teknologi Kancil
-- =============================================================================

CREATE TABLE IF NOT EXISTS site_settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value LONGTEXT NOT NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS technology_partners (
  id CHAR(36) PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  badge_text VARCHAR(50) NULL,
  title_tooltip VARCHAR(255) NOT NULL,
  icon_key VARCHAR(50) NOT NULL,
  custom_image_path VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  INDEX idx_tech_partners_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial Settings untuk Section Standar & Fondasi Teknologi
INSERT INTO site_settings (setting_key, setting_value, updated_at)
VALUES (
  'landing_partners_section',
  '{"badge":"Standar & Fondasi Teknologi","title":"Diadopsi Berdasarkan Standar Keamanan & Teknologi Dunia","subtitle":"Mengintegrasikan taksonomi celah internasional OWASP & NIST, panduan regulasi siber nasional, serta teknologi isolasi bilik Google gVisor dan Docker."}',
  CURRENT_TIMESTAMP(3)
)
ON DUPLICATE KEY UPDATE updated_at = CURRENT_TIMESTAMP(3);

-- Initial 10 Mitra & Standar Resmi Kancil
INSERT INTO technology_partners (id, name, badge_text, title_tooltip, icon_key, sort_order, is_active, created_at, updated_at)
VALUES 
  ('partner-owasp', 'OWASP', 'Top 10', 'OWASP Top 10 Application Security Standard', 'owasp', 1, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-gvisor', 'Google', 'gVisor', 'Google gVisor (runsc) Sandbox Kernel', 'gvisor', 2, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-docker', 'docker', NULL, 'Docker OCI Container Isolation', 'docker', 3, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-bssn', 'BSSN', 'RI', 'Badan Siber dan Sandi Negara Republik Indonesia', 'bssn', 4, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-nist', 'NIST', 'CVE', 'NIST NVD & CVE Vulnerability Taxonomy', 'nist', 5, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-csirt', 'CSIRT', 'Pendidikan', 'CSIRT Sektor Pendidikan dan Kebudayaan', 'csirt', 6, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-kampus-merdeka', 'Kampus', 'Merdeka', 'Kampus Merdeka Kemendikbudristek RI', 'kampus_merdeka', 7, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-linux', 'Linux', 'Kernel', 'Linux Foundation & Kernel Sandbox', 'linux', 8, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-laravel', 'Laravel', NULL, 'Laravel Framework 11 & Ecosystem', 'laravel', 9, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3)),
  ('partner-caddy', 'Caddy', 'Proxy', 'Caddy Server High-Performance Reverse Proxy', 'caddy', 10, 1, CURRENT_TIMESTAMP(3), CURRENT_TIMESTAMP(3))
ON DUPLICATE KEY UPDATE name = VALUES(name);
