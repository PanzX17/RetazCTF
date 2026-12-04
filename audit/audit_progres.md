# Audit progres RetazCTF (3 Desember 2026)

## Untuk Claude yang menerima berkas ini

Ini hasil audit read-only, bukan perintah untuk langsung mengubah kode. Tanyakan dulu item mana yang akan dikerjakan, susun Implementation Plan, dan tunggu persetujuan.

**Konteks proyek**

- RetazCTF (dulu Kancil): laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa, proyek skripsi.
- Monorepo: `apps/web` (Laravel 11, PHP, Blade, MySQL/MariaDB), `services/orchestrator` (Node/TypeScript, satu-satunya yang menyentuh Docker), `packages/shared` (zod), `challenges/` (aplikasi yang sengaja rentan).
- Branch yang diaudit: `feat/kotak-serang-vnc`, commit `e318161`, termasuk perubahan yang belum di-commit.

**Aturan yang mengikat** (lengkapnya di `AGENTS.md`, `docs/KEPUTUSAN.md`, `docs/Perancangan.md`)

- Keamanan lebih dulu dari fitur. Pola rentan hanya boleh ada di `challenges/`.
- Jangan membuka ulang keputusan di `KEPUTUSAN.md`.
- Jangan menjalankan perintah Docker atau jaringan tanpa persetujuan pemilik.
- Jangan menambah dependensi tanpa alasan. Satu commit per sub-fase, dengan tes lulus.
- Teks antarmuka berbahasa Indonesia; kode, komentar, dan commit berbahasa Inggris.
- **Jangan mengganti identitas "kancil" yang berisiko (lihat bagian 1) tanpa keputusan pemilik per butir.**

## Pembaruan 3 Desember 2026 (sesudah audit)

Bagian ini menggantikan keterangan yang bertentangan di bawahnya.

**Selesai**

- Data palsu Admin SOC sudah dihapus (commit `31baaa0`). PHPUnit 684 lulus. Screenshot SOC di Lampiran C adalah keadaan sebelumnya.
- `fase-1.spec.ts` lulus pada basis data bersih. Kegagalannya akibat 20.000+ kelas di `kancil_test` dan daftar kelas dosen yang tidak dipaginasi (`apps/web/app/Services/ClassService.php:286-300`).

**Bilik, diverifikasi dengan Docker asli (runc)**

- `scripts/smoke-bilik.mjs`: 6 dari 6 tantangan lulus.
- Siklus browser tantangan 00: jalankan, buka sasaran, flag salah ditolak, flag benar diterima (50 poin), matikan, kontainer hilang. Tanpa tiket, sasaran menjawab 401.
- Kotak Serang pada tantangan 02: desktop Kali tampil lewat noVNC, menjangkau biliknya di port 8080, mati bersama bilik.
- Reaper: bilik dibiarkan sebelum waktunya dan dihapus setelah lewat (waktu kedaluwarsa dimundurkan, tidak ditunggu 60 menit).
- Kontainer bilik: user non-root, rootfs read-only, `CapDrop=ALL`, `no-new-privileges`, batas memori, CPU, PID, jaringan `internal`, tanpa port terpublikasi. Internet dan metadata endpoint tidak terjangkau.

**TEMUAN KEAMANAN TERBUKA (prioritas tertinggi)**

- Dari dalam bilik dan Kotak Serang, port **80 dan 443 mesin host terjangkau** lewat alamat gateway jaringan bilik. Port 80 dijawab Apache LAMPP (`Server: Apache/2.4.58`, `PHP/8.2.12`).
- Port 22, 3306, 4100, 8000, 9443 tidak terjangkau saat diuji. Aturan firewall host tidak diperiksa.
- Ini bertentangan dengan prinsip isolasi bilik. Perlu aturan firewall di node lab yang menolak koneksi baru dari jaringan bilik ke host, tanpa memutus Lab Proxy. Belum diperbaiki.

**Belum diverifikasi**

- Image bilik **tidak dibangun ulang** (perintah build ditolak pengaman izin). Image yang diuji dibuat 24 November 19:48, sebelum perubahan `challenges/` sesudahnya.
- gVisor (`runsc` tidak tersedia), idle 15 menit Kotak Serang, penyedia AI asli, Google OAuth.

## Ringkasan

| Kategori | Status |
| :--- | :--- |
| 1. Rebrand kancil → RetazCTF | SEBAGIAN |
| 2. Logo dan favicon | SEBAGIAN |
| 3. Animasi intro | SELESAI (sebagian belum di-commit) |
| 4. Dashboard admin | SEBAGIAN |
| 5. Hero beranda | SELESAI |
| 6. Uji Keamanan Website | BELUM |
| 7. Kesehatan proyek | SEBAGIAN |

**Perubahan yang belum di-commit saat audit:** `apps/web/public/css/retaz-intro.css`, `apps/web/public/js/retaz-intro.js`, `apps/web/resources/views/partials/universal-navbar.blade.php`, `apps/web/tests/Feature/DemoStudentSeederTest.php`, `apps/web/tests/Feature/RetazIntroTest.php`, `audit/claude-code/LAPORAN.md`, dan `DESAIN_WEBSITE_2.md` (belum dilacak git).

Path view di bawah relatif terhadap `apps/web/resources/views/`, kelas PHP terhadap `apps/web/app/`.

## 1. Rebrand kancil → RetazCTF

| Item | Status | Bukti | Catatan |
| :--- | :--- | :--- | :--- |
| Judul halaman | SELESAI | `<title>` yang diperiksa memakai `config('identitas.nama')` | Halaman 404 masih "Not Found" bawaan |
| Persona AI | BELUM | `Services/Ai/ContextBuilder.php:256,313,382,422`, `Services/Ai/AiGatewayService.php:757` | Melanggar KEPUTUSAN 31: persona harus membaca config |
| Teks yang dilihat pengguna | SEBAGIAN | `admin/soc/index.blade.php:257`, `admin/users/index.blade.php:439`, `Http/Controllers/AdminUserController.php:227`, `Http/Controllers/ApiController.php:1618` | Label log SOC, contoh CSV, awalan kata sandi, nama berkas ekspor |
| Pengirim email | BELUM | `MAIL_FROM_NAME=Kancil` di `.env` dan `apps/web/.env` | Email keluar masih atas nama Kancil |
| README, komentar, dokumen | SEBAGIAN | `README.md:29,121`, header CSS, nama berkas dokumen | |
| Nama tabel basis data | SELESAI | Tidak ditemukan tabel bernama kancil | Nama basis data masih `kancil` |

**Aman diganti langsung**

- Persona AI, teks tampilan di tabel di atas, komentar, `MAIL_FROM_NAME`, komentar `.env.example`.
- Kelas CSS `kancil-*` (`belajar.blade.php`, `landing/ancaman*`, `globals.css`) dan global JS `window.Kancil*`, asalkan semua pemakaiannya diganti sekaligus.

**Berisiko, jangan diganti tanpa keputusan pemilik**

- Basis data `kancil`, `kancil_test`, `kancil_orchestrator`.
- Env `KANCIL_*`, cookie `kancil_session` dan turunannya, header `x-kancil-*`.
- Prefix flag `KANCIL{`. Teks "Flag berawalan KANCIL" di `modul/lab.blade.php:78` harus tetap sama dengan prefix ini.
- Label, image, dan jaringan Docker; `/var/www/kancil`; `infra/booth-runtime/kancil.php`.
- Perintah `artisan kancil:*`, paket `@kancil/*`, `"name": "kancil"` di `package.json`.
- Tujuh berkas migrasi `*_kancil_*` (Laravel mencatat nama berkasnya).
- Domain `@anon.kancil` (konsistensi data riset), `*.lab.kancil.local`, kunci cache dan rate limit.

`laravel.log` memuat 181 baris berisi "kancil"; isinya tidak ditelaah.

## 2. Logo dan favicon

| Item | Status | Bukti | Catatan |
| :--- | :--- | :--- | :--- |
| Navbar | SEBAGIAN | Lockup di `partials/universal-navbar.blade.php` (belum di-commit), ikon di landing dan dashboard | `masuk`, `daftar`, `lab`, `perbaiki`, dan halaman lain yang memakai `partials/wordmark` hanya teks |
| Kontras di latar gelap | SELESAI | Screenshot: "Retaz" putih terbaca jelas | Hanya ada satu berkas lockup. Kotak "CTF" kecil pada tinggi 38px |
| Favicon 16, 32, 180 | SELESAI | `layouts/base.blade.php:14-16`, `admin/layouts/admin-shell.blade.php:10-12` | Ukuran berkas cocok |
| Favicon 48 dan 64 | BELUM | Tidak ada berkasnya; `favicon.ico` hanya berisi 32px | `icon-192` dan `icon-512` ada tetapi tidak dirujuk |
| OG / pratinjau tautan | SEBAGIAN | `layouts/base.blade.php:8-11` | Tidak ada `og:image`, `og:url`, `twitter:card` |
| Splash | SELESAI | Intro menggambar diamond sebagai SVG | |

`alt="RetazCTF"` ditulis langsung di beberapa view, bukan dari config.

## 3. Animasi intro

| Item | Status | Bukti | Catatan |
| :--- | :--- | :--- | :--- |
| Outline dua arah | SELESAI | `apps/web/public/js/retaz-intro.js:97-99`; screenshot saat menggambar: puncak tersambung | |
| Varian penuh dan singkat | SELESAI | Diuji di Chromium | Singkat terukur 1,8 detik; target di komentar kode sekitar 1,5 detik |
| Sekali per sesi | SELESAI | Muat ulang: loader tidak muncul | |
| Skip lewat keyboard | SELESAI | Fokus otomatis di "Lewati"; Enter, Spasi, Escape berfungsi (sekitar 1,3 detik) | |
| Reduced motion | SELESAI | Loader tidak dibuat | |

Dari membaca kode, latar di belakang loader tidak diberi `inert`, sehingga Tab kemungkinan bisa menembusnya. Belum diuji.

## 4. Dashboard admin dibanding jagain.id

Acuan: `DESAIN_WEBSITE_2.md` (turunan jagain.id). Situs jagain.id sendiri tidak dibuka.

| Item | Status | Bukti | Catatan |
| :--- | :--- | :--- | :--- |
| Sidebar | SEBAGIAN | 268/72px, tombol ciut, pil aktif putih sudah ada | Masih menempel di tepi; acuan: kaca melayang berjarak 12px |
| Gaya Forest Glass | SEBAGIAN | Hanya tahap token (`e318161`); `admin-shell` tidak memuat `identitas-v2.css` | Dari screenshot, radius kartu jauh di bawah 20px |
| Font | SELESAI | `apps/web/public/css/admin-polish.css`: Inter dan JetBrains Mono | Beda dari acuan (Fira), disetujui di KEPUTUSAN 32 |
| Reveal dan hitung angka | SELESAI | `apps/web/public/js/admin-motion.js`, jeda 60ms | |
| Tanpa toggle tema | SELESAI | Tidak ada saklar maupun `prefers-color-scheme` | |
| Satu warna hijau gelap | SEBAGIAN | `apps/web/public/css/globals.css:424` header biru tua `rgba(2,0,33)`; `:387` tombol biru `#0284c7` | Terlihat di katalog, Ruang Tanya, daftar |

## 5. Hero beranda

Semua SELESAI (commit `6b40e79`): badge → judul 18px, judul → deskripsi 24px, deskripsi → CTA 30px, CTA → statistik 52px, `min-height: 100vh` dibuang. Di 1366×768 kartu statistik tampil utuh.

## 6. Fitur "Uji Keamanan Website"

Semuanya **BELUM**: tidak ada controller, service, rute, atau view.

- Header, TLS, CVE fingerprint, port.
- Cookie, CORS, clickjacking, open redirect, CSRF, JWT header, subdomain, DNS/email, exposed files.
- Checkbox otorisasi wajib, maksimal 1 scan aktif per admin.
- Audit log permanen untuk scan (log audit berantai sudah ada, tetapi tidak ada scan yang memakainya).
- Batas 2 permintaan untuk username enumeration.

Pencarian mencakup semua branch lokal dan riwayat commit; satu stash yang ada hanya berisi screenshot. **Tidak ditemukan kode platform yang melebihi deteksi pasif.** Kode rentan di `challenges/` memang disengaja.

**Perlu keputusan pemilik sebelum dibangun**

- Fitur ini tidak tercatat di `KEPUTUSAN.md`, dan pencarian di `Perancangan.md` tidak menemukannya.
- Memindai situs luar menambah risiko hukum (UU ITE) dan SSRF pada platform.
- Port scan dan username enumeration bukan pemeriksaan pasif, walaupun dibatasi 2 permintaan.

## 7. Kesehatan proyek

| Pemeriksaan | Hasil | Catatan |
| :--- | :--- | :--- |
| PHPUnit | 684 lulus | |
| Vitest | 149 lulus, 2 dilewati | Uji Docker tidak dijalankan |
| Playwright | 41 lulus, 1 gagal, 1 dilewati | `apps/web/e2e/fase-1.spec.ts:170`: kelas baru tidak muncul dalam 20 detik |
| ESLint | 14 error | `user.js` Firefox di `infra/kotak-serang` dan `apps/web/tailwind.config.js` (konfigurasi lint) |
| Prettier | 38 berkas belum terformat | Sebagian besar dokumen |
| TypeScript | Gagal di 2 paket | `apps/web/e2e/modul-perbaiki.spec.ts:129`; `packages/shared` salah `rootDir` (TS6059) |
| Console error | Tidak ada di halaman berstatus 200 | Hanya peringatan WebGL; tidak ada permintaan ke luar |
| TODO/FIXME | Tidak menumpuk | Satu-satunya adalah petunjuk tantangan 07 |
| `composer audit` | 20 advisory di 6 paket, 2 di antaranya high | Perbaikan Laravel hanya ada di 12.x ke atas; Symfony cukup naik patch 7.4 |
| `pnpm audit` | 19: 4 critical, 2 high, 12 moderate, 1 low | Kebanyakan alat dev; `zod` (high, perbaikan di 4.6.6) dipakai saat runtime |
| Outdated | Laravel 11 → 12, vitest 2 → 5, zod 3 → 4 | Kenaikan mayor |

**Temuan tambahan**

- Kegagalan Playwright diduga akibat basis data uji yang menumpuk (20.518 kelas, 59.631 pengguna). Belum dibuktikan.
- Menjalankan Playwright menimpa screenshot ter-commit di `docs/bukti/fase-1` dan `fase-6`. Periksa `git status` setelahnya.
- `DESAIN_WEBSITE_2.md` dirujuk KEPUTUSAN 32 tetapi belum masuk git.
- `pnpm` tidak ada di PATH shell audit; dipakai `corepack pnpm`.

## Temuan penting tambahan: data palsu di Admin SOC

Terlewat di audit awal, ditemukan saat melihat screenshot. Path relatif terhadap `apps/web/resources/views/`.

| Elemen | Bukti | Fakta |
| :--- | :--- | :--- |
| Kecepatan lalu lintas "128 req/detik" | `admin/soc/index.blade.php:92` | Ditulis langsung di view |
| Grafik tren trafik dan anomali | `admin/soc/index.blade.php:336-337` | Angka ditulis langsung di skrip |
| Gauge CPU 28% dan RAM 54% | `admin/soc/index.blade.php:205,217,412,431` | Ditulis langsung di view |
| Fluktuasi CPU dan RAM | `admin/soc/index.blade.php:463-473` | Dibuat dengan `Math.random()` |

`SocCaseController::dashboard` tidak mengirim data trafik, CPU, atau RAM. Tampilan ini bertentangan dengan KEPUTUSAN 28 (hanya data nyata) dan 32 (grafik trafik, CPU, dan RAM di Admin SOC dihilangkan). Label "Live Telemetry" membuatnya tampak asli. **Prioritas tinggi:** hapus, setelah disetujui pemilik, terutama sebelum sidang atau demo.

## Prioritas berikutnya

0. Hilangkan data palsu di Admin SOC (lihat bagian di atas).
1. Tinjau lalu commit pekerjaan yang menggantung (intro, navbar, `DESAIN_WEBSITE_2.md`).
2. Tutup advisory dependensi: patch Symfony, lalu `zod` dan Laravel 12 (keduanya kenaikan mayor; Laravel mengubah teknologi di `AGENTS.md`, perlu persetujuan pemilik).
3. Putuskan soal Uji Keamanan Website. Saran: tunda untuk skripsi. Jika tetap dibuat, batasi ke domain yang kepemilikannya terverifikasi, pasif saja, dan catat dulu di `KEPUTUSAN.md`.
4. Selesaikan rebrand yang aman, mulai dari persona AI dan nama pengirim email.
5. Rapikan pengujian: bersihkan basis data uji, arahkan screenshot ke folder sementara, perbaiki error TypeScript dan ESLint.
6. Lanjutkan Forest Glass ke admin, header biru, dan halaman yang logonya masih teks.
7. Tambahkan `og:image` serta favicon 48 dan 64.
8. Putuskan identitas teknis kategori berisiko sebelum membeli VPS.

## Belum diuji

Docker, bilik dan Kotak Serang asli, penyedia AI asli, Google OAuth, Firefox, dan `challenges:validate`. Tes browser memakai server sementara dengan basis data `kancil_test`.

## Lampiran A: email dalam konfigurasi

| Variabel atau sumber | Email | Keterangan |
| :--- | :--- | :--- |
| `ADMIN_OWNER_EMAIL` (`.env`, `apps/web/.env`) | irfaniswandibks@gmail.com | Akun pemilik, data pribadi asli |
| `BOOTSTRAP_ADMIN_EMAILS` | admin.soc@kampus.ac.id | Contoh |
| `BOOTSTRAP_ASSISTANT_EMAILS` | asisten.lab@kampus.ac.id | Contoh |
| `BOOTSTRAP_LECTURER_EMAILS` | dosen.pengampu@kampus.ac.id | Contoh |
| `MAIL_FROM_ADDRESS` | noreply@kancil.local | Masih nama lama |
| Seeder (`apps/web/database/seeders`) | mahasiswa.demo@kampus.ac.id, ahmad.fauzi@mhs.kampus.ac.id, nadia.pratama@mhs.kampus.ac.id, rizky.kurniawan@mhs.kampus.ac.id | Akun demo |

## Lampiran B: kunci dan rahasia (status saja, nilai sengaja tidak dicantumkan)

`AGENTS.md` melarang rahasia di repositori. Keempat berkas env di bawah diabaikan git.
`.env` berarti `.env` di root, `web` berarti `apps/web/.env`, `testing` berarti `apps/web/.env.testing`, `orch` berarti `services/orchestrator/.env`.

| Variabel | .env | web | testing | orch |
| :--- | :--- | :--- | :--- | :--- |
| `APP_KEY` | terisi | terisi | terisi | - |
| `DB_PASSWORD` | kosong | kosong | kosong | - |
| `GOOGLE_CLIENT_SECRET` | terisi | terisi | kosong | - |
| `GEMINI_API_KEY` | kosong | kosong | kosong | - |
| `SESSION_HMAC_SECRET` | terisi | terisi | terisi | - |
| `IP_HASH_SECRET` | terisi | terisi | terisi | - |
| `RESEARCH_PSEUDONYM_SECRET` | terisi | terisi | terisi | - |
| `MFA_ENCRYPTION_KEY` | terisi | terisi | terisi | - |
| `ORCHESTRATOR_API_SECRET` | terisi | terisi | terisi | terisi |
| `LAB_PROXY_HMAC_SECRET` | terisi | terisi | terisi | terisi |
| `FLAG_HMAC_SECRET` | terisi | terisi | terisi | terisi |
| `TELEMETRY_HMAC_SECRET` | terisi | terisi | - | terisi |
| `AUDIT_HMAC_KEY` | terisi | terisi | terisi | - |
| `BACKUP_ENCRYPTION_KEY` | terisi | terisi | - | - |

Catatan:

- `DB_PASSWORD` kosong (akun `root` lokal). Wajib diganti sebelum dipasang di VPS.
- `FLAG_HMAC_SECRET` juga ada di env platform. Pastikan ini sesuai desain: rahasia flag tidak boleh masuk bilik, konteks AI, atau respons API.

## Lampiran C: foto

Diambil dari server sementara dengan basis data uji `kancil_test`, jadi angka pengguna, tantangan, dan bilik adalah data uji, bukan data nyata.

### Beranda (hero)

![Beranda desktop](screenshots/01-beranda-hero.png)

![Beranda ponsel](screenshots/02-beranda-ponsel.png)

### Animasi intro

![Intro saat outline digambar](screenshots/03-intro-awal.png)

![Intro di tengah animasi](screenshots/04-intro-tengah.png)

### Halaman mahasiswa

![Dashboard mahasiswa](screenshots/05-dashboard-mahasiswa.png)

![Katalog, header masih biru](screenshots/06-katalog-header-biru.png)

![Ruang Tanya](screenshots/07-ruang-tanya.png)

![Daftar, logo hanya teks](screenshots/08-daftar-logo-teks.png)

![Lab, teks prefix KANCIL](screenshots/09-lab-prefix-kancil.png)

### Admin

![Admin ringkasan](screenshots/10-admin-ringkasan.png)

![Admin sidebar diciutkan](screenshots/11-admin-sidebar-ciut.png)

![Admin SOC dengan label kancil](screenshots/12-admin-soc-label-kancil.png)

![Masuk admin](screenshots/13-admin-masuk.png)
