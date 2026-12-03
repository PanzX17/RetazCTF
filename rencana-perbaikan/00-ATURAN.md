# Aturan kerja (berlaku untuk semua tahap)

## Lokasi proyek

Monorepo. Aplikasi Laravel ada di `apps/web` (`artisan`, `composer.json`, `.env.testing` ada di sana; jalankan `php artisan` dari folder itu). Orchestrator di `services/orchestrator`. Dokumen rancangan di `docs/`, aturan agen di `AGENTS.md` dan `.agents/rules/`. Laporan ditulis ke `rencana-perbaikan/laporan/`.

## Aturan keras

1. **Satu tahap per sesi.** Kerjakan hanya tahap yang tertulis di `TAHAP AKTIF` pada `STATUS.md`. Tahap berstatus DRAFT tidak boleh dikerjakan.
2. **Rencana dulu.** Sebelum mengedit, tulis rencana singkat dan tunggu persetujuan pemilik. Wajib berhenti dan bertanya bila perbaikan mengubah kontrak antar-layanan, menambah dependensi (`composer require`, `npm install`, butuh jaringan), atau menambah migrasi skema.
3. **Tes dulu.** Untuk setiap temuan, tulis tes yang gagal terhadap kode sekarang, jalankan dan tunjukkan gagalnya, baru perbaiki sampai lulus. Jangan menghapus, melewatkan, atau melemahkan tes agar lulus.
4. **Garis dasar tidak boleh memburuk.** Jalankan `php artisan test` (di `apps/web`) dan `npx vitest run` (di `services/orchestrator`, hanya bila `node_modules` sudah ada) setelah tiap temuan. Tes yang tadinya lulus lalu gagal harus diperbaiki, atau berhenti dan laporkan.
5. **Git.** Buat branch tahap (nama di `STATUS.md`). Satu commit per temuan, pesan memuat ID temuan, mis. `fix(T-01): hapus flag dari respons API`. Dilarang: `git push`, `reset --hard`, `clean`, `rebase`, `filter-repo`, `force`. Tahap P0 tidak membuat commit.
6. **Database.** Tes hanya berjalan di database `kancil_test` lewat `apps/web/.env.testing`. Periksa itu sebelum menjalankan tes; jika tidak ada atau menunjuk database lain, berhenti. Tulis berkas migrasi mengikuti pola yang sudah ada, tetapi jangan menerapkannya ke database pengembangan; pemilik yang menerapkan.
7. **Rahasia.** Jangan membaca atau mencetak isi `.env` atau `.env.testing` selain nama variabel. Tulis nilai rahasia sebagai `[DISENSOR]` di laporan, log, dan commit.
8. **Arsitektur (dari `AGENTS.md`).** Hanya orchestrator yang menyentuh Docker. Flag dinamis HMAC dibangkitkan orchestrator dan platform hanya menyimpan hash. Semua panggilan AI lewat satu gateway. AI mengusulkan, manusia memutuskan. Jangan menulis kriptografi sendiri.
9. **Bukan kewenangan tahap.** Jangan mengubah tampilan, teks, atau fitur di luar temuan yang tertulis di berkas tahap. Temuan lain yang kamu lihat dicatat di laporan bagian "Temuan baru", tidak diperbaiki.
10. **Bukti.** Setiap klaim memuat `file:baris`. Temuan yang ternyata tidak terbukti ditandai TIDAK TERBUKTI dan kodenya tidak diubah.
11. **Bertentangan atau kosong.** Bila instruksi di folder ini bertentangan dengan `AGENTS.md` atau `docs/KEPUTUSAN.md`, atau keputusan di `02-KEPUTUSAN.md` kosong padahal dibutuhkan, berhenti dan tanyakan.

## Format laporan tahap

Tulis `rencana-perbaikan/laporan/Pn-LAPORAN.md` (P0: `P0-BUKTI.md`) berisi:

1. Ringkasan: maksimal 10 baris, temuan selesai, tidak terbukti, tertunda.
2. Tabel per temuan: ID | Status (SELESAI, TIDAK TERBUKTI, TERTUNDA) | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah.
3. Hasil akhir `php artisan test` dan `vitest` dibanding garis dasar P0 (lulus, gagal, dilewati).
4. Kutipan kode sebelum dan sesudah untuk temuan Kritis dan Tinggi (maksimal 15 baris tiap kutipan).
5. Yang tertunda dan alasannya, termasuk keputusan pemilik yang dibutuhkan.
6. Temuan baru yang ditemukan di jalan (tidak diperbaiki).

## Setelah selesai

Perbarui daftar centang dan baris tahap di `STATUS.md` (status, commit akhir). Jangan mengubah `TAHAP AKTIF`. Tampilkan ringkasan laporan di chat lalu berhenti.
