-- =============================================================================
-- 0024_lab_instance_address_length.sql (MySQL / MariaDB LAMPP)
-- Alamat bilik membawa tiket bertanda tangan (sekitar 300 karakter untuk ID pengguna UUID), sehingga
-- VARCHAR(255) menolak penyimpanan dan bilik sungguhan gagal dibuka dari platform.
-- =============================================================================

ALTER TABLE lab_instances MODIFY fake_address VARCHAR(1024) NOT NULL;
