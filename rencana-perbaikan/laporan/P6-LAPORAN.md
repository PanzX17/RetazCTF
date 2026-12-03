# P6-LAPORAN: rapikan dan operasional

Branch: `chore/p6-rapi` (dari `feat/p5-peran-ai`). Dasar: `rencana-perbaikan/P6-rapi.md`, `docs/KEPUTUSAN.md`, `AGENTS.md`. Nilai rahasia ditulis `[DISENSOR]`.

**Catatan proses.** Tahap ini dikerjakan atas instruksi pemilik "lanjut hingga P terakhir, sesuai rekomendasi, jangan bertanya", padahal `TAHAP AKTIF` di `STATUS.md` masih P5 dan P6 berstatus DRAFT. Baris `TAHAP AKTIF` tidak saya ubah. Keputusan K3 (Kotak Serang) dan K5 (arah dokumen) yang masih kosong saya isi dengan rekomendasi A, dicatat di `02-KEPUTUSAN.md`; pemilik dapat membaliknya.

## 1. Ringkasan

- Selesai (5 dari 5): T-33, T-34, T-36, T-37, T-38. Satu bagian T-38 sengaja ditunda: pemecahan berkas besar (bagian 5 butir 1). Penghapusan `apps/web/src/` yang semula ikut ditunda sudah dikerjakan (bagian 8).
- `php artisan test`: 574 lulus (akhir P5) menjadi **599 lulus (3.704 assertion)**, 0 gagal. Orchestrator: 66 menjadi **72 lulus, 2 dilewati**. `packages/shared`: 62 menjadi **65 lulus**. Playwright: `landing.spec.ts` 5 lulus; `fase-1` dan `auth-modal-and-roles` gagal karena sebab lama (bagian 5).
- Dua migrasi baru: `0021` (tujuh indeks, email huruf kecil) dan `0022` (menonaktifkan tiga mitra bawaan). **Saat laporan ini pertama ditulis keduanya hanya diterapkan ke `kancil_test`; keduanya kini sudah diterapkan ke `kancil` (bagian 8).**
- Tanpa dependensi baru. Lima dependensi dihapus: `@hugeicons/core-free-icons` dan `@hugeicons/react`, lalu `arctic`, `mysql2`, dan `otpauth` (bagian 8).
- Tanpa Docker dan tanpa jaringan luar. `docker-compose.yml` tidak divalidasi dengan `docker compose config` karena itu butuh Docker.

## 2. Tabel per temuan

| ID | Status | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah |
| --- | --- | --- | --- | --- |
| T-33 | SELESAI | `perf(T-33)` | `DatabaseIndexesTest` (9) | Sebelum: 9 dari 9 gagal. Sesudah: lulus. Pencarian email memakai indeks unik (`EXPLAIN`) dan tidak ada `LOWER(email)` tersisa di `app/`. |
| T-34 | SELESAI | `chore(T-34)` | `ComposeFileTest` (4) | Sebelum: 3 dari 4 gagal. Sesudah: lulus. Redis dihapus (tidak dipakai), MariaDB ditambahkan, PostgreSQL dipertahankan hanya untuk orchestrator, tanpa kata sandi tertulis. |
| T-36 | SELESAI | `feat(T-36)` | `LandingPageTest` (6) | Sebelum: 6 dari 6 gagal. Sesudah: lulus. |
| T-37 | SELESAI | `docs(T-37)` | `DocsInSyncTest` (5) | Dokumen mengikuti kode (K5 = A). Satu tes sempat merah karena diagram masih menyebut `admin.localhost`, lalu diperbaiki. |
| T-38 | SEBAGIAN | `chore`, `fix` (injeksi), `fix` (logout), `style` (Pint); lalu `1635e9a`, `c614f09`, `5b1e7dc` (bagian 8) | `flag-files.test.ts` (shared 3, orchestrator 4 dan 2), `LogoutRedirectTest` (1) | Injeksi: tes "tantangan lain tidak menerima berkas" merah terhadap kode lama, hijau sesudahnya. Logout: merah, lalu hijau. Pint: 177 berkas, `pint --test` lulus. |

## 3. Hasil akhir tes dibanding garis dasar

| Suite | P0 | Akhir P4 | Akhir P5 | Akhir P6 |
| --- | --- | --- | --- | --- |
| `php artisan test` | 115 | 466 | 574 | **599**, 0 gagal |
| `vitest` orchestrator | 40 | 66 (2 dilewati) | tidak dijalankan | **72** (2 dilewati) |
| `vitest` `packages/shared` | 7 | 62 | tidak dijalankan | **65** |
| Validator deskriptor tantangan | | | | 6 dari 6 lulus |

## 4. Kutipan sebelum dan sesudah

**Injeksi berkas bilik (`services/orchestrator/src/orchestrator.ts`).** Sebelum, setiap bilik menerima dua berkas yang hanya dimaksudkan untuk tantangan 01, termasuk kata sandi basis data tertanam:

```ts
const injectedFiles = [
  { path: "/var/www/html/public/config.php.bak", content: `<?php ... define('DB_PASS', 'p4ssw0rd_inv_2026'); ... '${rawFlag}' ...` },
  { path: "/var/www/flag.txt", content: `${rawFlag}\n` },
];
```

Sesudah, berkas dideklarasikan per tantangan di `flag.files` pada deskriptor, divalidasi (di bawah `/var/www`, tanpa `..`, paling banyak 5, isi 2000 karakter) dan diperiksa lagi sebelum ditulis:

```ts
const injectedFiles = buildInjectedFiles(descriptor, rawFlag);
```

## 5. Tertunda dan belum diuji

1. **Pemecahan `ApiController` (1.857 baris), `ChallengeScoringService` (1.253), dan `AuthService` (1.255)** ditunda. Rencana tahap menyebutnya "boleh ditunda"; memecah tiga berkas itu sekaligus berisiko tinggi dan tidak punya pelindung selain tes yang ada.
2. **`apps/web/src/` sudah dihapus** (bagian 8). Butir ini semula menunda penghapusan karena empat suite Vitest dan satu helper e2e dianggap masih memakainya; ternyata helper e2e tidak mengimpornya, dan keempat suite punya padanan PHPUnit.
3. **Tampilan profil publik diperiksa di Chromium** (`apps/web/e2e/landing.spec.ts`, 5 tes lulus; server `artisan serve` dengan `DB_DATABASE=kancil_test`): terang dan gelap, lebar 1280 dan 390 px, tanpa gulir horizontal, tanpa galat JS, empat bagian utama terlihat, klaim yang dibuang tidak muncul. Tangkapan layar dinilai dengan mata untuk hero terang desktop dan hero gelap ponsel. Yang belum: kontras diukur dengan alat, dan perilaku animasi muncul (diuji dengan `reducedMotion: reduce`).
4. **Dua spesifikasi Playwright lama yang menyentuh landing gagal karena sebab yang sudah ada sebelumnya, bukan karena perubahan P6:** `fase-1.spec.ts` berhenti di baris 44 karena modal masuk (`#auth-modal`) terbuka di `/masuk` dan menutupi tombol tema; `auth-modal-and-roles.spec.ts` mengarah ke port 8001 dan mencari tautan `/dosen` di dalam `nav.launch-nav-links`, padahal tautan itu ada di luarnya (navigasi tidak diubah di P6). Langkah logout yang saya ubah di `fase-1.spec.ts` (baris 161) belum tercapai, jadi perubahannya tetap belum dijalankan. Keduanya perlu diperbaiki di tahap tersendiri.
5. **`pnpm-lock.yaml` saya sunting manual** karena `pnpm` tidak terpasang di mesin ini (entri `@hugeicons/*` dan `react` dibuang; kemudian entri `arctic`, `mysql2`, `otpauth` pada `importers` `apps/web`). Entri paket yatim (misalnya `@oslojs/*`, `aws-ssl-profiles`) masih ada di lockfile. Jalankan `pnpm install` untuk memastikan konsisten dan membersihkannya.
6. **Migrasi `0021` dan `0022` sudah diterapkan ke database `kancil`** pada 22 November 2026, bersama `0020` yang juga masih tertunda (bagian 8). `0021` mengubah email menjadi huruf kecil.
7. Warna profil publik mewarisi token `globals.css` (lihat temuan baru 1).

## 6. Temuan baru (tidak diperbaiki atau diputuskan sendiri)

1. **Palet warna.** `.agents/rules/desain.md` menetapkan kertas hangat dan aksen bata (`#F3EFE6`, `#B3402A`), tetapi `public/css/globals.css` memakai palet biru siber (`#f8fafc`, `#0043ff`, gelap `#020021`) dan komentarnya mengklaim mengikuti `desain.md`. Landing baru mengikuti `globals.css` agar konsisten dengan situs. Menyamakan keduanya menyentuh seluruh situs dan butuh keputusan pemilik.
2. **Bilik selain tantangan 01 tidak lagi menerima berkas flag.** Tantangan 00 membaca `KANCIL_INSTANCE_FLAG` dari lingkungan, yang tidak pernah di-set orchestrator (`orchestrator.ts` hanya mengatur `KANCIL_INSTANCE_ID` dan `KANCIL_CHALLENGE_ID`). Tantangan 02, 03, 04, dan 07 tidak punya mekanisme flag di bilik. Perlu dicek terhadap rancangan sebelum tantangan itu dipakai sebagai tantangan flag sungguhan.
3. **Berkas ganda atau usang di akar repositori:** `ALUR_SISTEM_KANCIL.md` (salinan lama dari 2 November, belum disinkronkan), `REVIEW_DAN_REVISI.md`, `REVIEW_DAN_REVISI_UI_UX.md`, `DOKUMENTASI_UI_UX_LENGKAP.md`. Tidak ada di daftar T-37, jadi tidak disentuh.
4. **Tabel database tes tidak dibersihkan antartes.** Tabel seperti `explanation_evaluations` menumpuk (504 baris saat diperiksa). Satu tes 5.1 bergantung pada `first()` dan gagal secara acak; saya perbaiki (`552f569`). Tes lain dengan pola serupa mungkin ada.
5. **`php artisan migrate --env=testing` memakai `.env`, bukan `.env.testing`,** sehingga mengenai database pengembangan. Gunakan `DB_DATABASE=kancil_test php artisan migrate --force`. Akibatnya migrasi `0019` (P5) sempat masuk ke database `kancil`.
6. Migrasi `0008` menanam logo BSSN dan CSIRT sebagai data awal. `0022` menonaktifkannya; sebaiknya migrasi seed itu sendiri tidak lagi menanam lembaga yang belum diizinkan (butir 21 `KEPUTUSAN.md`: "logo institusi tanpa izin").

## 7. Selesai bila

Indeks ada (tes). `docker-compose.yml` sesuai MySQL/MariaDB, tanpa Redis (tes). Landing bersih dari klaim tak terverifikasi (tes; tampilan belum dirender, bagian 5 butir 3). Dokumen sinkron dengan kode pada butir yang tertulis (tes). Pint lulus (`pint --test`). Satu butir T-38 (pemecahan berkas besar) ditunda dengan alasan di atas.

## 8. Pembaruan 22 November 2026

Dikerjakan setelah laptop pemilik mati karena kehabisan baterai pada malam 21 November. Yang dilakukan dan hasilnya:

**Pemeriksaan pascagangguan.** `git fsck` bersih, tidak ada berkas kunci atau berkas sementara tersisa, dan pekerjaan terakhir (commit `da21f38`) utuh. `php artisan test`: 599 lulus (3.704 assertion). Tidak ada tanda proses yang terputus.

**Migrasi ke database `kancil`.** Migrasi `0020`, `0021`, dan `0022` masih `Pending`. Sebelum dijalankan, database dicadangkan ke `backups/database/kancil_sebelum_p6-migrasi.sql` (41 tabel; berkas diabaikan git). Setelah `php artisan migrate --force`, status `Pending` menjadi 0 dan `php artisan test` tetap 599 lulus. Cadangan dibuat tanpa `--routines` karena tabel sistem `mysql.proc` belum di-upgrade dari MariaDB 10.1 ke versi yang berjalan; skrip `scripts/backup-db.sh` tidak dipakai karena butuh `BACKUP_ENCRYPTION_KEY` dan akan menghapus cadangan terenkripsi yang lebih lama dari tujuh hari.

**Penghapusan kode mati Next.js (sisa T-38).**

| Commit | Isi |
| --- | --- |
| `1635e9a` | Hapus empat suite Vitest lama (`auth-and-registration`, `authz-and-idor`, `challenges-and-scoring`, `rate-limit`). Padanan: `AuthAndRegistrationTest`, `AuthzAndIdorTest`, `RateLimitTest`, `ChallengeAndScoringTest`, tes `flag-files` orchestrator. |
| `c614f09` | Hapus `apps/web/src/` dan alias `@` di `vitest.config.ts` dan `apps/web/tsconfig.json`. |
| `5b1e7dc` | Hapus `arctic`, `mysql2`, `otpauth` dari `apps/web/package.json` dan `importers` lockfile. |

Alasan: keempat suite menulis ke database pengembangan `kancil` lewat `DATABASE_URL`, dan penjalan migrasi SQL lamanya bentrok dengan skema Laravel (`Duplicate key name 'idx_security_events_case_id'`). Laporan P4 sudah mencatat `vitest run` dari akar gagal sejak sebelum P4 karena warisan ini. Tidak ada kode aplikasi, orchestrator, atau skrip yang mengimpor `src/`; sisa referensinya hanya dua entri konfigurasi, keduanya dibuang.

**Hasil akhir.** `php artisan test`: 599 lulus. `vitest run` dari akar: 17 berkas, 137 lulus, 2 dilewati (72 orchestrator dan 65 `packages/shared`, sama dengan angka di bagian 1), dengan syarat di butir A di bawah.

**Belum diuji atau perlu keputusan.**

- **A. `vitest run` butuh empat variabel lingkungan.** `FLAG_HMAC_SECRET`, `ORCHESTRATOR_API_SECRET`, `LAB_PROXY_HMAC_SECRET`, dan `TELEMETRY_HMAC_SECRET`. Tanpa itu sebagian tes orchestrator gagal (bukan bug kode). Saya mengisinya dengan nilai uji sementara lewat perintah, tidak disimpan. Perlu diputuskan apakah tes mengisi nilai ujinya sendiri.
- **B. Playwright tidak dijalankan** setelah penghapusan. Helper e2e `db.ts` tidak mengimpor `src/`, jadi risikonya kecil.
- **C. Dua dependensi lain di `apps/web/package.json` kemungkinan tak terpakai** dan sengaja tidak disentuh: `zod` (sudah ada di `packages/shared`) dan `tsx` (hanya dipakai orchestrator).
- **D. Galat TypeScript lama:** `apps/web/e2e/modul-perbaiki.spec.ts:129` (`sent.patch_diff` mungkin `undefined`). Terbukti sudah ada sebelum perubahan ini; tidak diperbaiki.
- **E. `mysql_upgrade` belum dijalankan** (lihat cadangan di atas). Itu mengubah tabel sistem MariaDB, jadi diserahkan kepada pemilik.
- **F. Satu stash lama** (`stash@{0}`, dibuat di atas `41cc53e`) berisi hanya `docs/bukti/fase-1/01-masuk-terang.png` yang membesar dari 96 KB menjadi 930 KB. Tidak disentuh.
