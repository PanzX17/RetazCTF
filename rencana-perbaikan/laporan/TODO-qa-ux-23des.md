# Backlog QA/UX, 23 Desember 2026

Dicatat dari laporan QA. Belum dikerjakan; bukan blocker.

- [ ] K3: Tampilan mobile terpotong (katalog tidak jadi kartu, sidebar hanya ikon tanpa label, halaman Belajar terpotong di lebar sekitar 416px).
- [ ] K4: Leaderboard kelas terkunci total untuk pengguna tanpa token kelas; tidak ada leaderboard umum.
- [ ] K5: Tab tahap yang masih terkunci terlihat bisa diklik (tanpa ikon gembok atau penanda).
- [ ] K6: Layout form Daftar rusak ("Ulangi Sandi" keluar dari kartu), tombol submit tampak nonaktif.
- [ ] K7: Tidak ada "Lupa kata sandi" di popup Masuk.
- [ ] K8: Lihat catatan di bawah.
- [ ] K9: Jumlah tahap tidak konsisten antara katalog (3 dari 4) dan halaman tantangan (3 dari 5).
- [ ] K10: Navigasi dan sapaan tidak konsisten (sidebar, navbar, header; "kamu" dan "Anda"; "Dashboard" dan "Beranda").
- [ ] K11: Kolom Flag tampak aktif padahal nonaktif sebelum bilik berjalan, tanpa keterangan.
- [ ] K12: Copywriting membingungkan ("Daftar dengan token kelas" padahal opsional, rumus skor mentah, gVisor/HMAC tanpa penjelasan).
- [ ] K13: Kotak chat Pemandu di Lab terlalu kecil.

## K8: hasil pemeriksaan kode (23 Desember)

- Peran pengguna (`users.profession`) tidak memengaruhi hak akses. Akses memakai `users.role`; pendaftaran publik
  mengunci `role = mahasiswa`, dan simpan profil hanya mengubah nama, profesi, dan persetujuan riset.
  Sisanya soal UX: pilihan "Guru/Dosen" bisa menyesatkan.
- Persetujuan riset tidak tercentang secara bawaan: pendaftaran menyimpan 0, dan centang di Aturan Main kosong.
  Form Daftar memang tidak menampilkannya; pertanyaannya muncul di Aturan Main. Akun penguji yang tampak
  tercentang belum diperiksa di database produksi.
- Saat uji bilik di produksi, akun uji mahasiswa di Chrome pemilik juga tampak tercentang di halaman Profil.
  Belum diketahui apakah dicentang di Aturan Main atau terisi lewat jalur lain.

## Temuan tambahan

- [ ] Halaman lama `/tantangan/{id}/lama` (`tantangan-show.blade.php`, handler "spawn", sekitar baris 874 sampai 899)
  tidak menampilkan galat bila respons bukan `ok` (404, 403 dari WAF, 429, 502): tombol hanya aktif kembali tanpa
  pesan. Layar Lab yang baru tidak terdampak. Asal: catatan HOTFIX-caddy-bilik, 9 Desember.
- [ ] Penolakan guardrail (dual-use, di luar topik) mengembalikan sisa kuota penuh, sehingga lencana kuota di Ruang
  Tanya bisa menampilkan angka yang lebih besar dari sisa sebenarnya sampai halaman dimuat ulang.
- [x] Riwayat Ruang Tanya bisa menampilkan jawaban di atas pertanyaannya: keduanya disimpan dengan `created_at` yang
  sama, jadi urutannya tidak pasti. Terlihat di produksi setelah deploy 23 Desember.
- [x] Berkas JS dan CSS statis tidak berversi dan tanpa `Cache-Control`, sehingga peramban bisa memakai salinan lama
  setelah deploy (penghitung pesan baru berfungsi setelah muat ulang paksa).
- [x] Konteks percakapan yang dikirim ke AI mengambil 10 pesan **tertua**, bukan terbaru (`AiGatewayService::sendMessage`,
  `ORDER BY created_at ASC LIMIT 10`). Setelah lima tanya jawab, Pemandu tidak lagi melihat percakapan terakhir.
- [ ] Centang Kotak Serang tetap tampil di tantangan yang sudah diselesaikan mahasiswa, padahal tidak ada tombol
  "Jalankan bilik" di situ. Centang seharusnya ikut disembunyikan bila tombol jalankan tidak muncul
  (`resources/views/modul/lab.blade.php`). Selama `KOTAK_SERANG_ENABLED` mati, centang tidak tampil sama sekali.
- [ ] Ditunda: bangun image Kotak Serang (`kancil/kotak-serang:1.0.0`), yang belum ada di VM lab (diperiksa 24 Desember
  2026), lalu nyalakan `KOTAK_SERANG_ENABLED`. Kaji kapasitas VM lab dulu: RAM 1.979 MB (1.608 MB tersedia saat
  tidak ada bilik) melawan batas desktop 1.536 MB, dan batas tunggu platform ke orchestrator 12 detik mungkin tidak
  cukup untuk menyalakan desktop.
- [ ] Observability: orchestrator tidak mencatat kegagalan spawn sama sekali (ditemukan saat menelusuri Kotak Serang,
  24 Desember 2026; di log VM hanya ada baris start dan stop). Bukan bug fungsional, tetapi menyulitkan penelusuran.
  Saran: catat level error setiap kali pembuatan jaringan, pembuatan atau penyalaan kontainer, atau penyuntikan berkas
  gagal, berisi id bilik, challenge_id, nama image, status HTTP dan pesan galat Docker. Jangan catat flag, tiket,
  isi berkas suntikan, atau variabel lingkungan.
