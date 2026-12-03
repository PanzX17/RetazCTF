# Dokumentasi Komprehensif Arsitektur Antarmuka & Pengalaman Pengguna (UI & UX) Sistem RetazCTF

Dokumen ini membedah seluruh antarmuka, alur interaksi (*user flow*), komponen visual, tata letak, dan status elemen pada platform laboratorium virtual keamanan siber **RetazCTF**. Dokumen ini disusun tanpa sedikit pun bagian yang terlewat untuk menjadi acuan utama dalam evaluasi, perbaikan, dan redesain UI/UX yang 100% selaras dengan dokumen perancangan sistem dan dokumen tinjauan skripsi.

---

## 1. Peta Rute & Halaman Antarmuka (17 Halaman Lengkap)

| Rute URL | Berkas Tampilan Blade | Hak Akses (*Role*) | Deskripsi Fungsional Halaman |
| :--- | :--- | :--- | :--- |
| `/` | `landing.blade.php` | Publik / Tamu | Halaman beranda profil utama (Launch UI style) dengan hero terpusat, mockup terminal interaktif berpendar radial, logo standar kepatuhan resmi, grid 8 fitur praktikum, metrik capaian, buletin ancaman siber, akordion FAQ, dan footer 4 kolom (0% emoji). |
| `/belajar` | `belajar.blade.php` | Publik / Mahasiswa | Halaman alur belajar dan kurikulum mandiri: alur 5 tahap *Offense to Defense*, kartu 6 modul silabus lengkap, pemetaan OWASP Top 10, dan matriks 5 tingkat kompetensi mahasiswa. |
| `/masuk` | `masuk.blade.php` | Tamu / Belum Masuk | Portal otentikasi akun kampus (Google OAuth dan mode simulasi lokal), dilengkapi tombol eksplisit "< Kembali ke Beranda" pada bilah navigasi atas. |
| `/masuk/mfa` | `mfa.blade.php` | Admin (Tahap 2) | Verifikasi kode 6-digit TOTP (Google Authenticator) khusus peran administrator sebelum diizinkan mengakses dashboard SOC. |
| `/daftar` | `daftar.blade.php` | Mahasiswa Baru | Alur 2 langkah pendaftaran: validasi token kelas berkuota lalu pengaitan email kampus resmi, dilengkapi tombol "< Kembali ke Beranda" pada bilah navigasi atas. |
| `/placement-quiz` | `placement-quiz.blade.php` | Mahasiswa Baru | Kuis diagnostik 5 soal penentuan tingkat awal (Pemula, Dasar, Menengah, Mahir) dan formulir persetujuan riset (*research consent*). |
| `/beranda` | `beranda.blade.php` | Mahasiswa Aktif | Dashboard mahasiswa: banner *Ready to level up?*, modul sedang dipelajari, metrik progres, dan buletin intelijen ancaman siber. |
| `/tantangan` | `tantangan-index.blade.php` | Mahasiswa, Dosen, Admin | Katalog seluruh tantangan praktikum, dilengkapi filter kategori OWASP Top 10 dan tingkat kesulitan. |
| `/tantangan/{id}` | `tantangan-show.blade.php` | Mahasiswa Aktif | Bilik kerja utama CTF (*split-screen*): deskripsi celah, kontrol bilik kontainer (spawn, timer, extend, destroy), fitur Pemandu AI bertingkat, form flag, dan editor Analisis Kode / Verifikasi Patch. |
| `/progres` | `progres.blade.php` | Mahasiswa Aktif | Rapor belajar pribadi: rincian perolehan poin transparan dengan rumus final `S = P * (1 - d_hint) + A`, riwayat flag, dan etalase lencana penguasaan (*mastery badges*). |
| `/leaderboard` | `leaderboard.blade.php` | Mahasiswa, Dosen | Papan peringkat kelas: peringkat skor dan waktu penyelesaian antarmahasiswa satu kelas (dapat disembunyikan oleh dosen). |
| `/ruang-tanya` | `ruang-tanya.blade.php` | Mahasiswa, Dosen | Forum konsultasi teori keamanan siber mandiri bersama AI tanpa pembocoran flag tantangan spesifik. |
| `/aturan-main` | `aturan-main.blade.php` | Publik & Pengguna | *Rules of Engagement* (RoE): batasan penyerangan yang diizinkan di bilik, larangan serangan ke platform, batas laju, dan prosedur banding. |
| `/bilik` | `bilik.blade.php` | Pengguna Terdaftar | Panduan arsitektur bilik laboratorium: penjelasan isolasi gVisor (*runsc*), ketiadaan egress internet, dan pemetaan port dinamis. |
| `/dosen` | `dosen.blade.php` | Dosen & Asisten | Dashboard kelas: matriks kemajuan mahasiswa, generator token kelas berkuota, pemetaan OWASP, ekspor data riset berpseudonim, dan sinyal kecurangan. |
| `/soc` | `soc.blade.php` | Admin (MFA + IP) | Dashboard Security Operations Center: telemetri anomali portal, kesehatan node lab, monitor bilik aktif, dan antrean peninjauan banding akun. |
| `/banding` | `banding.blade.php` | Akun Ditangguhkan | Halaman informasi alasan penangguhan sementara akibat pelanggaran laju (brute force), dilengkapi formulir pengajuan sanggahan banding ke dosen/admin. |

---

## 2. Matriks Peran Pengguna & Otorisasi Antarmuka

| Peran Pengguna | Halaman yang Dapat Diakses | Navigasi Menu yang Tampil | Pembatasan Khusus |
| :--- | :--- | :--- | :--- |
| **Tamu / Publik** | `/`, `/masuk`, `/daftar`, `/aturan-main` | Brand RetazCTF, Belajar, Tantangan, Ruang Tanya, Buletin Siber, Metodologi, Placement, Masuk Kampus, Daftar dengan Token. | Dilarang mengakses bilik kontainer, API tantangan, atau dashboard mahasiswa. |
| **Mahasiswa Baru** | `/placement-quiz`, `/aturan-main` | Menu Placement & Aturan Main. | Wajib menuntaskan *placement quiz* sebelum diarahkan ke `/beranda`. |
| **Mahasiswa Aktif** | `/beranda`, `/tantangan`, `/tantangan/{id}`, `/progres`, `/leaderboard`, `/ruang-tanya`, `/bilik`, `/aturan-main` | Sidebar: Beranda, Tantangan, Progres Pribadi, Papan Peringkat, Ruang Tanya, Kerangka Bilik, Aturan Main. | Hanya dapat mengakses bilik miliknya sendiri (terproteksi IDOR). Tidak dapat melihat data mahasiswa lain. |
| **Dosen Pengampu** | `/dosen`, `/tantangan`, `/ruang-tanya`, `/bilik`, `/aturan-main`, `/leaderboard` | Sidebar: Kelas & Evaluasi, Tantangan, Ruang Tanya, Kerangka Bilik, Aturan Main. | Hanya dapat mengelola kelas miliknya. Dapat mengunduh CSV riset dan mengatur visibilitas leaderboard kelas. |
| **Asisten Dosen** | `/dosen`, `/tantangan`, `/ruang-tanya`, `/bilik`, `/aturan-main` | Sidebar: Kelas & Evaluasi, Tantangan, Ruang Tanya, Kerangka Bilik, Aturan Main. | **Proteksi Privasi**: Nama lengkap dan alamat email asli mahasiswa otomatis disensor (*redacted*). |
| **Administrator** | `/soc`, `/dosen`, `/tantangan`, `/ruang-tanya`, `/bilik`, `/aturan-main` | Sidebar: Dashboard SOC, Kelas & Token, Tantangan, Ruang Tanya, Kerangka Bilik, Aturan Main. | Wajib lolos verifikasi TOTP MFA (`/masuk/mfa`) dan validasi IP allowlist. |
| **Ditangguhkan** | `/banding`, `/aturan-main` | Tombol Keluar Sesi dan tautan Aturan Main. | Sesi dikunci hingga masa penangguhan (15 menit) usai atau banding disetujui dosen/admin. |

---

## 3. Penegasan Nomenklatur: Ruang Tanya vs Pemandu AI

Untuk menjaga konsistensi antara dokumen perancangan, antarmuka web, dan skripsi, diberlakukan pembagian istilah yang tegas:

1. **Ruang Tanya (`/ruang-tanya`)**:
   - Merupakan **nama halaman dan menu navigasi utama** (hadir pada bilah atas beranda publik maupun pada bilah sisi/sidebar mahasiswa dan dosen).
   - Berfungsi sebagai forum konsultasi mandiri mahasiswa untuk mendiskusikan konsep teori keamanan aplikasi web, standar OWASP Top 10, sintaks perbaikan kode, dan metodologi pengujian secara umum.
   - Pemandu di Ruang Tanya menjawab secara umum dan tidak terikat pada status bilik aktif atau flag spesifik.

2. **Pemandu AI**:
   - Merupakan **nama fitur asisten interaktif di dalam bilik kerja praktikum** (*split-screen workspace* pada halaman `/tantangan/{id}`).
   - Berfungsi mendampingi mahasiswa secara langsung saat memecahkan tantangan melalui pembukaan petunjuk berjenjang bertahap (Konsep, Arah, Langkah) serta dialog interaktif berkuota.
   - Pemandu AI **bukan merupakan nama menu navigasi utama**, melainkan komponen fitur pendamping praktikum di dalam bilik.

---

## 4. Anatomi Halaman Demi Halaman & Struktur UI/UX

### A. Halaman Beranda Publik (`/` - `landing.blade.php`)
Mengadopsi struktur estetika dan hierarki tata letak terpusat modern **Launch UI** berpalet siber **Cyber Blue** (0% emoji):
- **Bilah Navigasi Atas Lengket (*Sticky Blurred Header*)**:
  - **Identitas Brand**: Logo RetazCTF Cyber Lab (ikon perisai terminal SVG cyan elektrik `#00aeff` + kata marka sans `kan` `c` `il` + lencana microbadge `LAB`).
  - **Menu Navigasi Utama Terpusat**:
    1. **Profil Platform** (`/` - aktif di beranda)
    2. **Belajar** (`/belajar`)
    3. **Tantangan** (`/tantangan`)
    4. **Ruang Tanya** (`/ruang-tanya`)
    5. **Aturan Main** (`/aturan-main`)
  - **Tombol Aksi Kanan**:
    - Tombol saklar tema Gelap/Terang.
    - Tombol sekunder `Masuk Kampus` (kotak berbingkai halus `/masuk`).
    - Tombol primer `Daftar dengan Token` (gradasi biru elektrik berbayang pendaran `/daftar`).
- **Hero Terpusat (*Centered Hero Section*)**:
  - **Pill Badge Pengumuman**: `● Platform Praktikum Keamanan Siber · Skenario Terisolasi Jelajahi Kurikulum →` bertautan ke `/belajar`.
  - **Headline Utama**: *"Laboratorium Virtual Keamanan Siber Berbahasa Indonesia."* dengan skala lapang `clamp(38px, 5.2vw, 68px)`, bobot tebal (`font-weight: 800`), dan *text-wrap: balance*.
  - **Subjudul Seimbang**: *"Platform edukasi keamanan aplikasi web berbasis skenario nyata di bilik kontainer mandiri terisolasi gVisor, bimbingan Pemandu AI beretika tanpa pembocoran solusi, dan verifikasi otomatis perbaikan kode sumber."*
  - **Tiga Tombol Aksi Terpusat**:
    1. *Daftar dengan Token Kelas &rarr;* (Tombol primer gradasi biru elektrik).
    2. *Masuk Akun Kampus* (Tombol sekunder berlatar panel kartu).
    3. *Jelajahi Kurikulum Belajar &rarr;* (Tombol ghost bertautan ke `/belajar`).
  - **Ceklis Tiga Keunggulan**: Bilik Sandbox gVisor Non-Egress, Bimbingan AI Sokratik Tanpa Bocoran Solusi, dan Verifikasi Perbaikan Kode Otomatis.
- **Bingkai Konsol Interaktif (*Mockup Frame*) dengan Pendaran Radial (*Glow*)**:
  - Terletak tepat di bawah tombol aksi hero dengan efek pendaran radial cyan elektrik (`rgba(0, 174, 255, 0.32)`).
  - Bilah judul jendela macOS (titik merah, kuning, hijau, label `kancil-lab-node // bilik-04`, dan lencana `● BILIK AKTIF`).
  - Tiga modul terminal di dalamnya:
    1. `[01. BILIK EKSPLOITASI]` `gVisor runsc`: Sasaran `04-masuk-tanpa-sandi-sqli`, subnet `10.99.0.14` non-egress.
    2. `[02. PEMANDU AI]` `Dual-Use Guardrails`: Bimbingan sokratik bertingkat tanpa membocorkan flag.
    3. `[03. RUNNER VERIFIKASI]` `UJI OTOMATIS LOLOS`: Verifikasi patch parameterized query dengan hasil PASS/PASS.
  - Bilah status bawah: `Flag HMAC Dinamis Per Mahasiswa` | `Aman untuk Jaringan Kampus`.
- **Pita Standar Industri & Kepatuhan Regulasi**:
  - Menampilkan logo monokrom: OWASP Top 10, BSSN RI, CSIRT Sektor Pendidikan, Google gVisor (runsc), NIST NVD & CVE, serta Kampus Merdeka.
- **Grid 8 Fitur Utama ("Segala yang Anda Butuhkan untuk Praktikum Siber Nyata")**:
  - Pola grid 4 kolom desktop / 2 kolom mobile:
    1. Bilik Mandiri gVisor
    2. Pemandu AI Beretika
    3. Runner Verifikasi Otomatis
    4. Flag HMAC Dinamis
    5. Audit Log Kekal
    6. 10 Kategori OWASP Top 10
    7. Aksesibilitas Penuh WCAG
    8. Palet Siber Nyaman di Mata
- **Strip Metrik Capaian Platform**:
  - Empat kartu statistik angka besar beraksen cyan: `6+ Tantangan`, `10 Kategori OWASP`, `100% Terisolasi Sandbox`, dan `HMAC Flag Dinamis`.
- **Buletin Intelijen Ancaman Aktif (`#berita-siber`)**:
  - Lencana status `● Feed Intelijen Aktif (CSIRT & BSSN)` dan tombol *Segarkan Buletin* dengan animasi putar.
  - Kartu insiden siber terkini dengan badge keparahan (Kritis, Tinggi, Sedang), CVE ID, tanggal publikasi, analisis dampak, mitigasi, dan tombol remediasi ke katalog tantangan.
- **Akordion Tanya Jawab (*Questions and Answers FAQ*)**:
  - Menggunakan elemen semantik `<details>` dan `<summary>` dengan transisi rotasi ikon panah yang mulus.
  - Memuat 5 pertanyaan kunci seputar perbedaan CTF, keselamatan jaringan kampus, etika AI sokratik, formula penalti skor, dan persyaratan pendaftaran akun.
- **Banner Ajakan Bertindak Terpusat (*Final CTA Banner*)**:
  - Kotak ajakan dengan latar pendaran radial, judul besar, dan tombol pendaftaran token.
- **Kaki Halaman Multi-Kolom (*Modern Footer*)**:
  - Empat kolom: Profil Riset Laboratorium, Navigasi Utama, Panduan & Kebijakan, dan Akses Platform.

---

### B. Halaman Alur Belajar & Kurikulum (`/belajar` - `belajar.blade.php`)
- **Tujuan UX**: Menyediakan panduan terstruktur bagi mahasiswa baru untuk memahami siklus praktikum RetazCTF secara komprehensif sebelum masuk ke dalam bilik.
- **Komponen 1: Alur 5 Tahap Praktikum (*Offense to Defense*)**:
  1. *Pahami Celah*: Membaca deskripsi skenario aplikasi rentan.
  2. *Eksploitasi Bilik*: Menjalankan kontainer gVisor dan menemukan flag rahasia.
  3. *Tanya Pemandu*: Meminta petunjuk sokratik jika mengalami kebuntuan.
  4. *Analisis Kode*: Menemukan baris kode rentan yang menyebabkan celah.
  5. *Verifikasi Patch*: Menulis kode remediasi dan membuktikan kelulusan otomatis.
- **Komponen 2: Silabus 6 Modul Praktikum**:
  - Modul 0: Fondasi Observasi Web & Header HTTP.
  - Modul 1: Broken Access Control & IDOR.
  - Modul 2: Reflected Cross-Site Scripting (XSS).
  - Modul 3: SQL Injection (SQLi).
  - Modul 4: Cryptographic Failures & Hash Lemah.
  - Modul 5: Security Misconfiguration.
- **Komponen 3: Matriks 5 Tingkat Kemahiran**:
  - Pemula &rarr; Dasar &rarr; Menengah &rarr; Mahir &rarr; Ahli.

---

### C. Halaman Masuk (`/masuk` - `masuk.blade.php`)
- **Header Atas**:
  - Logo RetazCTF bertautan ke `/`.
  - **Tombol Kembali ke Beranda**: Ikon panah kiri SVG + teks *"Kembali ke Beranda"*, memberikan jalan keluar yang jelas bagi pengguna.
  - Tombol saklar tema Gelap/Terang.
- **Kotak Otentikasi Utama**:
  - Judul: *"Masuk ke Laboratorium"*.
  - Kotak Peringatan Galat (*Error Notice Box*): Muncul dinamis jika domain email tidak diizinkan atau akun ditangguhkan (disertai tombol banding).
  - Panel Otentikasi Akun Kampus: Penjelasan kewajiban domain email kampus (`@mhs.kampus.ac.id`), tombol utama *Masuk dengan Akun Kampus (Google OAuth)*, dan tombol sekunder *Daftar dengan Token Kelas* (mengarah ke `/daftar`).
  - Panel Simulasi Lokal (`APP_ENV=local`): Form simulasi cepat untuk pengujian lokal tanpa internet: input email kampus, input nama lengkap, dan tombol *Masuk Lewat Simulasi Lokal*.

---

### C. Halaman Pendaftaran Token Kelas (`/daftar` - `daftar.blade.php`)
- **Header Atas**:
  - Logo RetazCTF bertautan ke `/`, tombol *Kembali ke Beranda*, dan saklar tema.
- **Formulir Pendaftaran Berjenjang**:
  - **Langkah 1 (Verifikasi Token)**: Input kode token pendaftaran kelas (misal: `KCL-IF4021WEB`), tombol *Periksa Token*. Menampilkan detail nama kelas, nama dosen pengampu, kuota tersisa, dan tanggal kedaluwarsa token.
  - **Langkah 2 (Pengaitan Identitas Akun)**: Terbuka otomatis setelah token valid. Input email kampus resmi dan persetujuan syarat penggunaan (*Terms of Service*).
  - Tautan navigasi bawah: *"Sudah memiliki akun? Masuk ke Laboratorium &rarr;"*.

---

### D. Halaman Kuis Penempatan Awal (`/placement-quiz` - `placement-quiz.blade.php`)
- **Tujuan UX**: Mengukur pemahaman mahasiswa baru sebelum diberikan akses modul lab agar beban kognitif terukur.
- **Struktur Konten**:
  - Penjelasan petunjuk kuis (5 pertanyaan pilihan ganda adaptif, durasi santai, tanpa penalti nilai).
  - Kartu pertanyaan 1 sampai 5: Pertanyaan konsep web, header HTTP, SQL injection, reflected XSS, hash kata sandi, dan IDOR. Pilihan ganda dengan tombol radio kustom.
  - Opsi Persetujuan Penelitian (*Research Consent*): Kotak centang opt-in persetujuan penggunaan data analitik untuk riset skripsi secara anonim (pseudonim ber-hash).
  - Tombol aksi: *Kirim Jawaban & Masuk ke Beranda*.

---

### E. Halaman Beranda Mahasiswa (`/beranda` - `beranda.blade.php`)
- **Header & Ringkasan Metrik**:
  - Judul beranda, badge tingkat kemampuan mahasiswa (misal: `Tingkat: Pemula`), dan total akumulasi skor.
- **Komponen 1: Banner "Siap Naik Tingkat?" (*Ready to level up?*)**:
  - Inspirasi TryHackMe: Latar gelap dengan aksen grafis lencana, menampilkan modul aktif berikutnya dan tombol aksi instan *Buka Modul Lanjutan &rarr;*.
- **Komponen 2: Kartu Modul Pembelajaran Aktif**:
  - Menampilkan tantangan rekomendasi saat ini, ringkasan kerentanan yang harus dipecahkan, status pengerjaan, dan tombol mulai.
- **Komponen 3: Buletin Ancaman Siber Terkini**:
  - Tiga kartu artikel ancaman siber terbaru yang disinkronkan secara lokal maupun daring, dilengkapi tombol *Praktikkan Remediasi Tantangan Ini* yang melompat ke bilik tantangan relevan.
- **Komponen 4: Navigasi Cepat**:
  - Tautan langsung ke Katalog Tantangan, Papan Peringkat Kelas, dan Evaluasi Progres Pribadi.

---

### F. Halaman Bilik Kerja CTF & Analisis Kode (`/tantangan/{id}` - `tantangan-show.blade.php`)
Halaman paling krusial dalam sistem RetazCTF. Menggunakan tata letak kerja modular (*Split-Pane Workspace*):

#### 1. Panel Sisi Kiri: Informasi, Kontrol Bilik, Pemandu AI, dan Flag
- **Informasi Tantangan**:
  - Judul, badge ID, tingkat kesulitan, kategori OWASP, dan poin maksimal.
  - Skenario kasus: Cerita latar belakang aplikasi rentan.
- **Pusat Kendali Bilik Kontainer Lab (Container Lifecycle)**:
  - Tombol *Jalankan Bilik Lab*: Mengirim instruksi ke orkestrator melalui API HMAC.
  - Indikator Status: `Mempersiapkan Bilik`, `Aktif / Berjalan`, `Kadaluarsa`, `Dibersihkan`.
  - Tautan Bilik Aktif: Menampilkan URL unik dengan port dinamis (misal: `http://127.0.0.1:39102`), tombol salin URL, dan tombol buka di tab baru.
  - Penghitung Waktu Mundur (*Countdown Timer*): Menghitung mundur batas aktif 60 menit.
  - Tombol Aksi Bilik: Tombol *Perpanjang 15 Menit* (maksimal perpanjangan terkelola) dan tombol *Hancurkan Bilik* (membersihkan kontainer secara instan).
- **Tab Fitur Pemandu AI Beretika**:
  - **3 Tingkat Petunjuk Bertahap Berbasis Persentase**:
    - Tingkat 1: Konsep Keamanan (Penalti $d_{hint} = 10\%$ dari poin dasar).
    - Tingkat 2: Arah Penyelidikan (Penalti $d_{hint} = 25\%$ dari poin dasar).
    - Tingkat 3: Langkah Pengujian (Penalti $d_{hint} = 40\%$ dari poin dasar).
    - Tombol *Buka Petunjuk*: Konfirmasi pengurangan persentase poin sebelum petunjuk ditampilkan.
  - **Ruang Percakapan Pemandu AI**:
    - Kotak dialog interaktif mahasiswa dengan Pemandu AI di sisi peladen.
    - Indikator kuota token sisa per sesi.
    - Penolakan ramah otomatis apabila mahasiswa menanyakan pertanyaan di luar materi atau meminta flag secara langsung.
- **Formulir Pengiriman Flag Dinamis**:
  - Input flag dengan format `KCL{...}`.
  - Tombol *Kirim Flag*.
  - Umpan Balik Instan: Berhasil (membuka tahap Analisis Kode) atau Gagal (disertai pembatasan laju pengiriman bertahap).

#### 2. Panel Sisi Kanan: Analisis Kode & Verifikasi Patch (Terbuka Setelah Flag Benar)
- **Editor Berkas Kode Rentan**:
  - Hanya menampilkan berkas aplikasi tantangan yang diizinkan untuk diubah (mencegah modifikasi konfigurasi kontainer).
  - Penampil nomor baris kode dan penyorotan sintaks (*syntax highlighting*).
- **Jalur 1: Tunjuk Baris Rentan & Esai Penjelasan**:
  - Input nomor baris kode yang menyebabkan kerentanan.
  - Textarea penjelasan kerentanan dan cara perbaikannya (wajib minimal 20 karakter).
  - Tombol *Kirim Analisis Baris* (memberikan bonus $+25$ poin).
- **Jalur 2: Kirim Patch Diff Kode & Uji Sandbox**:
  - Textarea input *Unified Diff* (`git diff`).
  - Tombol *Uji Patch di Sandbox*: Menjalankan patch di runner tanpa jaringan.
  - **Panel Hasil Uji Otomatis**:
    - Status Kelulusan Keseluruhan: Lulus (*Patch Verified*) atau Gagal.
    - Status Uji Eksploitasi: Wajib gagal (*Exploit Mitigated*).
    - Status Uji Fungsionalitas: Wajib lulus (*Functional Retained*).
    - Bonus Kelulusan: $+50$ poin dan Lencana Penguasaan (*Mastery Badge*).

---

### G. Halaman Progres Belajar Pribadi (`/progres` - `progres.blade.php`)
- **Kartu Ringkasan Skor & Formula Penilaian**:
  - Total Skor Akhir yang diperoleh mahasiswa dihitung secara transparan menggunakan rumus resmi:
    $$S = P \times (1 - d_{hint}) + A$$
  - **Rincian Komponen Rumus Skor**:
    1. **$P$ (Base Points)**: Poin dasar tantangan (default 100 poin).
    2. **$d_{hint}$ (Hint Penalty Percentage)**: Pengurang penalti persentase berdasarkan tingkat petunjuk tertinggi yang dibuka oleh mahasiswa:
       - Tanpa petunjuk: $d_{hint} = 0\%$ (pengali $1.0$, mahasiswa meraih 100% poin dasar).
       - Petunjuk Tingkat 1 (Konsep): $d_{hint} = 10\%$ (pengali $0.90$, poin dasar tersisa 90%).
       - Petunjuk Tingkat 2 (Arah): $d_{hint} = 25\%$ (pengali $0.75$, poin dasar tersisa 75%).
       - Petunjuk Tingkat 3 (Langkah): $d_{hint} = 40\%$ (pengali $0.60$, poin dasar tersisa 60%).
    3. **$A$ (Code Analysis & Patch Verification Bonus)**: Poin tambahan dari tahap analisis kode:
       - Penunjukan baris rentan dan penjelasan esai yang valid: $+25$ poin.
       - Patch referensi yang lolos verifikasi runner sandbox (eksploitasi gagal dan fungsi lulus): $+50$ poin.
  - **Contoh Penghitungan Nyata**:
    Mahasiswa menyelesaikan tantangan dengan poin dasar $P = 100$. Dalam prosesnya, mahasiswa membuka petunjuk hingga Tingkat 2 ($d_{hint} = 25\%$), lalu berhasil membuat patch kode yang lolos pengujian otomatis ($A = 50$).
    Maka skor akhirnya:
    $$S = 100 \times (1 - 0.25) + 50 = 75 + 50 = 125\text{ Poin}$$
- **Koleksi Lencana Penguasaan (*Mastery Badges*)**:
  - Daftar lencana visual penghargaan untuk setiap tantangan yang berhasil diselesaikan hingga tahap verifikasi patch kode.
- **Tabel Riwayat Tantangan**:
  - Daftar tantangan yang pernah dikerjakan, status flag, persentase penalti hint, bonus analisis kode, dan total skor yang didapat.

---

### H. Halaman Dashboard Dosen (`/dosen` - `dosen.blade.php`)
- **Panel Pengelolaan Kelas & Token**:
  - Daftar kelas aktif yang diampu oleh dosen yang sedang masuk.
  - Pembuat Token Kelas Baru: Input batas pemakaian (*max uses*), masa kedaluwarsa (*expiry date*), dan tombol *Buat Token*.
  - Tabel token aktif dengan tombol *Cabut Token* (*Revoke*).
- **Matriks Kemajuan Mahasiswa Kelas**:
  - Tabel silang: Baris memuat mahasiswa, kolom memuat daftar tantangan.
  - Status per sel: Ikon centang hijau jika selesai, indikator hint yang dipakai, dan status analisis kode.
- **Sinyal Integritas Akademik (Anti-Curang)**:
  - Disajikan sebagai daftar tinjauan (*review list*) bagi dosen, bukan vonis sistem:
    1. *Foreign Flag*: Mahasiswa memasukkan flag yang terdaftar milik bilik mahasiswa lain.
    2. *Abnormal Duration*: Penyelesaian tantangan kurang dari 30 detik sejak bilik dibuat.
    3. *Writeup Similarity*: Kesamaan esai penjelasan kerentanan dengan mahasiswa lain dalam satu kelas.
- **Ekspor Data Penelitian CSV**:
  - Tombol unduh CSV data pembelajaran.
  - Otomatis menyaring hanya mahasiswa yang menyetujui *research consent*, dan mengganti nama/email dengan ID pseudonim ber-hash HMAC.
- **Kontrol Visibilitas Leaderboard**:
  - Tombol toggle untuk mengaktifkan atau menonaktifkan papan peringkat bagi mahasiswa kelas tersebut.
- **Fitur Khusus Peran Asisten Dosen**:
  - Jika masuk sebagai asisten, data nama dan email mahasiswa otomatis disensor menjadi `Mahasiswa [Sensor]` demi perlindungan privasi (PII).

---

### I. Halaman Dashboard SOC Admin (`/soc` - `soc.blade.php`)
- **Proteksi Akses**:
  - Wajib melewati otentikasi dua faktor TOTP (`/masuk/mfa`) dan berasal dari alamat IP yang terdaftar di allowlist admin.
- **Panel Status Infrastruktur & Kapasitas**:
  - Penggunaan memori RAM, beban CPU, jumlah bilik kontainer lab yang sedang aktif, dan sisa kapasitas slot mesin.
- **Pemantauan Lalu Lintas Keamanan (Portal Traffic)**:
  - Grafik dan tabel lalu lintas normal vs peristiwa anomali (serangan brute force login, percobaan penembusan rate limit, akses tanpa izin).
- **Telemetri Anomali Bilik Lab**:
  - Percobaan koneksi keluar (*egress attempt* yang diblokir firewall), kontainer yang crash, atau proses yang melampaui batas cgroup.
- **Antrean Peninjauan Banding Akun (*Appeals Queue*)**:
  - Tabel permohonan banding dari akun mahasiswa yang ditangguhkan.
  - Tombol aksi admin: *Terima Banding (Buka Blokir)* atau *Tolak Banding*.
- **Pertahanan Stored XSS**:
  - Seluruh isi log yang berasal dari penyerang (User-Agent, payload injeksi, URL path) disanitasi menggunakan entitas HTML ketat sebelum dirender ke browser admin.

---

### J. Halaman Permohonan Banding Akun (`/banding` - `banding.blade.php`)
- **Tampilan Khusus Pengguna Ditangguhkan**:
  - Judul: *"Akun Anda Ditangguhkan Sementara"*.
  - Kotak Penjelasan: Menampilkan alasan penangguhan (misal: melebihi batas percobaan masuk atau spam pengiriman flag), alamat IP yang tercatat, dan sisa waktu penangguhan (default 15 menit).
  - Formulir Sanggahan: Mahasiswa dapat menulis alasan atau klarifikasi mengapa aktivitas tersebut dilakukan.
  - Status Banding: `Menunggu Tinjauan`, `Disetujui`, atau `Ditolak`.
  - Tombol *Keluar dari Sesi*.

---

### K. Halaman Forum Konsultasi Keamanan Siber (`/ruang-tanya` - `ruang-tanya.blade.php`)
- **Ruang Diskusi Teori Mandiri**:
  - Navigasi sidebar platform.
  - Kotak percakapan interaktif dengan riwayat diskusi.
  - Aturan respons AI: Menerangkan konsep OWASP, metodologi pengujian celah, dan cara penulisan patch yang benar tanpa pernah membagikan kunci jawaban tantangan praktikum spesifik.

---

### L. Halaman Aturan Main Platform (`/aturan-main` - `aturan-main.blade.php`)
- Penjelasan batasan etika laboratorium (*Rules of Engagement*):
  - Sistem penilaian persentase, batas waktu bilik 60 menit, penalti petunjuk berjenjang (10%, 25%, 40%), pembatasan laju atomik, pencegahan kecurangan, dan sanksi akademik manual melalui tinjauan dosen.

---

## 5. Desain Sistem, Skema Warna & Standar Visual TryHackMe

Mengacu pada berkas panduan desain [globals.css](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/public/css/globals.css) dan prinsip antarmuka RetazCTF:

### A. Kebijakan Ketiadaan Emoji (0% Emoji Strict Policy)
- Seluruh antarmuka RetazCTF (mulai dari menu navigasi, kartu buletin, indikator status bilik, hingga tombol formulir) menerapkan aturan **bebas emoji (0% emoji)**.
- Menggantikan ikon emoji generik dengan ikon garis vektor SVG monokrom berpresisi tinggi (`stroke-width: 1.8px` atau `2.0px`) untuk memelihara wibawa akademis dan mencegah visual berkesan buatan AI murah.

### B. Ikon Garis Vektor SVG Vertikal Monokrom (TryHackMe Navigation Standard)
- Setiap elemen navigasi bilah atas disusun dengan struktur vertikal: ikon SVG berukuran $20 \times 20\text{ px}$ terletak persis di atas teks label 11.5px dengan jarak 4px.
- Warna pasif: Abu-abu dingin (`--tinta-2` / `#94a3b8`).
- Warna aktif/hover: Putih terang (`--tinta` / `#ffffff`) dan garis ikon berubah ke aksen hijau khas TryHackMe (`#a3e635` / `--lumut`) disertai efek transisi elevasi mikro `-1px`.

### C. Palet Warna Resmi
- `--kertas`: Warna latar belakang utama (`#f3efe6` pada mode terang, `#1a1916` pada mode gelap).
- `--kertas-2`: Warna latar belakang panel dan bilah atas (`#e9e4d8` pada terang, `#23211d` pada gelap).
- `--tinta`: Warna teks utama (`#1c1b18` pada terang, `#ece7da` pada gelap).
- `--tinta-2`: Warna teks sekunder dan muted (`#5b574e` pada terang, `#a39e91` pada gelap).
- `--garis`: Warna garis batas panel 1px (`#cfc8b8` pada terang, `#3a372f` pada gelap).
- `--aksen`: Warna aksen peringatan, error, dan tombol primer bata (`#b3402a` / `#e0674f`).
- `--lumut`: Warna sukses dan status hijau (`#3f6b4f` / `#7fb08f`).
- `--kunyit`: Warna peringatan sedang dan lencana (`#a8741a` / `#d9a441`).
- **Aksen Khas TryHackMe**:
  - Hijau Neon CTA (`#a3e635` / `#9fe826`) untuk tombol *Daftar dengan Token* dan *hover* navigasi.
  - Latar Gelap Navigasi (`#0c1322` / `#0f172a`).

### D. Tipografi
- **Serif**: `Newsreader`, Georgia, serif (digunakan untuk judul utama editorial, kata marka `kancil`, dan nama modul).
- **Sans-Serif**: `IBM Plex Sans`, system-ui, sans-serif (digunakan untuk label navigasi, teks isi, tombol, dan formulir).
- **Monospace**: `IBM Plex Mono`, monospace (digunakan untuk nomor baris kode, ID tantangan, token kelas, payload HTTP, dan keluaran terminal).

---

## 6. Lembar Evaluasi & Rekomendasi Perbaikan UI/UX

| ID | Komponen / Halaman | Kondisi Sebelumnya | Perbaikan yang Telah Dilakukan | Catatan Revisi Tambahan |
| :--- | :--- | :--- | :--- | :--- |
| **UX-01** | Halaman Masuk (`/masuk`) | Tidak ada tombol kembali ke beranda, pengguna terjebak di halaman login jika tidak sengaja membuka tautan. | Menambahkan tombol jelas *"Kembali ke Beranda"* dengan ikon panah kiri SVG dan mengarahkan logo `kancil` ke `/`. | Tautan Aturan Main tersedia di footer kartu login. |
| **UX-02** | Halaman Pendaftaran (`/daftar`) | Tidak ada tombol kembali ke beranda. | Menambahkan tombol *"Kembali ke Beranda"* pada header formulir pendaftaran. | Transisi dari langkah 1 (verifikasi token) ke langkah 2 (input email) berjalan otomatis dan mulus. |
| **UI-01** | Navigasi Atas (`landing.blade.php`) | Menggunakan karakter emoji (`📖`, `⚡`, `🎯`, `🛡️`). | Dihapus 100% dan digantikan oleh ikon garis vektor SVG monokrom berformat vertikal TryHackMe (ikon di atas label). | Konsistensi ukuran ikon SVG di semua peramban (ditetapkan 20px x 20px). |
| **UI-02** | Nomenklatur Menu Utama | Menu navigasi atas menggunakan istilah "Pemandu AI". | Diubah menjadi "Ruang Tanya", menegaskan bahwa Pemandu AI adalah fitur asisten di dalam bilik praktikum. | Tautan mengarah langsung ke `/ruang-tanya`. |
| **UI-03** | Tombol Segarkan Buletin | Menggunakan karakter teks emoji putar dan jam pasir pada JavaScript. | Digantikan oleh ikon SVG murni dengan animasi rotasi CSS `.spin-anim`. | Memberikan umpan balik instan saat data disinkronkan. |
| **UX-03** | Rumus Penilaian (`/progres`) | Masih tertulis rumus lama `S = B - H + A`. | Diperbarui ke rumus resmi `S = P * (1 - d_hint) + A` dengan persentase penalti 10%, 25%, 40% dan bonus patch +50 poin. | Disertai contoh penghitungan konkret di kartu progres pribadi mahasiswa. |
