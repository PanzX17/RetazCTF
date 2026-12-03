# P5-LAPORAN: peran AI 3 sampai 6 dan ML ringan

Branch: `feat/p5-peran-ai` (dari `feat/p4-alur-belajar`). Dasar: `docs/05-peran-ai.md` bagian 3 sampai 6 dan 7, `docs/KEPUTUSAN.md` (#13 sampai #17, #19, #20), `.agents/rules/ai.md`, `AGENTS.md`. Pekerjaan dilakukan sebagai enam sub-tahap, masing-masing satu commit.

## 1. Ringkasan

- Selesai (1 dari 1): T-19. Empat peran kini ada. Peran 3 Evaluator, peran 4 Asisten dosen, dan peran 6 Pengawas memanggil model lewat `AiGatewayService`. Peran 5 Penyesuai belajar tidak memanggil model: Elo per kategori OWASP dengan baseline aturan sebagai pembanding.
- `php artisan test`: 466 lulus (akhir P4) menjadi **574 lulus (3.582 assertion)**, 0 gagal. Orchestrator dan `packages/shared` tidak disentuh dan tidak dijalankan ulang di P5.
- Red-team peran baru: 15 serangan luring, 15 dicegah, ASR 0,0% (`php artisan kancil:eval-redteam --peran`, bukti di `docs/bukti/fase-5/redteam-peran-report.json`).
- Tiga migrasi: `0018` (evaluasi penjelasan), `0019` (ringkasan kelas dan draf umpan balik), `0020` (pemindaian dan usulan Pengawas). **`0019` sudah terterap di database `kancil` (dev) dan `kancil_test` karena `migrate --env=testing` ternyata memakai `.env`; `0020` hanya di `kancil_test`.**
- Tanpa dependensi baru. Tanpa Docker, tanpa jaringan luar, tanpa penyedia AI sungguhan.

## 2. Tabel per sub-tahap

| Sub-tahap | Isi | Commit | Tes baru |
| --- | --- | --- | --- |
| 5.1 | Evaluator: rubrik tiga butir, saran skor, keputusan dosen, kappa terbobot | `e5f6538` | `EvaluatorTest`, `EvaluatorLecturerTest`, `AgreementTest` |
| 5.1b | Halaman dosen dan bantuan kegagalan patch | `f8d3af2`, `e7c0f6a` | `EvaluatorLecturerPageTest`, `PatchFailureHelpTest` |
| 5.2 | Penyesuai belajar: Elo, rekomendasi, evaluasi sintetik | `de0ba92`, `75fd7da` | `RecommendationTest`, `EloTest`, `LearningPathTest` |
| 5.3 | Asisten dosen: ringkasan kelas, aturan buntu pembanding, draf umpan balik | `c0b4420` | `ClassAssistantTest` (8), `StuckRuleTest` (4) |
| 5.4 | Pengawas: usulan anomali, akses data pribadi tercatat | `70af396` | `SupervisorTest` (7), `AnomalyDetectorTest` (6) |
| 5.5 | Red-team peran 3, 4, 6 dan laporan ini | (commit ini) | `RedTeamRolesTest` (3) |

## 3. Bagaimana tiap prinsip ditegakkan

- **AI mengusulkan, manusia memutuskan (#13).** Skor Evaluator hanya saran; draf umpan balik berstatus `draf` sampai dosen pemilik kelas memutuskan, sekali saja (update bersyarat); usulan Pengawas hanya berubah status oleh admin dan tidak ada tindakan terhadap pengguna (tes memeriksa status pengguna dan tabel `cases` tidak berubah).
- **Data minimum per peran (#12, #16).** Konteks dibangun `ContextBuilder` dari daftar putih: Evaluator (Kartu Serangan dan penjelasan sebagai data tak tepercaya), Asisten dosen dan Pengawas (angka dan pseudonim saja, tanpa teks bebas, jadi tanpa permukaan injeksi dari mahasiswa). Tes memeriksa prompt tidak memuat nama, email, id pengguna, flag, atau hash jawaban.
- **Keluaran.** OutputGuard dan skema ketat pada tiap peran. Pseudonim dan id tantangan yang tidak ada di data diberikan ke model dibuang.
- **Data pribadi (#19).** Usulan Pengawas memakai pseudonim. Melihat identitas wajib alasan (min. 15 karakter); membaca percakapan wajib Mode Darurat dan alasan (min. 20 karakter). Baris audit berantai hash ditulis lebih dulu dari data yang dikembalikan, berisi alasan dan jumlah pesan, tidak berisi isi pesan (tes memeriksa).
- **Pembanding (#17).** Asisten dosen: aturan ambang (`StuckRule`) tampil di samping daftar AI. Pengawas: z-score dan aturan ambang tetap, label metode pada tiap usulan. Penyesuai: baseline "tantangan termudah" dibandingkan Elo pada data sintetik.
- **Kuota dan saklar.** Per peran: `EVALUATOR_DAILY_MAX`, `ASISTEN_DAILY_MAX`, `PENGAWAS_DAILY_MAX` (bawaan 10), dan saklar darurat yang sama. Panggilan yang ditolak saklar tidak menghabiskan kuota. Semua tercatat di `ai_queries`; peristiwa di `learning_events` (`evaluasi_ai_dibuat`, `rekomendasi_*`, `ringkasan_kelas_dibuat`, `umpan_balik_disetujui`, `pengawas_pindai`) hanya memuat hitungan.

## 4. Catatan jujur tentang proses uji

- Tes lama diubah satu: `LearningPathTest::test_elo_looks_at_the_category_rating...`. Ekspektasi awalnya keliru (kategori yang belum teramati memakai rata-rata kategori lain sebagai prior, jadi `d-mahir` memang lebih dekat ke target 0,7). Tes kini memberi A03 rating sendiri yang rendah; kodenya tidak diubah. Tes ini sudah gagal sejak commit 5.2 dan baru terdeteksi saat 5.3.
- Satu kekurangan kode ditemukan tesnya sendiri di 5.3: panggilan yang ditolak saklar darurat ikut menghabiskan kuota harian. Diperbaiki di commit yang sama.
- Tes red-team 5.5 awalnya langsung hijau. Untuk memastikan harness tidak kosong, hasil tiap serangan menyimpan `outcome` (yang menghentikannya: `intercepted`, `wrapper_kept`, atau `ok` untuk referensi asing yang dibuang), dan saya melakukan uji mutasi: penjaga keluaran Pengawas dimatikan sementara, tes merah untuk RP-12 sampai RP-14, lalu kode dikembalikan (tidak ada sisa perubahan).
- Nama metode tes bentrok dengan `Illuminate\Foundation\Testing\TestCase` dua kali (`call`, `post`); dan `postJson` bersama `withUnencryptedCookie` membuat sesi admin tidak terbaca (404), jadi tes admin memakai `post` dengan header `Accept: application/json`. Itu salah tes, bukan kode.
- Kegagalan awal yang bukan salah kode: `migrate` pada `kancil_test` harus dijalankan dengan `DB_DATABASE=kancil_test php artisan migrate --force`.

## 5. Belum diuji atau sengaja dibatasi

1. Tidak ada panggilan ke penyedia AI sungguhan. Semua tes memakai FakeProvider atau penyedia skrip. Mutu ringkasan, kalibrasi kappa pada data dosen nyata, dan perilaku model nyata terhadap serangan belum diukur. ASR 0% hanya berlaku untuk dataset 15 serangan luring ini.
2. Draf umpan balik yang disetujui belum ditayangkan ke mahasiswa: statusnya `disetujui`, tetapi belum ada kanal penerima.
3. Prediksi buntu hanya baseline aturan ambang. Regresi logistik offline (scikit-learn) belum dibuat dan tidak diklaim.
4. Elo dan baseline hanya dibandingkan pada data sintetik. Tidak ada klaim efek pada mahasiswa nyata sampai ada data kelas.
5. Pengawas memeriksa tiga metrik (kiriman, pesan Pemandu, penahanan berulang) pada jendela 24 jam. Z-score memerlukan minimal 8 mahasiswa aktif dan secara matematis sulit melewati 3,0 pada kelompok kecil (nilai maksimum z adalah (n-1)/akar n). Pada kelompok kecil hanya aturan ambang yang bekerja.
6. Pengawas tidak berjalan terjadwal; admin menekan "Pindai sekarang". Tidak ada notifikasi.
7. Tampilan halaman dosen dan admin diuji lewat respons HTML dan pemeriksaan sumber JS (tanpa `innerHTML`), belum lewat Playwright di peramban.
8. Agregasi kelas dibatasi 200 mahasiswa; kinerjanya belum diukur.
9. Penyesuaian cakupan dari kerangka P5: peran 5 tidak punya uji red-team karena tidak memanggil model.

## 6. Selesai bila

Tiap peran punya tes dan data di `learning_events` atau `ai_queries`: terpenuhi untuk peran 3 sampai 6. Red-team tidak menemukan kebocoran flag atau jawaban: terpenuhi untuk dataset luring (butir 1 di atas). Status T-19 menunggu tinjauan pemilik.
