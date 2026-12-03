# Rencana Perbaikan Kancil

Folder ini adalah satu-satunya sumber instruksi untuk memperbaiki Kancil setelah audit Antigravity dan Claude Code (20 November 2026). Letakkan di akar repositori (`rencana-perbaikan/`).

## Isi

| Berkas | Fungsi |
| --- | --- |
| `README.md` | Panduan ini |
| `STATUS.md` | Tahap yang sedang aktif dan daftar centang. Satu-satunya berkas yang diubah pemilik untuk pindah tahap |
| `00-ATURAN.md` | Aturan kerja yang berlaku untuk semua tahap |
| `01-TEMUAN.md` | 38 temuan terpadu (T-01 sampai T-38) dengan tingkat keparahan dan tahapnya |
| `02-KEPUTUSAN.md` | Keputusan pemilik (K1 sampai K5) yang dipakai tahap P2 dan seterusnya |
| `P0-verifikasi.md` sampai `P6-rapi.md` | Instruksi per tahap |
| `laporan/` | Tempat Claude Code menulis laporan tiap tahap |
| `bahan/` | Bahan pendukung (halaman landing yang sudah dirapikan) |

## Cara pakai

1. Salin folder ini ke akar repo, lalu commit.
2. Buka `STATUS.md` dan pastikan `TAHAP AKTIF` berisi tahap yang ingin dikerjakan (mulai dari P0).
3. Isi `02-KEPUTUSAN.md` sebelum memulai P2.
4. Jalankan `claude` di akar repo, tempel prompt tunggal dari `PROMPT-CLAUDE-CODE.md`.
5. Setelah Claude Code berhenti, baca `laporan/Pn-LAPORAN.md`, kirim ke Claude (chat) untuk ditinjau, lalu ubah `TAHAP AKTIF` ke tahap berikutnya.

Prompt yang sama dipakai untuk setiap tahap. Yang berubah hanya baris `TAHAP AKTIF` di `STATUS.md`.

## Urutan yang tidak boleh dibalik

P0 sebelum semuanya. P1 sebelum ada mahasiswa yang memakai sistem. P3 sebelum P5. P2 sebelum P4 dipakai kelas. Tahap berstatus DRAFT (P3 sampai P6) baru diaktifkan setelah P1 dan P2 selesai dan ditinjau.
