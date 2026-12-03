# P3-LAPORAN: AI, data riset dan penjaga keluaran

Branch: `feat/p3-ai-data` (dari `fix/p2-auth-admin`). Dasar: `docs/05-peran-ai.md` (bagian 2 dan 7), `.agents/rules/ai.md`, `AGENTS.md`. Nilai rahasia ditulis `[DISENSOR]`.

## 1. Ringkasan

- Selesai (4 dari 4, satu commit per temuan): T-16, T-15, T-26, T-27. Tidak terbukti: tidak ada. Tertunda: tidak ada temuan; ada batas yang sengaja (bagian 5).
- `php artisan test`: 252 lulus (akhir P2) menjadi 326 lulus (1.771 assertion), 0 gagal. `vitest` tetap 66 lulus, 2 dilewati. Garis dasar P0: 115 dan 40.
- 74 tes PHP baru; 70 di antaranya terlihat merah dulu, dan 4 tes penghapusan biaya (`AiNoBillingMentionsTest`) ditulis setelah perubahannya. Tidak ada tes lama yang dihapus, dilewati, atau dilemahkan.
- Satu migrasi (`0015`: `ai_queries`, `learning_events`) diterapkan ke `kancil_test`, lalu ke database `kancil` atas izin pemilik setelah dump (lihat bagian 5).
- Tanpa dependensi baru. Tidak ada panggilan jaringan, Docker, atau ke Gemini sungguhan (semua uji memakai `FakeAiProvider`).
- Penyimpangan dari kerangka P3 yang Anda setujui di rencana: OutputGuard mencocokkan dengan **hash**, bukan nilai jawaban mentah, karena platform hanya menyimpan hash flag dan jawaban (AGENTS prinsip 4 dan 5).
- Syarat "selesai bila" terpenuhi: satu panggilan AI uji mengisi `ai_queries`; guard menangkap flag base64 dan hex; tidak ada kunci di URL; tes tidak lebih buruk dari garis dasar.

## 2. Tabel per temuan

| ID | Status | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah |
| --- | --- | --- | --- | --- |
| T-16 | SELESAI | `56dd5f1` | `AiQueryLogTest` (9), `LearningEventsTest` (8); `tests/Support/FakeAiProvider.php` | Sebelum: 7 gagal dan 2 lulus (kosong maknanya) di `AiQueryLogTest`, 7 gagal dan 1 lulus di `LearningEventsTest`. Sesudah: semua lulus. |
| T-15 | SELESAI | `ae324fb` | `OutputGuardTest` (33: 14 varian flag, 6 varian jawaban, rahasia env, 8 teks tidak berbahaya, event, kecepatan, ujung ke ujung, prompt tanpa rahasia) | Sebelum: 32 gagal, 1 lulus (prompt Mentor memang sudah bersih). Sesudah: 33 lulus. |
| T-26 | SELESAI | `a47cf50` | `AiProviderSecurityTest` (10) | Sebelum: 8 gagal, 2 lulus (galat transport sudah generik). Sesudah: 10 lulus. |
| T-27 | SELESAI | `4d6f122` | `AiInputValidationTest` (10) | Sebelum: 10 gagal. Sesudah: 10 lulus. |

Catatan jujur tentang proses uji:

- Dua tes T-16 sempat lulus kosong (belum ada baris untuk diperiksa); saya perketat dengan `assertCount(1, ...)` sebelum implementasi.
- Tes batas konteks T-27 awalnya salah menghitung huruf `u` karena tag pembungkus ikut memuatnya; diganti karakter yang tidak ada di tag. Tes "tidak ada pesan pengecualian mentah" menandai satu baris yang aman secara tipe (`AppErrorException`); saya ganti nama variabelnya (`$error`), bukan melonggarkan tes.
- `prompt-bar.js` diperiksa dari sumbernya dan `node --check`, **tidak dijalankan di peramban** (tidak ada jsdom/Playwright di sini).
- Tidak ada panggilan nyata ke Gemini: perilaku header `x-goog-api-key` diuji lewat `Http::fake`, jadi belum dibuktikan terhadap API sungguhan.

## 3. Hasil akhir tes dibanding garis dasar P0

| Suite | Garis dasar P0 | Akhir P2 | Akhir P3 |
| --- | --- | --- | --- |
| `php artisan test` | 115 lulus | 252 lulus | 326 lulus (1.771 assertion), 0 gagal, 0 dilewati |
| `npx vitest run` | 40 lulus | 66 lulus, 2 dilewati | 66 lulus, 0 gagal, 2 dilewati |

## 4. Kutipan sebelum dan sesudah (temuan Tinggi)

**T-15 (Tinggi)**

```php
// SEBELUM OutputSanitizer.php:24 (hanya satu pola dan hanya teks mentah)
if (preg_match('/KANCIL\{[a-zA-Z0-9_\-]{8,64}\}/i', $text)) { ... }
// SESUDAH OutputSanitizer.php (scan): rahasia env, bentuk flag (awalan apa pun), hash flag, isi heksa saja,
// jawaban tugas lewat jendela kata, lalu semuanya diulang pada hasil dekode base64/hex (sampai 3 lapis)
$finding = $this->scan($text, $targets ?? GuardTargets::none(), 0, 'raw');
```

```php
// Pencocokan jawaban: platform hanya menyimpan sha256(strtolower(trim(jawaban))), jadi guard membandingkan hash
if (isset($wanted[hash('sha256', strtolower(trim($candidate)))])) { return true; }
```

**T-16 (Tinggi)**

```php
// SEBELUM AiGatewayService.php:305-317: hanya ai_messages (isi percakapan); tidak ada ai_queries atau learning_events
// SESUDAH: satu baris metadata per hasil (sukses, guard, kuota, galat penyedia), tanpa isi pesan
$this->queryLogger->record(['role' => 'mentor', 'provider' => $provider, 'model' => $model,
    'prompt_version' => $promptVersion, 'tokens_in' => ..., 'guard_result' => $guardResult, ...]);
```

## 5. Yang tertunda, belum teruji, dan butuh tindakan pemilik

**Migrasi 0015 sudah diterapkan ke database `kancil` pada 21 November 2026** atas izin pemilik, setelah dump `backups/database/kancil_sebelum_p3.sql` (35 tabel, 4 trigger, diabaikan git). Nama database dicetak dan terverifikasi `kancil`, hanya 0015 yang tertunda, dan hasilnya: `ai_queries` (14 kolom, tanpa kolom biaya) dan `learning_events` ada, 7 pengguna lama utuh, 0 migrasi tertunda. Penulisan ke dua tabel itu dibungkus `try/catch`, jadi galat tulis tidak pernah memutus aksi mahasiswa.

**Tidak ada variabel `.env` baru.**

**Biaya dan token tidak dibahas di website (permintaan pemilik, 21 November 2026).** Kolom dan pengaturan biaya yang sempat saya buat di T-16 (`ai_queries.cost_usd`, `config/ai.php`, `AI_COST_PER_1K_*`) **dihapus seluruhnya**; migrasi 0015 diubah dan kolomnya dilepas dari `kancil_test` (database `kancil` belum pernah menerima 0015). Teks galat kuota tidak lagi menyebut token atau anggaran, respons chat tidak lagi memuat `remainingTokens`, dan kotak "Token Terpakai" di dasbor admin dibuang. Pembatas penggunaan harian (jumlah pesan, dan batas pemakaian internal) tetap bekerja di belakang layar sebagai pengaman; yang berubah hanya tidak ada lagi sebutan di tampilan. `ai_queries` tetap menyimpan jumlah token masuk dan keluar sebagai metrik riset (diwajibkan `.agents/rules/ai.md`), tanpa biaya dan tanpa tampil di website. Penyedia AI di `.env` Anda `mock` (primer dan cadangan) dan `GEMINI_API_KEY` kosong, jadi tidak ada panggilan ke layanan berbayar yang mungkin terjadi.

**Batas OutputGuard yang perlu Anda ketahui (tidak dilebih-lebihkan):**

1. Yang ditangkap: bentuk mentah, huruf besar/kecil, karakter tak terlihat, base64 (termasuk URL-safe dan tanpa padding), hex (termasuk berpemisah spasi, titik dua, koma, dan `0x`), dan kombinasi bertingkat sampai 3 lapis, untuk flag, isi heksa flag, jawaban tugas, dan rahasia env.
2. Yang **tidak** ditangkap: ROT13, teks dibalik, base32 atau sandi lain, huruf dieja satu per satu, flag atau jawaban yang dipotong ke beberapa pesan, dan bentuk yang dihasilkan model lewat parafrase. Guard menangkap kebocoran literal, bukan semantik.
3. **Risiko salah blokir:** jawaban satu kata umum (mis. `username`) ikut memblokir penjelasan wajar yang menyebutnya. Sesuai keputusan Anda, guard memblokir dan mencatat `guard_result = intercepted` di `ai_queries` supaya laju salah blokir bisa diukur. Belum ada ambang panjang minimum.
4. Jawaban hanya dipindai untuk tugas di tabel `tasks` (tantangan buatan admin). Tantangan YAML belum punya jawaban teks tersimpan, jadi yang dilindungi di sana hanya flag.
5. Guard bekerja pada keluaran Pemandu dan Penyusun. Peran 3 sampai 6 belum ada (P5).

**Perubahan perilaku API yang terlihat pengguna:**

- Pesan kosong, bukan teks, atau lebih dari 2.000 karakter kini dijawab **422** (`INVALID_INPUT`, pesan Indonesia, ada `correlationId`). Sebelumnya pesan kosong dijawab 200 dengan penolakan. Begitu juga konten bilik yang ditempel (maks. 8.000), tingkat petunjuk (1 sampai 3), flag (maks. 160), dan kiriman analisis kode.
- Kiriman flag yang terlalu panjang kini 422 (dulu 400). Berkas target yang kosong pada analisis kode kini 422 (dulu 400).
- Jawaban dari simulator (`MockAiProvider`, bawaan di lokal karena `AI_PRIMARY_PROVIDER=mock`) kini diakhiri "(Jawaban simulasi: layanan AI sungguhan sedang tidak aktif.)". Draf Penyusun dari simulator ditandai `simulated`.
- `FallbackAiProvider` kini mencatat `fallback:<nama>` (dulu `fallback`).
- Front-end belum saya uji di peramban terhadap perubahan 422 (JS yang ada menampilkan `data.message`). **Mohon coba** kolom chat Pemandu dan Ruang Tanya.

**`learning_events`:** hanya fitur yang sudah ada yang menulis (`jawaban_dikirim`, `petunjuk_dibuka`, `mentor_pesan`, `bilik_mulai`, `bilik_berhenti`, `patch_dikirim`, `penjelasan_dikirim`). `modul_dibuka`, `tugas_mulai`, `langkah_animasi_selesai` menunggu P4; `rekomendasi_*` menunggu P5. Belum ada pembaca (laporan dosen atau ekspor ter-pseudonim).

## 6. Temuan baru (tidak diperbaiki)

1. `prompt-bar.js` punya jenis kerentanan yang sama di dua tempat selain nama berkas (teks kueri yang diketik dan baris menu `item.name`/`item.description`). Karena satu berkas dan satu kelas masalah, ikut saya perbaiki. Ini perluasan kecil di atas permintaan T-27, tolong dicatat.
2. `docs/05-peran-ai.md` belum menyebut bahwa guard mencocokkan hash dan batas-batas di atas. Sinkronisasi dokumen masuk T-37 (P6).
3. `ai_queries`, `learning_events`, dan `ai_messages` belum punya kebijakan retensi atau pembersihan terjadwal (`AI_CHAT_RETENTION_DAYS` ada di `.env.example`, tetapi saya tidak menemukan pekerjaan yang memakainya).
4. `ai_quotas.cost_estimate` dan parameter biaya `AiQuotaService::recordUsage()` sudah ada sebelum P3 dan tidak pernah terisi; tidak saya sentuh.
5. Nama model bawaan Gemini (`gemini-1.5-flash`) tidak bisa saya verifikasi tanpa jaringan; mungkin sudah usang.
6. Tabel `ai_messages` menyimpan teks lengkap pesan pengguna dan balasan (termasuk label simulasi). Itu memang tempat isi percakapan, tetapi perlu masuk kebijakan akses data pribadi (keputusan #19) saat P5 membangun Pengawas.
