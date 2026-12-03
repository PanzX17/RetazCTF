# Audit Komprehensif Alur Sistem RetazCTF: Status Fungsionalitas, Kesesuaian Perancangan, dan Analisis Kesenjangan

Dokumen ini menyajikan laporan menyeluruh mengenai alur sistem laboratorium virtual keamanan siber **RetazCTF**, mengidentifikasi secara transparan bagian mana saja yang **sudah benar-benar berfungsi**, bagian mana yang **masih berupa mock / simulasi atau belum selesai**, kesesuaian terhadap dokumen perancangan ([`docs/perancangan.md`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/docs/perancangan.md)), serta perbandingan dengan seluruh permintaan pengguna.

---

## 1. Arsitektur Inti & Paradigma Dua Node

Sesuai aturan mutlak proyek ([`AGENTS.md`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/AGENTS.md)), RetazCTF dirancang dengan pemisahan ketat:

```
[ BROWSER MAHASISWA / DOSEN / UMUM ]
                 |
                 v
   +----------------------------+
   |   NODE 1: PLATFORM WEB     |   (Laravel 11, Blade, MySQL/MariaDB)
   |  - Autentikasi & Modal     |   - Subdomain Admin Terisolasi (admin.localhost)
   |  - Onboarding & Consent    |   - Dashboard Dosen, SOC & Leaderboard
   |  - Scoring & Hint Ladder   |   - Database (users, classes, audit, tokens)
   +----------------------------+
                 |
        REST API Sempit (HMAC)  <--- HANYA boleh spawn, extend, kill, status
                 |
                 v
   +----------------------------+
   |   NODE 2: ORCHESTRATOR     |   (Node.js / TypeScript / Fastify)
   |  - State Machine Bilik     |   - Anti-IDOR Ticket Proxy
   |  - Injeksi Flag Dinamis    |   - Sandboxed Patch Runner (Jalur 1 & Jalur 2)
   |  - Docker API / gVisor     |   - Isolasi Non-Egress & Metadata Blocker
   +----------------------------+
```

---

## 2. Alur Menyeluruh Sistem (End-to-End User Journey)

Sistem melayani 3 aktor utama: **Peserta/Mahasiswa/Umum**, **Dosen/Guru Mentor**, dan **Admin SOC**.

### Alur 1: Pengunjung Tamu & Registrasi
1. Pengunjung membuka halaman utama ([`landing.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/landing.blade.php)).
2. Pengunjung mengklik menu berpagar (`Tantangan`, `Ruang Tanya`, `Mentor`, `Aturan Main`):
   - Sistem **tidak memindahkan halaman**, melainkan langsung memicu **pop-up modal masuk** dengan efek latar belakang blur (`backdrop-filter: blur(14px)`).
   - Menu `Mentor` secara otomatis langsung beralih ke tab pendidik.
3. Bila pengunjung memilih "Daftar Akun":
   - Mengakses [`/daftar`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/daftar.blade.php).
   - Pengguna umum dapat mendaftar dengan **Nama Lengkap**, **Alamat Email**, **Profesi** (dropdown: Mahasiswa, Siswa SMA/SMK, Guru/Dosen, Praktisi, Umum), dan **Kata Sandi**.
   - Kolom Token Kelas bersifat **opsional** (tidak memblokir registrasi mandiri).

### Alur 2: Onboarding, Integritas & Placement Quiz
1. Akun baru wajib menyetujui Aturan Main di [`/aturan-main`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/aturan-main.blade.php).
2. Persetujuan dipisah tegas:
   - **Aturan Main (ToS)**: Wajib agar dapat masuk ke laboratorium.
   - **Consent Riset Akademik**: Bersifat sukarela. Jika setuju, identitas di-hash menjadi pseudonim riset (`research_pseudonym`). Jika tidak setuju, data mahasiswa tidak akan pernah masuk ke ekspor CSV penelitian dosen.
3. Setelah persetujuan, peserta diarahkan ke **Placement Quiz** ([`/placement-quiz`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/placement-quiz.blade.php)) berisi 5-8 soal pilihan ganda untuk menentukan apakah peserta masuk ke Tingkat 0 (Pemula) atau langsung Tingkat 1.

### Alur 3: Arena Belajar, Katalog Tantangan & Bilik Kontainer
1. Peserta masuk ke Dashboard Mahasiswa ([`/beranda`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/beranda.blade.php)).
2. Peserta yang memiliki token dari dosen dapat langsung memasukkan token di kartu **"Punya Token Kelas Praktikum?"** ala PIN Kahoot.
3. Peserta membuka Katalog Tantangan ([`/tantangan`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/tantangan-index.blade.php)).
4. Membuka detail tantangan ([`/tantangan/{id}`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/tantangan-show.blade.php)) dan menekan **"Jalankan Bilik Praktikum"**:
   - Platform memanggil Orchestrator via signed HMAC untuk membuat bilik mandiri.
   - Bilik diisolasi dengan gVisor (`runsc`), batas memori 256MB, CPU 0.5, dan firewall non-egress.
   - Orchestrator menginjeksi **Flag Dinamis** yang dihasilkan dari HMAC-SHA256 data pengguna (`FLAG{kcl_...}`). Flag tidak pernah disimpan dalam bentuk teks biasa di database (hanya hash SHA-256).
5. Peserta mengeksploitasi target di bilik. Jika buntu, peserta dapat membuka **Petunjuk Bertingkat (Hint Ladder)**:
   - Tingkat 1 (Konsep & Arah): penalti 15% skor.
   - Tingkat 2 (Investigasi): penalti 25% skor.
   - Tingkat 3 (Remedi Celah): penalti 40% skor.
6. Kirim Flag: Sistem memverifikasi kecocokan hash flag. Percobaan salah dibatasi laju (*progressive delay*).

### Alur 4: Analisis Kode & Remediasi Patch
Setelah flag benar, panel **Analisis Kode** terbuka dengan dua jalur:
- **Jalur 1 (Tunjuk Baris Rentan & Penjelasan)**: Peserta memilih baris kode yang menyebabkan kerentanan dan menuliskan analisis minimal 20 karakter. Jika tepat, mendapatkan lencana penguasaan (*mastery badge*).
- **Jalur 2 (Verifikasi Patch Kode / Diff)**: Peserta mengirimkan patch perbaikan (`git diff`). Patch diuji otomatis di runner terisolasi tanpa jaringan. Uji harus membuktikan:
  1. Serangan eksploitasi gagal menembus (celah tertutup).
  2. Fungsi normal aplikasi tetap berjalan normal (tidak merusak fungsionalitas).
  3. Berhasil memberikan bonus nilai 40 poin.

### Alur 5: Asistensi Pemandu AI & Ruang Tanya
1. Mahasiswa dapat bertanya ke **Pemandu AI** di bilik atau di **Ruang Tanya** ([`/ruang-tanya`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/ruang-tanya.blade.php)).
2. Pemandu AI menerapkan metode Sokratik (hanya membimbing, tidak memberikan kode solusi eksploitasi langsung).
3. Tiga lapis pengaman aktif:
   - **Topic Classifier**: Menolak pertanyaan di luar topik praktikum keamanan siber.
   - **Dual-Use Filter**: Memblokir permintaan eksploitasi target pihak ketiga di dunia nyata.
   - **Output Sanitizer**: Memindai output AI secara deterministik untuk mencegah kebocoran flag atau rahasia server.
   - **Kuota Harian**: Membatasi penggunaan harian agar tidak membebani anggaran komputasi.

### Alur 6: Portal Dosen / Guru Mentor
1. Dosen masuk melalui [`/dosen/masuk`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/dosen-masuk.blade.php) atau tab Dosen pada modal.
2. Mengelola kelas di [`/dosen`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/dosen.blade.php):
   - Membuat kelas baru dan membuat **Token Kelas** (contoh: `KCL-CYBER2026`).
   - Memantau progres mahasiswa dan daftar anggota kelas.
   - Memantau **Sinyal Integritas / Anomali**: deteksi mahasiswa yang membuka petunjuk terlalu cepat, flag brute force, atau pembekuan akun.
   - **Toggle Leaderboard Kelas**: Mengaktifkan/menonaktifkan visibilitas papan peringkat kelas agar mahasiswa tidak terdistraksi sebelum waktu yang ditentukan.
   - **Ekspor Data Riset (CSV)**: Mengekspor log pembelajaran yang hanya memuat mahasiswa yang memberi consent riset, dengan nama disamarkan menjadi pseudonim.

### Alur 7: Portal Admin Pemilik & SOC
1. Akses admin **dikunci ke subdomain terpisah** `http://admin.localhost:8001/admin/masuk`. Jika diakses dari domain biasa, sistem mengembalikan `404 Not Found` (endpoint cloaking).
2. Login dikunci hanya ke satu email pemilik dari file lingkungan (`.env`).
3. Dilengkapi verifikasi **TOTP MFA** (Google Authenticator) dengan sesi pendek (30 menit).
4. **Dual Operational Mode**: Mode Harian (Normal) dan Mode Darurat (Incident Response). Pergantian mode mewajibkan alasan tertulis dan autentikasi ulang TOTP.
5. **Rantai Hash Audit Log (`admin_audit`)**: Setiap aksi administratif dicatat dengan hash berantai (mirip blockchain ringan: `hash = SHA256(prev_hash || timestamp || action || details)`). Dilindungi trigger MySQL (tidak bisa di-UPDATE atau di-DELETE). Dapat diverifikasi sewaktu-waktu lewat perintah terminal `php artisan audit:verify`.
6. **Penanganan Kasus & Banding Akun**: Mahasiswa yang dibekukan karena brute force atau pelanggaran etika mengajukan banding di [`/banding`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/banding.blade.php), yang masuk ke antrean SOC untuk diputuskan oleh admin.

---

## 3. Komponen yang SUDAH BENAR BERFUNGSI (100% Tested)

Tabel berikut mencantumkan seluruh modul yang kodenya **telah selesai, berjalan tanpa galat, dan lolos pengujian otomatis**:

| Modul & Fitur | File Implementasi Utama | Pengujian Otomatis | Status |
| :--- | :--- | :--- | :--- |
| **Pop-up Login Modal (Backdrop Blur)** | [`auth-modal.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/partials/auth-modal.blade.php), [`auth.css`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/public/css/auth.css) | `auth-modal-and-roles.spec.ts` | **Berfungsi Penuh** |
| **Intersepsi Navigasi Tamu** | [`landing.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/landing.blade.php), [`PageController.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/PageController.php) | `AuthAndRegistrationTest`, E2E | **Berfungsi Penuh** |
| **Pendaftaran Akun Terbuka (/daftar)** | [`daftar.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/daftar.blade.php), [`AuthService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AuthService.php) | `AuthAndRegistrationTest` | **Berfungsi Penuh** |
| **Gabung Kelas PIN ala Kahoot** | [`beranda.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/beranda.blade.php), [`ClassService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ClassService.php) | `AuthAndRegistrationTest`, E2E | **Berfungsi Penuh** |
| **Portal Khusus Pendidik (/dosen/masuk)** | [`dosen-masuk.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/dosen-masuk.blade.php), [`PageController.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/PageController.php) | `auth-modal-and-roles.spec.ts` | **Berfungsi Penuh** |
| **Isolasi Admin Subdomain & Cloaking 404** | [`EnsureAdminSubdomain.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Middleware/EnsureAdminSubdomain.php), [`EnsureAdminOwner.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Middleware/EnsureAdminOwner.php) | `AdminFoundationTest` (9 tes) | **Berfungsi Penuh** |
| **TOTP MFA & Sesi Pendek Admin** | [`AdminDashboardController.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/AdminDashboardController.php) | `AdminFoundationTest` | **Berfungsi Penuh** |
| **Rantai Hash Audit Log & `audit:verify`** | [`VerifyAdminAuditCommand.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Console/Commands/VerifyAdminAuditCommand.php), `admin_audit` table | `AdminFoundationTest` | **Berfungsi Penuh** |
| **Placement Quiz & Tingkat 0** | [`PlacementQuizService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/PlacementQuizService.php), [`placement-quiz.blade.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/placement-quiz.blade.php) | `fase-1.spec.ts` | **Berfungsi Penuh** |
| **Flag Dinamis HMAC-SHA256** | [`CryptoService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/CryptoService.php), [`ChallengeService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ChallengeService.php) | `ChallengeAndScoringTest` | **Berfungsi Penuh** |
| **Hint Ladder & Penalti Skor Otomatis** | [`ChallengeService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ChallengeService.php) | `ChallengeAndScoringTest` | **Berfungsi Penuh** |
| **Analisis Kode Jalur 1 (Tunjuk Baris)** | [`patch-runner.ts`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/services/orchestrator/src/patch-runner.ts), [`CodeAnalysisService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/CodeAnalysisService.php) | `CodeAnalysisAndPatchVerificationTest` | **Berfungsi Penuh** |
| **Analisis Kode Jalur 2 (Patch Diff Verifier)** | [`patch-runner.ts`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/services/orchestrator/src/patch-runner.ts), 4 tantangan riil | `patch-runner.test.ts` (23 tes) | **Berfungsi Penuh** |
| **Pemandu AI Sanitizer & Guardrails** | [`AiGatewayService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AiGatewayService.php) | `AiGatewayAndHygieneTest` (7 tes) | **Berfungsi Penuh** |
| **Dashboard Dosen, Sinyal & Ekspor Riset** | [`ClassService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ClassService.php), [`ReportingService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ReportingService.php) | `LecturerDashboardAndSocTest` (7 tes) | **Berfungsi Penuh** |
| **Batas Laju Atomik (Rate Limiting)** | [`RateLimitService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/RateLimitService.php), `rate_limits` table | `RateLimitTest` (2 tes) | **Berfungsi Penuh** |
| **Anti-IDOR & Otorisasi Pemilik** | Middleware & controller policies | `AuthzAndIdorTest`, `SecurityHardeningTest` | **Berfungsi Penuh** |

> **Bukti Pengujian:**
> - Backend Laravel: **58 tes passed (376 assertion)** via `php artisan test`.
> - Microservice Orchestrator: **40 tes passed (7 suite)** via `npx vitest run`.
> - E2E Browser: **Passed** via `playwright test`.

---

## 4. Komponen yang BELUM BERFUNGSI / MASIH BERSIFAT MOCK / BUTUH LINGKUNGAN NYATA

Bagian ini harus diketahui dengan jujur karena merupakan batas antara lingkungan **pengembangan lokal (development / mock)** dan **penyebaran produksi nyata**:

### 1. Kredensial Asli Google OAuth (Masih Dev Mock di Lokal)
- **Status Saat Ini**: Menggunakan simulasi lokal [`devCallback`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/ApiController.php) (`ALLOW_DEV_OAUTH_MOCK=true`). Mahasiswa atau dosen cukup memasukkan email untuk login otomatis.
- **Yang Belum Terhubung**: Tombol "Masuk dengan Google" memerlukan `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` aktif dari Google Cloud Console dengan domain kampus yang terdaftar. Di lingkungan lokal tanpa koneksi OAuth Google aktif, pengujian dialihkan lewat simulasi.

### 2. Runtime Docker gVisor Fisik pada Node Lab Terpisah
- **Status Saat Ini**: Kode platform web berkomunikasi via HTTP HMAC ke Orchestrator di port 5001. Orchestrator memiliki modul Dockerode, state machine, dan anti-IDOR proxy. Namun di lingkungan pengujian tanpa daemon Docker aktif, bilik dijalankan via **Stub / Mock container runner** (`kancil-lab-node.internal`).
- **Yang Belum Terhubung**: Pada server produksi, Node Lab harus berupa VM Linux terpisah dengan runtime `runsc` (gVisor) terpasang, aturan iptables non-egress aktif, dan reverse proxy Caddy yang meneruskan domain dinamis bilik (`bilik-<id>.lab.kancil.id`).

### 3. Koneksi API Model AI Nyata (Gemini / Anthropic / OpenAI)
- **Status Saat Ini**: Pemandu AI menggunakan **Heuristic Mock AI Gateway** di [`AiGatewayService.php`](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AiGatewayService.php). Pemandu dapat menjawab petunjuk konsep dan menyaring topik, tetapi belum memanggil model generative AI besar secara langsung.
- **Yang Belum Terhubung**: Memerlukan variabel lingkungan `GEMINI_API_KEY` (atau model lain) dan prompt template yang diaktifkan ke API peladen.

### 4. Sub-Fase Lanjutan Dashboard Admin (Fase 8b s/d 8g)
Sesuai rancangan Fase 8 yang disetujui, saat ini baru **Sub-Fase 8a (Fondasi)** yang selesai. Sub-fase berikutnya belum dikodekan:
- **8b. SOC & Kasus**: Tabel `cases`, aturan sinyal otomatis berbasis ambang, dan panel keputusan kasus admin.
- **8c. Manajemen Siklus Pengguna**: Buat pengguna via undangan, impor CSV massal, penonaktifan akun dengan audit, dan mesin status akun.
- **8d. Editor Tantangan**: Pipeline validasi berkas tantangan melalui orchestrator, riwayat versi, dan persetujuan publikasi.
- **8e. Bilik & Node Manager**: Pemantauan kontainer aktif langsung dari dashboard admin dan perintah kill instan.
- **8f. Asisten Pengawas AI (Opsional)**: AI supervisor dengan akses baca-saja dan alat usulkan_tindakan.
- **8g. Tampilan Terstruktur (Opsional)**: Pengaturan token tema dan pengumuman platform.

---

## 5. Kesesuaian dengan Keinginan Pengguna & Dokumen Perancangan

| Kebutuhan Pengguna & Dokumen | Implementasi di RetazCTF | Status Kesesuaian |
| :--- | :--- | :--- |
| **Login pop-up modal tanpa pindah halaman, background blur** | Modal pop-up dialog dengan `backdrop-filter: blur(14px)` dan `background: rgba(10,15,29,0.72)`. | **100% Sesuai** |
| **Klik menu Tantangan, Ruang Tanya, Mentor memicu modal login** | Seluruh navigasi tamu mengarah ke pemanggilan `window.openAuthModal()` secara mulus di sisi klien. | **100% Sesuai** |
| **Pemisahan gerbang login Dosen dan Mentor** | Disediakan tab Dosen di modal dan halaman mandiri di `/dosen/masuk` dengan aksen hijau lumut. | **100% Sesuai** |
| **Isolasi URL login Admin** | Subdomain `admin.localhost:8001`, route alias `/portal-admin/masuk`, 404 cloaking untuk pengguna umum. | **100% Sesuai** |
| **Pendaftaran untuk umum (bukan mahasiswa saja)** | Form pendaftaran di `/daftar` dengan kolom Nama, Email, Profesi (Mahasiswa, Siswa, Dosen, Praktisi, Umum), dan Kata Sandi. | **100% Sesuai** |
| **Token kelas tidak dipaksakan di layar utama** | Token kelas menjadi opsional saat pendaftaran awal. | **100% Sesuai** |
| **Token kelas ala PIN Kahoot di dalam dashboard** | Widget "Punya Token Kelas Praktikum?" di `/beranda` dengan input PIN dan respons instan. | **100% Sesuai** |
| **Dokumen Perancangan: 8-12 Tantangan** | Tersedia 6 tantangan riil di folder `challenges/` (00, 01, 02, 03, 04, 07). Perlu ditambah 2 lagi untuk mencapai batas bawah 8 tantangan MVP. | **Parsial (6 dari 8 tantangan MVP)** |
| **Dokumen Perancangan: Verifikasi Patch 4-6 Tantangan** | 4 tantangan utama (02-xss, 03-idor, 04-sqli, 07-weak-password) telah memiliki tes patch runner lengkap. | **100% Sesuai MVP** |
| **Dokumen Perancangan: Consent Riset Sukarela** | Dipisahkan dari ToS di `/aturan-main`, identitas menggunakan HMAC pseudonim. | **100% Sesuai** |

---

## 6. Analisis Kesenjangan Ide Tambahan Pengguna & Kelayakannya

Pengguna menuangkan ide menarik terkait peran dosen/guru:
1. **Pembuatan Tantangan Dibantu AI (AI-Assisted Challenge Generator)**:
   - *Status*: Sangat layak dan sejalan dengan **Fase 8d**. Dosen dapat meminta AI merumuskan ide cerita (*lore*), celah yang diuji, dan *hint ladder*.
   - *Batas Keamanan*: AI hanya menghasilkan file konfigurasi (*descriptor* & *source stub*). Orchestrator yang akan membangun kontainernya di runner sandbox, bukan platform Laravel langsung.
2. **Peralatan yang Disediakan (Tools) untuk Siswa**:
   - *Status*: Sesuai filosofi RetazCTF, mahasiswa **tidak perlu menginstal Kali Linux** atau Burp Suite di laptopnya. Semua alat disediakan secara *browser-native* (layar terbagi: target web di iframe aman, panduan AI di kiri, dan patch editor di kanan).
3. **Pemberian Durasi Waktu (Timer Sesi CTF)**:
   - *Status*: Di sisi bilik, TTL sudah aktif (default 30 menit). Dosen dapat menetapkan jendela waktu ujian (misal praktikum 90 menit) pada konfigurasi kelas.
4. **Izin Akses Pemandu AI (Sakelar On/Off per Sesi)**:
   - *Status*: Sangat mudah ditambahkan pada pengaturan kelas dosen: Mode Belajar (AI bimbingan aktif) vs Mode Ujian (AI dimatikan sepenuhnya).
5. **Pendeteksi Keluar Website / Buka Tab Lain (Anti-Cheat / Proctoring Ringan)**:
   - *Status*: Layak dibangun menggunakan Browser Page Visibility API (`document.visibilitychange`). Jika siswa berpindah tab atau meminimalkan jendela saat ujian, muncul peringatan di layar dan dicatat ke tabel `security_events`. Dosen dapat melihat frekuensi perpindahan tab di dashboard.
6. **Papan Peringkat (Leaderboard)**:
   - *Status*: Sudah berfungsi di `/leaderboard` dan `/kelas/{id}/leaderboard`, dengan fitur sakelar visibilitas oleh dosen.

---

## 7. Rekomendasi Langkah Prioritas Berikutnya

Berdasarkan hasil audit di atas, langkah kerja berikutnya yang direkomendasikan adalah:
1. **Melanjutkan Fase 8: Dashboard Admin Sub-Fase 8b (SOC & Kasus)**:
   - Membangun tabel `cases`, aturan agregasi sinyal keamanan, dan antarmuka penanganan insiden/kasus oleh admin pemilik.
2. **Menambah 2 Tantangan Tambahan di `challenges/`**:
   - Menambah 2 skenario tantangan baru (misal: *Command Injection* atau *Broken Access Control*) agar total tantangan menjadi 8 sesuai batas minimal MVP skripsi.
3. **Mengintegrasikan Provider AI Nyata**:
   - Menghubungkan API key Gemini / OpenAI pada `AiGatewayService` untuk bimbingan AI generatif interaktif.

