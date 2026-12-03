# P4: alur belajar dan katalog tantangan

Status: **DRAFT. Jangan dikerjakan** sampai P1, P2, dan P3 selesai dan pemilik mengaktifkannya. Branch: `feat/p4-alur-belajar`. Laporan: `laporan/P4-LAPORAN.md`.

Dasar: `docs/KEPUTUSAN.md` (#4 alur lima tahap, #7 satu layar satu tugas dan lab tiga zona, #8 tiga petunjuk per tugas, #9 nilai dan kemajuan terpisah, #10 jawaban acak), `docs/KONSEP-PEMBELAJARAN.md` (bila sudah disimpan di `docs/`), `docs/revisi-ui-ux.md`, dan aturan visual di `.agents/rules/desain.md`.

Tahap ini besar dan banyak layar. Pada tahap aktif, Claude Code **hanya menulis rencana per sub-tahap dan menunggu persetujuan** sebelum tiap sub-tahap; satu sub-tahap per sesi.

## Sub-tahap (urutan)

1. **Penyatuan sumber tantangan (T-18).** Satu skema YAML kanonik dan satu sumber kebenaran; tantangan buatan admin atau AI dapat dibuka mahasiswa dan di-spawn. Validator dan descriptor memakai skema yang sama.
2. **Tugas, petunjuk, dan progres di sisi mahasiswa (T-17, bagian data).** Hubungkan tabel `tasks`, `hints`, `task_progress`, `hint_openings` (migrasi 0010) ke alur mahasiswa. Petunjuk dibuka per tugas, potongan dari server. Nilai dan kemajuan terpisah: menyelesaikan tugas dengan semua petunjuk terbuka tetap membuka tugas berikutnya.
3. **Skor Jalur 1 (T-22).** Poin A hanya untuk patch yang lulus verifikasi; tebakan baris dibatasi; satu sumber konfigurasi untuk poin dasar tiap tingkat.
4. **Layar Pahami (kartu serangan).** Satu layar, tiga blok paling banyak.
5. **Layar Briefing.**
6. **Layar Lab tiga zona (Misi, Bilik, Bantuan)** dengan satu tombol utama; ganti `tantangan-show.blade.php` yang besar dengan komponen terpisah.
7. **Layar Perbaiki.**
8. **Layar Jelaskan** (menyimpan penjelasan mahasiswa untuk Evaluator di P5).
9. **Katalog (T-32).** Ikuti K4 di `02-KEPUTUSAN.md`.

Kotak Serang dan jawaban acak per bilik (T-31) mengikuti K3.

## Selesai bila

Satu modul dapat dijalani dari Pahami sampai Jelaskan oleh mahasiswa uji; skor dan kemajuan terpisah dibuktikan dengan tes; tantangan buatan admin bisa dibuka mahasiswa; tidak ada layar dengan lebih dari tiga blok utama.
