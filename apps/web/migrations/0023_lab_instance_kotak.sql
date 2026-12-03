-- =============================================================================
-- 0023_lab_instance_kotak.sql (MySQL / MariaDB LAMPP)
-- KEPUTUSAN butir 30: tandai bilik yang dijalankan bersama Kotak Serang. Platform tidak
-- menyimpan alamat desktop; tautannya selalu diminta baru ke orchestrator saat dibuka.
-- =============================================================================

ALTER TABLE lab_instances ADD COLUMN kotak TINYINT(1) NOT NULL DEFAULT 0;
