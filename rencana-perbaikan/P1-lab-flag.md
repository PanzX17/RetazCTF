# P1: kunci mesin lab dan flag

Status: MENUNGGU (aktifkan setelah laporan P0 ditinjau). Branch: `fix/p1-lab-flag`. Alat: Claude Code, mulai dengan plan mode. Laporan: `laporan/P1-LAPORAN.md`.

## Dasar

`rencana-perbaikan/laporan/P0-BUKTI.md`: kerjakan hanya temuan berstatus TERBUKTI atau SEBAGIAN. Aturan keras di `00-ATURAN.md` berlaku penuh. Tujuh temuan dikerjakan berurutan, satu commit per temuan.

## T-01: flag asli bocor ke peramban (Kritis)

Hapus `stubSimulatedFlag` dari `ChallengeScoringService`, dari view `tantangan-show.blade.php` (termasuk tombol "Salin ke Kolom Flag" dan JS-nya), dan `dynamicFlagForTesting` dari respons orchestrator (`orchestrator.ts`, `server.ts`, `OrchestratorClient.php`). Tes yang butuh flag memakai helper khusus tes di `tests/Support` yang menghitung flag dari rahasia `.env.testing`; helper itu tidak boleh ada di `app/`. Perbarui tes lama yang memakai `stubSimulatedFlag` (mis. `ChallengeAndScoringTest`).

Tes baru: `GET /api/challenges/{id}` dengan bilik aktif; respons JSON dan HTML tidak memuat pola `KANCIL{` dan tidak memuat kunci `stubSimulatedFlag` atau `dynamicFlagForTesting`.

## T-02: kunci jawaban analisis kode bocor (Kritis)

`vulnerableLines` dan isi berkas yang membocorkan jawaban tidak boleh dikirim ke peserta. Verifikasi jawaban hanya di server. Tes: respons peserta untuk tantangan analisis kode tidak memuat kunci `vulnerableLines`.

## T-03: patch dijalankan di host (Kritis)

Jalankan harness patch di kontainer sementara: tanpa jaringan (`--network=none`), runtime `runsc`, rootfs baca-saja, `--cap-drop=ALL`, `no-new-privileges`, batas pids, memori, CPU, dan waktu, pengguna non-root, direktori kerja sementara yang dihapus setelahnya, dan lingkungan BERSIH (hanya `KANCIL_CORRELATION_ID`; jangan meneruskan `process.env`). Ini kode orchestrator, jadi boleh memakai Docker CLI.

Tes integrasi (lewati otomatis bila Docker tidak ada): patch yang memanggil `getenv` untuk rahasia tidak mendapat nilai, dan patch yang membuka koneksi keluar gagal. Hapus klaim isolasi di `scripts/verify-runner-isolation.sh` yang tidak benar-benar diuji.

## T-04: rahasia bawaan di kode (Kritis)

Hapus SEMUA nilai bawaan rahasia (`CryptoService.php`, `OrchestratorClient.php`, `services/orchestrator/src/auth.ts` dan `orchestrator.ts`, `scripts/backup-db.sh` dan `restore-db.sh`, `database/seeders/DatabaseSeeder.php` untuk rahasia TOTP).

- Gagal-tertutup: aplikasi dan orchestrator menolak boot di luar `APP_ENV=testing` bila env wajib kosong, dengan pesan yang menyebut NAMA variabel saja.
- Perbarui `.env.example` dengan semua nama variabel tanpa nilai.
- Skrip backup membaca kunci dari env dan gagal (`exit 1`) bila kosong atau bila `mysqldump` gagal; kirim kata sandi lewat env (`MYSQL_PWD`, `openssl -pass env:`), bukan argumen CLI.
- Seeder: bangkitkan rahasia TOTP acak dan tampilkan sekali di terminal.
- Pastikan `backups/` ada di `.gitignore` dan tidak ada berkas cadangan yang dilacak (pemilik sudah menjalankan `git rm --cached`; verifikasi dengan `git ls-files backups/`).

## T-05: telemetri tanpa autentikasi (Tinggi)

`POST /api/v1/telemetry/anomalies` wajib tanda tangan HMAC (rahasia khusus telemetri dari env) dan hanya menerima koneksi dari alamat agen (konfigurasi env). Tes: permintaan tanpa atau dengan tanda tangan salah mendapat 401 dan tidak memanggil `killInstance`.

## T-06: platform memalsukan bilik dan memegang rahasia flag (Tinggi)

Fallback `OrchestratorClient::handleLocalDevFallback` hanya aktif bila `APP_ENV` adalah `local` atau `testing` DAN `ORCHESTRATOR_FALLBACK=1`; di luar itu lempar `AppErrorException` 503 dengan pesan generik.

Pindahkan pembuatan flag sepenuhnya ke orchestrator: orchestrator mengembalikan `flagHash` (bukan flag) saat spawn, platform hanya menyimpan hash dan membandingkan dengan `hash_equals`. `FLAG_HMAC_SECRET` dihapus dari platform. Sesuaikan tes dengan `FakeOrchestrator` yang mengembalikan hash dari flag yang diketahui tes. **Jelaskan perubahan kontrak ini di rencana SEBELUM mengubah dan tunggu persetujuan.**

## T-07: gVisor gagal-terbuka (Tinggi)

Di `sandbox.ts` dan `orchestrator.ts`, bila `runsc` tidak tersedia, tolak spawn kecuali `ORCHESTRATOR_ALLOW_RUNC=1` dan lingkungan development; bilik yang berjalan dengan `runc` diberi label jelas di status. Tes: tanpa `runsc` dan tanpa opt-in, spawn ditolak.

## Selesai bila

Tes negatif baru lulus untuk semua temuan; `php artisan test` dan `vitest` tidak lebih buruk dari garis dasar P0; `git ls-files backups/` kosong; aplikasi gagal boot dengan pesan jelas bila env wajib kosong.
