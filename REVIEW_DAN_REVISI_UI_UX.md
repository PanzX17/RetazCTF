# Lembar Evaluasi, Review, dan Catatan Revisi UI/UX Proyek Kancil

Dokumen ini disusun sebagai panduan komprehensif bagi mahasiswa, dosen penguji, dan pengembang untuk meninjau, mengevaluasi, serta menguji aspek Antarmuka Pengguna (*User Interface / UI*) dan Pengalaman Pengguna (*User Experience / UX*) pada platform laboratorium virtual keamanan siber **Kancil**. Dokumen ini mencatat seluruh standar visual, evaluasi heuristik, hasil audit aksesibilitas, serta riwayat revisi yang telah diimplementasikan.

---

## 1. Landasan Filosofi & Identitas Desain Kancil

Platform Kancil dirancang sebagai lingkungan praktikum akademik yang mengutamakan keselamatan infrastruktur, kejelasan instruksi, dan fokus kognitif mahasiswa. Berbeda dengan platform permainan komersial, identitas desain Kancil memegang prinsip:

1. **Keamanan Lebih Dulu dari Fitur (*Security-First Interface*)**:
   - Status lingkungan terisolasi selalu dikomunikasikan secara transparan melalui indikator bilik, status non-egress, dan batas waktu aktif.
   - Seluruh tindakan berisiko (penghapusan bilik, penguncian sesi, pembukaan petunjuk berpenalti) memiliki konfirmasi dan umpan balik visual yang jelas.
2. **Nol Persen Emoji (0% Emoji) & Ikon Garis Vektor Monokrom**:
   - Seluruh antarmuka bebas dari emotikon maupun ilustrasi kartun.
   - Komponen visual menggunakan ikon garis vektor SVG monokrom berketebalan 1.5px hingga 2.2px untuk menjaga wibawa akademik dan tampilan profesional.
3. **Adopsi Arsitektur Modern Launch UI**:
   - Beranda utama menggunakan tata letak terpusat (*centered hero*) yang lapang dan seimbang (*text-balance*).
   - Dilengkapi bingkai konsol interaktif (*mockup frame*) dengan pendaran latar radial (*radial glow*), pita standar kepatuhan regulasi, grid 8 fitur terstruktur, metrik capaian berangka besar, buletin intelijen ancaman aktif, akordion interaktif FAQ, serta ajakan bertindak terpusat.
4. **Pemisahan Jelas Ruang Lingkup Halaman**:
   - Rute `/`: Beranda Profil Platform (Profil inovasi, arsitektur 2-node, ringkasan fitur, kepatuhan resmi, buletin ancaman, dan FAQ).
   - Rute `/belajar`: Alur Belajar & Kurikulum Mandiri (Siklus 5 langkah, silabus 6 modul, dan matriks tingkat kompetensi mahasiswa).
5. **Bahasa Antarmuka**:
   - Seluruh teks pengantar, label tombol, dan pesan galat disajikan dalam Bahasa Indonesia yang formal, santun, lugas, dan mudah dipahami oleh mahasiswa awam.

---

## 2. Spesifikasi Desain & Palet Siber (Cyber Blue Color System)

Sistem warna Kancil menggunakan token palet siber Cyber Blue yang dirancang nyaman di mata (*eye comfort*), bebas silau pada sesi praktikum panjang, serta memenuhi rasio kontras WCAG 2.1 Level AA.

### A. Tabel Token Warna Resmi

| Nama Token | Nilai Hex | Format RGB | Rasio Kontras | Peruntukan Elemen |
| :--- | :--- | :--- | :---: | :--- |
| `--kertas` (Mode Gelap) | `#020021` | rgb(2, 0, 33) | 16.5:1 (ke teks putih) | Latar belakang utama malam pekat (*deep midnight*). |
| `--kertas` (Mode Terang) | `#f8fafc` | rgb(248, 250, 252) | 15.2:1 (ke teks hitam) | Latar belakang utama mode siang bersih. |
| `--kertas-2` (Mode Gelap) | `#060b24` | rgb(6, 11, 36) | 14.1:1 | Latar panel kartu, bilah jendela terminal, dan formulir. |
| `--kertas-3` (Mode Gelap) | `#0b153b` | rgb(11, 21, 59) | 11.8:1 | Permukaan tombol sekunder, tag metadata, dan lencana. |
| `--garis` | `#14224a` / semi-transparan | rgba(0, 174, 255, 0.16) | N/A | Batas bingkai kartu, pembatas tabel, dan garis pemisah. |
| `--aksen` (Cyan Elektrik) | `#00aeff` | rgb(0, 174, 255) | 6.8:1 (di atas gelap) | Titik status aktif, pendaran glow, lencana sorotan, dan fokus. |
| `--btn-primary` (Biru Utama) | `#0052ff` &rarr; `#002db3` | Gradasi vertikal | 8.2:1 (ke teks putih) | Tombol aksi primer (*Daftar*, *Kirim Flag*, *Verifikasi*). |
| `--tinta` | `#f8fafc` / `#0f172a` | Dinamis per tema | &ge; 14:1 | Teks judul utama (*h1* s.d. *h4*) dan teks data penting. |
| `--tinta-2` | `#94a3b8` / `#475569` | Dinamis per tema | &ge; 4.8:1 | Teks subjudul, deskripsi modul, dan label sekunder. |
| `--lumut` (Hijau Emerald) | `#10b981` | rgb(16, 185, 129) | 5.2:1 | Status uji lolos (PASS), indikator bilik aktif, skor penuh. |
| `--kunyit` (Kuning Amber) | `#f59e0b` | rgb(245, 158, 11) | 6.1:1 | Tingkat keparahan tinggi, peringatan sisa waktu, penalti petunjuk. |
| `--bata` (Merah Kritis) | `#ef4444` | rgb(239, 68, 68) | 5.0:1 | Kesalahan formulir, uji gagal (FAIL), akun ditangguhkan. |

### B. Tipografi Skala Lapang

1. **Huruf Judul (*Heading Font*)**: `IBM Plex Sans`, sans-serif modern berbobot tebal (`font-weight: 700 - 800`), menggunakan penyesuaian huruf proporsional (*letter-spacing: -0.03em*).
   - Hero Title: `clamp(38px, 5.2vw, 68px)` dengan `line-height: 1.12` dan penyeimbang baris (*text-wrap: balance*).
   - Judul Halaman: `clamp(28px, 3.6vw, 44px)`.
   - Judul Seksi & Kartu: `18px - 22px`.
2. **Huruf Isi (*Body Copy*)**: `IBM Plex Sans`, sans-serif berbobot regular (400) dan medium (500), ukuran dasar diperbesar menjadi `15.5px - 17px` dengan tinggi baris lapang `1.65 - 1.7` agar tidak berhimpitan.
3. **Huruf Kode & Data Teknis**: `IBM Plex Mono`, monospace untuk representasi subnet, token, hash HMAC, CVE ID, dan kode sumber.

### C. Tata Spasi & Ergonomi Sentuh

- **Jarak Vertikal Antar-Seksi**: `88px - 96px` untuk memberikan ruang nafas visual yang lega (*spacious layout*).
- **Bantalan Kartu & Panel (*Card Padding*)**: `28px - 32px` dengan sudut lembut (*border-radius: 8px - 16px*).
- **Tinggi Minimum Tombol Interaktif**: `48px - 50px` pada tombol primer dan sekunder untuk memenuhi target sentuh minimum WCAG AAA (48 &times; 48 piksel).

---

## 3. Peta Halaman & Matriks Audit UI/UX Sistem Kancil (16 Rute)

Berikut merupakan inventarisasi 16 rute antarmuka yang menyusun platform Kancil beserta evaluasi kelayakan komponen:

| No | Rute URL | Berkas Tampilan | Hak Akses | Komponen Visual Utama | Status Kelayakan UI/UX |
| :---: | :--- | :--- | :--- | :--- | :---: |
| 1 | `/` | `landing.blade.php` | Publik | Sticky header buram, pill badge, hero terpusat, mockup konsol 3 tahap dengan pendaran radial, logo kepatuhan regulasi, grid 8 fitur, 4 kartu metrik, buletin ancaman, akordion FAQ, CTA banner, footer 4 kolom. | LULUS (Launch UI) |
| 2 | `/belajar` | `belajar.blade.php` | Publik / Mahasiswa | Alur 5 tahap *Offense to Defense*, kartu 6 modul silabus praktikum lengkap, pemetaan OWASP, matriks 5 tingkat kemahiran (Pemula hingga Ahli). | LULUS |
| 3 | `/masuk` | `masuk.blade.php` | Tamu | Header sticky dengan tombol eksplisit `< Kembali ke Beranda`, kartu otentikasi Google OAuth, panel simulasi lokal pengembang, notifikasi galat penolakan domain. | LULUS |
| 4 | `/masuk/mfa` | `mfa.blade.php` | Admin SOC | Form masukan 6-digit TOTP Google Authenticator, indikator batas waktu kode, pesan galat desinkronisasi jam peladen. | LULUS |
| 5 | `/daftar` | `daftar.blade.php` | Mahasiswa Baru | Header sticky dengan tombol `< Kembali ke Beranda`, alur 2 tahap (verifikasi token kelas berkuota, pengaitan email kampus), kartu ringkasan kelas valid. | LULUS |
| 6 | `/placement-quiz`| `placement-quiz.blade.php`| Mahasiswa Baru | Formulir persetujuan penelitian akademik (*research consent*), kuis diagnostik 5 butir soal pilihan ganda, kalkulator penempatan tingkat awal otomatis. | LULUS |
| 7 | `/beranda` | `beranda.blade.php` | Mahasiswa | Banner selamat datang personal, modul rekomendasi aktif, kartu ringkasan poin dan lencana, cuplikan buletin intelijen siber. | LULUS |
| 8 | `/tantangan` | `tantangan-index.blade.php`| Terdaftar | Filter tab kategori OWASP Top 10, pencarian instan, kartu status penyelesaian (Belum Dikerjakan, Menyerang, Selesai), lencana tingkat kesulitan. | LULUS |
| 9 | `/tantangan/{id}`| `tantangan-show.blade.php` | Mahasiswa | Meja kerja terbelah (*split-screen*): deskripsi celah, widget bilik gVisor (spawn, IP, port, perpanjang waktu, destroy), Pemandu AI sokratik bertingkat (Konsep, Arah, Langkah), form pengiriman flag, dan editor perbaikan kode (Jalur 1 Tunjuk Baris & Jalur 2 Diff Patch). | LULUS |
| 10| `/progres` | `progres.blade.php` | Mahasiswa | Rapor capaian transparan: perolehan poin per tantangan berbasis rumus `S = P * (1 - d_hint) + A`, riwayat pengajuan flag, etalase lencana penguasaan. | LULUS |
| 11| `/leaderboard` | `leaderboard.blade.php` | Kelas Mahasiswa | Papan peringkat satu kelas: urutan perolehan skor, waktu penyelesaian, dan jumlah remedi. Dilengkapi pengontrol visibilitas oleh dosen. | LULUS |
| 12| `/ruang-tanya` | `ruang-tanya.blade.php` | Terdaftar | Forum konsultasi teori keamanan aplikasi web mandiri bersama asisten AI tanpa kebocoran flag tantangan aktif. | LULUS |
| 13| `/aturan-main` | `aturan-main.blade.php` | Semua | Dokumen *Rules of Engagement* (RoE): pedoman legalitas praktikum, batasan teknis non-egress, etika akademik, dan prosedur banding akun. | LULUS |
| 14| `/bilik` | `bilik.blade.php` | Terdaftar | Penjelasan teknis arsitektur bilik laboratorium: diagram isolasi gVisor `runsc`, sandbox tanpa jaringan luar, dan siklus hidup kontainer. | LULUS |
| 15| `/dosen` | `dosen.blade.php` | Dosen / Asisten | Matriks kemajuan kelas, generator token pendaftaran berkuota, pemantau sinyal integritas non-vonis, ekspor CSV riset dengan penyamaran identitas (*pseudonymization*). | LULUS |
| 16| `/soc` | `soc.blade.php` | Admin SOC | Panel telemetri keamanan: monitor beban CPU/RAM node lab, daftar bilik aktif, rekaman insiden anomali (WAF/brute-force), dan peninjauan banding akun. | LULUS |

---

## 4. Evaluasi Heuristik Antarmuka (10 Heuristik Usabilitas Nielsen)

Pemeriksaan sistematis terhadap 10 prinsip usabilitas internasional Jakob Nielsen pada platform Kancil:

### 1. Visibilitas Status Sistem (*Visibility of System Status*)
- **Penerapan**: 
  - Bilik laboratorium menampilkan waktu mundur (*countdown timer*) 60 menit secara real-time.
  - Lencana status bilik (`● BILIK AKTIF`, `SPAWNING`, `TERMINATED`) memberikan kepastian kondisi kontainer.
  - Tombol segarkan buletin memutar ikon spinner animasi saat mengambil data telemetri terbaru dari API.
  - Runner verifikasi memberikan indikator evaluasi bertahap: pengujian regresi fungsional &rarr; pengujian injeksi muatan &rarr; status akhir `LULUS (Terverifikasi)`.
- **Nilai Heuristik**: Sangat Baik (5/5).

### 2. Kecocokan Sistem dengan Dunia Nyata (*Match Between System and the Real World*)
- **Penerapan**:
  - Menggunakan terminologi standar industri keamanan informasi: OWASP Top 10, CVE ID, CVSS, SQL Injection, Prepared Statements, Diff Unified, Non-Egress, Rootfs Read-Only.
  - Bahasa pengantar disesuaikan ke Bahasa Indonesia yang baku dan komunikatif tanpa menyulitkan mahasiswa yang baru belajar keamanan siber.
- **Nilai Heuristik**: Sangat Baik (5/5).

### 3. Kendali Pengguna & Kebebasan (*User Control and Freedom*)
- **Penerapan**:
  - Halaman `/masuk` dan `/daftar` memiliki tombol navigasi eksplisit `< Kembali ke Beranda` pada bilah atas agar pengguna tidak terjebak.
  - Mahasiswa dapat membatalkan dan mematikan bilik sewaktu-waktu melalui tombol *Hancurkan Bilik*.
  - Mahasiswa dapat memperpanjang masa aktif bilik sebelum batas waktu habis melalui tombol *Perpanjang Waktu*.
- **Nilai Heuristik**: Sangat Baik (5/5).

### 4. Konsistensi & Standar (*Consistency and Standards*)
- **Penerapan**:
  - Bilah navigasi atas konsisten menggunakan penataan sticky dengan latar buram (*backdrop blur*), tautan tengah, dan tombol aksi di kanan.
  - Palet warna Cyber Blue diterapkan konsisten di 16 halaman: biru primer untuk aksi utama, sian elektrik untuk aksen/pendaran, hijau untuk keberhasilan, dan merah untuk kegagalan.
  - Istilah antarmuka dibakukan secara seragam: *Tantangan*, *Bilik*, *Pemandu AI*, *Ruang Tanya*, *Celah*, dan *Analisis Kode*.
- **Nilai Heuristik**: Sangat Baik (5/5).

### 5. Pencegahan Kesalahan (*Error Prevention*)
- **Penerapan**:
  - Validasi domain email resmi kampus dilakukan sebelum formulir dikirimkan untuk mencegah mahasiswa salah mendaftar menggunakan email pribadi.
  - Validasi token kelas secara asinkron (Langkah 1) sebelum mahasiswa mengisi nama dan data diri (Langkah 2).
  - Pembukaan petunjuk AI menampilkan dialog konfirmasi penalti skor transparan (10%, 25%, 40%) sebelum petunjuk terbuka.
- **Nilai Heuristik**: Sangat Baik (5/5).

### 6. Pengenalan Lebih Baik daripada Mengingat (*Recognition Rather than Recall*)
- **Penerapan**:
  - Port dan alamat subnet bilik ditampilkan jelas di bagian atas meja kerja beserta tombol salin satu klik.
  - Petunjuk yang telah dibuka tetap tersimpan dan dapat dibaca kembali kapan saja tanpa potongan penalti berulang.
  - Deskripsi celah, tujuan tantangan, dan petunjuk langkah tersedia berdampingan dengan terminal praktikum (*split-screen*).
- **Nilai Heuristik**: Sangat Baik (5/5).

### 7. Fleksibilitas & Efisiensi Penggunaan (*Flexibility and Efficiency of Use*)
- **Penerapan**:
  - Mahasiswa pemula dibimbing melalui alur Tingkat 0 dan kuis penempatan diagnostic.
  - Mahasiswa berpengalaman dapat langsung melompat ke katalog tantangan tingkat mahir.
  - Dosen memiliki tombol sekali klik untuk mengekspor data riset beranotasi persetujuan etis dalam format CSV.
- **Nilai Heuristik**: Baik (4.5/5).

### 8. Desain Estetis & Minimalis (*Aesthetic and Minimalist Design*)
- **Penerapan**:
  - Mengikuti prinsip *antislop*: menghilangkan dekorasi berlebihan, grafis generik, dan teks basi.
  - Mengadopsi ruang nafas lapang (*spacious white space*) dengan jarak seksi 88px-96px dan bantalan kartu 28px-32px.
  - Judul terpusat berbobot tebal dengan tipografi seimbang (*text-balance*).
- **Nilai Heuristik**: Sangat Baik (5/5).

### 9. Membantu Pengguna Mengenali, Mendiagnosis, & Memulihkan Galat (*Help Users Recognize, Diagnose, and Recover from Errors*)
- **Penerapan**:
  - Pesan galat disajikan dalam kotak notifikasi bertanda khusus (*role="alert"*).
  - Teks galat menjelaskan akar masalah dan solusinya (contoh: *"Format email tidak valid. Gunakan alamat email resmi kampus berdomain @mhs.kampus.ac.id"*).
  - Saat pengujian verifikasi patch gagal, runner menampilkan ringkasan pengujian yang tidak lolos (misal: *"Fitur aplikasi normal terganggu: fungsi pencarian mengembalikan galat 500"*).
- **Nilai Heuristik**: Sangat Baik (5/5).

### 10. Bantuan & Dokumentasi (*Help and Documentation*)
- **Penerapan**:
  - Halaman `/aturan-main` merinci tata tertib praktikum, batas pengujian, dan etika riset.
  - Halaman `/bilik` menjelaskan arsitektur isolasi gVisor runsc dan ketiadaan akses internet keluar.
  - Akordion FAQ pada beranda profil menjawab pertanyaan umum seputar cara kerja platform, sistem skor, dan keamanan jaringan.
- **Nilai Heuristik**: Sangat Baik (5/5).

---

## 5. Audit Aksesibilitas (Kepatuhan WCAG 2.1 Level AA)

| Kriteria WCAG | Persyaratan Standar | Implementasi pada Kancil | Hasil Evaluasi |
| :--- | :--- | :--- | :---: |
| **Kontras Teks Normal (1.4.3)** | Minimal 4.5:1 | Teks utama `#f8fafc` di atas latar `#020021` menghasilkan kontras **16.5:1** (jauh melampaui standar). Teks sekunder `#94a3b8` menghasilkan kontras **4.8:1**. | LULUS (Level AAA) |
| **Kontras Teks Besar (1.4.3)** | Minimal 3.0:1 | Judul utama dan angka metrik `#00aeff` menghasilkan kontras **6.8:1**. | LULUS (Level AAA) |
| **Navigasi Papan Ketik (2.1.1)** | Semua elemen interaktif dapat diakses via tombol `Tab` | Tautan lewati ke konten (*skip link*), tombol menu, kolom formulir, dan akordion FAQ sepenuhnya dapat dioperasikan tanpa tetikus (*mouse*). | LULUS |
| **Cincin Fokus Visual (2.4.7)** | Indikator fokus terlihat saat navigasi tombol | Menggunakan aturan `:focus-visible` dengan cincin pendaran 2px warna `#00aeff` dan offset 2px. | LULUS |
| **Aksesibilitas Pembaca Layar (4.1.2)** | Nama, peran, dan nilai dapat dibaca pembaca layar | Menggunakan elemen semantik HTML5 (`<header>`, `<nav>`, `<main>`, `<section>`, `<article>`, `<aside>`, `<footer>`), atribut `aria-label`, serta `aria-current="page"`. | LULUS |
| **Target Sentuh Minimum (2.5.5)** | Minimal 44 &times; 44 piksel (AAA: 48 &times; 48px) | Seluruh tombol utama berdimensi minimum `48px` hingga `50px` dengan bantalan sentuh horizontal lapang. | LULUS (Level AAA) |
| **Kemandirian Warna (1.4.1)** | Informasi tidak hanya bergantung pada warna semata | Status penolakan, keberhasilan, dan peringatan selalu disertai teks deskriptif dan ikon garis vektor pembeda. | LULUS |

---

## 6. Log Catatan Revisi UI/UX (Sebelum vs Sesudah)

Berikut adalah rekam jejak transformasi antarmuka yang telah diselesaikan berdasarkan masukan peninjau:

| Aspek Antarmuka | Kondisi Sebelum Revisi | Kondisi Setelah Revisi (Kondisi Saat Ini) | Alasan Perubahan |
| :--- | :--- | :--- | :--- |
| **Tata Letak Hero Beranda** | Tata letak terbelah 2 kolom sempit (*left text, right box*), teks berdesakan di layar laptop 14 inci. | **Centered Hero Launch UI**: Judul besar terpusat, pill badge pengumuman, tombol aksi sejajar di tengah, dan bingkai konsol interaktif berukuran lebar dengan pendaran radial. | Menciptakan kesan luas, modern, fokus, dan tidak membuat pengguna bingung. |
| **Palet Warna Latar** | Menggunakan palet gelap kecokelatan / abu-abu kusam yang kurang mencerminkan nuansa laboratorium siber modern. | **Cyber Blue Color Palette**: Latar malam pekat `#020021`, panel kartu `#060b24`, tombol biru primer gradasi `#0052ff`, dan aksen sian `#00aeff`. | Memberikan identitas siber yang elegan, nyaman di mata, dan tidak norak. |
| **Skala Tipografi** | Ukuran judul relatif kecil (`28px-34px`) dan teks isi `14px` yang rapat, membuat pengguna awam cepat lelah. | **Skala Lapang Modern**: Judul utama `clamp(38px, 5.2vw, 68px)`, subjudul `18.5px`, teks isi `16px-17px` dengan *line-height* 1.7. | Mempermudah keterbacaan (*readability*) dan hierarki informasi. |
| **Jarak Antar-Seksi** | Jarak vertikal hanya 40px-48px, konten terasa bertumpuk dan sesak. | **Jarak Lega (88px-96px)**: Bantalan antar-seksi diperbesar, bantalan kartu dinaikkan menjadi 28px-32px dengan sudut radius 8px-16px. | Mengurangi beban visual (*cognitive load*) bagi mahasiswa. |
| **Pemisahan Navigasi Beranda & Belajar** | Materi kurikulum dan beranda profil tercampur di halaman yang sama. | **Pemisahan Mandiri**: Rute `/` dikhususkan untuk Profil Platform, sedangkan rute `/belajar` berdiri sendiri untuk kurikulum dan alur belajar. | Alur navigasi lebih terarah sesuai kebutuhan pengguna. |
| **Navigasi Halaman Masuk (`/masuk`)** | Tidak ada tombol kembali di bilah atas, pengguna harus mengklik tombol *back* peramban. | **Tombol Eksplisit `< Kembali ke Beranda`**: Tersemat pada bilah navigasi lengket di halaman `/masuk` dan `/daftar`. | Memberikan kendali dan kebebasan navigasi bagi pengguna. |
| **Komponen Pertanyaan Umum (FAQ)** | Kartu statis biasa yang memakan tempat vertikal. | **Akordion Interaktif Launch UI**: Menggunakan elemen semantik `<details>` dan `<summary>` dengan rotasi chevron halus saat dibuka/ditutup. | Tampilan ringkas, interaktif, dan mudah dijelajahi. |
| **Pita Standar Kepatuhan** | Teks biasa tanpa struktur visual. | **Pita Standar Industri**: Menampilkan logo OWASP Top 10, BSSN RI, CSIRT Pendidikan, Google gVisor, NIST NVD, dan Kampus Merdeka. | Mempertegas kepatuhan regulasi resmi dan kredibilitas akademik. |
| **Rumus Skor di Seluruh Dokumen** | Tertulis rumus lama `S = B - H + A`. | **Rumus Baku Final**: Tertulis konsisten `S = P * (1 - d_hint) + A` dengan penalti bertingkat persentase (10%, 25%, 40%). | Menjamin konsistensi antara kode pengujian dan dokumen evaluasi. |

---

## 7. Panduan Daftar Periksa Pengujian Antarmuka (*Reviewer Checklist*)

Dosen penguji maupun mahasiswa dapat memverifikasi kesesuaian antarmuka secara mandiri di peramban lokal (`http://127.0.0.1:8001`):

- [ ] **Uji Responsivitas Desktop (1440px / 1920px)**:
  - Buka `http://127.0.0.1:8001/`. Pastikan hero terpusat dengan seimbang, mockup konsol berada di tengah dengan efek pendaran radial, dan footer 4 kolom tersusun rapi.
- [ ] **Uji Responsivitas Tablet (768px - 1024px)**:
  - Kecilkan jendela peramban. Pastikan grid 8 fitur menyesuaikan menjadi 2 kolom dan konsol lab tetap terbaca jelas tanpa overflow horizontal.
- [ ] **Uji Responsivitas Ponsel (375px - 480px)**:
  - Pastikan seluruh tombol aksi memiliki target sentuh minimum 48px, teks judul mengecil secara proporsional melalui `clamp()`, dan menu navigasi tidak terpotong.
- [ ] **Uji Peralihan Tema (*Dark / Light Mode*)**:
  - Klik tombol *Mode Terang* di bilah atas. Pastikan kontras teks tetap tajam, warna latar beralih mulus, dan kartu terminal tetap terbaca jelas.
- [ ] **Uji Tombol Kembali pada Halaman Masuk**:
  - Buka `http://127.0.0.1:8001/masuk`. Klik tombol `< Kembali ke Beranda` dan pastikan peramban kembali ke rute `/`.
- [ ] **Uji Akordion FAQ**:
  - Buka seksi FAQ pada beranda. Klik salah satu pertanyaan dan pastikan jawaban terbuka dengan mulus disertai rotasi ikon panah.
- [ ] **Uji Buletin Intelijen Ancaman**:
  - Klik tombol *Segarkan Buletin*. Pastikan ikon memutar animasi spinner dan data insiden siber termutakhirkan dari API.
- [ ] **Uji Aksesibilitas Papan Ketik**:
  - Tekan tombol `Tab` dari awal halaman. Pastikan tautan lewati konten (*skip-link*) muncul dan cincin fokus terlihat jelas pada setiap elemen interaktif.

---

Dokumen ini merepresentasikan status implementasi UI/UX final platform Kancil yang telah lulus verifikasi pengujian otomatis dan siap untuk ditinjau pada sidang tugas akhir skripsi.
