# P0: verifikasi dan garis dasar

Status: AKTIF. Branch: `fix/p0-verifikasi`. Alat: Claude Code, mode default. **Tahap ini hanya membaca dan menjalankan tes. Jangan mengubah kode, jangan commit.** Laporan: `rencana-perbaikan/laporan/P0-BUKTI.md`.

## Tujuan

Dua auditor sebelumnya menulis laporan statis; sebagian temuan hanya dilaporkan satu pihak. Buktikan atau bantah. Bangun garis dasar tes yang dipakai tahap berikutnya.

## Larangan tambahan khusus P0

Dilarang: `git commit/checkout/reset/stash`, `composer install/update`, `npm install`, `migrate` pada database selain `kancil_test`, perintah jaringan. Satu-satunya yang boleh ditulis: `rencana-perbaikan/laporan/` dan `STATUS.md`.

## Langkah 1: garis dasar tes

Pastikan `apps/web/.env.testing` ada dan `DB_DATABASE`-nya `kancil_test`. Jika tidak, berhenti dan laporkan. Jika ya, jalankan satu kali `php artisan test` dari `apps/web`. Jika `services/orchestrator/node_modules` sudah ada, jalankan juga `npx vitest run` di sana (jangan install apa pun). Catat jumlah lulus, gagal, dilewati, dan pesan galat tiap tes yang gagal.

## Langkah 2: verifikasi temuan

Untuk tiap temuan, tulis status TERBUKTI, TIDAK TERBUKTI, atau SEBAGIAN, dengan bukti `file:baris` dan kutipan kode asli (maksimal 15 baris). Lokasi awal ada di `01-TEMUAN.md`.

- **T-04.** Jalankan `git ls-files backups/` dan `git log --all --oneline -- backups/`. Cari semua nilai bawaan rahasia di kode (`CryptoService.php`, `OrchestratorClient.php`, `services/orchestrator/src/auth.ts`, `orchestrator.ts`, `scripts/backup-db.sh`, `scripts/restore-db.sh`, `database/seeders/DatabaseSeeder.php`). Daftar lokasinya saja; sensor nilainya.
- **T-02.** Apakah respons `GET /api/challenges/{id}` memuat `vulnerableLines` atau isi sumber berkas analisis kode sebelum flag terpecahkan? Telusuri `ChallengeScoringService::getChallengeDetailForUser` dan `OrchestratorClient::getAnalysisFiles` sampai sumber datanya.
- **T-05.** Baca `services/orchestrator/src/server.ts` dan `telemetry.ts`. Apakah `POST /api/v1/telemetry/anomalies` dapat dipanggil tanpa tanda tangan, dan apa yang dilakukan severity `critical`? Apakah port orchestrator dibatasi oleh `infra/firewall` atau `docker-compose.yml`?
- **T-08.** Telusuri alur sesi pendek admin: `AdminDashboardController::verifyMfa`, `EnforceAdminShortSession`, `EnsureAdminTotp`. Apakah permintaan KEDUA setelah TTL admin lewat tetap lolos karena `sessions.mfa_verified` masih 1? Jelaskan urutan eksekusinya langkah demi langkah.
- **T-12.** `ApiController::submitAppeal` tanpa sesi: apa yang dikembalikan untuk email terdaftar dan yang tidak? Apakah ada batas laju?
- **T-13.** Baca `LecturerReportingService::getClassLeaderboard` sampai selesai. Apakah pemanggil tanpa sesi atau bukan anggota kelas menerima data? Ini temuan yang diperdebatkan: satu auditor bilang aman, satu bilang terbuka. Putuskan berdasarkan kode.
- **T-14.** Apakah `POST /api/auth/mfa` dan `POST /admin/mode/switch` memakai pembatas laju apa pun (`RateLimitService`, `RateLimiter`, middleware `throttle`)?
- **T-18.** Apakah tantangan yang dibuat lewat `AdminChallengeController::store` dapat dibuka lewat `/tantangan/{id}` dan di-spawn? Telusuri sampai `ChallengeDescriptorService`.

## Langkah 3: laporan

Tulis `laporan/P0-BUKTI.md` dengan: (1) ringkasan tes (angka dan tes gagal), (2) tabel ID | Status | Bukti (`file:baris`) | Kutipan | Cara mereproduksi (satu kalimat, tanpa menjalankan serangan) | Usulan tes otomatis, (3) hal yang tidak bisa dibuktikan. Perbarui `STATUS.md`, tampilkan ringkasan di chat, lalu berhenti.
