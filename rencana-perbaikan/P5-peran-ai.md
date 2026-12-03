# P5: peran AI 3 sampai 6 dan ML ringan

Status: **DRAFT. Jangan dikerjakan** sampai P3 dan P4 selesai dan pemilik mengaktifkannya. Branch: `feat/p5-peran-ai`. Laporan: `laporan/P5-LAPORAN.md`.

Dasar: `docs/05-peran-ai.md` bagian 3 sampai 6, `docs/KEPUTUSAN.md` (#14 sampai #17), `.agents/rules/ai.md`, `AGENTS.md`.

## Cakupan (T-19)

- **Peran 3, Evaluator.** Menilai penjelasan mahasiswa dengan rubrik tiga butir; skor hanya sebagai saran dan dosen yang memutuskan; metrik Cohen's kappa dan kemiripan.
- **Peran 4, Asisten dosen.** Ringkasan kelas dan prediksi mahasiswa yang buntu, hanya dari data pseudonim.
- **Peran 5, Penyesuai belajar (ML ringan).** Baseline berbasis aturan lebih dulu, baru Elo atau BKT; hasilnya diukur terhadap baseline. Jangan mengklaim ML yang tidak ada.
- **Peran 6, Pengawas.** Hanya untuk admin; mengusulkan, tidak bertindak; akses data pribadi tercatat; isi percakapan hanya dalam mode darurat dengan alasan.

## Aturan khusus

Semua panggilan lewat satu gateway dan tercatat di `ai_queries`. Konteks tiap peran dibangun `ContextBuilder` dari daftar putih. Keluaran melewati OutputGuard. AI mengusulkan, manusia memutuskan. Ada uji red-team (`kancil:eval-redteam`) yang mencakup peran baru.

## Selesai bila

Tiap peran punya tes dan data di `learning_events` atau `ai_queries`; red-team tidak menemukan kebocoran flag atau jawaban.
