-- =============================================================================
-- 0013_audit_hash_algorithm.sql (MySQL / MariaDB LAMPP)
-- T-24: baris audit baru memakai HMAC-SHA256 berkunci (AUDIT_HMAC_KEY, hanya di platform).
-- Baris lama tidak bisa dihitung ulang karena tabel bersifat immutable, jadi tiap baris
-- mencatat algoritmanya: 'sha256' (lama, bawaan) atau 'hmac-sha256'. Pemverifikasi menolak
-- baris 'sha256' yang muncul setelah baris 'hmac-sha256' (mencegah penurunan algoritma).
-- Kolom ditambah oleh migrasi PHP pembungkusnya (Schema::hasColumn).
-- =============================================================================
SELECT 1;
