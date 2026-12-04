# Review Alur Pengguna Kancil: dari Membuka Situs sampai Selesai

Nov 3, 2026 · ditinjau dari kode di branch kerja (termasuk perubahan yang belum di-commit)

## 1. Ringkasan

Alur dasar sudah tersambung: pengunjung bisa membuka situs, masuk dengan Google, melihat katalog, membuka bilik (masih stub), membuka petunjuk, dan mengirim flag. Tetapi ada **empat masalah kritis** yang bertentangan langsung dengan rancangan dan perlu diperbaiki sebelum fitur baru:

| No | Masalah | Melanggar |
| --- | --- | --- |
| K1 | Flag bilik ditampilkan di layar tantangan, lengkap dengan tombol "pakai flag" | AGENTS.md prinsip 4, KEPUTUSAN 10 |
| K2 | Pendaftaran publik membolehkan siapa saja memilih peran **Dosen** sendiri | Perancangan.md bagian 3 (Peran), prinsip otorisasi |
| K3 | Consent penelitian dan Aturan Main otomatis dicentang saat akun dibuat, sehingga layar Aturan Main terlewati | Perancangan.md bagian 3 langkah 2 dan bagian 12, KEPUTUSAN 19 dan 20 |
| K4 | Formulir email dan kata sandi di modal masuk memakai jalur simulasi pengembangan, jadi di produksi hanya Google yang berfungsi; di lokal, akun tanpa kata sandi bisa dimasuki hanya dengan email | Prinsip keamanan lebih dulu dari fitur |

Dari sisi tahapan belajar, inti pedagogi Fase 9 (Pahami, layar lab tiga zona, Jelaskan) **belum ada**. Layar tantangan sekarang masih tata letak lama dua panel dengan lima blok bertumpuk. Ini wajar karena Fase 9 baru di sub-fase 9a, tetapi berarti alur mahasiswa belum sesuai KEPUTUSAN 4 dan 7.

## 2. Acuan dan cara meninjau

- Acuan: [Perancangan.md](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/docs/Perancangan.md) (bagian 3, 4, 6, 12), [KEPUTUSAN.md](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/docs/KEPUTUSAN.md), [revisi-ui-ux.md](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/docs/revisi-ui-ux.md) (bagian 4, 5, 7), dan rancangan Fase 9 sampai 12.
- Metode: membaca rute ([web.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/routes/web.php), [admin.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/routes/admin.php)), [PageController.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/PageController.php), layanan autentikasi dan tantangan, serta struktur tiap view Blade.
- Belum dilakukan: uji di peramban, uji dengan orchestrator nyata, dan pengukuran kontras. Lihat bagian 9.

## 3. Peta alur mahasiswa

### Rancangan

```mermaid
flowchart LR
  A["Landing"] --> B["Daftar (token kelas)"]
  B --> C["Aturan Main"]
  C --> D["Consent penelitian (terpisah)"]
  D --> E["Placement quiz"]
  E --> F["Beranda"]
  F --> G["Pahami"]
  G --> H["Briefing"]
  H --> I["Lab tiga zona"]
  I --> J["Perbaiki (Analisis Kode)"]
  J --> K["Jelaskan dan rangkuman"]
  K --> F
```

### Yang berjalan sekarang

```mermaid
flowchart LR
  A["Landing"] --> M["Modal masuk"]
  M -->|"Google, akun baru"| F["Beranda"]
  M -->|"Daftar publik, pilih peran"| F
  M -->|"Google, akun lama belum setuju"| C["Aturan Main"]
  C --> F
  F -.->|"tautan opsional"| E["Placement quiz"]
  F --> T["Katalog"]
  T --> S["Layar tantangan dua panel"]
  S --> X["Kirim flag"]
  X --> Y["Analisis Kode (stub)"]
  Y --> P["Progres"]
```

Perbedaan utama: akun baru langsung ke Beranda tanpa Aturan Main dan consent, placement quiz tidak wajib, dan tahap Pahami, Briefing, serta Jelaskan belum ada.

## 4. Alur mahasiswa per tahap

Status: **Sesuai**, **Sebagian**, **Belum**, **Bertentangan**.

| No | Tahap | Rancangan | Implementasi sekarang | Status |
| --- | --- | --- | --- | --- |
| 1 | Membuka situs | Landing 5 blok: hero dengan satu tombol, cara kerja 5 tahap, cuplikan bilik, FAQ, penutup | [landing.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/landing.blade.php) punya 7 `<section>` termasuk pita logo mitra, strip angka, dan buletin ancaman | Sebagian |
| 2 | Masuk | Login Google untuk identitas | Modal di `/?masuk=1`. Google berfungsi. Formulir email dan kata sandi mengirim ke `/api/auth/dev-callback` (lihat K4) | Bertentangan |
| 3 | Daftar | Lewat token kelas dari dosen | `REQUIRE_CLASS_TOKEN_FOR_SIGNUP=false`, pendaftaran terbuka. Ini keputusan Anda untuk "website umum", tetapi belum dicatat di KEPUTUSAN.md. Pilihan peran Dosen di formulir (lihat K2) | Bertentangan |
| 4 | Aturan Main | Disetujui dua arah | Halaman [aturan-main.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/aturan-main.blade.php) ada dan baik, tetapi akun baru tidak pernah melewatinya (lihat K3) | Bertentangan |
| 5 | Consent penelitian | Terpisah dari Aturan Main, bebas memilih | Kotak centang terpisah sudah ada di halaman Aturan Main, tetapi nilai `research_consent = 1` sudah diisi saat akun dibuat | Bertentangan |
| 6 | Placement quiz | Wajib, menentukan Tingkat 0 atau 1 | Halaman ada, hanya tautan sekunder di Beranda dan Belajar | Sebagian |
| 7 | Beranda | 3 blok: Lanjutkan, Tantangan berikutnya, Progres | [beranda.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/beranda.blade.php) punya 9 `<section>` (satu disembunyikan), termasuk buletin ancaman, pengumuman, kelas, status consent | Sebagian |
| 8 | Katalog | Tabel dengan filter | Tabel di [tantangan-index.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/tantangan-index.blade.php) | Sesuai |
| 9 | Pahami | Kartu Serangan 5 slot, animasi 3 langkah, cek pemahaman | Skema dan data sudah ada (9a), layar belum | Belum (9c) |
| 10 | Briefing | Cerita dan tugas | Belum ada | Belum |
| 11 | Lab | Tiga zona Misi, Bilik, Bantuan, satu tombol utama | Dua panel (Pemandu, Bilik) dengan 5 blok: info dan CPL, chat Pemandu, petunjuk, kontrol bilik, formulir flag, ditambah skor dan Analisis Kode di halaman yang sama | Belum (9d) |
| 12 | Petunjuk | 3 tingkat, potongan dari server, isi tidak dikirim sebelum dibuka | Teks petunjuk hanya dikirim bila sudah dibuka ([ChallengeScoringService.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ChallengeScoringService.php#L211-L212)), ada konfirmasi dan proyeksi skor | Sesuai |
| 13 | Kirim flag | Flag dinamis, hanya hash di platform | Bekerja, tetapi flag ditampilkan ke mahasiswa (K1) dan dibangkitkan di platform dengan `FLAG_HMAC_SECRET` | Bertentangan |
| 14 | Perbaiki | Runner tersandbox, uji eksploit gagal dan uji fungsional lulus | Panel Analisis Kode ada; runner bergantung orchestrator yang masih stub | Sebagian |
| 15 | Jelaskan dan rangkuman | Replay animasi, 3 kartu rangkuman, penjelasan 3 sampai 5 kalimat | Belum ada | Belum (9e) |
| 16 | Progres dan peringkat | Progres pribadi, peringkat per kelas yang bisa disembunyikan | Ada. Tetapi `/progres` dan `/leaderboard` tidak memeriksa onboarding ([PageController.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/PageController.php#L493-L585)) | Sebagian |
| 17 | Keluar | Sesi berakhir, kembali ke halaman publik | Logout mengarah ke `/masuk`, yang langsung membuka modal masuk lagi ([ApiController.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/ApiController.php#L508)). Pengguna merasa "dipaksa masuk lagi" | Sebagian |

## 5. Alur dosen dan admin

| Peran | Tahap | Implementasi | Status |
| --- | --- | --- | --- |
| Dosen | Masuk | `/dosen/masuk` terpisah, plus tab Dosen di modal. Dua pintu untuk hal yang sama | Sebagian |
| Dosen | Akun | Bisa dibuat sendiri lewat pendaftaran publik (K2). Rancangan: dibuat admin atau bootstrap | Bertentangan |
| Dosen | Dashboard | [dosen.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/dosen.blade.php): 3 seksi dengan 4 tabel dalam satu halaman. Rancangan: 4 tab (Kelas dan token, Matriks, Sinyal, Ekspor) | Sebagian |
| Admin | Masuk | alamat rahasia `ADMIN_LOGIN_PATH`, TOTP wajib, rute admin 404 untuk non-admin | Sesuai |
| Admin | SOC | Ada dua: `/soc` lama (non-admin dialihkan ke Beranda, bukan 404) dan `/admin/soc` baru. KEPUTUSAN 3 menyebut dashboard admin di `/admin` | Sebagian |

## 6. Temuan kritis secara rinci

### K1. Flag tampil di layar tantangan

- [ChallengeScoringService.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ChallengeScoringService.php#L241-L242) mengisi `stubSimulatedFlag` dengan flag asli setiap kali detail tantangan dimuat, dan [baris 408](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/ChallengeScoringService.php#L408) mengembalikannya saat spawn.
- [tantangan-show.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/tantangan-show.blade.php#L398-L408) menampilkannya dengan label "Flag Dinamis Bilik Anda" dan tombol untuk memakainya.
- Akibat: tantangan bisa diselesaikan tanpa menyerang apa pun, sehingga data penelitian (waktu selesai, pemakaian petunjuk) tidak sah.
- Perbaikan: hapus field ini dari respons dan view. Bila perlu untuk uji otomatis, ambil flag lewat helper khusus tes, bukan respons HTTP.
- Catatan arsitektur: perancangan bagian 4 menyebut orchestrator yang membangkitkan flag dan platform hanya menyimpan hash. Sekarang platform memegang `FLAG_HMAC_SECRET` sendiri ([CryptoService.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/CryptoService.php#L232-L240)). Perlu diputuskan apakah ini disengaja.

### K2. Siapa saja bisa menjadi Dosen

- [daftar.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/daftar.blade.php#L98-L101) menawarkan pilihan "Guru / Dosen Pengajar", dan [AuthService.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AuthService.php#L800) langsung memberi peran `dosen`.
- Akibat: orang asing bisa membuat kelas dan token, dan masuk ke area dosen. Ini juga membuka jalan rekayasa sosial ke mahasiswa.
- Perbaikan: pendaftaran publik selalu `mahasiswa`. Peran dosen hanya dari admin atau daftar bootstrap. Bila ingin ada jalur dosen mandiri, buat sebagai permintaan yang disetujui admin.

### K3. Consent dan Aturan Main otomatis

- [AuthService.php baris 549 sampai 565](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AuthService.php#L549-L565) (Google) dan [baris 831](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Services/AuthService.php#L831) (daftar publik) mengisi `tos_accepted_at`, `research_consent = 1`, dan `status = active`.
- Akibat: data penelitian berasal dari orang yang tidak pernah menyetujui. Ini masalah etika penelitian dan UU PDP, dan akan ditanyakan penguji.
- Perbaikan: akun baru berstatus `pending_onboarding`, `tos_accepted_at` dan `research_consent` dibiarkan kosong, lalu diarahkan ke `/aturan-main`. Consent penelitian bawaan tidak dicentang.

### K4. Formulir masuk memakai jalur simulasi

- Modal masuk mengirim ke `/api/auth/dev-callback` ([auth-modal.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/partials/auth-modal.blade.php#L80)). Jalur ini hanya aktif bila `APP_ENV=local` dan `ALLOW_DEV_OAUTH_MOCK=true`.
- Di produksi, formulir terlihat tetapi selalu gagal, sementara akun yang dibuat lewat daftar publik memakai kata sandi. Mereka tidak bisa masuk.
- Di lokal, [ApiController.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/app/Http/Controllers/ApiController.php#L416-L432) hanya memeriksa kata sandi bila akun punya hash dan kata sandi diisi. Akun Google (tanpa hash) bisa dimasuki hanya dengan email.
- Perbaikan: pilih satu. (a) Hanya Google: hapus formulir kata sandi dan pendaftaran berkata sandi. (b) Kata sandi juga: buat endpoint masuk sungguhan yang selalu memverifikasi hash, dengan batas laju, dan pindahkan jalur simulasi ke tombol terpisah yang hanya tampil di lokal.

## 7. Efisiensi antarmuka

Target diambil dari revisi-ui-ux.md bagian 4 dan 5 serta AGENTS.md (tidak lebih dari tiga blok konten per layar).

| Halaman | Target | Sekarang | Yang perlu dikurangi |
| --- | --- | --- | --- |
| `/` Landing | 5 blok | 7 seksi | Pita logo mitra, strip angka, buletin ancaman |
| `/beranda` | 3 blok | 8 seksi tampil | Buletin ancaman, pengumuman, status consent, daftar kelas dipindah ke halaman masing-masing |
| `/tantangan/{id}` | 3 zona, 1 tombol utama | 2 panel, sekitar 7 blok | Diganti layar lab 9d dan dipecah per tahap |
| `/dosen` | 4 tab | 3 seksi, 4 tabel | Pecah jadi tab |
| `/soc` lama | 4 tab | 5 panel | Pertimbangkan dihapus karena sudah ada `/admin/soc` |
| `/masuk`, `/daftar` | 1 kartu | Modal dua tab peran | Tab peran tidak diperlukan bila login Google menentukan peran dari data |

Klaim di landing yang revisi-ui-ux.md bagian 7 minta dikoreksi dan masih ada:

- Angka "100%" di strip statistik ([landing.blade.php](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/landing.blade.php#L373)).
- Label "Live Threat Intel, CSIRT dan BSSN RI" ([baris 396](file:///home/sevenpunk/Documents/Kuliah/Project%20Akhir/apps/web/resources/views/landing.blade.php#L396)) yang menyiratkan kerja sama resmi.
- Angka "10" tantangan, padahal yang terisi baru satu tantangan YAML.

Gaya visual: landing masih memakai banyak gaya inline dan judul berbobot 800, sementara token revisi menetapkan bobot 600. Ini bukan penghalang fungsi, tetapi menunjukkan sistem desain belum satu sumber.

## 8. Rekomendasi urutan perbaikan

| Urutan | Pekerjaan | Usaha | Alasan |
| --- | --- | --- | --- |
| 1 | K1: hapus flag dari respons dan layar | Rendah | Merusak validitas data dan prinsip inti |
| 2 | K2: kunci peran daftar publik ke mahasiswa | Rendah | Eskalasi hak akses |
| 3 | K3: onboarding dan consent sungguhan | Rendah | Etika penelitian |
| 4 | K4: putuskan Google saja atau kata sandi sungguhan | Sedang | Login produksi rusak |
| 5 | Catat keputusan "pendaftaran terbuka tanpa token kelas dan email umum" di KEPUTUSAN.md | Rendah | Saat ini bertentangan dengan perancangan bagian 3 |
| 6 | Logout ke `/` tanpa membuka modal; tambah pemeriksaan onboarding di `/progres` dan `/leaderboard` | Rendah | Alur lebih rapi |
| 7 | Commit pekerjaan yang menumpuk (8d dan 9a) secara terpisah | Rendah | Ada lebih dari 20 berkas berubah tanpa commit |
| 8 | Lanjut Fase 9b sampai 9f (Pahami, lab tiga zona, Jelaskan) | Tinggi | Inti pedagogi |
| 9 | Kurangi blok Beranda dan Landing, koreksi klaim | Sedang | Efisiensi dan persiapan sidang |

Saran: kerjakan 1 sampai 4 sebagai satu sub-fase perbaikan sebelum 9b, karena 9b (mesin tugas dan skor) akan dibangun di atas alur flag dan onboarding ini.

## 9. Yang belum diverifikasi

- Tidak ada uji di peramban. Jumlah blok dihitung dari struktur Blade, bukan tangkapan layar, jadi blok yang disembunyikan JavaScript bisa berbeda.
- Orchestrator dan runner patch tidak diuji (perlu Docker, belum diizinkan).
- Kontras warna dan tampilan 390, 768, dan 1280 px belum diukur.
- Pemandu AI di layar tantangan dan Ruang Tanya tidak diuji perilakunya.
- Halaman `/belajar`, `/banding`, dan `/bilik` hanya dicek rutenya, tidak isinya secara rinci.

