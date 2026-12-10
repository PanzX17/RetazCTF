# Laporan fitur: teaser nav, AI pembuat tantangan, sinyal mode ujian

Branch: `feat/nav-teaser-dan-ai-tantangan` (dari `main`). Di luar cakupan 38 temuan audit; `STATUS.md` dan `TAHAP AKTIF` tidak disentuh.

## 1. Ringkasan

- Ketiga sub-fitur selesai, dikerjakan tes dulu (terbukti gagal), lalu implementasi. Suite akhir: **821 lulus, 0 gagal**. Baseline: 744 lulus, 3 gagal (ketiganya diperbaiki, lihat bagian 3).
- Sub-fitur 2 dibagi tiga commit (2a skenario, 2b panduan dan pengaturan, 2c status).
- Keputusan pemilik yang dipakai: hanya admin (dosen tidak dibuka, `KEPUTUSAN.md` butir 40); token-kelas = tantangan yang punya baris di `challenge_classes`; `integrity_events` memakai kolom `JSON`; format respons AI memakai `langkahRantai`.
- Dua migrasi ditulis (`...000027`, `...000028`) dan **belum diterapkan ke database pengembangan**; hanya `kancil_test` yang memakainya lewat tes.
- Tidak ada `git push`, `reset --hard`, atau force. Tidak ada isi `.env` yang dicetak. Hanya orchestrator yang menyentuh Docker; tidak ada perubahan di orchestrator, jadi `vitest` tidak dijalankan.
- Tertunda: penegakan kuota hint, cakupan editor hint, dan video simulasi di sisi mahasiswa (hanya disimpan); perbandingan IP login; membuka alur AI untuk dosen.

## 2. Tabel per sub-fitur

| Sub-fitur | Status | Commit | Tes yang ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| 1. Teaser dropdown nav | SELESAI | `e0252f9` | `NavTeaserTest` (9), `LandingV2Test` diperbarui | 8 gagal, 1 lulus (fallback), lalu 9 lulus |
| 2a. Tiga skenario AI + rekomendasi | SELESAI | `3fec14d` | `ScenarioRecommenderTest` (7), `ScenarioProposalParserTest` (5), `ScenarioProposalTest` (11) | kelas belum ada, lalu 23 lulus |
| 2b. Panduan pembuat, kerangka kode, pengaturan | SELESAI | `3113b8a` | `ComposerSettingsTest` (9 setelah tambahan layar penuh) | 7 gagal, 1 lulus (tes pengaman), lalu lulus |
| 2c. Status draft, ditinjau admin, live | SELESAI | `a827753` | `ChallengeStatusPolicyTest` (6), `ChallengeStatusFlowTest` (7) | 10 gagal, lalu 13 lulus |
| 3. Sinyal mode ujian | SELESAI | `6388818` | `SolveTimeAnomalyTest` (7), `ExamIntegrityTest` (13) | 13 dari 13 gagal, lalu lulus |

Hasil suite penuh per commit: 1 gagal 755 lulus (sebelum perbaikan `AdminAuditHardeningTest`), 779 (2a), 787 (2b), 800 (2c), 821 (3).

### Sub-fitur 1
- `navTeaser` ditambahkan ke 6 `challenge.yaml` (maks 80 karakter, isi persis dari prompt).
- `PublicChallengeCard` memproyeksikan `navTeaser`; kosong, bukan string, atau lebih dari 80 karakter menjadi `''`. Daftar field lain tetap whitelist (diuji: solusi, flag, digest tidak ikut).
- `navbar.blade.php`: teaser baris utama, kategori dan tingkat menjadi badge. Teaser kosong memakai tampilan lama.
- Form admin: `nav_teaser` wajib, 5 sampai 80 karakter, diisi manual, tidak pernah diisi AI. Tersimpan di `descriptor_json`.

### Sub-fitur 2
- 2a: `AiGatewayService::proposeScenarios()` (peran Penyusun, penjaga keluaran yang sama dengan `composeChallenge`). `ScenarioProposalParser` menolak selain tepat 3 opsi dan membuang field tambahan dari AI. `ScenarioRecommender` memilih satu opsi dari data: solve-rate historis (minimal 5 peserta) menentukan sulit, sedang, atau mudah; tanpa riwayat, langkah rantai paling sedikit. Alasan berupa teks. `ChallengeScoringService::solveRateFor()` mengambil riwayat per kategori dan tingkat. Tombol "Coba lagi" mengirim judul sebelumnya sebagai data.
- 2b: kolom baru di `challenges`: `creator_guide_json`, `code_skeleton`, `hint_quota`, `video_sim_enabled`, `hint_editor_scope`. Panduan dan kerangka kode berada di luar `descriptor_json`. Draf AI kini memuat `creator_guide` dan `code_skeleton`. Kerangka kode diberi tanda "Tinjau sebelum publish" dan tidak pernah dijalankan.
- 2c: `ChallengeStatusPolicy`. Admin menerbitkan tantangan non-token langsung. Tantangan token-kelas atau buatan dosen hanya terbit dari `review` lewat halaman Tinjauan. Halaman Tinjauan kini juga menampilkan tantangan buatan admin yang menunggu.

### Sub-fitur 3
- `integritas-ujian.js` dimuat hanya di halaman modul tantangan token-kelas milik mahasiswa kelas itu. Tidak ada kamera, rekam layar, blokir klik-kanan, atau pemasangan di luar halaman.
- Endpoint `POST /api/challenges/{id}/integrity-event`: hanya mahasiswa, hanya tantangan token-kelas (409 `NOT_EXAM_MODE`), hanya anggota kelasnya (403), validasi di server, `fullscreen_exit` hanya bila tantangan mengaktifkan pencatatan layar penuh. Throttle 2 detik per jenis dalam satu pernyataan SQL, plus batas 500 baris per mahasiswa per tantangan.
- Tabel `integrity_events` terpisah dari `security_events` dan audit admin (diuji tidak mengubah keduanya).
- `SolveTimeAnomaly` (aturan batas bawah 60 detik + z-score terhadap yang lain, dengan pola `AnomalyDetector`). Sesi bersamaan dihitung dari tabel `sessions`.
- Panel dosen dan `GET /api/classes/{id}/exam-integrity`: data mentah, diurutkan jumlah jenis sinyal, tanpa field vonis (diuji dengan pola kunci terlarang), nama disamarkan untuk asisten.

## 3. Hasil tes dibanding baseline

| | Lulus | Gagal |
|---|---|---|
| Baseline (sebelum perubahan) | 744 | 3 |
| Akhir | 821 | 0 |

Tiga kegagalan baseline dan penyebabnya:
- `ThreatIntelligenceRefreshTest` (2 tes): `JAGAIN_ENABLED` dari `.env` ikut terbaca saat tes sehingga WAF membuat panggilan keluar tambahan. Diperbaiki dengan `JAGAIN_ENABLED=false` (force) di `phpunit.xml`.
- `JagainWafTest::sensitive fields and key are not leaked`: tes memakai rute `/masuk-uji` yang tidak ada dan `post()` tanpa isi mentah. Diganti rute nyata dan `postJson`.

Efek samping: suite turun dari sekitar 624 detik ke 65 sampai 130 detik.

Tes lama yang diubah karena kontraknya berubah (bukan dilemahkan): `LandingV2Test` (daftar key kartu), `tests/Support/CreatesAdminChallenge.php`, serta payload di `UnifiedChallengeSourceTest`, `AdminChallengeAndAiGeneratorTest`, `AdminAuditHardeningTest` (tambah `nav_teaser`).

## 4. Kutipan kode

Sub-fitur 1, whitelist kartu publik:

```php
// sebelum
'ringkasan' => Str::limit(is_string($descriptor['summary'] ?? null) ? trim($descriptor['summary']) : '', self::SUMMARY_LIMIT),
];
// sesudah
'ringkasan' => Str::limit(...),
'navTeaser' => self::teaser($descriptor['navTeaser'] ?? null),   // '' bila bukan string atau > 80 karakter
];
```

Sub-fitur 2b, aturan video simulasi di server (bukan hanya JS):

```php
private function assertVideoAllowed(array $validated, ?string $challengeId): void
{
    if (! (bool) ($validated['video_sim_enabled'] ?? false)) { return; }
    if (! in_array($validated['skill_level'] ?? '', ['Pemula', 'Dasar'], true)) {
        throw ValidationException::withMessages(['video_sim_enabled' => 'Video simulasi hanya boleh untuk tingkat Pemula atau Dasar.']);
    }
    if ($challengeId !== null && $this->isClassToken($challengeId)) { /* tolak: mode ujian */ }
}
```

Sub-fitur 2c, kebijakan status:

```php
if ($to !== 'published') { return null; }
if (! $classToken && $creatorIsAdmin) { return null; }          // admin, non-token: langsung
if ($viaReview && $from === 'review') { return null; }          // hanya lewat halaman Tinjauan
return 'Tantangan token kelas (mode ujian) wajib ditinjau admin. ...';
```

Sub-fitur 3, throttle dan batas dalam satu pernyataan:

```sql
INSERT INTO integrity_events (...) SELECT ... FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM integrity_events WHERE user_id=? AND challenge_id=? AND kind=? AND created_at > ?)
  AND (SELECT COUNT(*) FROM integrity_events WHERE user_id=? AND challenge_id=?) < 500
```

## 5. Yang tertunda dan keputusan yang dibutuhkan

1. **Penegakan pengaturan 2b.** `hint_quota`, `hint_editor_scope`, dan `video_sim_enabled` baru disimpan dan divalidasi. Belum ada kode di sisi mahasiswa atau dosen yang membacanya (pembatasan buka petunjuk, editor petunjuk dosen, pemutar video). Perlu dikerjakan sebagai sub-fitur sendiri.
2. **Dosen memakai alur AI.** Rute dan tampilan hanya untuk admin. Membukanya berarti mengubah `KEPUTUSAN.md` butir 40.
3. **Perbandingan IP login.** Tabel `sessions` tidak punya IP dan login berhasil tidak menulis `ip_hash` ke `security_events`; `SecurityLogService` tidak melacak sesi. Sinyal "sesi bersamaan" hanya menghitung sesi yang tumpang tindih. IP adalah data pribadi baru, jadi menyimpannya butuh keputusanmu.
4. **Migrasi 27 dan 28** perlu kamu terapkan ke database pengembangan sendiri (`php artisan migrate`), setelah dicadangkan.
5. **Pesan commit memuat baris `Co-Authored-By: Claude`.** Catatan memori proyek menyebut aturan publikasi GitHub tanpa trailer Claude. Bersihkan trailer itu sebelum snapshot atau push.
6. Laporan ini belum di-commit.

## 6. Temuan baru (tidak diperbaiki di luar yang disebut)

- **Benturan butir 40 dan aturan 2c.** Semua kuis dosen sudah ditugaskan ke kelas, jadi menurut definisi token-kelas semuanya token-kelas dan wajib ditinjau, sedangkan butir 40 punya sakelar untuk mematikan kewajiban itu. Aturan 2c sengaja hanya berlaku di jalur admin; jalur dosen tidak diubah. Perlu keputusan bila keduanya harus disatukan.
- **Sinyal sesi bersamaan bisa positif palsu** (mis. ponsel dan laptop). Ditampilkan sebagai angka mentah dengan penjelasan di panel.
- **Jendela ujian tidak ada di data.** Didefinisikan per mahasiswa dan tantangan: dari bilik pertama dibuka atau peristiwa pertama sampai flag benar atau peristiwa terakhir.
- `getIntegrityReviewSignals` (batas 30 detik) masih ada dan tumpang tindih dengan `SolveTimeAnomaly`; bisa disatukan nanti.
- Tes yang tidak memakai `RefreshDatabase` meninggalkan data di `kancil_test`. `ScenarioProposalTest` mengosongkan tabel riwayat di dalam transaksinya agar stabil.
- Admin yang menyunting tantangan lama tanpa `nav_teaser` wajib mengisinya dulu.
- Pencatatan layar penuh hanya mencatat; belum ada tombol atau ajakan masuk layar penuh untuk mahasiswa.
- `docs/` tidak diperbarui untuk fitur ini.
- Fitur admin baru tidak menulis `learning_events` karena bukan peristiwa belajar mahasiswa dan sinyal ujian sengaja dipisah.

## 7. Lanjutan L1: penegakan pengaturan panel Langkah 5

Keputusan pemilik: dosen tidak memakai alur AI (butir 40, L2 dilewati). Kuota 0 berarti tidak ada petunjuk; kosong berarti tanpa batas.

| Sub-langkah | Status | Commit | Tes ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| L1a `hint_quota` | SELESAI | 6f48eb4 | HintQuotaTest (8) | 5 gagal, 8 lulus; suite 821 lalu 829 |
| L1b `hint_editor_scope` | SELESAI | 04fc031 | LecturerHintEditTest (8) | 5 gagal (3 lulus semu karena rute belum ada), 8 lulus; suite 837 |
| L1c `video_sim_enabled` | SELESAI | 5029387 | VideoSimulationStudentTest (5) | 5 gagal, 5 lulus; suite 842 |

- L1a: `HintQuota` dipanggil di kedua jalur buka petunjuk, dengan kunci baris pengguna. Pelanggaran memberi 409 `HINT_QUOTA_EXCEEDED`.
- L1b: `POST /dosen/kuis/{quizId}/petunjuk` hanya mengubah teks. Syarat: terbit, ditugaskan ke kelas milik dosen, scope `admin_dosen`. Tercatat sebagai `lecturer_hint_edited` tanpa teks.
- L1c: `VideoSimulation` menjadi satu aturan bersama (formulir admin dan layar Pahami). Sumber video belum ada; yang tersedia baru penanda `data-video-simulasi` pada blok animasi.

Tertunda: layar penyuntingan petunjuk untuk dosen (rute sudah ada), pesan khusus di antarmuka saat kuota habis, sumber dan pemutar video, tes konkurensi kuota. Tidak ada migrasi baru.

## 8. L3: sinyal IP untuk sesi bersamaan

Keputusan pemilik: IP disimpan sebagai hash 14 hari; agregat jumlah IP berbeda boleh disimpan lebih lama; granularitas agregat per mahasiswa per hari; soal cron cukup dicatat.

| Sub-langkah | Status | Commit | Tes ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| L3a kolom `sessions.ip_hash` dan angka di panel | SELESAI | d656c75 | ExamSessionIpTest (6) | semua gagal (kolom belum ada), 6 lulus; suite 842 lalu 848 |
| L3b retensi 14 hari dan agregat harian | SELESAI | 3e55f56 | SessionIpRetentionTest (7) | 7 gagal (perintah dan tabel belum ada), 7 lulus; suite 855 |

- Migrasi 29 (`sessions.ip_hash CHAR(64) NULL`, indeks `(user_id, created_at)`) dan 30 (`session_ip_daily`: `user_id`, `day`, `sessions`, `distinct_ips`) ditulis, belum diterapkan ke database pengembangan.
- Hash berasal dari `CryptoService::hashClientIp` (HMAC dengan `IP_HASH_SECRET`). IP mentah tidak pernah disimpan. Login pemilik mode pengembang yang tadinya memakai sha256 polos kini memakai hash berkunci juga.
- Panel dosen: "N (M IP berbeda)", data mentah tanpa vonis. M kosong bila ada sesi di jendela itu tanpa hash. Hash tidak ikut ke respons API.
- `kancil:prune-session-ips` (harian): menulis satu baris agregat per mahasiswa per hari, dihitung dari semua sesi hari itu, lalu mengosongkan `ip_hash` yang lebih tua dari 14 hari. Baris agregat yang sudah ada tidak pernah ditulis ulang, jadi hari yang terpotong garis 14 hari tetap benar. Aman dijalankan berulang.

Batas dan tertunda:
- Sesi yang dihapus lebih awal (logout, pencabutan) tidak masuk hitungan, jadi angka bisa lebih kecil dari kenyataan.
- Pembersihan hanya berjalan bila penjadwal Laravel dipanggil cron (`php artisan schedule:run` tiap menit). Belum ada bukti cron itu terpasang di VPS; tanpa itu hash mentah tidak terhapus. Dicatat saja, sesuai keputusan pemilik; masuk dokumentasi L6.
- Agregat harian belum ditampilkan di laporan kelas; tabelnya sudah tersedia.
- Satu tes (login nyata menyimpan hash) pernah gagal sesaat di suite penuh dan tidak terulang setelah asersinya dibuat tidak bergantung urutan waktu; penyebab pastinya belum terbukti.

## 9. L4: satu sumber untuk durasi penyelesaian

Keputusan pemilik: titik awal adalah bilik pertama; lantai 60 detik ditambah z-score menggantikan batas 30 detik; kohort z-score adalah semua yang menyelesaikan tantangan itu.

| Langkah | Status | Commit | Tes ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| L4 satu sumber durasi | SELESAI | 091a8a1 | IntegritySignalsUnifiedTest (6) | 4 gagal, 2 lulus (karakterisasi) lalu 6 lulus; suite 855 lalu 861 |

- `SolveTimes` (baru) mengukur waktu dari bilik pertama ke flag benar, dua kueri berapa pun jumlah tantangan. `ExamIntegrityService` dan `LecturerReportingService` memakainya, lalu menilai dengan `SolveTimeAnomaly`.
- Daftar sinyal tinjauan: tipe `abnormal_duration`, id `sig-dur-{id skor}`, dan tingkat `medium` tidak berubah. Ditambah kunci `method` dan `evidence` (detik, median, ukuran kohort). Dua panel kini sepakat untuk mahasiswa dan tantangan yang sama.
- `foreign_flag` dan `writeup_similarity` tidak diubah; tes karakterisasi hijau sebelum dan sesudah.

Perubahan perilaku yang disetujui:
- Lantai tetap 30 detik menjadi 60 detik, ditambah z-score pada kohort minimal 8 orang; daftar sinyal bisa lebih panjang.
- Bilik yang dibuka ulang tidak lagi mengulang jam. Kebalikannya, mahasiswa yang membuka bilik lalu meninggalkannya berjam-jam terlihat lambat dan tidak ditandai.

Tidak diuji: penyamaran nama untuk asisten pada sinyal durasi (kode penyamaran tidak diubah, tetapi tidak ada tes khusus untuk jalur ini). Tidak ada migrasi.

## 10. L5: ajakan masuk layar penuh

| Langkah | Status | Commit | Tes ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| L5 ajakan layar penuh | SELESAI | 56f32ea | FullscreenInviteTest (4) | 3 gagal, 1 lulus semu (template belum ada), lalu 4 lulus; suite 861 lalu 865 |

- `layouts/base.blade.php` membawa `<template id="ajakan-layar-penuh">` hanya pada halaman modul tantangan token-kelas yang mewajibkan layar penuh. `integritas-ujian.js` menampilkannya sebagai catatan tipis di atas halaman dengan tombol "Masuk layar penuh" dan "Nanti".
- Tidak memblokir: berada di alur halaman (bukan lapisan), tanpa dialog, fokus otomatis, atau jebakan fokus. Muncul lagi hanya setelah mahasiswa keluar dari layar penuh. Tanpa API layar penuh (mis. iPhone) tidak tampil apa pun.
- Tidak ada kamera, rekam layar, atau blokir klik-kanan, tombol, maupun penutupan halaman. Tes membaca sumber skrip untuk menegakkan larangan itu.
- Teks Indonesia, tanpa tanda seru atau emoji, dan menyebut terus terang bahwa keluar dari layar penuh dicatat untuk ditinjau dosen.

Verifikasi perilaku JS: skrip Playwright sementara (di luar repo, tanpa suite E2E dan tanpa `docs/bukti`) pada halaman uji statis yang memakai template, skrip, dan `globals.css` apa adanya, di Chromium tanpa kepala. 11 pemeriksaan lulus: ajakan tampil, tidak menutupi tombol kirim, "Nanti" menutup, tombol masuk memasuki layar penuh, ajakan muncul lagi setelah keluar, keluar tercatat, tanpa kewajiban atau tanpa API tidak ada ajakan.

Belum diuji: halaman tantangan sungguhan di peramban (hanya halaman uji statis), Firefox dan Safari, serta tata letak pada layar kecil. Skrip pemeriksa tidak disimpan di repo. Tidak ada migrasi.

## 11. L6: dokumentasi

| Langkah | Status | Commit | Tes ditambahkan | Sebelum, sesudah |
|---|---|---|---|---|
| L6 docs | SELESAI | c402c80 | 5 tes baru di DocsInSyncTest | 5 gagal, lalu 10 lulus; suite 865 lalu 870 |

- `panduan-dosen.md`: aturan `abnormal_duration` diperbarui (sebelumnya masih "< 30 detik"); bagian baru 9 (kuis dosen, formulir manual, alur AI dosen nonaktif per butir 40), 10 (panel mode ujian beserta batasnya: tidak mendeteksi tangkapan layar, sesi bersamaan bisa positif palsu, hash IP 14 hari, bilik yang ditinggalkan tampak lambat), 11 (kuota dan editor petunjuk; layar penyuntingan belum ada).
- `panduan-membuat-tantangan.md`: bagian 6 jalur panel admin (teaser, tiga skenario AI, pengaturan panel, status dan tinjauan, alur AI dosen masih nonaktif).
- `catatan-keamanan.md`: bagian 5c (apa yang dicatat dan tidak, hash IP berkunci, retensi, syarat cron, batas data).
- `panduan-instalasi-node-platform.md`: komentar entri cron kini menyebut `kancil:prune-session-ips`. Entri `schedule:run` sudah ada di dokumen itu; yang belum terbukti adalah pemasangannya di server.
- `KEPUTUSAN.md`: butir 41 (retensi hash IP, atas persetujuan pemilik).
- `DocsInSyncTest` memeriksa fakta kunci dan nada (tanpa tanda seru atau emoji) pada bagian baru.

Tidak ada kode aplikasi, migrasi, atau dependensi yang berubah.

## 12. L7: isolasi tes yang konsisten

Keputusan pemilik: kerjakan L7a, L7b, dan L7c berurutan; `migrate:fresh` pada `kancil_test` diizinkan.

| Langkah | Status | Commit |
|---|---|---|
| L7a ketergantungan urutan | SELESAI | 6088ab2 |
| L7b infrastruktur (`IsolatedTestCase`, penjaga lebih awal) | SELESAI | d94557e |
| L7b konversi kelas, tiga kelompok | SELESAI | 965fc77, 7b23bce, d7e0992 |
| L7b sisa kelas audit dan DDL, hapus pembersihan manual | SELESAI | 7b7a38f |
| L7c `migrate:fresh` pada `kancil_test` | TIDAK DIPERLUKAN | |

Bukti awal: suite hijau dalam urutan bawaan tetapi gagal dalam urutan acak (seed 1: 8 gagal, seed 2: 3 gagal). Akar masalah:
1. Campuran dua gaya isolasi. `RefreshDatabase` menjalankan `migrate:fresh` pada tes pertamanya dan menghapus data yang ditinggalkan kelas lain, sementara 91 dari 109 kelas tidak punya isolasi apa pun.
2. `ChallengeScoringService::ensureChallengesSynced` menyinkronkan tantangan bawaan hanya bila tabel `challenges` kosong, jadi tes yang memakai id bawaan hanya lulus bila tes sebelumnya kebetulan meninggalkan keadaan itu.

Yang dilakukan:
- `SyncsBundledChallenges` (trait uji) menyinkronkan tantangan bawaan secara eksplisit, dipasang di kelas yang memakainya. Kode produksi tidak diubah.
- `IsolatedTestCase` membangun ulang `kancil_test` sekali per proses lalu membungkus tiap tes dalam transaksi yang dibatalkan. Semua kelas Feature kini memakainya. Kelas audit dan DDL yang saya duga akan pecah ternyata berjalan baik dalam transaksi, jadi tidak ada kelas yang dikecualikan. Tes Unit murni tidak menyentuh database dan tidak diubah.
- Penjaga "database harus berakhiran `_test`" dipindah ke `setUpTraits`, sehingga berjalan sebelum `migrate:fresh`. Sebelumnya penjaga baru berjalan setelah trait menyala. Diuji dengan nama database fiktif: tes berhenti dengan galat sebelum menyentuh apa pun.
- Tiga tes yang bergantung pada sisa data diberi fixture sendiri: `ClassQuizAccessTest` (judul unik), CSV riset di `LecturerDashboardAndSocTest` (butuh satu tantangan), dan urutan `created_at` yang bisa seri di `AiProviderSecurityTest` (kini membaca baris per id). Pembersihan manual di `ScenarioProposalTest` dihapus.

Hasil: urutan bawaan dan seed acak 1 sampai 5, 11, 12, 21, 22, 31 sampai 33, dan 41 sampai 45 hijau (870 lulus). Setelah suite selesai semua tabel di `kancil_test` kosong (sebelumnya 839 pengguna, 305 kelas, 787 sesi). Waktu suite sekitar 33 detik (sebelumnya 65 sampai 130 detik).

Catatan jujur: batch kedua (7b23bce) di-commit sebelum seed 22 diperiksa dan seed itu ternyata gagal; perbaikannya ada di d7e0992. Kegagalan sesaat `ExamSessionIpTest` pada L3a mungkin berasal dari kerapuhan ini, tetapi itu dugaan dan belum terbukti. L7c tidak dijalankan secara terpisah karena `RefreshDatabase` sudah membangun ulang `kancil_test` pada awal tiap proses dan tabelnya terbukti kosong.

Cara menjalankan dalam urutan acak: `vendor/bin/phpunit --order-by=random --random-order-seed=<angka>` di `apps/web`.
