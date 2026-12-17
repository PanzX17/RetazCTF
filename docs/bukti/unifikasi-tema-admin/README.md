# Bukti: unifikasi tema admin (KEPUTUSAN 29 dan 32)

Tangkapan layar sebelum dan sesudah pemetaan palet admin ke token proyek (hijau gelap).

- **Sebelum**: `origin/main` pada `077e061`, sama dengan yang tayang di produksi.
- **Sesudah**: lima commit di atasnya (perbaikan dropdown profil, tiga commit tema admin, perbaikan 503 email) ditambah perbaikan tombol Keluar.
- Diambil dengan Chromium 1366x850 terhadap server lokal dan basis data uji `kancil_test`, login admin lewat jalur pengembang dan TOTP. Datanya fiktif (kasus SOC, peserta, dan tantangan uji).
- Email admin di sidebar ditutup sebelum gambar disimpan.

| Halaman | Berkas |
|---|---|
| Kasus SOC (termasuk badge Banned) | `soc-kasus.png` |
| Detail kasus, kritis dan terbuka | `soc-detail-kritis-terbuka.png` |
| Detail kasus, banned | `soc-detail-banned.png` |
| Penyusun tantangan (generator AI dan formulir) | `tantangan-buat.png` |
| Ubah tantangan (formulir) | `tantangan-form-edit.png` |
| Daftar tantangan | `tantangan-daftar.png` |

Kontras terukur pada halaman nyata (sesudah): badge Banned 6,9:1, LOW 9,4:1, Investigating dan HIGH 7,8:1, Open 5,5:1. Semuanya memenuhi AA (4,5:1).

## TODO polish lanjutan (diputuskan tidak dikerjakan sekarang)

1. Tombol "Perbarui Status & Rekam Audit" di detail kasus kini merah muda pucat dengan teks gelap. Terbaca jelas, tetapi kurang terasa sebagai aksi bahaya dibanding sebelumnya.
2. Label "Petunjuk 1/2/3" di formulir tantangan memakai mint, cyan, dan kuning. Mint dan cyan sulit dibedakan pada ukuran kecil.
3. Pil menu aktif di sidebar kini `--tinta` (`#eaf6f1`), bukan putih murni. Beda hampir tidak terlihat, dicatat untuk konsistensi dengan area mahasiswa.
4. Badge Banned sama pucatnya dengan label netral (sudah begitu sebelum perubahan ini, karena `admin-polish.css` menimpa warna ungu). Sanksi ban layak diberi tanda yang lebih tegas.
