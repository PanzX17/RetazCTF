# Audit migrasi: MySQL/MariaDB ke PostgreSQL (Supabase)

Status: hanya audit. Tidak ada kode atau database yang diubah, dan belum ada yang dijalankan di PostgreSQL.

Cakupan: 25 file di `apps/web/database/migrations/` (disebut `PHP 0000NN`) dan 24 file SQL di `apps/web/migrations/` (disebut dengan nomornya, misal `0001:27`). DDL utama ada di file SQL, file PHP hanya memanggilnya.

Cara menyetujui: sebut nomor item, misal "setuju A1-A5, B2, tolak C3".

## 0. Keputusan yang harus diambil dulu

`docs/KEPUTUSAN.md` butir 2 dan `docs/Perancangan.md` baris 260-261 menetapkan MySQL/MariaDB. Pindah ke PostgreSQL berarti kedua dokumen itu harus diubah. `AGENTS.md` juga perlu disesuaikan.

Pendekatan migrasi, pilih satu:

- **0a (saran):** buat satu set skema khusus PostgreSQL (baseline baru) dan biarkan file MySQL lama utuh. Database MySQL yang ada tidak terganggu, riwayat tetap bisa dibaca.
- **0b:** tulis ulang 24 file SQL di tempat. MySQL tidak bisa dipakai lagi.

## A. Data flag, kredensial, dan audit (tinjau paling teliti)

| No | File dan baris | Masalah | Usulan |
|---|---|---|---|
| A1 | `0006:12` `admin_audit.actor_id CHAR(36)`; juga `0001:112` | PostgreSQL mengisi `CHAR(n)` dengan spasi sampai penuh. Aplikasi menulis `'system'` (`AdminOwnerService.php:93`, `AdminMfaService.php:196`). Saat dibaca kembali nilainya berspasi, hash dihitung ulang berbeda, dan **rantai audit terbaca rusak**. | `VARCHAR(36)` |
| A2 | `0008:13` `technology_partners.id CHAR(36)`, isi di `0008:38-47` | ID pendek seperti `partner-owasp` terbaca berspasi. | `VARCHAR(36)` |
| A3 | `0002:34` `lab_instances.flag_hash`, `0002:52` `submitted_flag_hash`, `0010:14` `expected_answer_hash`, `0002:16` `descriptor_hash` (semua `CHAR(64)`) | Aman selama isinya selalu 64 karakter hex. Nilai yang lebih pendek akan diberi spasi dan gagal dibandingkan. | `VARCHAR(64)` ditambah `CHECK (length(kolom) = 64)`. Alternatif: tetap `CHAR(64)`. |
| A4 | `0001:48,82`, `0009:21`, `0011:10`, `0012:11` (hash token, sesi, kode pemulihan) | Sama seperti A3. `CHAR`/`VARCHAR` bercampur. | Samakan dengan pilihan A3 |
| A5 | `0006:18` `details_sanitized LONGTEXT` | Isinya JSON yang ikut dihitung dalam hash. `JSONB` mengubah urutan kunci dan **merusak rantai hash**. | Wajib `TEXT`, jangan `JSON`/`JSONB` |
| A6 | `0006:8` `id BIGINT AUTO_INCREMENT` | Sintaks MySQL. | `BIGINT GENERATED ALWAYS AS IDENTITY`. Jika data lama diimpor, pakai `BY DEFAULT` lalu setel ulang sequence. |
| A7 | `0001:132-142`, `0006:28-38` (trigger `SIGNAL SQLSTATE`) | Sintaks MySQL. Tanpa pengganti, log audit bisa diubah. | Fungsi `plpgsql` dengan `RAISE EXCEPTION`, trigger `BEFORE UPDATE OR DELETE`, ditambah `BEFORE TRUNCATE` |
| A8 | `PHP 000000:24-25`, `PHP 000005:24-25` | `DROP TRIGGER` di PostgreSQL wajib menyebut tabel. | `DROP TRIGGER IF EXISTS nama ON tabel` |
| A9 | Semua tabel (risiko khusus Supabase) | Skema `public` dibuka lewat Data API Supabase. Tanpa Row Level Security, pemegang `anon key` bisa membaca `users`, `sessions`, dan hash flag. | Matikan Data API, atau taruh tabel di skema privat. Aktifkan RLS tanpa kebijakan sebagai lapis kedua. |
| A10 | `config/database.php:65-79` (`mysql_audit`) | Koneksi audit memakai driver MySQL. | Driver `pgsql` dengan role terpisah yang hanya punya `SELECT` dan `INSERT` pada `admin_audit` |

## B. Sintaks yang pasti gagal

| No | File dan baris | Masalah | Usulan |
|---|---|---|---|
| B1 | 41 baris `ENGINE=InnoDB ... COLLATE=...`: `0001:30,43,61,78,91,107,121,129`; `0002:22,44,65,78,96,110`; `0003:17,34,48`; `0004:25`; `0005:29,41,55`; `0006:25`; `0007:29`; `0008:10,24`; `0009:16,27`; `0010:20,35,54,73`; `0011:17`; `0012:18`; `0015:31,47`; `0017:25`; `0018:32`; `0019:25,43`; `0020:22,42` | Tidak dikenal. | Hapus. Perbedaan collation ditangani di C1. |
| B2 | `INDEX` di dalam `CREATE TABLE`: `0001:28,29,40,41,57,58,72-74,88,89,103-105,118,119,128`; `0002:40,41,61`; `0003:13,14,30,31,46`; `0004:21,22`; `0005:24-26,39,52,53`; `0006:22-24`; `0007:22-26`; `0009:14,25`; `0010:18,32,50,68`; `0011:15`; `0012:16`; `0015:26-29,43-45`; `0017:22`; `0018:29`; `0019:22,37,38`; `0020:20,37,38` | MySQL saja. | `CREATE INDEX` terpisah. Tidak ada nama indeks ganda. |
| B3 | `UNIQUE KEY`: `0001:71`; `0002:75,93,107`; `0003:45`; `0009:24`; `0010:31,49,67`; `0011:14`; `0012:15`; `0017:21`; `0018:28` | MySQL saja. | `CONSTRAINT nama UNIQUE (kolom)` |
| B4 | `DATETIME(3)` di hampir semua file SQL | Tipe tidak ada. | `TIMESTAMP(3)` tanpa zona waktu, koneksi dan aplikasi dipatok UTC |
| B5 | `ON UPDATE CURRENT_TIMESTAMP(3)`: `0001:27,39,127`; `0002:21,39,92`; `0007:21`; `0008:9,22`; `0010:17,48` | Tidak ada di PostgreSQL. Jika hanya dihapus, `updated_at` diam-diam berhenti berubah. | Satu fungsi trigger `set_updated_at`, dipasang di 11 kolom itu |
| B6 | `ENUM`: `0003:9,10,23` | Sintaks MySQL. | `VARCHAR` dengan `CHECK (... IN (...))`, sama seperti tabel lain |
| B7 | `TINYINT(1)`: `0001:20,24,84`; `0003:26`; `0004:15,16`; `0005:7`; `0008:20`; `0023:7` | Tipe tidak ada. | `SMALLINT` dengan `CHECK (kolom IN (0,1))`. Aplikasi menulis dan membandingkan 0/1, jadi `BOOLEAN` akan memaksa banyak perubahan kode dan membuat `DEFAULT 0/1` tidak valid. |
| B8 | `TINYINT`: `0002:72,86`; `0010:27` | Tipe tidak ada. | `SMALLINT` |
| B9 | `UNSIGNED`: `0015:17,18,23`; `0017:15,17,18`; `0018:14-16,23-25`; `0020:14,15` | Tidak ada. | `INTEGER`/`SMALLINT` dengan `CHECK (kolom >= 0)` |
| B10 | `LONGTEXT`/`MEDIUMTEXT`: `0001:101,116`; `0004:14`; `0005:49`; `0007:16`; `0008:8`; `0016:11` (`0006:18` di A5) | Tipe tidak ada. | `TEXT` |
| B11 | `0005:48` `DOUBLE` | Tipe tidak ada. | `DOUBLE PRECISION` |
| B12 | `AFTER kolom`: `0007:32`; `0016:11`; `PHP 000013:16` | Tidak didukung. | Hapus klausa `AFTER` |
| B13 | `0008:33,48` `ON DUPLICATE KEY UPDATE ... VALUES()` | MySQL saja. | `ON CONFLICT (kunci) DO UPDATE SET ... = EXCLUDED....` |
| B14 | `0021:18` `WHERE BINARY email <> ...` | `BINARY` tidak ada. | `WHERE email <> LOWER(email)` |
| B15 | `PHP 000021:22` `DROP INDEX nama ON tabel` | Sintaks MySQL. | `DROP INDEX IF EXISTS nama` |
| B16 | `0024:7`, `PHP 000024:22` `MODIFY` | Sintaks MySQL. | `ALTER TABLE ... ALTER COLUMN fake_address TYPE VARCHAR(n)` |
| B17 | `PHP 000012:22` `NOW(3)` | `now()` tidak menerima argumen. | `CURRENT_TIMESTAMP(3)` |

## C. Perilaku berbeda tanpa pesan galat saat migrasi

| No | File dan baris | Masalah | Usulan |
|---|---|---|---|
| C1 | Kolom unik teks: `0001:11` email, `0001:13`, `0007:9`, `0005:34` | `utf8mb4_unicode_ci` tidak membedakan huruf besar-kecil, PostgreSQL membedakan. Bisa muncul dua akun dengan email sama beda huruf. | Indeks unik pada `lower(email)`, dan periksa semua pencarian email |
| C2 | `0003:7,22,38` `VARCHAR(36)` merujuk `users.id CHAR(36)`; `0003:6,21` | Kunci asing beda tipe. Perlu diuji, perbandingan `CHAR` dan `VARCHAR` bisa berbeda atau tidak memakai indeks. | Samakan semua kolom ID menjadi satu tipe: `VARCHAR(36)`. Tipe `UUID` tidak disarankan karena ada ID non-UUID (A1, A2). |
| C3 | JSON: `0015:40`; `0019:16`; `0020:32`; `PHP 000010:20,23,29,32` | `json` di PostgreSQL tidak punya operator kesetaraan. Kueri MySQL pada JSON gagal (lihat D). | `JSONB` untuk kolom-kolom ini saja. `descriptor_json` tetap `TEXT` karena ada hash deskriptor. |
| C4 | Semua kolom kunci asing | MySQL membuat indeks otomatis, PostgreSQL tidak. | Tambahkan indeks untuk kunci asing yang belum punya |

Tidak bermasalah: `CHECK`, `DECIMAL(5,4) DEFAULT 0.0000`, `ADD COLUMN IF NOT EXISTS`, `DROP COLUMN IF EXISTS`, `0013`, `0014`, `0022`, dan `unsignedBigInteger` di `PHP 000014`. Tidak ditemukan default tanggal nol.

## D. Di luar folder migrasi (akan gagal setelah skema pindah)

Daftar ini dari pencarian pola, bukan audit lengkap.

| No | Lokasi | Masalah |
|---|---|---|
| D1 | `ON DUPLICATE KEY` / `INSERT IGNORE`: `AiGatewayService`, `AuthService`, `AutoBanService`, `ChallengeDescriptorService`, `ChallengeScoringService` (3), `ClassService`, `RateLimitService`, `TaskProgressService` (2), `DatabaseSeeder` (6), `DemoSeeder` (14) | Harus `ON CONFLICT`. Menyangkut skor dan batas laju. |
| D2 | `LabService.php:170`, `AiGatewayService.php:108` | `<=>` menjadi `IS NOT DISTINCT FROM` |
| D3 | `AiGatewayService.php:108-109` | `"active"` dibaca sebagai nama kolom |
| D4 | `ClassSummaryService.php:62`, `LearningPathService.php:59`, `ModulProgressService.php:47` | `JSON_EXTRACT`/`JSON_UNQUOTE` menjadi `->>` |
| D5 | `SupervisorService.php:130` | `FIELD()` tidak ada |
| D6 | `JelaskanService.php:132` | Kode duplikat `23000` menjadi `23505`. Di PostgreSQL, transaksi juga batal setelah galat. |
| D7 | Pencarian `like` di `AdminUserController`, `AdminChallengeController`, `SocCaseController`, `AdminDashboardController` | Menjadi peka huruf besar-kecil, pakai `ilike` |
| D8 | `DemoSeeder.php:240,246,314-317` | `DATE_ADD`, `UUID()` |
| D9 | `phpunit.xml:25`, `tests/TestCase.php:22`, `scripts/backup-db.sh`, `scripts/restore-db.sh` | Masih khusus MySQL |

## Urutan kerja yang disarankan

1. Putuskan butir 0 dan perbarui dokumen.
2. Skema baru (A dan B), lalu uji di PostgreSQL lokal, bukan langsung di Supabase.
3. Kueri aplikasi (D), lalu seluruh tes.
4. Perilaku (C) dan pengamanan Supabase (A9, A10), dengan tes khusus untuk rantai audit, flag, dan batas laju.
