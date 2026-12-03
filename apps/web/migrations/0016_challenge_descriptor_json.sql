-- =============================================================================
-- 0016_challenge_descriptor_json.sql (MySQL / MariaDB LAMPP)
-- T-18: satu skema deskriptor dan satu sumber kebenaran.
--
-- Tantangan buatan admin tidak punya folder di challenges/. Deskriptor kanonik-nya (skema yang sama
-- dengan challenge.yaml, mode "content") disimpan di kolom ini, dan descriptor_hash menjadi hash
-- SHA-256 dari isi kolom ini. Deskriptor tidak pernah memuat jawaban tugas (hanya hash di tabel tasks).
-- Baris tantangan dari repositori membiarkan kolom ini NULL: berkasnya tetap sumber kebenarannya.
-- =============================================================================

ALTER TABLE challenges ADD COLUMN IF NOT EXISTS descriptor_json LONGTEXT NULL AFTER descriptor_hash;
