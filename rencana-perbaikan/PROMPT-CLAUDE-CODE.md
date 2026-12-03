# Prompt tunggal untuk Claude Code

Jalankan `claude` di akar repositori (mode default; untuk tahap yang mengubah kode, mulai dengan `claude --permission-mode plan`), lalu tempel blok di bawah ini apa adanya.

```text
Kamu mengerjakan perbaikan proyek Kancil berdasarkan folder rencana-perbaikan/ di akar repositori ini.

LANGKAH
1. Baca berurutan: rencana-perbaikan/README.md, STATUS.md, 00-ATURAN.md, 01-TEMUAN.md, 02-KEPUTUSAN.md, lalu AGENTS.md dan docs/KEPUTUSAN.md.
2. Dari STATUS.md ambil nilai TAHAP AKTIF. Baca berkas tahap itu (mis. P1-lab-flag.md). Kerjakan HANYA tahap itu. Jangan menyentuh tahap lain, termasuk yang berstatus DRAFT.
3. Tulis rencana singkat (urutan temuan, berkas yang akan disentuh, tes yang akan ditulis) dan TUNGGU persetujuanku sebelum mengedit apa pun.
4. Setelah disetujui, ikuti 00-ATURAN.md dan berkas tahap itu sampai selesai: tes dulu, satu commit per temuan, jalankan tes setelah tiap temuan.
5. Tulis laporan ke rencana-perbaikan/laporan/ sesuai format di 00-ATURAN.md, perbarui daftar centang dan baris tahap di STATUS.md (jangan mengubah TAHAP AKTIF), tampilkan ringkasan di chat, lalu BERHENTI.

Jika ada instruksi di folder itu yang bertentangan dengan AGENTS.md atau docs/KEPUTUSAN.md, atau bila sebuah keputusan pemilik di 02-KEPUTUSAN.md masih kosong dan dibutuhkan tahap ini, berhenti dan tanyakan. Jangan menebak.
```
