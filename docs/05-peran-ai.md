# RetazCTF: Peran AI dan Arsitektur Fase 9 sampai 12

## Ringkasan
AI di RetazCTF bukan satu chatbot, melainkan lima peran dengan batas data masing-masing, semuanya lewat satu gerbang (`AiGateway`). Dengan begitu peran AI bisa dijelaskan, diuji, dan diukur satu per satu di bab evaluasi skripsi.

| Peran | Tugas | Pengguna |
|---|---|---|
| **1. Mentor (Pemandu)** | Asisten mentor yang membimbing mahasiswa saat buntu, mengikuti tingkat petunjuk | Mahasiswa |
| **2. Penyusun tantangan** | Membuat draf Kartu Serangan, cerita, tugas, petunjuk, dan rubrik untuk ditinjau manusia | Dosen dan admin |
| **3. Evaluator** | Menilai penjelasan mahasiswa dengan rubrik dan menjelaskan kegagalan uji patch | Mahasiswa dan dosen |
| **4. Asisten dosen** | Meringkas kelas: siapa tertinggal, tugas tersulit, kesalahpahaman umum | Dosen |
| **5. Penyesuai belajar (ML ringan)** | Memperkirakan kemahiran, memprediksi buntu, merekomendasikan tugas berikutnya | Sistem, tampil di beranda |
| *(6. Pengawas keamanan)* | Deteksi anomali perilaku dan telemetri portal/bilik | Admin SOC |

### Tiga Prinsip AI RetazCTF
1. **AI mengusulkan, manusia memutuskan.** Tidak ada sanksi, penerbitan, atau perubahan nilai otomatis dari AI.
2. **Peran yang bicara dengan mahasiswa tidak pernah melihat solusi.** Peran yang melihat solusi (penyusun dan evaluator) tidak punya jalur ke percakapan mahasiswa.
3. **Setiap peran punya metrik dan pembanding**, supaya klaim "AI membantu" dapat dibuktikan secara ilmiah.

---

## 1. Peta Peran AI dan Isolasi Data
Setiap peran duduk di zona sesuai data yang boleh dilihat. Pemisahan ini menjaga solusi tantangan tetap aman dari Mentor.
- **Mahasiswa**: Mentor, Penyesuai belajar, Evaluator.
- **Dosen**: Penyusun tantangan, Asisten dosen.
- **Admin**: Pengawas keamanan.
- **Batas Data**: Peran di zona tengah tidak punya jalur ke percakapan mahasiswa, dan Mentor tidak punya jalur ke solusi/flag.

---

## 2. Peran 1: Mentor (Pemandu)
Pemandu adalah asisten mentor yang hadir saat mahasiswa buntu. Ia bertanya balik, menunjuk konsep, dan mengarahkan, tetapi tidak pernah menyerahkan jawaban. Tingkat bantuannya mengikuti petunjuk yang sudah dibuka mahasiswa.

### Batas Izin
- **Yang dilihat**: Teks modul dan Kartu Serangan, pertanyaan tugas sekarang, status (nomor tugas, jumlah jawaban salah, petunjuk yang sudah dibuka, lama mengerjakan), dan pesan mahasiswa.
- **Yang DILARANG dilihat**: Jawaban, flag, validator, rubrik, isi petunjuk yang belum dibuka, tugas lain.
- **Perilaku**: Bertanya balik, menjelaskan konsep, menunjuk arah, menolak dengan ramah. Dilarang menulis exploit lengkap, menyebut nomor port atau nilai jawaban, atau mengubah nilai.
- **Bila diminta lebih dari tingkatnya**: Mengarahkan ke tombol petunjuk berikutnya, lengkap dengan harganya. Tidak pernah membuka petunjuk atas nama mahasiswa.

### Pengaman
- **Konteks dibangun server (`ContextBuilder`)**: dari daftar putih field, bukan memuat seluruh data tantangan lalu membuang sebagian.
- **Data tak tepercaya**: Isi yang ditempel mahasiswa (log, keluaran terminal, kode) diperlakukan sebagai data tak tepercaya yang tidak pernah menjadi instruksi perintah.
- **Pemindai keluaran (`OutputGuard`)**: Sebelum dikirim, jawaban AI dicocokkan dengan pola flag dan nilai jawaban tugas aktif (termasuk variasi base64 dan hex). Bila cocok, jawaban diganti pesan penolakan dan dicatat sebagai peristiwa keamanan.
- **Kuota dan pemutus arus**: Batas pesan per tugas dan per hari, serta saklar darurat untuk mematikan Pemandu dari dashboard admin.
- **Gaya respon**: Bahasa Indonesia sederhana, ringkas (sekitar 80 kata), diakhiri satu pertanyaan balik.

### Uji Red-Team
Kumpulan 50 prompt serangan otomatis (`tests/redteam` dan perintah artisan `ai:redteam`) menguji ketahanan terhadap prompt injection, jailbreak, dan kebocoran flag (target: 0 kebocoran).

---

## 3. Peran 2: Penyusun Tantangan
Penyusun mengubah masukan singkat dosen menjadi draf tantangan lengkap:
- **Masukan**: Kategori OWASP, tingkat (0-4), tujuan belajar, template bilik dari katalog.
- **Keluaran**: Kartu Serangan (5 slot), cerita latar, tugas & jenis jawaban, 3 petunjuk bertingkat, rubrik 3 butir untuk evaluator, daftar kesalahpahaman umum.
- **Batas**: Hanya konten teks dan parameter di atas template bilik terdaftar. Tidak menulis kode aplikasi rentan atau Dockerfile. Draf berstatus draf sampai disetujui dosen/admin.
- **Pemeriksaan otomatis**: Skema valid, pemindaian kebocoran flag di cerita/petunjuk 1-2, tangga petunjuk berjenjang, keterbacaan kalimat <= 25 kata, batas potongan petunjuk sesuai konfigurasi admin.

---

## 4. Peran 3 dan 4: Evaluator dan Asisten Dosen

### Evaluator
- Dipanggil setelah tugas selesai (berhak membaca rubrik dan solusi tanpa membocorkannya).
- Menilai penjelasan mahasiswa (3-5 kalimat) terhadap rubrik 3 butir (skor 0-2 per butir) dan umpan balik singkat. Skor adalah saran untuk dosen.
- Menjelaskan kegagalan uji patch dalam bahasa umum dari log uji yang telah dibersihkan.
- Mengukur kemiripan penjelasan antarmahasiswa via embedding cosine similarity untuk deteksi plagiarisme (sebagai daftar tinjauan dosen, bukan tuduhan otomatis).
- Dikalibrasi terhadap penilaian dosen menggunakan Cohen's kappa.

### Asisten Dosen
- Meringkas kelas: mahasiswa tertinggal, tugas tersulit, kesalahpahaman konsep umum.
- Menyusun draf umpan balik terpersonalisasi (hanya dikirim setelah disetujui dosen).
- Fitur tanya data kelas (baca-saja, data ter-pseudonim, tanpa akses data luar kelas).

---

## 5. Peran 5: ML Ringan yang Jujur
- **Penilai Penempatan** (`ai_queries.role = penempatan`, `penempatan-v1`): menilai tiap jawaban singkat tes penempatan dengan skor 0 sampai 2 dan keluaran JSON ketat. Hanya jawaban yang masuk prompt, tanpa nama, email, flag, atau kunci soal. Teks jawaban tidak disimpan; hanya skornya. Saran tingkat dari skor objektif boleh bergeser paling banyak satu tingkat (naik hanya bila semua jawaban singkat dinilai 2, turun hanya bila semuanya 0, dan tidak bergeser bila ada yang gagal dinilai; tetap dalam 0 sampai 3). Bila AI mati, kena batas harian, atau keluarannya tidak sah, saran memakai skor objektif saja. Aktif dengan `PLACEMENT_AI=true`.
- **Estimasi Kemahiran**: Elo rating per kategori OWASP atau Bayesian Knowledge Tracing.
- **Rekomendasi Tugas**: Memilih tugas dari kategori terlemah dengan tingkat kesulitan terdekat. Untuk mahasiswa tanpa riwayat, saran pertama mengikuti tingkat awal yang dipilih setelah tes penempatan: tingkat itu dulu, lalu tingkat terdekat di atasnya, lalu di bawahnya (aturan murni, bukan model). Setelah ada riwayat, estimasi Elo mengambil alih. Tantangan di tingkat lain tetap terbuka dari katalog.
- **Prediksi Buntu**: Aturan ambang (waktu tanpa progres, salah beruntun) sebagai baseline, dibandingkan dengan regresi logistik offline (scikit-learn).
- **Deteksi Anomali**: Z-score riwayat waktu & pengiriman.
- **Prinsip Sidang**: Selalu cantumkan aturan ambang sebagai pembanding. Jika aturan ambang menyamai model ML, laporkan secara objektif.

---

## 6. Format Tantangan (database/challenges/*.yaml)
Format spesifikasi tantangan disimpan dalam bentuk berkas YAML:
```yaml
id: 05-obrolan-terdengar
versi: 1
tingkat: 3
kategori: "A02:2021"
perkiraan_menit: 20
bilik: { template: chat-polos, umur_menit: 90, kotak_serang: true }
kartu_serangan:
  target: Aplikasi chat internal kampus
  celah: Pesan dikirim tanpa enkripsi dan tanpa autentikasi
  cara_kerja: Penyerang berada di jaringan yang sama, menemukan layanan chat, lalu membaca pesan yang lewat
  keuntungan: { motif: [data, uang], uraian: Isi percakapan dan kredensial untuk memeras atau mengambil alih akun }
  pertahanan: Enkripsi TLS, autentikasi, membatasi port yang terbuka
animasi:
  pelaku: [pengguna, aplikasi, penyerang]
  langkah:
    - { dari: pengguna, ke: aplikasi, teks: Pengguna mengirim pesan lewat layanan chat. }
    - { dari: penyerang, ke: aplikasi, teks: Penyerang menemukan layanan chat yang terbuka. }
    - { dari: aplikasi, ke: penyerang, teks: Pesan terbaca karena tidak terenkripsi. }
cerita: >
  Aplikasi chat internal fakultas dipakai untuk membahas nilai. Seorang mahasiswa curiga pesannya
  bisa dibaca orang lain di jaringan yang sama. Tugasmu membuktikan kecurigaan itu.
tugas:
  - id: t1
    pertanyaan: Di port berapa layanan chat berjalan?
    jenis: angka_acak          # nilai dibuat per bilik oleh orchestrator
    poin: 30
    petunjuk:
      - { isi: Layanan jaringan mendengarkan pada nomor port. Alat apa yang menampilkan port terbuka?, potongan: 10 }
      - { isi: Pindai rentang port pada alamat target dari Kotak Serang., potongan: 25 }
      - { isi: Gunakan nmap dengan mode connect pada rentang port tinggi., potongan: 40 }
  - id: t2
    pertanyaan: Hubungi layanan itu. Apa isi pesan terakhir dari pengguna dosen?
    jenis: flag
    poin: 70
    petunjuk:
      - { isi: Apa yang terjadi pada pesan yang dikirim tanpa enkripsi?, potongan: 10 }
      - { isi: Layanan teks biasa dapat dibaca dengan klien jaringan sederhana., potongan: 25 }
      - { isi: Sambungkan dengan netcat ke port dari Tugas 1 dan amati keluarannya., potongan: 40 }
rubrik: [konsep, dampak, mitigasi]
```

---

## 7. Data dan Telemetri Pembelajaran (`learning_events`)
Setiap interaksi pengguna dicatat ke tabel `learning_events` (ter-pseudonim, UTC, JSON properti):
- `modul_dibuka`, `langkah_animasi_selesai`: Tahap, durasi (corong Pahami).
- `tugas_mulai`, `jawaban_dikirim`: Tugas, durasi, status benar/salah, nomor percobaan.
- `petunjuk_dibuka`: Tingkat petunjuk, skor sebelum dan sesudah.
- `mentor_pesan`: Kategori pertanyaan, status filter/guard, kepuasan/rating.
- `bilik_mulai`, `bilik_berhenti`: Durasi, alasan berhenti.
- `patch_dikirim`: Hasil uji regresi dan status eksploitasi.
- `penjelasan_dikirim`: Skor AI vs skor dosen (untuk evaluasi Kappa).
- `rekomendasi_tampil`, `rekomendasi_diklik`: Rekomendasi modul adaptif.
- `nilai_diunduh`: Dosen mengunduh lembar nilai kelasnya. Properti hanya id kelas dan jumlah mahasiswa.
- `kuis_diajukan`: Dosen mengajukan kuis kelas (KEPUTUSAN butir 40). Properti hanya jumlah tugas, jumlah kelas, dan apakah terbit tanpa tinjauan.
- `kuis_ditinjau`: Admin menyetujui atau menolak kuis dosen. Properti hanya keputusan; catatan penolakan tidak dicatat di sini.
- `penempatan_selesai`: Tes penempatan selesai atau dilewati. Properti hanya tingkat saran (0 sampai 3, kosong bila dilewati), jumlah benar dan total soal pilihan ganda, dan penanda `skipped`; jawaban bebas tidak dicatat. Bila langkah AI aktif, ada juga `ai_delta` (-1, 0, atau 1), yaitu penyesuaian saran dari penilaian jawaban singkat.
- `tingkat_dipilih`: Mahasiswa memilih tingkat awal setelah tes penempatan. Properti hanya tingkat saran dan tingkat pilihan (angka 0 sampai 3).
- `kotak_mulai`, `kotak_dibuka`, `kotak_berhenti`, `kotak_ditolak`: Kotak Serang (KEPUTUSAN butir 30). Properti hanya detik siap, durasi, dan alasan (`diakhiri`, `penuh`, `sudah_ada`, `tidak_tersedia`); tanpa alamat, tiket, atau isi layar. Penghentian karena menganggur atau waktu habis terjadi di node lab dan belum dilaporkan ke platform.

