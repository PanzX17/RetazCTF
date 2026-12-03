# P4-LAPORAN: alur belajar dan katalog tantangan

Branch: `feat/p4-alur-belajar` (dari `feat/p3-ai-data`). Dasar: `docs/KEPUTUSAN.md` (#4, #7, #8, #9, #10), `docs/05-peran-ai.md`, `.agents/rules/desain.md`, `AGENTS.md`. Nilai rahasia ditulis `[DISENSOR]`. Pekerjaan dilakukan sebagai sembilan sub-tahap, masing-masing direncanakan lebih dulu dan disetujui sebelum kode ditulis.

## 1. Ringkasan

- Selesai (4 dari 4): T-17, T-18, T-22, T-32. Tidak terbukti: tidak ada. Tertunda: T-31 (Kotak Serang, keputusan K3 belum diisi) dan sisa yang sengaja dibatasi di bagian 5.
- Satu modul kini dapat dijalani dari Pahami sampai Jelaskan, dibuktikan satu perjalanan utuh di Chromium (katalog, Pahami, Briefing, Lab, Jelaskan, kembali ke katalog sebagai Selesai).
- `php artisan test`: 326 lulus (akhir P3) menjadi **466 lulus (3.049 assertion)**, 0 gagal. Orchestrator tetap 66 lulus dan 2 dilewati. `packages/shared`: 7 menjadi 62 lulus. Playwright: 30 tes baru (29 lulus, 1 dilewati karena token dipakai bersama). Garis dasar P0: 115 dan 40.
- 140 tes PHP baru, 55 tes Vitest baru, dan 6 berkas Playwright baru. Tiap tes baru ditulis dan terlihat merah lebih dulu terhadap kode sebelumnya. Dua tes lama diubah karena perilaku memang berubah (bagian 2), tidak ada yang dihapus atau dilewati.
- Dua migrasi: `0016` (`challenges.descriptor_json`) dan `0017` (`module_explanations`). Keduanya hanya diterapkan ke `kancil_test`; **belum ada yang diterapkan ke database `kancil`** (bagian 5).
- Tanpa dependensi baru (pembuat diff dan penghitung kalimat ditulis sendiri). Tanpa Docker, tanpa jaringan luar, tanpa panggilan AI sungguhan.
- Lima layar modul baru dan satu katalog yang terhubung. Setiap layar dibatasi tiga blok dan satu tombol utama oleh pembantu tes `AssertsModulScreen`.
- Penyimpangan dari kerangka P4: kunci YAML runtime tidak diganti ke bahasa Indonesia (menyentuh sekitar 25 berkas), dan layar Lab dipecah menjadi 6a dan 6b. Keduanya disetujui di rencana (bagian 5).
- Syarat "selesai bila" terpenuhi: satu modul dapat dijalani; skor dan kemajuan terpisah dibuktikan tes (`TaskFlowTest`); tantangan buatan admin dan hasil seeder dapat dibuka mahasiswa (`UnifiedChallengeSourceTest`, `ChallengeYamlSeederTest`); tidak ada layar dengan lebih dari tiga blok utama.

## 2. Tabel per temuan

| ID | Status | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah |
| --- | --- | --- | --- | --- |
| T-18 | SELESAI | `442c081`, `741fa2c` | `UnifiedChallengeSourceTest` (9), `ChallengeYamlSeederTest` (7) | Sebelum: 7 dari 9 gagal (`CHALLENGE_NOT_FOUND` untuk tantangan admin), lalu 7 dari 7 gagal untuk seeder yang rusak. Sesudah: semua lulus. |
| T-17 | SELESAI | `61187ed`; layar: `5d59e4b`, `a1564c2`, `6eb0930`, `b912d20`, `9f990c1`, `0dccb08` | `TaskFlowTest` (13), `ModulPahamiTest` (11), `ModulBriefingTest` (9), `ModulLabTest` (8), `ModulLabBantuanTest` (10), `ModulPerbaikiTest` (14), `ModulJelaskanTest` (15), `SentenceCounterTest` (16) | Sebelum: 12 dari 12 gagal (tabel 0010 tidak punya pembaca sisi mahasiswa), dan tiap layar merah dulu. Sesudah: semua lulus. |
| T-22 | SELESAI | `994b787` | `CodeAnalysisScoringTest` (9); `patch-runner.test.ts` diubah | Sebelum: 6 PHP dan 6 Vitest gagal. Sesudah: lulus. Tiga tes lama berasumsi "Jalur 1 = 50 poin" dan diubah sesuai aturan baru. |
| T-32 | SELESAI | `e73dd98`, `29d72bc` | `ModulProgressTest` (19), `e2e/alur-lengkap.spec.ts` (4) | Sebelum: 18 dari 19 gagal. Sesudah: lulus. K4 = A dipilih lewat instruksi pemilik (bagian 5). |

Catatan jujur tentang proses uji:

- Tes lama yang diubah: `CodeAnalysisAndPatchVerificationTest` (Jalur 1 tidak lagi memberi poin atau lencana), `AdminChallengeAndAiGeneratorTest::test_admin_can_store_new_challenge_with_tasks_and_hints` (payload `published` dengan tugas `flag` kini `draft`), `FlagLeakTest` dan `AnalysisAnswerLeakTest` (membaca halaman lama di `/lama`, assertion sama), dan `ModulBriefingTest`/`ModulPerbaikiTest` (tautan alur berikutnya).
- `AssertsModulScreen` sempat terlalu kasar dan saya longgarkan dua kali dengan alasan di komentarnya: tautan navigasi ke bilik milik mahasiswa boleh (yang dilarang hanya sumber yang dimuat), dan layar yang menampilkan kode sumber boleh memuat string berbentuk flag yang berasal dari berkas sumbernya.
- Kegagalan tes yang disebabkan nama metode saya sendiri bentrok dengan `Illuminate\Foundation\Testing\TestCase` (`put`, `seed`, `post`, `get`) terjadi empat kali. Itu salah tes, bukan kode.
- **Bukan dijalankan di sini:** sandbox runner asli (Docker dan `PATCH_RUNNER_IMAGE`), orchestrator asli, dan penyedia AI sungguhan. Layar bilik diuji dengan bilik tiruan lokal (`ORCHESTRATOR_FALLBACK=1`, hanya `APP_ENV=testing`), verifikasi patch dengan stub PHP, dan Pemandu dengan penyedia `mock`.
- Uji peramban memakai peladen `127.0.0.1:3000` yang dipaksa `DB_DATABASE=kancil_test` dan sesi mahasiswa uji yang dibuat di database itu. Kemajuan bersifat permanen per pengguna, jadi beberapa spec dilewati dengan pesan jelas bila token sudah dipakai.

## 3. Hasil akhir tes dibanding garis dasar

| Suite | P0 | Akhir P3 | Akhir P4 |
| --- | --- | --- | --- |
| `php artisan test` | 115 lulus | 326 lulus | **466 lulus**, 0 gagal, 0 dilewati |
| `vitest` (`services/orchestrator`) | 40 lulus | 66 lulus, 2 dilewati | 66 lulus, 2 dilewati |
| `vitest` (`packages/shared`) | 7 | 7 | **62 lulus** |
| Playwright (spec modul) | tidak ada | tidak ada | 6 berkas, 30 tes (29 lulus, 1 dilewati) |

`vitest run` dari akar repositori gagal 14 tes (warisan uji Next.js lama dan uji orchestrator tanpa env-nya). Itu sudah terjadi sebelum P4 (dibuktikan dengan `git stash`), bukan akibat perubahan ini.

## 4. Kutipan kode sebelum dan sesudah

**T-18 (Tinggi): tantangan buatan admin tidak bisa dibuka.** `ChallengeDescriptorService.php:467`

```php
// SEBELUM: satu-satunya sumber adalah folder challenges/
if (! is_file($yamlPath)) {
    throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', 'Tantangan yang diminta tidak ditemukan.');
}

// SESUDAH: sumber kedua hanya baris terbit yang hash-nya cocok dengan isinya
if (! is_file($yamlPath)) {
    return $this->getDatabaseDescriptor($cleanId);   // status published, descriptor_json NOT NULL
}
// ... getDatabaseDescriptor(): hash_equals($row->descriptor_hash, hash('sha256', $json))
//     lalu validateDescriptor($decoded): validator yang sama dengan berkas YAML
```

**T-17 (Tinggi): tabel tugas tidak punya pembaca sisi mahasiswa.** `TaskProgressService.php:88`

```php
// SEBELUM: tasks, hints, task_progress, hint_openings hanya ditulis AdminChallengeController::store;
//          satu-satunya pembaca adalah GuardTargetsProvider.php:30 (hash jawaban).
// SESUDAH: satu tugas terbuka, yang lain terkunci; selesai dengan semua petunjuk tetap membuka berikutnya
foreach ($tasks as $task) {
    if (isset($progress[$id]) && (string) $progress[$id]->status === 'completed') {
        $states[$id] = 'completed';
    } elseif (! $currentFound) {
        $states[$id] = 'open';
        $currentFound = true;
    } else {
        $states[$id] = 'locked';
    }
}
```

**Kebocoran kunci jawaban (temuan di jalan, Sedang): `/analysis/files`.** `ChallengeScoringService.php:995`

```php
// SEBELUM: hasil orchestrator mentah diteruskan, termasuk vulnerableLines dan anotasi "// Baris N:"
return $this->orchestratorClient->getAnalysisFiles($challengeId, $corrId);

// SESUDAH: hanya path, language, dan isi yang anotasinya dikosongkan
return ['ok' => true, 'challengeId' => $challengeId, 'files' => $this->redactedAnalysisFiles($challengeId, $corrId)];
```

## 5. Yang tertunda, keputusan pemilik, dan hal yang perlu Anda terapkan

**Perlu tindakan Anda sebelum dipakai di lingkungan pengembangan.** Migrasi `0016` dan `0017` hanya ada di `kancil_test`. Terapkan ke `kancil` dengan `php artisan migrate` pada `.env` pengembangan (bukan `--env=testing`: pada percobaan awal perintah itu terbukti menulis ke `kancil`, dan saya membatalkannya; sejak itu semua migrasi diterapkan dengan `APP_ENV=testing DB_DATABASE=kancil_test` dan diverifikasi di kedua database). Setelah itu, `kancil:seed-challenges` (aman dijalankan ulang, tidak menghapus progres) memuat `database/challenges/01-sqli-auth-bypass.yaml` sebagai draf.

**Keputusan yang diambil lewat instruksi "jalankan saja rekomendasi terbaik" (silakan dibalik):**

- **K4 = A:** klaim diturunkan menjadi 6 tantangan. Dokumen yang diubah: `docs/Perancangan.md` (`perancangan.md` ternyata tautan simbolik ke berkas itu), `docs/alur-sistem-kancil.md`, `docs/KEPUTUSAN.md` (butir 24), `02-KEPUTUSAN.md`. Menambah sampai 8 sampai 12 butuh aplikasi rentan, spesifikasi uji sandbox, dan image Docker baru.
- Tantangan 00 dan 01 **tidak punya tahap Perbaiki**: spesifikasi ujinya berkas `.txt` penanda tempat yang dibaca runner sebagai JSON, sehingga setiap patch pasti `rejected`, dan sandbox hanya menjalankan PHP. Aturan: kedua jalur spesifikasi harus berakhiran `.json` (`ChallengeDescriptorService.php:500`).
- Jalur 1 (tunjuk baris) tidak dibawa ke layar Perbaiki; ia tetap hidup di halaman lama (`/tantangan/{id}/lama`). Penjelasan mahasiswa dikumpulkan di Jelaskan.
- Jelaskan menuntut flag atau semua tugas selesai, bukan patch lulus; Perbaiki punya tautan "lewati" (tanpa poin Analisis Kode).
- Dua perubahan di luar bunyi temuan karena diperlukan: toleransi anotasi di `applyUnifiedDiff` (`packages/shared/src/diff-validator.ts:27`) dan batas laju pengiriman patch (`CODE_ANALYSIS_PATCH_*`).

**Sengaja belum dikerjakan:**

- T-31 (Kotak Serang T3, jawaban acak per bilik, First Blood): keputusan K3 masih kosong.
- Spawn bilik untuk tantangan buatan admin: butuh katalog template bilik dan image yang nyata. Tugas `flag` dan `angka_acak` hanya bisa disimpan sebagai draf.
- Pembaca penjelasan mahasiswa: Evaluator, tampilan dosen dengan pencatatan akses (keputusan #19), ekspor riset ter-pseudonim, dan deteksi kemiripan, semuanya P5. Tabel `module_explanations` dirancang untuk itu.
- Penyelarasan palet `globals.css` (biru siber, 39 baris gradasi atau bayangan) ke `desain.md`: dicatat untuk P6. Layar modul memakai token yang ada.
- Menghapus halaman lama (1.579 baris) dan sisa kode Next.js: P6 (T-38).
- Draf penjelasan yang sedang diketik tidak disimpan otomatis.

## 6. Temuan baru (tidak diperbaiki, kecuali yang disebut)

1. **Sudah diperbaiki di jalan:** `/analysis/files` membocorkan `vulnerableLines` dan anotasi (kutipan di bagian 4). Penerap patch menolak patch dari tampilan mahasiswa karena baris anotasi dikosongkan di tampilan tetapi ada di berkas asli (dibuktikan langsung, lalu diperbaiki di `diff-validator.ts`). Batas laju pengiriman patch ditambahkan. Seeder YAML yang saya rusak di sub-tahap 1 diperbaiki di `741fa2c`. Teks hijau 2,4:1 diperbaiki di Lab, Perbaiki, dan katalog. `tests/Unit` ditambah `.gitkeep` karena `phpunit.xml` memerlukannya (klon baru gagal tanpa itu). Tautan di `belajar` ke id yang tidak ada diperbaiki.
2. **Data `vulnerableLines` tidak cocok dengan baris sungguhan** pada 00, 01, 03, dan 04 (anotasi dan YAML menunjuk nomor berbeda dari baris kode), sehingga Jalur 1 di halaman lama tidak bisa diselesaikan dengan menunjuk baris yang benar.
3. **Halaman lama** memakai kotak centang yang mengirim alamat bilik berikut tiketnya ke prompt AI, tombol yang membuat Pemandu membuka petunjuk atas nama mahasiswa (`docs/05-peran-ai.md:38` melarangnya), dan menampilkan kode sumber sebelum flag ditemukan. Semuanya tidak ada di layar baru; halaman lama dipensiunkan di P6.
4. `GET /api/challenges/{id}/chat` masih mengembalikan `tokens_used` per pesan (sisa pembersihan P3), dan `getOrCreateConversation` menulis baris percakapan bahkan saat hanya membaca.
5. Sumber tantangan memuat string berbentuk flag sebagai data bawaan aplikasi, dan `03-dokumen-idor` memuat sebuah flag statis. Itu bukan flag dinamis mahasiswa, tetapi layak ditinjau karena berkas itu ditampilkan sebagai kode.
6. Komponen global: `.btn-primary` (`#0284c7`, 4,10:1 dengan teks putih), bilah navigasi yang terpotong di layar 375 px, dan teks hijau `--lumut` pada latar putih. Layar baru memakai penimpa lokal; perbaikan global ada di P6.
7. Konten yang saya tulis untuk keenam tantangan bawaan (Kartu Serangan dan animasi) berstatus **draf tinjauan** dan perlu Anda atau dosen periksa sebelum mahasiswa memakainya (komentar `DRAF TINJAUAN` di tiap YAML).
8. Penghitung kalimat adalah heuristik; batas atas "5 kalimat" hanya memperingatkan. Penjelasan bisa memuat flag bila ditempelkan mahasiswa, jadi Evaluator di P5 harus memperlakukannya sebagai data tak tepercaya dan melewati penjaga keluaran.
9. `kancil_test` berisi lebih dari seribu tantangan uji yang tersisa dari tes yang tidak dibersihkan (katalog uji jadi panjang). Tidak memengaruhi hasil, tetapi sebaiknya dibersihkan atau memakai transaksi per tes.
10. Menghapus tantangan lewat admin menghapus penjelasan mahasiswa lewat cascade. Itu sesuai desain tabel, tetapi dampaknya pada data penelitian perlu diputuskan (arsip sebelum hapus?).
