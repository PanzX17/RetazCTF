# P2-LAPORAN: autentikasi, admin, dan API

Branch: `fix/p2-auth-admin` (dari `fix/p1-lab-flag`). Dasar: `laporan/P0-BUKTI.md`. Keputusan pemilik: K1 = B (pendaftaran tetap publik dengan verifikasi email), K2 = B (login kata sandi yang aman). Nilai rahasia ditulis `[DISENSOR]`.

## 1. Ringkasan

- Selesai (15 dari 15, satu commit per temuan): T-08, T-09, T-10, T-11, T-12, T-13, T-14, T-20, T-21, T-23, T-24, T-25, T-28, T-29, T-30. Tidak terbukti: tidak ada. Tertunda: tidak ada temuan, tetapi ada bagian yang disengaja belum tertutup (bagian 5).
- `php artisan test`: 144 lulus (akhir P1) menjadi 252 lulus (1.346 assertion), 0 gagal. `vitest`: 66 lulus, 2 dilewati, tidak berubah. Garis dasar P0 adalah 115 dan 40.
- 108 tes PHP baru, setiap temuan lebih dulu ditulis dan terlihat merah. Beberapa tes lama disesuaikan ke kontrak baru, tidak ada yang dihapus, dilewati, atau dilemahkan.
- Empat migrasi skema (0011 sampai 0014) ditulis dan diterapkan **hanya ke `kancil_test`**. Database pengembangan belum disentuh; Anda yang menerapkannya setelah `mysqldump`.
- Satu dependensi Composer (`pragmarx/google2fa`) dan dua dependensi pnpm dev (`tailwindcss@3`, `chart.js`), semua dengan persetujuan Anda. `package-lock.json` tidak pernah dibuat.
- Dua keputusan Anda (K1, K2) dicatat sebagai butir 22 dan 23 di `docs/KEPUTUSAN.md`.
- Temuan keamanan baru yang penting (bagian 6, butir 1): `php artisan migrate --env=testing` **menyasar database pengembangan** di proyek ini. Saya menghindarinya.
- Cakupan CSP sebagian disengaja (halaman publik masih mengizinkan skrip inline), sesuai pilihan Anda. Perbandingan tampilan admin dilakukan lewat cakupan kelas, bukan piksel (bagian 5).

> **Pembaruan 21 November 2026:** migrasi 0011 sampai 0014 kini **sudah diterapkan ke database `kancil`** atas izin pemilik, setelah dump `backups/database/kancil_sebelum_p2.sql` (diabaikan git; `--routines` dilewati karena tabel sistem `mysql.proc` MariaDB lama tidak cocok, dan proyek ini hanya memakai tabel dan trigger). Nama database dicetak lebih dulu dan terverifikasi `kancil`. Variabel `.env` yang disebut di bagian 5 juga sudah ditambahkan, kecuali `PATCH_RUNNER_IMAGE` dan `DB_AUDIT_*`. Kalimat "belum diterapkan" di bagian 1 dan 5 mencerminkan keadaan sebelum tanggal ini.

## 2. Tabel per temuan

"Sebelum" adalah hasil tes baru terhadap kode lama, "sesudah" setelah perbaikan.

| ID | Status | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah |
| --- | --- | --- | --- | --- |
| T-08 | SELESAI | `a19c11e` | `AdminSessionTtlTest` (5); helper `adminMfaSession()` | Sebelum: `/admin` masih 200 setelah TTL hanya karena `sessions.mfa_verified=1` (4 gagal, 1 lulus). Sesudah: permintaan pertama dan kedua ke `/admin/mfa`. |
| T-09 | SELESAI | `ca299db` | `CsrfAndCookieTest` (7) | Sebelum: 6 gagal (tanpa token tetap lolos, tanpa `csrf.js`, cookie tidak `Secure`). Sesudah: 419 tanpa token. |
| T-14 | SELESAI | `711ec8c` | `MfaRateLimitTest` (5) | Sebelum: 5 gagal (tanpa batas). Sesudah: percobaan ke-6 mendapat 429, per sesi dan per IP. |
| T-20 | SELESAI | `75f45fc` | `SingleOwnerAdminTest` (6) | Sebelum: 4 gagal, 2 lulus (impor CSV dan edit pemilik sudah aman). Sesudah: admin tidak bisa dibuat atau diberikan, `$fillable` bersih. |
| T-21 | SELESAI | `47448e8` | `AdminGateTest` (6) | Sebelum: 6 gagal (`/soc` mengalihkan, email pemilik tampil). Sesudah: `/soc` 404, satu deklarasi `/hayo-admin`. |
| T-13 | SELESAI | `1ca6db1` | `ClassLeaderboardAccessTest` (5) | Sebelum: 3 gagal (tamu mendapat data). Sesudah: tamu 401, bukan anggota 403. |
| T-12 | SELESAI | `e6fe56d` | `AppealAccessTest` (11) | Sebelum: 6 gagal. Sesudah: respons identik untuk semua email, batas laju, token sekali pakai. |
| T-11 | SELESAI | `dedf865` | `PublicRegistrationVerificationTest` (12) | Sebelum: 12 gagal. Sesudah: tanpa sesi sebelum verifikasi, email pemilik dan staf ditolak. |
| T-10 | SELESAI | `33bf882` | `PasswordLoginTest` (11) | Sebelum: 10 gagal, 1 lulus. Sesudah: login aman, sandi kosong tidak lolos. |
| T-23 | SELESAI | `3c30a12` | `FlagSubmissionEfficiencyTest` (6) | Sebelum: 4 gagal, 2 lulus (indeks `flag_hash` sudah ada). Sesudah: penghitung atomik, pencarian berfilter, satu kueri. |
| T-28 | SELESAI | `4dfc2ee` | `ThreatIntelligenceRefreshTest` (4) | Sebelum: 4 gagal. Sesudah: `?refresh` diabaikan, ada perintah terjadwal. |
| T-29 | SELESAI | `5e3823b` | `PurgeDummyUsersTest` (5) | Sebelum: 5 gagal (logika lama menghapus semua non-admin). Sesudah: hanya `@example.test`, butuh TOTP. |
| T-24 | SELESAI | `208b8a8` | `AdminAuditHardeningTest` (10) | Sebelum: 9 gagal. Sesudah: HMAC berkunci, aktor benar, satu baris per aksi. |
| T-30 | SELESAI | `83f4d14` | `TotpLibraryAndReplayTest` (7) | Sebelum: 5 gagal, 2 lulus (implementasi lama sudah cocok dengan vektor RFC 6238, jadi menjadi pengaman kompatibilitas). Sesudah: pustaka dan penolakan kode ulang. |
| T-25 | SELESAI | `fc6f654` | `SecurityHeadersTest` (8) | Sebelum: 7 gagal, 1 lulus. Sesudah: header, CSP, aset lokal. |

Catatan jujur tentang proses uji:

- Beberapa tes saya sendiri sempat keliru dan sudah diperbaiki sebelum perbaikan kode: tes T-21 "`/hayo-admin` terdaftar sekali" lulus palsu karena koleksi rute Laravel menimpa duplikat (diganti pemeriksaan berkas rute); tes JSON T-08 awalnya 404 karena lupa `withCredentials()`; tes boot T-04 (dari P1) dan tes T-11 sempat terpengaruh `putenv()` yang tidak dipulihkan antar-tes (sudah dipulihkan di `tearDown`).
- T-30: pustaka mengembalikan `true`, bukan langkah waktu, bila `oldTimestamp` bernilai `null`. Tes replay menemukannya (kode yang sama diterima dua kali) dan diperbaiki dengan nilai awal `0`.
- Tes merah T-29 menjalankan logika lama terhadap `kancil_test` dan menghapus semua pengguna non-admin di sana. Itu hanya data uji dan sekaligus bukti bahayanya.
- Tes yang saya sesuaikan ke kontrak baru (bukan dilemahkan): semua tes admin memakai `adminMfaSession()`; `AdminFoundationTest` (kedaluwarsa kini ke `/admin/mfa`); `AuthAndRegistrationTest` (daftar, verifikasi, lalu login sungguhan); `AdminUserManagementTest` (dummy `@example.test` dan TOTP; atribut mati `institution` dihapus karena bukan kolom); `LecturerDashboardAndSocTest` (XSS dipindah ke `/admin/soc`, ditambah pembersihan baris bertanggal 2099 yang menumpuk 69 baris); semua `User::create` bermasukan role/status menjadi `forceCreate`.

## 3. Hasil akhir tes dibanding garis dasar P0

| Suite | Garis dasar P0 | Akhir P1 | Akhir P2 |
| --- | --- | --- | --- |
| `php artisan test` | 115 lulus, 0 gagal, 0 dilewati | 144 lulus | 252 lulus (1.346 assertion), 0 gagal, 0 dilewati |
| `npx vitest run` | 40 lulus, 0 gagal, 0 dilewati | 66 lulus, 2 dilewati | 66 lulus, 0 gagal, 2 dilewati |

Syarat "selesai bila": tes negatif baru lulus (ya); tidak lebih buruk dari garis dasar (ya); sesi admin kedaluwarsa ditolak di permintaan kedua (ya, T-08); leaderboard dan banding menolak tamu (ya, T-13, T-12); batas laju MFA berlaku (ya, T-14).

## 4. Kutipan kode sebelum dan sesudah (temuan Tinggi)

**T-08**

```php
// SEBELUM EnsureAdminTotp.php:19-21
$isVerifiedInDb = ! empty($ctx['mfaVerified']);       // hidup 8 jam, tidak pernah dicabut
$isVerifiedInSession = (bool) $request->session()->get('admin_totp_verified', false);
if (! $isVerifiedInDb && ! $isVerifiedInSession) {
// SESUDAH EnsureAdminTotp.php:21 (AdminMfaSession.php:33)
if (! AdminMfaSession::isFresh($request)) {            // waktu verifikasi <= config('admin.session_ttl_minutes')
    AdminMfaSession::forget($request);
```

**T-09**

```php
// SEBELUM bootstrap/app.php
$middleware->validateCsrfTokens(except: ['api/*']);
// AuthService.php: $secure = filter_var(env('COOKIE_SECURE', false), FILTER_VALIDATE_BOOLEAN);
// SESUDAH: pengecualian dihapus; public/js/csrf.js menambah X-CSRF-TOKEN pada fetch non-GET.
// AuthService.php:91 cookiesAreSecure(): true kecuali app()->environment('local')
```

**T-10**

```php
// SEBELUM ApiController.php (devCallback)
if ($userRow !== null && ! empty($userRow->password_hash) && $password !== '') {  // sandi kosong melewati
// SESUDAH ApiController.php:588; login baru di :457 dan AuthService.php:1002
if ($userRow->email_verified_at === null || $password === '' || ! password_verify($password, $userRow->password_hash)) {
```

**T-11**

```php
// SEBELUM AuthService::registerPublicAccount: akun baru langsung mendapat sesi
$session = $this->createSession(['userId' => $newUserId, ...]);   return [... 'sessionToken' => $session['rawToken'] ...];
// SESUDAH AuthService.php:841 dan :953
if ($this->isReservedEmail($normalizedEmail)) { return [... 'EMAIL_RESERVED' ...]; }   // pemilik dan staf
$this->issueEmailVerification($newUserId, $normalizedEmail);   // tanpa sesi sebelum tautan dipakai
```

**T-12**

```php
// SEBELUM ApiController::submitAppeal: tanpa sesi, email dicari dan dibedakan (401 / 400 / 201 / 409)
$u = DB::table('users')->where('email', $email)->first();
// SESUDAH ApiController.php:1340, AppealService.php:29
// sesi, atau token sekali pakai (hash di appeal_tokens); permintaan tautan selalu 202 dengan pesan sama
```

**T-13**

```php
// SEBELUM ApiController::classLeaderboardData
$actorRole = $ctx !== null ? (string) $ctx['user']['role'] : 'mahasiswa';   // tamu dianggap mahasiswa
// SESUDAH ApiController.php:1306, LecturerReportingService.php:472
$ctx = $this->auth->requireRole(..., ['mahasiswa', 'dosen', 'asisten', 'admin']);
// service: mahasiswa harus anggota kelas; selain itu verifyClassAccess; selainnya 403
```

**T-14**

```php
// SEBELUM: verifyMfa dan modeSwitch tanpa pembatas laju apa pun
// SESUDAH RateLimitService.php:137, ApiController.php:697, AdminDashboardController.php:425
$limit = $this->rateLimit->consumeForSessionAndIp('admin_mfa', $sessionId, $ipHash, ...);   // 5 per menit
if (! $limit['allowed']) { ... 429 + Retry-After ... }
```

## 5. Yang tertunda, belum teruji, dan butuh tindakan pemilik

**Perubahan skema (belum diterapkan ke database pengembangan).** Berkas ada di `apps/web/migrations/` dengan pembungkus di `database/migrations/`:

| Migrasi | Isi |
| --- | --- |
| `0011_appeal_tokens` | tabel `appeal_tokens` |
| `0012_email_verification` | kolom `users.email_verified_at` (akun yang tidak berawalan `pwd-sub-` otomatis dianggap terverifikasi) dan tabel `email_verification_tokens` |
| `0013_audit_hash_algorithm` | kolom `admin_audit.hash_algo` (baris lama tetap `sha256`) |
| `0014_mfa_replay_guard` | kolom `users.mfa_last_used_step` |

Terapkan setelah `mysqldump`. Catatan: setelah 0012, akun yang mendaftar sendiri dengan kata sandi (`pwd-sub-`) belum terverifikasi dan **tidak bisa masuk** sampai memverifikasi email.

**Variabel `.env` yang perlu Anda isi** (hanya nama yang diperiksa; semua belum terisi di `.env` Anda kecuali disebut):

| Variabel | Dampak bila kosong |
| --- | --- |
| `AUDIT_HMAC_KEY` | Platform menolak start di luar `testing`, dan audit admin berhenti. Hanya di platform; node lab tidak boleh memilikinya (dijaga tes). |
| `DB_AUDIT_USERNAME`, `DB_AUDIT_PASSWORD` | Wajib di luar `APP_ENV=local`. Skrip akun khusus: `docs/skrip-pengguna-audit-db.sql` (tidak dijalankan). |
| `MAIL_MAILER` dan `MAIL_*` | Bawaan kini `smtp`. Tanpa pengirim, pendaftaran dijawab 503 dan tautan banding tidak terkirim. Di lokal isi `MAIL_MAILER=log`; mailer `log` ditolak untuk email bertoken di luar `local`/`testing`. |
| (cron) `php artisan schedule:run` | Perintah `kancil:refresh-threat-intel` dijadwalkan per jam dan butuh penjadwal. |

**Pengungkapan.**

1. Saat memeriksa `--env=testing` saya menjalankan `php artisan migrate:status --env=testing`, dan itu ternyata menyasar database pengembangan (satu `SELECT` pada tabel `migrations`, hasilnya daftar status). Tidak ada tulis atau perubahan. Sebelumnya (P1) satu `SELECT count` pada `users` lewat `tinker`. Sesudah itu semua perintah `artisan` ke database saya jalankan dengan `DB_DATABASE=kancil_test` di lingkungan proses dan setelah nama database aktif tercetak `kancil_test`.
2. Karena itu migrasi tidak saya jalankan persis seperti instruksi (`--env=testing` saja). Alasannya di bagian 6, butir 1. Keempat migrasi diterapkan dengan `DB_DATABASE=kancil_test php artisan migrate --env=testing --force`, setelah nama database terverifikasi.
3. `corepack prepare pnpm@9.15.4` mengunduh pnpm ke cache pengguna (tidak mengaktifkan shim global). `pnpm add` mengubah `apps/web/package.json` dan `pnpm-lock.yaml` saja; 24 baris lockfile "terhapus" hanyalah penamaan ulang konteks peer eslint (versi 9.39.5 tidak berubah).

**`composer audit` setelah pemasangan `pragmarx/google2fa` (v8.0.3) dan `paragonie/constant_time_encoding` (v3.1.5):** 12 advisori di 5 paket yang sudah ada sebelumnya; **tidak ada** di dua paket baru. Laravel terpasang `v11.57.1`.

| Paket | Jumlah | Tingkat |
| --- | --- | --- |
| `laravel/framework` | 5 | 1 tinggi, 1 sedang, 2 rendah, 1 tidak dinyatakan |
| `symfony/http-foundation` | 4 | tidak dinyatakan |
| `symfony/http-kernel`, `symfony/routing`, `symfony/yaml` | 1 tiap paket | tidak dinyatakan |

Tidak saya perbaiki (di luar cakupan P2). Rekomendasi: pembaruan Laravel 11 dan Symfony masuk P6.

**Perbandingan tampilan admin (syarat Anda).** Dilakukan lewat cakupan kelas, **bukan perbandingan piksel**: tidak ada peramban di sini, dan CDN butuh jaringan. Hasil: 513 kelas unik di view admin dan partial yang dipakai; 338 dihasilkan Tailwind (aturan ada di `public/css/admin.css`, 27,5 KB), 165 adalah kelas kustom proyek (sudah ada di CSS proyek), dan 10 tidak dikenali. Dari 10 itu, 7 berasal dari partial non-admin (auth-modal, loader, prompt-bar) yang ikut terpindai oleh glob awal dan sekarang sudah dikeluarkan. Sisa dari admin (`py-0.2`, `soc-badge-`, `task-card`) bukan utilitas Tailwind v3 yang valid, jadi CDN pun tidak akan menghasilkannya. Konfigurasi memakai bawaan (tanpa tema kustom, preflight aktif), sama dengan Play CDN. `<link rel="stylesheet" href="/css/admin.css">` dipasang setelah `@stack('styles')` agar urutan cascade tetap sama dengan CDN yang menyuntik gaya belakangan. Tidak ada CSS yang saya tulis sendiri. **Mohon cek manual di peramban** halaman `/admin`, `/admin/pengguna`, `/admin/soc`, dan modal-modalnya, karena perilaku 38 handler yang dipindah ke `admin-actions.js` hanya teruji lewat render HTML, bukan klik sungguhan.

**Bagian yang sengaja belum tertutup.**

1. **CSP**: ketat (nonce) hanya untuk dasbor admin yang sudah lolos gerbang pemilik. Halaman publik dan halaman masuk admin (`/admin/masuk`, `/admin/mfa`, `/hayo-admin`, yang memakai layout publik) memakai CSP berbasis asal tetapi masih mengizinkan `'unsafe-inline'` untuk skrip dan gaya, karena sekitar 14 handler inline di 9 berkas publik dan lebih dari 1.000 atribut `style` belum dirapikan. Usul: P6.
2. **HSTS** hanya dikirim bila PHP melihat HTTPS (`isSecure()`). Di belakang Caddy yang memakai `:8080` tanpa TLS dan tanpa proxy tepercaya, header itu tidak akan terkirim. Pasang HSTS di lapisan yang menerminasi TLS atau konfigurasikan proxy tepercaya.
3. **Tidak ada layar** untuk meminta tautan banding atau mengirim ulang tautan verifikasi: keduanya baru berupa API (`POST /api/appeals` dengan `email`, `POST /api/auth/resend-verification`). Halaman `/banding?token=` dan `/verifikasi-email?token=` ada. Layar permintaannya adalah fitur baru di luar cakupan P2.
4. Baris audit lama (3.539 di `kancil_test`) tetap tanpa kunci karena tabel immutable; hanya baris baru yang berkunci HMAC. Pemverifikasi menolak penurunan algoritma.
5. T-23 mengubah batas kirim flag dari jendela geser menjadi jendela tetap per pengguna per tantangan.
6. Tes pendaftaran dan login tidak menguji pengiriman email sungguhan (mailer `array`).

## 6. Temuan baru (tidak diperbaiki)

1. **`--env=testing` dan `.env.testing` tidak berfungsi seperti dugaan dokumen.** `bootstrap/app.php:45` memakai `useEnvironmentPath()` ke akar repo, jadi `--env=testing` mencari `.env.testing` di akar, tidak menemukannya, lalu jatuh ke `.env` yang berisi `DB_DATABASE=kancil`. Akibatnya `php artisan migrate --env=testing` menyasar database pengembangan. Tes tetap aman hanya karena `phpunit.xml` memaksa `DB_DATABASE=kancil_test` dan `TestCase` menolak database tanpa akhiran `_test`. `apps/web/.env.testing` (termasuk kunci yang saya tambahkan sesuai permintaan) tidak ikut dimuat; kunci uji yang efektif ada di `phpunit.xml`. Usul (T-35, P6): letakkan `.env.testing` di jalur lingkungan, atau hapus ketergantungan pada `--env`.
2. **Tes membaca `.env` pengembangan** untuk rahasia (`IP_HASH_SECRET`, dll.) dan tidak membersihkan data yang mereka buat (mis. 3.539 baris audit, 69 baris `security_events` bertanggal 2099 sebelum perbaikan). Terkait T-35.
3. `POST /api/auth/register-public` masih menjawab `EMAIL_EXISTS` (409) untuk email yang sudah terdaftar, sehingga bisa dipakai untuk menebak email terdaftar. Tidak termasuk T-11 (yang menutup pra-pendaftaran dan pengambilalihan), jadi tidak saya ubah.
4. Jalur lama `/api/auth/mfa` (dipakai `mfa.blade.php`, rute `/masuk/mfa`) kini hanya menandai `sessions.mfa_verified`, yang tidak lagi memberi akses admin; pemilik tetap harus lewat `/admin/mfa`. Kemungkinan kode mati.
5. `RateLimitService` menghitung setiap percobaan (termasuk yang berhasil) dengan jendela tetap. Batas IP login kata sandi saya longgarkan ke 30 per 15 menit karena satu kelas bisa berbagi satu alamat.
6. `PageController` masih menginjeksi dependensi yang dulu dipakai `soc()` (kini dihapus). Kode mati kecil, P6.
7. Skrip aset admin: `public/js/chart.umd.js` (210 KB) dan `public/css/admin.css` adalah berkas hasil build yang di-commit; versi chart.js terpin lewat `pnpm-lock.yaml` (4.6.1).
8. Tes `LecturerDashboardAndSocTest` dulu rapuh terhadap data yang menumpuk; perbaikan di sini hanya membersihkan baris bertanggal 2099, bukan membuat seluruh suite terisolasi.
