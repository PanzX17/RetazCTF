-- =============================================================================
-- 0022_deactivate_unverified_partners.sql (MySQL / MariaDB LAMPP)
-- P6 T-36: logo BSSN, CSIRT, dan Kampus Merdeka pada profil menyiratkan afiliasi yang belum terverifikasi.
-- Tiga baris bawaan dari migrasi 0008 dinonaktifkan (bukan dihapus). Admin dapat mengaktifkannya lagi dari
-- Tampilan > Mitra bila afiliasi memang ada.
-- =============================================================================

UPDATE technology_partners SET is_active = 0, updated_at = CURRENT_TIMESTAMP(3)
WHERE id IN ('partner-bssn', 'partner-csirt', 'partner-kampus-merdeka');
