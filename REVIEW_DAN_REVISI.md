# Lembar Evaluasi, Review, dan Rencana Revisi Proyek Kancil

Dokumen ini disusun sebagai panduan menyeluruh bagi mahasiswa dan dosen penguji untuk meninjau, menguji, serta mencatat revisi pada proyek laboratorium virtual keamanan siber **Kancil**.

---

## 1. Rangkuman Status Implementasi Proyek (Fase 1 - 7)

| Fase | Deskripsi dan Ruang Lingkup | Status | Cakupan Verifikasi |
| :--- | :--- | :---: | :--- |
| **Fase 1** | Pondasi monorepo, skema basis data MySQL, migrasi terversi, pembatasan laju atomik, autentikasi sesi, dan token kelas. | Selesai | Tabel skema, auth cookies (HttpOnly, Secure, SameSite=Lax), token kelas berkuota. |
| **Fase 2** | Orkestrasi kontainer bilik lab di bawah kendali layanan terpisah, runtime gVisor (runsc), jaringan internal tanpa egress, dan otentikasi API bilateral HMAC. | Selesai | Bilik terisolasi per mahasiswa, port acak, timeout 60 menit, reaper pembersih otomatis, allowlist challenge. |
| **Fase 3** | Pemandu AI beretika, pengklasifikasi topik, petunjuk bertahap 3 tingkat (Konsep, Arah, Langkah), isolasi rahasia dan flag, serta pembersih keluaran model. | Selesai | Prompt tidak pernah memuat flag/kunci jawaban, kuota token per mahasiswa, penolak pertanyaan di luar konteks. |
| **Fase 4** | Formula penilaian dinamis `S = B - H + A`, penalti hint berjenjang, papan peringkat kelas, halaman progres pribadi, dan Ruang Tanya tanya-jawab terkurasi. | Selesai | Pengurangan poin hint real-time, lencana penguasaan, proteksi IDOR pada progres dan riwayat pengiriman flag. |
| **Fase 5** | Analisis Kode dan Verifikasi Patch otomatis di runner sandbox tanpa jaringan. Dua jalur: tunjuk baris rentan (Jalur 1) atau kirim berkas diff patch (Jalur 2). | Selesai | 4 tantangan utama (XSS, IDOR, SQLi, Lemah Sandi) diuji terhadap patch referensi, patch kosong, patch perusak fungsi, dan patch kamuflase. |
| **Fase 6** | Dashboard Dosen (matriks kemajuan, sinyal integritas akademik non-vonis, ekspor CSV dengan riset consent), Dashboard SOC Admin di balik MFA dan IP allowlist, alur banding penangguhan akun, dan konfigurasi WAF ModSecurity OWASP CRS. | Selesai | Sanksi akademik manual oleh dosen/admin, sanitasi masukan stored XSS pada log keamanan, proteksi pemalsuan IP klien via trusted proxy. |
| **Fase 7** | Hardening keamanan menyeluruh, audit konfigurasi Docker (CIS benchmark), pemindaian kerentanan citra (Trivy) dan dependensi (pnpm audit), uji penetrasi otomatis, uji beban konkurensi, pencadangan basis data terenkripsi harian, mode demo luring untuk sidang, dokumentasi lengkap, serta perombakan antarmuka ala TryHackMe. | Selesai | 46 pengujian PHPUnit (314 asersi), 60 pengujian Vitest, pengujian E2E Playwright mahasiswa dari daftar hingga verifikasi patch, 0 emoji di seluruh antarmuka. |

---

## 2. Kredensial dan Akun Demo Pengujian Lokal

Gunakan akun berikut untuk menguji alur pengguna di lingkungan lokal (`http://127.0.0.1:8001` atau `http://127.0.0.1:3000`):

| Peran | Alamat Email | Token Kelas / Sandi | Catatan Penggunaan |
| :--- | :--- | :--- | :--- |
| **Mahasiswa** | `mhs.pratama@mhs.kampus.ac.id` | Token: `KCL-IF4021WEB` | Mahasiswa aktif kelas Keamanan Web A. Telah menyelesaikan sebagian tantangan untuk demonstrasi. |
| **Mahasiswa Baru** | `mhs.baru@mhs.kampus.ac.id` | Token: `KCL-IF4021WEB` | Akun baru untuk menguji alur placement quiz dan Tingkat 0 dari awal. |
| **Dosen Pengampu** | `dosen.pengampu@kampus.ac.id` | - | Mengelola kelas IF4021, memantau matriks kemajuan, melihat sinyal kecurangan, dan mengunduh CSV riset. |
| **Asisten Dosen** | `asisten.lab@kampus.ac.id` | - | Mengakses kelas tanpa izin melihat data pribadi (PII) mahasiswa (nama dan email disamarkan). |
| **Administrator SOC** | `admin.soc@kancil.local` | Kode TOTP MFA: `123456` | Memantau lalu lintas anomali, status bilik lab, dan meninjau antrean permohonan banding. |

> [!NOTE]
> Pada mode simulasi lokal (`APP_ENV=local`), masuk dapat dilakukan langsung melalui formulir simulasi di halaman `/masuk` tanpa memerlukan akun Google OAuth sungguhan.

---

## 3. Matriks Hasil Pengujian Otomatis

Seluruh pengujian otomatis dapat dijalankan ulang sewaktu-waktu dengan hasil kelulusan 100%:

### A. Pengujian Unit dan Fitur Laravel (PHPUnit 11)
- **Perintah**: `/usr/bin/php8.4 artisan test`
- **Hasil**: 46 pengujian lulus, 314 asersi, durasi rata-rata 4.1 detik.
- **Modul Teruji**:
  - `AiGatewayAndHygieneTest`: Isolasi flag/kunci jawaban, klasifikasi topik, kuota token AI.
  - `AuthAndRegistrationTest`: Domain email kampus, validasi token kelas, keamanan cookie sesi.
  - `AuthzAndIdorTest`: Proteksi akses lintas pengguna, akses lintas kelas dosen, kewajiban MFA admin.
  - `ChallengeAndScoringTest`: Integritas deskriptor, penolakan flag orang lain, formula skor bertahap.
  - `CodeAnalysisAndPatchVerificationTest`: Akses analisis setelah flag, validasi baris rentan, validasi sintaks diff.
  - `LecturerDashboardAndSocTest`: Sanitasi stored XSS pada log, anti-spoofing IP, alur banding, ekspor data consent.
  - `OrchestratorIntegrationTest`: Tanda tangan HMAC bilateral, pembuatan bilik idempoten, perpanjangan masa aktif.
  - `RateLimitTest`: Pembatasan laju login, pendaftaran, dan pembuatan token kelas.
  - `SecurityHardeningAndPenetrationTest`: Penetrasi otomatis IDOR/BOLA, CSRF, brute-force, dan isolasi jaringan bilik.

### B. Pengujian Orkestrasi dan Sandbox (Vitest 2.1)
- **Perintah**: `./node_modules/.bin/pnpm vitest run`
- **Hasil**: 12 test suite lulus, 60 pengujian unit lulus, durasi rata-rata 4.8 detik.
- **Modul Teruji**:
  - `patch-runner.test.ts`: 23 uji mencakup 4 tantangan utama (patch referensi lulus, patch kosong gagal, patch perusak fungsi gagal, patch kamuflase gejala gagal).
  - `diff-validator.test.ts`: Validasi format Unified Diff, pembatasan ukuran baris, dan pencegahan path traversal.
  - `state-machine.test.ts`: Transisi status bilik (spawning, ready, extending, terminating, destroyed).
  - `sandbox.test.ts`: Parameter isolasi kontainer gVisor dan batasan sumber daya CPU/RAM.
  - `reaper.test.ts`: Pembersihan kontainer kadaluarsa secara berkala.

### C. Pengujian Ujung ke Ujung Peramban (Playwright E2E)
- **Perintah**: `./node_modules/.bin/pnpm --filter @kancil/web test:e2e e2e/fase-7-full-journey.spec.ts`
- **Hasil**: 1 pengujian alur lengkap lulus (durasi 3.0 detik).
- **Alur yang Terverifikasi**: Masuk akun baru &rarr; Pengerjaan Placement Quiz &rarr; Pembuatan Bilik Tantangan Tingkat 0 &rarr; Pembukaan Hint Bertahap &rarr; Pengiriman Flag Dinamis &rarr; Analisis Kode (Jalur 1 Tunjuk Baris & Jalur 2 Verifikasi Patch) &rarr; Pembuktian Skor dan Lencana Penguasaan di Halaman Progres Pribadi.

---

## 4. Panduan Menjalankan Perintah Kunci Sistem

### A. Menjalankan Layanan Lokal
```bash
# 1. Menjalankan web platform Laravel (port 8001 atau 3000)
/usr/bin/php8.4 artisan serve --host=127.0.0.1 --port=8001

# 2. Menjalankan layanan orkestrator lab (pada node lab / terminal terpisah)
pnpm --filter @kancil/orchestrator dev
```

### B. Menjalankan Skrip Hardening dan Pemindaian
```bash
# Menjalankan evaluasi keamanan penetrasi otomatis
bash scripts/run-security-eval.sh

# Menjalankan audit konfigurasi Docker CIS benchmark
bash scripts/run-docker-bench.sh

# Menjalankan pemindaian kerentanan citra kontainer (Trivy)
bash scripts/scan-images-trivy.sh

# Menjalankan simulasi uji beban bilik konkuren
npx tsx scripts/load-test-spawn.ts
```

### C. Cadangan dan Pemulihan Basis Data (Enkripsi AES-256)
```bash
# Membuat cadangan terenkripsi baru ke folder backups/database/
bash scripts/backup-db.sh

# Memulihkan basis data dari arsip cadangan terenkripsi
bash scripts/restore-db.sh backups/database/kancil_YYYYMMDD_HHMMSSZ.sql.enc
```

### D. Mode Demo Sidang Luring (Tanpa Internet)
```bash
# Menyiapkan lingkungan demo sidang mandiri
bash scripts/run-offline-demo.sh
```

---

## 5. Lembar Checklist Review Mahasiswa & Dosen Penguji

Gunakan daftar centang di bawah ini untuk memeriksa kesesuaian sistem dengan draf skripsi dan kriteria evaluasi praktikum:

### A. Aspek Keamanan dan Arsitektur Isolasi
- [ ] **Pemisahan Dua Node**: Platform dan Lab berjalan pada node terpisah. Platform tidak memiliki socket Docker langsung.
- [ ] **Kerahasiaan Kunci dan Variabel Lingkungan**: Tidak ada kata sandi, kunci HMAC, atau token API yang di-commit ke repositori Git.
- [ ] **Dinamika Flag Pengguna**: Flag dihasilkan dinamis berbasis HMAC per pengguna per bilik, dan platform hanya menyimpan hash flag di basis data.
- [ ] **Pertahanan gVisor Bilik**: Bilik kontainer menggunakan runtime gVisor (runsc) dengan root filesystem baca-saja dan penolakan koneksi keluar (egress drop).
- [ ] **Runner Patch Terisolasi**: Pengujian patch mahasiswa berjalan di lingkungan sandbox tanpa jaringan dan dibuang segera setelah uji selesai.
- [ ] **Pertahanan ModSecurity WAF**: Himpunan aturan OWASP CRS aktif di portal platform, dan dalam mode DetectionOnly di node lab.

### B. Aspek Bimbingan AI Beretika
- [ ] **Absensi Jawaban pada AI**: Flag, solusi eksploitasi, dan kunci jawaban tidak pernah disertakan ke dalam prompt model bahasa.
- [ ] **Petunjuk Bertahap Berjenjang**: Mahasiswa hanya memperoleh bantuan secara bertahap (Tingkat 1 Konsep, Tingkat 2 Arah, Tingkat 3 Langkah).
- [ ] **Klasifikasi dan Penyaringan**: Model menolak pertanyaan di luar topik keamanan siber atau permintaan eksploitasi sistem luar secara otomatis.
- [ ] **Pembersihan Keluaran**: Respons model diperiksa melalui filter ekspresi reguler untuk mencegah kebocoran flag secara tidak disengaja.

### C. Aspek Antarmuka Pengguna (UI/UX)
- [ ] **Bilah Navigasi Ala TryHackMe**:
  - [ ] Ikon garis vektor SVG vertikal monokrom berada di atas label teks.
  - [ ] Bebas dari karakter emoji di seluruh navigasi dan tombol.
  - [ ] Tombol "Masuk Kampus" bergaya outlined box gelap.
  - [ ] Tombol "Daftar dengan Token" berwarna hijau neon khas TryHackMe (`#a3e635`).
- [ ] **Tampilan Layar Penuh (1440px)**:
  - [ ] Tata letak hero dua kolom dengan terminal simulasi interaktif.
  - [ ] Wadah buletin intelijen ancaman siber tersusun dalam grid responsif 3 kolom.
- [ ] **Editor Analisis Kode**:
  - [ ] Menampilkan hanya berkas yang diizinkan untuk dianalisis.
  - [ ] Memberikan umpan balik instan: status kelulusan, rincian uji fungsional, dan uji eksploitasi tanpa membocorkan skrip internal penguji.

### D. Aspek Tata Kelola Akademik & Riset
- [ ] **Dashboard Dosen**: Menampilkan progres matriks kelas tanpa memberikan vonis kecurangan otomatis (prinsip human-in-the-loop).
- [ ] **Perlindungan Privasi Asisten**: Asisten dosen tidak dapat melihat identitas pribadi (nama dan email) mahasiswa.
- [ ] **Ekspor Data Penelitian**: Hanya mahasiswa dengan persetujuan riset (*consent*) yang diekspor, menggunakan ID pseudonim ber-hash.
- [ ] **Mekanisme Banding**: Mahasiswa yang terkena penangguhan akun akibat pembatasan laju dapat mengajukan sanggahan resmi ke dosen/admin.

---

## 6. Catatan Ruang Revisi Tambahan

Gunakan bagian ini untuk mencatat masukan perbaikan spesifik setelah sesi uji coba mandiri atau setelah bimbingan dengan dosen:

```text
[CATATAN REVISI PRIBADI / MASUKAN DOSEN]
Tanggal: 
Penguji: 

1. Catatan Terkait Fungsionalitas:
   - 

2. Catatan Terkait Keamanan & Validasi:
   - 

3. Catatan Terkait Tampilan Antarmuka:
   - 

4. Tindak Lanjut yang Harus Dilakukan:
   - 
```

---

## 7. Lokasi Dokumentasi Rujukan Skripsi

- Dokumen Desain Sistem: `docs/perancangan.md`
- Dokumen Catatan Keamanan: `docs/catatan-keamanan.md`
- Panduan Instalasi Platform: `docs/panduan-instalasi-node-platform.md`
- Panduan Instalasi Lab: `docs/panduan-instalasi-node-lab.md`
- Panduan Pengelolaan Dosen: `docs/panduan-dosen.md`
- Panduan Pembuatan Tantangan: `docs/panduan-membuat-tantangan.md`
- Bukti Audit & Tangkapan Layar: `docs/bukti/fase-7/`

