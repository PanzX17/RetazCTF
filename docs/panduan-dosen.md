# Panduan Dosen: Tata Kelola Kelas dan Evaluasi Praktikum RetazCTF

Dokumen ini memandu dosen pengampu dalam mengelola kelas praktikum keamanan siber, memantau kemajuan mahasiswa, meninjau sinyal integritas akademik, mengekspor data penelitian, dan menyelesaikan permohonan banding akun.

---

## 1. Masuk ke Portal Dosen

1. Navigasikan peramban ke alamat portal RetazCTF: `https://kancil.kampus.ac.id/masuk`.
2. Masuk menggunakan akun email institusi kampus Anda yang telah terdaftar sebagai dosen (`@kampus.ac.id`).
3. Sistem akan mengarahkan Anda langsung ke halaman **Beranda Dosen** (`/dosen`).

---

## 2. Manajemen Kelas dan Token Bergabung

### A. Membuat Kelas Praktikum Baru

1. Pada Beranda Dosen, pilih tombol **Buat Kelas Baru**.
2. Masukkan nama kelas (contoh: _Keamanan Perangkat Lunak IF-402_) dan periode akademik (contoh: _2026/2027 Ganjil_).
3. Klik **Simpan Kelas**. Kelas baru akan memiliki isolasi multitenansi penuh dari kelas dosen lain.

### B. Membuat Token Bergabung Mahasiswa

Pendaftaran mahasiswa baru di RetazCTF wajib menggunakan token kelas dari dosen untuk mencegah pembuatan akun massal tanpa izin:

1. Pilih kelas yang dituju pada pemilih kelas (_class selector_).
2. Klik tombol **Buat Token Baru**.
3. Tentukan masa berlaku token dalam menit (rekomendasi: 60 - 120 menit saat sesi perkuliahan berlangsung).
4. Bagikan kode token (contoh: `KCL-IF4021WEB`) kepada mahasiswa di kelas Anda.

---

## 3. Pemantauan Matriks Kemajuan Kelas

Pada panel **Matriks Progres Kelas**, dosen dapat memantau capaian seluruh mahasiswa secara _real-time_:

- **Status Tantangan**: Menampilkan apakah mahasiswa belum mulai, sedang mengerjakan, telah menyelesaikan flag, atau telah menyelesaikan Verifikasi Patch (Analisis Kode).
- **Petunjuk yang Dibuka**: Jumlah dan tingkat tertinggi petunjuk yang dibuka oleh mahasiswa (Tingkat 1 Konsep, Tingkat 2 Arah, atau Tingkat 3 Langkah).
- **Rincian Nilai**: Poin dasar $P$, rasio pemotongan nilai petunjuk $d_{\text{hint}}$, dan perolehan poin perbaikan kode $A$.

### Perlindungan Data Pribadi (PII)

- Dosen pengampu melihat nama lengkap dan email mahasiswa.
- Asisten pengajar (`asisten`) yang membantu di kelas **TIDAK DAPAT** melihat nama dan email asli mahasiswa; sistem secara otomatis menyamarkan data pribadi menjadi `Mhs_XXXX` demi perlindungan privasi.

---

## 4. Pemetaan Kompetensi OWASP Top 10 (2021)

Tabel **Distribusi Pemahaman OWASP Top 10** merangkum persentase penguasaan kelas terhadap 10 kategori risiko keamanan aplikasi web:

- Menunjukkan kategori yang sudah dikuasai dengan baik oleh mayoritas mahasiswa (contoh: _A03: Injection_).
- Menunjukkan kategori yang masih memerlukan penjelasan teori tambahan di kelas (contoh: _A02: Cryptographic Failures_).

---

## 5. Tinjauan Sinyal Integritas Akademik (Anti-Curang)

RetazCTF menerapkan pendekatan **Human-in-the-Loop**: sistem mendeteksi anomali perilaku dan menyajikannya sebagai **daftar tinjauan dosen**, bukan vonis otomatis.

| Jenis Sinyal         | Arti dan Penyebab Terjadinya                                                                        | Tindakan yang Disarankan                                                 |
| :------------------- | :-------------------------------------------------------------------------------------------------- | :----------------------------------------------------------------------- |
| `foreign_flag`       | Mahasiswa mengirimkan flag yang dihasilkan untuk bilik milik mahasiswa lain (terjadi berbagi flag). | Panggil mahasiswa yang bersangkutan untuk klarifikasi pemahaman mandiri. |
| `abnormal_duration`  | Waktu dari bilik pertama dibuka sampai flag benar sangat singkat: di bawah 60 detik, atau jauh di bawah rata-rata mahasiswa lain pada tantangan yang sama (perlu minimal 8 yang menyelesaikan). Kolom `method` menunjukkan `aturan`, `z`, atau `z+aturan`, dan `evidence` memuat detik, median, serta ukuran kelompok. | Minta mahasiswa mendemonstrasikan ulang teknik eksploitasinya.           |
| `writeup_similarity` | Penjelasan kerentanan pada Jalur 1 Analisis Kode memiliki kemiripan tinggi dengan mahasiswa lain.   | Tinjau redaksi penjelasan bersama asisten pengajar.                      |

---

## 6. Pengaturan Papan Peringkat (Leaderboard)

Dosen memiliki kendali penuh atas visibilitas papan peringkat kompetitif kelas:

1. Tombol **Visibilitas Papan Peringkat** pada dashboard dosen dapat ditekan untuk menyembunyikan (_hide_) atau menampilkan (_show_) papan peringkat.
2. Ketika papan peringkat disembunyikan oleh dosen, mahasiswa tidak dapat melihat peringkat teman sekelasnya, namun tetap dapat melihat halaman **Progres Pribadi** (`/progres`) mereka sendiri.

---

## Unduh Nilai Kelas

Tombol **Unduh Nilai (CSV)** pada Beranda Dosen mengunduh satu baris per mahasiswa: nama, email, skor dan status perbaikan tiap tantangan, serta total skor. Hanya dosen pemilik kelas yang bisa mengunduhnya. Berkas ini memuat data pribadi, jadi simpan di tempat yang aman dan jangan dibagikan di luar keperluan penilaian.

---

## 7. Ekspor Data Penelitian (Kepatuhan UU PDP)

Untuk keperluan penelitian skripsi atau evaluasi pedagogis:

1. Klik tautan **Ekspor Data Riset (CSV)** pada dashboard dosen.
2. Sistem akan mengunduh berkas CSV berisi capaian belajar mahasiswa.
3. **Kepatuhan Privasi Ketat**:
   - Seluruh identitas mahasiswa digantikan oleh pseudonim kriptografis:  
     $$\text{pseudonym} = \text{HMAC-SHA256}(\text{user\_id}, \text{APP\_KEY})$$
   - Mahasiswa yang **tidak** mencentang persetujuan riset (_research consent_) pada Aturan Main secara otomatis **dikecualikan 100%** dari berkas ekspor.

---

## 8. Prosedur Peninjauan Banding Akun Mahasiswa

Jika akun mahasiswa mengalami penangguhan sementara (_temporary suspension_) akibat percobaan brute force:

1. Mahasiswa dapat melihat alasan penangguhan pada halaman `/banding` dan mengajukan penjelasan/sanggahan.
2. Permohonan banding akan masuk ke antrean **Permohonan Banding Akun** pada dashboard Dosen dan dashboard SOC Administrator.
3. Dosen dapat membaca penjelasan mahasiswa, lalu memilih tombol **Setujui** (mencabut penangguhan) atau **Tolak**.
4. **Sanksi akademik tidak pernah dijatuhkan secara otomatis oleh sistem.**

---

## 9. Kuis Dosen

Dosen dapat membuat kuis teks untuk kelasnya sendiri di `/dosen/kuis`.

- Kuis dibuat lewat formulir manual yang sama dengan formulir panel admin. Alur AI pembuat tantangan untuk dosen masih nonaktif (KEPUTUSAN butir 40); tidak ada draf AI untuk sementara.
- Kuis hanya terlihat oleh mahasiswa di kelas yang Anda pilih. Kuis yang kelasnya terhapus menjadi tersembunyi, bukan publik.
- Kuis wajib ditinjau admin sebelum terbit. Admin hanya menyetujui, menolak, atau mengarsipkan, dan tidak mengubah isinya. Admin memiliki sakelar untuk mematikan kewajiban tinjauan itu; bila dimatikan, kuis yang diajukan langsung terbit.
- Poin kuis hanya dihitung di papan peringkat dan laporan kelas yang diberi kuis itu. Kuis tidak masuk rekomendasi tantangan.

---

## 10. Panel Mode Ujian

Tantangan yang diberikan ke kelas (token kelas) berjalan dalam mode ujian. Dashboard dosen memuat panel yang menampilkan data mentah per mahasiswa, diurutkan dari jumlah jenis sinyal terbanyak. Panel tidak memberi vonis, dan sistem tidak pernah menjatuhkan sanksi.

| Data | Arti |
| :--- | :--- |
| Tab disembunyikan | Berapa kali halaman tantangan tidak terlihat, dan totalnya dalam detik. |
| Keluar layar penuh | Dicatat hanya bila admin mengaktifkan pencatatan layar penuh untuk tantangan itu. Mahasiswa diajak masuk layar penuh lewat catatan di atas halaman, dan boleh menutupnya. |
| Salin soal | Teks soal disalin. Menyalin di dalam kolom isian, misalnya menempel flag, tidak dihitung dan isi salinan tidak pernah dikirim. |
| Waktu penyelesaian | Dari bilik pertama dibuka sampai flag benar, dinilai dengan aturan yang sama seperti `abnormal_duration` di bagian 5. |
| Sesi bersamaan | Jumlah sesi login yang tumpang tindih dengan pengerjaan, disertai "N IP berbeda" bila datanya lengkap. |

Batasan yang perlu Anda ketahui sebelum membaca angkanya:

- Sistem tidak mendeteksi tangkapan layar, foto layar, atau perangkat kedua.
- Sesi bersamaan bisa positif palsu: ponsel dan laptop milik mahasiswa yang sama, atau satu jaringan kampus, tampak seperti sesi ganda. Satu IP bukan bukti satu orang, dan beberapa IP bukan bukti kecurangan.
- Hitungan sesi dan IP hanya mencakup sesi yang masih tersimpan. Sesi yang berakhir karena keluar akun tidak ikut. Hash IP dihapus setelah 14 hari, sehingga jumlah IP berbeda untuk pengerjaan yang lebih lama tidak tersedia dan tampil kosong.
- Mahasiswa yang membuka bilik lalu meninggalkannya berjam-jam tampak lambat, dan tidak ditandai.
- Asisten melihat nama yang disamarkan.

Gunakan panel sebagai bahan untuk bertanya kepada mahasiswa, bukan sebagai bukti.

---

## 11. Pengaturan Petunjuk

Admin menetapkan dua pengaturan petunjuk pada tantangan token kelas:

- **Kuota petunjuk.** Batas jumlah petunjuk yang boleh dibuka setiap mahasiswa pada tantangan itu. Kosong berarti tanpa batas, dan 0 berarti tidak ada petunjuk. Server menolak pembukaan di atas kuota, dan membuka ulang petunjuk yang sudah terbuka tidak memakai kuota.
- **Editor petunjuk.** Bila admin memilih `admin_dosen`, dosen pengampu kelas yang diberi tantangan itu boleh menulis ulang teks petunjuk setelah terbit. Hanya teksnya yang berubah, tidak tingkat dan tidak potongan poin, dan setiap perubahan dicatat tanpa isi teksnya. Dosen kelas lain ditolak. Rutenya sudah ada, tetapi belum ada layar di dashboard dosen untuk memakainya; penyuntingan lewat peramban baru tersedia setelah layar itu dibuat.
