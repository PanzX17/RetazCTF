# Keputusan final Kancil (baca sebelum menyusun rencana apa pun)

## Produk
1. Nama: RetazCTF (sebelumnya Kancil; lihat butir 31). Istilah UI: Tantangan, Bilik, Pemandu, Ruang Tanya, Kartu Serangan, Kotak Serang.
2. Stack: Laravel (Blade) dan MySQL. Orchestrator terpisah; hanya ia yang menyentuh Docker.
3. Dua simpul: platform dan lab. Seluruh area admin berada di bawah alamat rahasia (diubah butir 36); non-admin mendapat 404.

## Pembelajaran
4. Satu modul = Pahami, Briefing, Lab, Perbaiki, Jelaskan.
5. Tangga: T0 visual, T1 peramban, T2 Burp, T3 Kotak Serang (Kali terminal di peramban), T4 patch.
6. Pengguna tidak menyambungkan Kali sendiri ke lab. Tidak ada VPN pada versi pertama.
7. Satu tugas per layar. Layar lab punya tiga zona (Misi, Bilik, Bantuan) dan satu tombol utama.
8. Tiga petunjuk per tugas. Potongan ditetapkan pembuat dalam batas admin. Default 10/25/40, mode tingkat tertinggi.
9. Nilai dan kemajuan terpisah: selesai dengan semua petunjuk tetap membuka tugas berikutnya.
10. Jawaban dan isi petunjuk hanya ada di server. Jawaban tugas jaringan diacak per bilik.

## AI
11. Semua panggilan AI lewat satu AiGateway. Penyedia model dapat diganti.
12. Mentor tidak pernah menerima flag, jawaban, validator, rubrik, atau petunjuk yang belum dibuka.
13. AI mengusulkan, manusia memutuskan. Tidak ada sanksi, penerbitan, atau perubahan nilai otomatis.
14. Penyusun tantangan hanya membuat konten teks dan parameter di atas template bilik dari katalog.
15. Evaluator hanya dipanggil setelah tugas selesai. Skor AI adalah saran.
16. Isi pengguna, log, dan keluaran bilik selalu data tak tepercaya.
17. ML dimulai dari aturan dan statistik sederhana, dan selalu ada pembanding.

## Keamanan dan etika
18. Admin: pemilik tunggal, TOTP, sesi pendek, audit berantai hash. Tanpa shell, editor kode, atau impersonation.
19. Pemantauan diumumkan. Akses data pribadi tercatat. Isi percakapan hanya dibuka dengan alasan dan kode autentikator baru (diubah butir 34).
20. Data penelitian diekspor ter-pseudonim.

## Sengaja tidak ada
21. Image Docker bebas dari dosen, VPN pengguna, Kali desktop penuh, papan peringkat global, logo institusi tanpa izin. Desktop Kali ringan lewat noVNC (Kotak Serang) bukan Kali desktop penuh dan diatur oleh butir 30.

## Pendaftaran
22. Pendaftaran akun tetap publik, tetapi akun baru tidak mendapat sesi sebelum email diverifikasi lewat tautan sekali pakai. Email pemilik dan email staf (`BOOTSTRAP_*`) tidak bisa didaftarkan secara publik; keduanya hanya lewat masuk Google. Masuk Google pada akun yang belum terverifikasi mengambil alih akun itu dan menghapus kata sandinya. Akun publik tanpa kelas tidak masuk ekspor data riset, yang selalu per kelas. (Keputusan pemilik K1 = B, 20 November 2026; menyimpang dari rancangan awal yang mewajibkan token kelas.)

23. Masuk dengan kata sandi disediakan untuk akun yang mendaftar sendiri (K2 = B): `password_verify` selalu dijalankan (juga untuk akun yang tidak ada), kata sandi wajib dan 8 sampai 72 karakter, semua kegagalan memberi jawaban yang sama, dan percobaan dibatasi per alamat email (5 per 15 menit) dan per IP (30 per 15 menit). Akun belum terverifikasi tidak bisa masuk. Admin tidak pernah masuk dengan kata sandi: hanya Google dan TOTP. (Keputusan pemilik K2 = B, 20 November 2026.)

## Jumlah tantangan
24. MVP mengklaim 6 tantangan dengan bilik (00, 01, 02, 03, 04, 07). Menambah sampai 8 sampai 12 tantangan adalah pekerjaan lanjutan, bukan syarat MVP. (Keputusan pemilik K4 = A, dipilih lewat instruksi "jalankan saja rekomendasi terbaik", 21 November 2026; pemilik dapat membaliknya.)

25. Kotak Serang (T3, terminal Kali di peramban) ditunda: ditulis sebagai pekerjaan lanjutan, bukan syarat MVP. Butir 5 dan 6 tetap berlaku sebagai arah. Jawaban acak per bilik dan First Blood ikut tertunda (T-31). (Keputusan pemilik K3 = A, dipilih lewat instruksi "sesuai rekomendasi terbaik", 21 November 2026; pemilik dapat membaliknya.) Penundaan Kotak Serang digantikan oleh butir 30.

## Tampilan
26. Identitas visual v2 berlaku hanya untuk landing dan dashboard (keputusan pemilik, 22 November 2026). Isinya ada di bagian "Identitas v2" pada `.agents/rules/desain.md` dan menggantikan aturan v1 (palet, huruf, larangan kaca, gradasi, hero, dan animasi ketik) khusus untuk dua halaman itu. Halaman lain (Tantangan, Bilik, Ruang Tanya, admin, masuk dan daftar) tetap memakai v1 sampai ada keputusan berikutnya; untuk sementara dua gaya berdampingan.
27. Nama yang tampil di antarmuka v2 bersifat sementara dan dibaca dari satu konstanta konfigurasi. Butir 1 tetap berlaku sebagai nama produk sampai pemilik memutuskan lain.
28. Batas yang tidak berubah oleh butir 26: hanya data nyata (tanpa testimoni, statistik, atau angka contoh), maksimal tiga blok konten per layar dan satu tugas per layar (butir 7 dan `AGENTS.md`), tanpa papan peringkat global (butir 21), tanpa CDN (font di-host sendiri), dan tanpa data sensitif di `localStorage` atau `sessionStorage`.
29. Seluruh situs memakai satu tema hijau gelap (keputusan pemilik, 22 November 2026). Tidak ada mode terang, mode malam, saklar tema, maupun `prefers-color-scheme`; `color-scheme: dark` tetap. Butir ini menggantikan butir 26 untuk cakupan (identitas v2 kini berlaku di seluruh halaman: landing, dashboard, masuk dan daftar, admin, serta halaman v1 yang dimigrasikan bertahap) dan menggantikan pengecualian kontras mode terang pada butir 26. Butir 27 dan 28 tetap berlaku. Font serif dihapus; Inter dipakai untuk semua teks. Migrasi dikerjakan bertahap (D5.0 sampai D5.4); selama itu halaman yang belum dimigrasikan sudah gelap tetapi masih memakai tata gaya v1.

## Kotak Serang
30. Kotak Serang (T3) berupa desktop Kali ringan yang dibuka di peramban lewat noVNC, satu per mahasiswa per bilik, hanya menjangkau bilik miliknya, tanpa internet, mati bersama bilik atau setelah 15 menit menganggur, dan dibatasi jumlahnya per node lab. Butir ini menggantikan penundaan Kotak Serang di butir 25; jawaban acak per bilik dan First Blood tetap tertunda. Rancangan teknis: `docs/rancangan-kotak-serang-vnc.md`. (Permintaan dosen pembimbing; disetujui pemilik, 24 November 2026.)

## Nama produk
31. Produk resmi berganti nama dari Kancil menjadi RetazCTF (keputusan pemilik, 24 November 2026). Nama yang tampil di antarmuka, judul halaman, email, issuer TOTP, dan persona Pemandu dibaca dari `apps/web/config/identitas.php` (`IDENTITAS_NAMA`), sesuai butir 27. Identitas teknis (nama basis data, variabel env, nama paket, cookie, header, label Docker, nama image, prefix flag `KANCIL{`, perintah artisan `kancil:*`, folder `/var/www/kancil`) belum diubah dan menunggu keputusan pemilik per butir. Logo garis miring diganti ikon diamond RetazCTF (`apps/web/public/brand/retazctf-icon.png`, dirender oleh `partials/logo-v2`).

## Gaya Forest Glass
32. Tampilan diubah mengikuti `DESAIN_WEBSITE_2.md` (keputusan pemilik, 28 November 2026), hanya desain dan animasi; fitur, rute, data, dan hak akses tidak berubah. Penyimpangan yang disetujui: hanya palet gelap tanpa saklar mode malam (butir 29 tetap berlaku), huruf tetap Inter, tanpa pencarian menu Ctrl K, ikon SVG inline dan CSS biasa tanpa dependensi baru, dan grafik tanpa data nyata (termasuk grafik trafik, CPU, dan RAM di Admin SOC) dihilangkan. Nama dan logo tetap RetazCTF.

## Alamat masuk admin
33. Halaman masuk admin hanya ada di alamat rahasia yang diisi pemilik pada `ADMIN_LOGIN_PATH` (keputusan pemilik, 4 Desember 2026). Tidak ada alamat bawaan; nilai kosong atau lebih pendek dari 8 karakter berarti halaman itu tidak ada. `/hayo-admin`, `/admin/masuk`, dan `/portal-admin/masuk` dihapus. Alamat rahasia bukan pengaman utama: Google, email pemilik, dan TOTP tetap wajib. Setelah keluar, admin kembali ke beranda.
34. Mode Darurat diganti Mode Pemeliharaan (keputusan pemilik, 4 Desember 2026). Mode Pemeliharaan menutup situs untuk semua selain pemilik; menyalakannya wajib kode autentikator baru dan tercatat di log audit. Bilik yang berjalan tidak dimatikan paksa. Membaca isi percakapan di Pengawas kini meminta alasan dan kode autentikator baru setiap kali, sebagai pengganti Mode Darurat pada butir 19.
35. Akun pemilik hanya masuk dari alamat rahasia (keputusan pemilik, 4 Desember 2026). Login Google dan jalur pengembang di tampilan pengguna menolak akun pemilik tanpa membuat sesi, dan halaman rahasia tidak mendaftarkan akun lain. Pemilik boleh mencentang "percayai perangkat ini": kode TOTP tidak diminta lagi selama 30 hari di peramban itu (mengubah butir 18 dan 23 sebatas itu). Sesi pendek tetap berlaku; sesudah habis, masuk lagi dengan Google. Mode Pemeliharaan dan membaca percakapan tetap meminta kode baru. `php artisan admin:recover` mencabut semua perangkat tepercaya.
36. Seluruh area admin pindah ke bawah `ADMIN_LOGIN_PATH` (keputusan pemilik, 4 Desember 2026): halaman masuk di `/<alamat>`, dasbor di `/<alamat>/dasbor`, halaman lain di `/<alamat>/...`. Semua `/admin...` menjadi 404 untuk siapa pun. Log audit mencatatnya sebagai `admin/...` supaya alamat rahasia tidak ikut tersimpan.
37. Seluruh kegiatan belajar (materi `/belajar`, katalog, kuis, tantangan) hanya untuk pengguna yang sudah masuk; tamu yang mengklik tautannya di beranda langsung mendapat dialog masuk (keputusan pemilik, 4 Desember 2026). Daftar judul tantangan di beranda tetap terlihat sebagai gambaran isi. Pesan penolakan akun pemilik di halaman publik tidak menyebut adanya halaman admin.
38. Dosen masuk di `/dosen/masuk` dengan email dan kata sandi (akun dibuat admin) atau Google. Lembar nilai berisi nama dan email hanya bisa diunduh dosen pemilik kelas, bukan asisten; data riset tetap memakai ekspor bernama samaran (keputusan pemilik, 4 Desember 2026).
39. Soal buatan panel admin bisa diubah, diterbitkan, dijadikan draf, atau diarsipkan; tantangan bawaan hanya diubah lewat repositori. Soal yang sudah dikerjakan mahasiswa tidak bisa dihapus, dan jumlah tugas, tipe, serta poinnya dikunci. Kunci jawaban baru hanya berlaku untuk jawaban berikutnya. Soal buatan dosen nanti ditinjau admin dulu, dengan sakelar untuk mematikannya setelah masa awal (keputusan pemilik, 4 Desember 2026).
40. Dosen dapat membuat kuis teks yang hanya terlihat oleh mahasiswa kelas yang dipilihnya. Formulirnya sama dengan formulir panel admin, tanpa draf AI untuk sementara. Kuis wajib ditinjau admin sebelum terbit, dengan sakelar untuk mematikan kewajiban itu; admin hanya menyetujui, menolak, atau mengarsipkan, tidak mengubah isinya. Poin kuis hanya dihitung di papan peringkat dan laporan kelas yang diberi kuis itu, dan kuis tidak masuk rekomendasi. Kuis yang kelasnya terhapus menjadi tersembunyi, bukan publik. (Keputusan pemilik, 4 Desember 2026.)
41. Hash IP login disimpan di sesi untuk sinyal sesi bersamaan pada mode ujian, hanya sebagai hash berkunci, selama 14 hari. Sesudah itu hash mentah dihapus oleh pekerjaan harian, setelah jumlah sesi dan jumlah IP berbeda per mahasiswa per hari ditulis ke tabel agregat yang boleh disimpan lebih lama untuk laporan kelas. Dosen hanya melihat angka mentah tanpa vonis. (Keputusan pemilik, 10 Desember 2026.)
42. Tes penempatan hanya memberi saran tingkat, dan mahasiswa yang memutuskan. Pertanyaannya satu per layar dan kuncinya hanya di server. Skor objektif dari soal pilihan ganda menghasilkan saran tingkat 0 sampai 3 (tertinggi Mahir selama belum ada tantangan Ahli). Mahasiswa boleh memilih tingkat saran, tingkat di bawahnya, atau satu tingkat di atasnya, dan boleh mengubah pilihan itu. Tes boleh dilewati (tingkat tetap Pemula), dan satu akun dibatasi tiga percobaan per hari. Mahasiswa baru diajak ke tes sekali setelah menyetujui Aturan Main. Tantangan di tingkat lain tetap bisa dibuka dari katalog. Menggantikan kalimat "lewati Tingkat 0 lewat placement quiz, bukan tombol bebas" di `Perancangan.md`. Penilaian AI atas jawaban singkat menyusul sebagai saran tambahan di bawah butir 13 dan 17. (Keputusan pemilik, 10 Desember 2026.)
43. Dua jawaban singkat di tes penempatan dinilai AI lewat AiGateway dengan skor 0 sampai 2, sebagai saran tambahan. AI hanya boleh menggeser saran dari skor objektif paling banyak satu tingkat, tidak pernah melewati Mahir atau di bawah Pemula, dan mahasiswa tetap memutuskan (butir 13 dan 42). Teks jawaban tidak disimpan, hanya skornya. Bila AI tidak tersedia, saran memakai skor objektif saja. Langkah ini mati secara bawaan dan dinyalakan dengan `PLACEMENT_AI=true` setelah soal ditinjau pemilik. (Keputusan pemilik, 10 Desember 2026.)
44. Penyimpangan sementara dari dua node: node lab berupa mesin virtual KVM di VPS yang sama dengan platform (keputusan pemilik, 11 Desember 2026), karena belum ada VPS kedua. Docker, gVisor, orchestrator, dan Lab Proxy hanya berada di dalam mesin virtual itu; host platform tidak menjalankan Docker bilik. Mesin virtual tidak menyimpan rahasia platform, database, atau akses ke platform, dan hanya menjangkau satu port host lewat jaringan privat. Egress bilik ditolak. Jumlah bilik bersamaan dibatasi oleh RAM mesin virtual dan Kotak Serang dihitung lebih berat. Ini bukan pengganti dua node: pindah ke VPS kedua tetap menjadi target sebelum uji dengan banyak mahasiswa, dan penyimpangan ini dicatat sebagai keterbatasan di skripsi.
45. Jam VM node lab diatur oleh host (keputusan pemilik, 23 Desember 2026). VM tidak punya akses internet sehingga tidak bisa memakai NTP, dan `ptp_kvm` tidak didukung karena VPS sendiri mesin virtual; jamnya bergeser sekitar 8,5 detik per hari, dan lewat 60 detik orchestrator menolak semua permintaan bilik. Host mendorong waktunya ke VM tiap 15 menit lewat SSH, dengan key khusus yang dikunci ke satu perintah. Toleransi 60 detik tidak dilonggarkan dan tidak ada port yang dibuka dari VM ke host. Kegagalan sinkronisasi hanya tercatat di jurnal host, tanpa notifikasi aktif.
46. Tanpa AI sungguhan, Pemandu dinyatakan tidak tersedia (keputusan pemilik, 23 Desember 2026). Bila kunci API belum diisi atau AI asli gagal, mahasiswa mendapat pesan "Pemandu sedang tidak tersedia", bukan jawaban simulasi, dan kuota pesannya tidak berkurang. Kuota berkurang hanya untuk jawaban dari AI sungguhan. Jawaban simulasi hanya ada di lingkungan lokal dan pengujian. Karena kegagalan tidak memotong kuota, Ruang Tanya, chat Lab, dan bimbingan petunjuk dibatasi 8 pesan per menit per pengguna. Alasannya, jawaban simulasi yang sama untuk pertanyaan berbeda membuat mahasiswa mengira AI-nya rusak, bukan bahwa fiturnya belum aktif.
