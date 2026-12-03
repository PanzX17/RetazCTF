# Keputusan pemilik

Pemilik mengisi tanda `[x]` pada satu pilihan di tiap keputusan sebelum tahap yang memerlukannya diaktifkan. Claude Code tidak boleh memilih sendiri; bila keputusan yang dibutuhkan masih kosong, ia berhenti dan bertanya.

## K1. Siapa yang boleh mendaftar? (dipakai P2: T-11)

- [ ] A. Hanya lewat token kelas dan email kampus (sesuai rancangan)
- [x] B. Tetap publik, dengan verifikasi email

Rekomendasi: A. Data riset berasal dari kelas yang jelas dan permukaan serangan lebih kecil. Mode demo publik bisa dibuat terpisah dan tidak masuk data penelitian.

## K2. Cara masuk dengan kata sandi (dipakai P2: T-10)

- [ ] A. Hanya Google untuk mahasiswa dan dosen; hapus formulir kata sandi dari modal masuk
- [x] B. Bangun login kata sandi yang aman (`password_verify`, batas laju, kata sandi wajib)

Rekomendasi: A, selama semua mahasiswa punya akun Google.

## K3. Kotak Serang (terminal Kali di peramban, T3) (dipakai P4/P5: T-31)

- [x] A. Tunda; ditulis sebagai pekerjaan lanjutan di skripsi (dan `docs/KEPUTUSAN.md` diperbarui)
- [ ] B. Bangun sekarang

Rekomendasi: A.

Catatan: dipilih lewat instruksi pemilik "sesuai rekomendasi terbaik, jangan bertanya" (21 November 2026). Dokumen yang diubah: `docs/KEPUTUSAN.md` (butir 25). Pemilik dapat membaliknya; T-31 tetap TERTUNDA.

## K4. Jumlah tantangan (dipakai P4: T-32)

- [x] A. Turunkan klaim menjadi 6
- [ ] B. Tambah sampai minimal 8

Rekomendasi: putuskan setelah P4 berjalan.

Catatan: dipilih lewat instruksi pemilik "jalankan saja rekomendasi terbaik" setelah rencana sub-tahap 9 merekomendasikan A (21 November 2026). Pemilik dapat membaliknya; dokumen yang diubah: `docs/perancangan.md` (dan `docs/Perancangan.md`), `docs/alur-sistem-kancil.md`, serta `docs/KEPUTUSAN.md` (butir 24).

## K5. Dokumen mana yang benar bila berbeda dengan kode (dipakai P6: T-37)

- [x] A. Dokumen diperbarui mengikuti kode
- [ ] B. Kode diubah mengikuti dokumen

Catatan: dipilih lewat instruksi pemilik "sesuai rekomendasi terbaik, jangan bertanya" (21 November 2026). Dokumen yang diubah: `docs/Perancangan.md`, `docs/alur-sistem-kancil.md`. Pemilik dapat membaliknya.

Rekomendasi: A untuk hal teknis yang sudah berubah (Laravel dan MySQL menggantikan Next.js dan PostgreSQL, `/hayo-admin`, potongan 10/25/40). B hanya bila kode melanggar keputusan inti di `docs/KEPUTUSAN.md`.
