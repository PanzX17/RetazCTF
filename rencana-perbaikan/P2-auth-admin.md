# P2: autentikasi, admin, dan API

Status: MENUNGGU (aktifkan setelah P1 selesai dan ditinjau, dan K1 serta K2 di `02-KEPUTUSAN.md` terisi). Branch: `fix/p2-auth-admin`. Alat: Claude Code, mulai dengan plan mode. Laporan: `laporan/P2-LAPORAN.md`.

## Dasar

`laporan/P0-BUKTI.md` (kerjakan hanya yang TERBUKTI atau SEBAGIAN), `docs/KEPUTUSAN.md` (terutama #3 gerbang admin dan #18 pemilik tunggal), dan keputusan K1 dan K2. Aturan keras di `00-ATURAN.md` berlaku penuh. Bila K1 atau K2 kosong, kerjakan temuan lain dan tunda T-10 dan T-11 dengan catatan di laporan.

## T-08: sesi pendek admin

Simpan waktu verifikasi MFA dan tolak bila lebih tua dari TTL admin (`config/admin.php`, dibaca dari satu tempat; pesan galat juga membaca nilai itu). Ganti logika `ATAU` di `EnsureAdminTotp` menjadi pemeriksaan TTL. Tes: permintaan PERTAMA dan KEDUA setelah TTL lewat sama-sama diarahkan ke `/admin/mfa`.

## T-09: CSRF dan cookie

Hapus pengecualian `api/*` dari `validateCsrfTokens`; kirim header `X-CSRF-TOKEN` dari semua `fetch` di view dan JS; tambahkan `@csrf` pada form logout. Cookie `Secure` bernilai true di luar `APP_ENV=local`. Tes: POST `/api/*` tanpa token mendapat 419.

## T-10: login kata sandi (ikuti K2)

Apa pun pilihannya, hapus pemeriksaan yang melewati `password_verify` saat sandi kosong, dan batasi `devCallback` hanya untuk `APP_ENV` local atau testing. K2 = A: hapus formulir kata sandi dari modal masuk. K2 = B: buat endpoint login kata sandi dengan `password_verify`, batas laju, dan kata sandi wajib.

## T-11: pendaftaran (ikuti K1)

Apa pun pilihannya: tolak email pemilik (`ADMIN_OWNER_EMAIL`) dan email staf pada pendaftaran publik, dan jangan membuat akun admin dari pendaftaran. Tambahkan keputusan ke `docs/KEPUTUSAN.md` sebagai butir baru. K1 = A: wajib token kelas dan email kampus. K1 = B: tambah verifikasi kepemilikan email.

## T-12: banding

`POST /api/appeals` wajib sesi, atau token banding sekali pakai yang dikirim ke akun yang ditangguhkan; samakan pesan galat untuk email terdaftar dan tidak; pasang `RateLimitService`.

## T-13: leaderboard

`classLeaderboardData` wajib sesi dan keanggotaan kelas (mahasiswa anggota, dosen pemilik, atau admin); selain itu 403. Tes untuk tamu dan mahasiswa kelas lain.

## T-14: batas laju MFA

Pasang `RateLimitService` (5 percobaan per menit per sesi dan per IP) pada `/api/auth/mfa` dan `/admin/mode/switch`; hapus `/api/auth/mfa` lama bila tidak dipakai; `modeSwitch` memakai `AdminMfaService`. Tes: percobaan ke-6 mendapat 429.

## T-20: pemilik tunggal

Hapus `admin` dari peran yang bisa diberikan di `AdminUserController` (store dan update). `requireRole` untuk admin juga memeriksa pemilik. Di model `User`, `role`, `status`, `password_hash` keluar dari `$fillable`.

## T-21: gerbang admin

Hapus rute `/soc` lama atau jadikan 404 untuk non-pemilik; hapus rute `/hayo-admin` yang terdaftar ganda; jangan cetak email pemilik di halaman masuk; sidebar admin menaut ke `/admin`.

## T-23: batas kirim flag

Pindahkan hitung dan sisip ke `RateLimitService` atomik; cari flag asing dengan `WHERE flag_hash = ?` bukan memindai semua bilik; ganti kueri dalam loop di `LecturerReportingService` dengan satu kueri `whereIn`.

## T-24: audit log

Perbaiki akses array `admin_user` di `AdminChallengeController` supaya `actor_id` benar; hilangkan pencatatan ganda (middleware dan controller); catat GET daftar pengguna. Hash rantai memakai HMAC dengan kunci dari env. Koneksi audit memakai pengguna DB terpisah yang hanya punya INSERT dan SELECT (tulis skrip SQL-nya di `docs/`, jangan dijalankan). `verifyChain` memakai `chunkById`.

## T-25: header dan CDN admin

Tambahkan middleware header keamanan (CSP berbasis nonce, HSTS di produksi, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`). Hapus skrip CDN (tailwind dan chart.js) dari halaman admin dan layani dari berkas lokal. Bila ini membutuhkan `npm install`, berhenti dan minta persetujuan.

## T-28: threat-intel

Hapus parameter `refresh` dari endpoint publik; refresh hanya oleh admin atau job terjadwal.

## T-29: purgeDummy

Hapus email pribadi tertulis di kode; hanya hapus akun bertanda `is_dummy` (atau domain `@example.test`), dengan konfirmasi TOTP.

## T-30: TOTP

Ganti implementasi TOTP dan base32 buatan sendiri dengan pustaka mapan, dan tolak kode yang sama dua kali dalam jendela yang sama. Jelaskan pustaka yang dipilih di rencana sebelum memasangnya dan minta persetujuan, karena `composer require` butuh jaringan.

## Selesai bila

Tes negatif baru lulus; `php artisan test` tidak lebih buruk dari garis dasar P0; sesi admin yang kedaluwarsa ditolak di permintaan kedua; leaderboard dan banding menolak tamu; batas laju MFA berlaku.
