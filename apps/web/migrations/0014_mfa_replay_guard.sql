-- =============================================================================
-- 0014_mfa_replay_guard.sql (MySQL / MariaDB LAMPP)
-- T-30: menolak kode TOTP yang sama dua kali. users.mfa_last_used_step menyimpan langkah waktu
-- (detik / 30) terakhir yang diterima; kode hanya sah bila langkahnya lebih baru.
-- Kolom ditambah oleh migrasi PHP pembungkusnya (Schema::hasColumn).
-- =============================================================================
SELECT 1;
