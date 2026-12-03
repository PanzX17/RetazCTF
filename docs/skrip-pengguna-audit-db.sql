-- =============================================================================
-- Pengguna basis data khusus log audit admin (T-24)
-- JANGAN dijalankan otomatis. Pemilik menerapkannya sendiri setelah mysqldump.
--
-- Tujuan: koneksi `mysql_audit` memakai akun yang HANYA bisa menambah dan membaca baris
-- audit. Aplikasi utama (akun biasa) kehilangan hak mengubah atau menghapusnya, sehingga
-- pelaku yang membobol aplikasi tidak bisa menulis ulang jejak. Trigger immutable pada
-- tabel admin_audit tetap berlaku sebagai lapisan kedua.
--
-- Ganti <KATA_SANDI_KUAT> dan nama database. Isi DB_AUDIT_USERNAME dan DB_AUDIT_PASSWORD
-- di .env platform dengan nilai yang sama. Jangan menaruh kata sandi di repositori.
-- =============================================================================

CREATE USER IF NOT EXISTS 'kancil_audit'@'localhost' IDENTIFIED BY '<KATA_SANDI_KUAT>';

-- Hanya INSERT dan SELECT pada satu tabel. Tidak ada UPDATE, DELETE, atau hak lain.
GRANT INSERT, SELECT ON kancil.admin_audit TO 'kancil_audit'@'localhost';

-- Akun aplikasi utama (ganti 'kancil_app' dengan DB_USERNAME) tidak boleh mengubah log audit.
REVOKE UPDATE, DELETE ON kancil.admin_audit FROM 'kancil_app'@'localhost';

FLUSH PRIVILEGES;

-- Pemeriksaan (jalankan sebagai root):
--   SHOW GRANTS FOR 'kancil_audit'@'localhost';
