# P3: AI, data riset dan penjaga keluaran

Status: **DRAFT. Jangan dikerjakan** sampai pemilik mengubah status menjadi MENUNGGU dan mengisi `TAHAP AKTIF`. Branch: `feat/p3-ai-data`. Laporan: `laporan/P3-LAPORAN.md`.

Dasar: `docs/05-peran-ai.md` (bagian 2 dan 7), `.agents/rules/ai.md`, `AGENTS.md`. Bila skema atau aturan di dokumen itu berbeda dari ringkasan di bawah, dokumen yang menang. Pada tahap aktif, kerangka ini diperinci menjadi instruksi lengkap sebelum dikerjakan.

## Cakupan

- **T-16.** Tabel `ai_queries` (peran, model, versi prompt, token masuk dan keluar, biaya, hasil guard, pengguna, tantangan, waktu) dan `learning_events` (pengguna, jenis peristiwa, tantangan, tugas, muatan JSON, waktu). Penulisnya: `AiGatewayService` mengisi `ai_queries` pada setiap panggilan; fitur mahasiswa menulis `learning_events`. Migrasi mengikuti pola yang ada; tidak diterapkan ke database pengembangan oleh Claude Code.
- **T-15.** `OutputSanitizer` menerima nilai jawaban tugas aktif dan memindai bentuk mentah, base64, dan hex; juga pola flag dan rahasia env. Tes untuk tiap varian.
- **T-26.** Kunci Gemini dikirim lewat header `x-goog-api-key`, bukan query string, dan pesan pengecualian tidak memuat URL penuh. Keluaran Penyusun tantangan lewat `OutputSanitizer` dan tercatat di `ai_queries`. Respons dari `MockAiProvider` diberi label ke pengguna dan dicatat sebagai penyedia mock.
- **T-27.** Masukan API divalidasi dengan skema (`$request->validate`), prompt Pemandu dan `untrustedBilikContent` punya batas panjang, `prompt-bar.js` memakai `textContent` untuk nama berkas, dan pesan galat mentah diganti pesan generik dengan `correlationId`.

## Selesai bila

Satu panggilan AI uji mengisi `ai_queries`; OutputGuard menangkap flag base64 dan hex di tes; tidak ada kunci di URL; `php artisan test` tidak lebih buruk dari garis dasar.
