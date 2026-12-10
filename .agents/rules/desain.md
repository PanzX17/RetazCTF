---
trigger: glob
globs: "*.tsx, *.css, *.mdx"
description: "Aturan tampilan Kancil: gaya editorial, padat, tenang, tanpa tampilan generik buatan AI."
---
# Desain Kancil

> Cakupan: sejak 22 November 2026 (`docs/KEPUTUSAN.md` butir 29) seluruh situs memakai satu tema hijau gelap sesuai bagian "Identitas v2" di akhir berkas. Aturan v1 di bawah (palet kertas terang, serif Newsreader, saklar terang/gelap, larangan kaca dan gradasi) tinggal sebagai riwayat dan hanya berlaku pada halaman yang belum dimigrasikan, sampai D5.4 selesai. Bila bertentangan, bagian v2 menang.

## Arah
Bayangkan buku manual laboratorium dan majalah teknis: tenang, serius, hangat, padat informasi. Kancil dipakai mahasiswa untuk belajar berjam-jam, jadi prioritasnya keterbacaan, bukan kesan wah. Tulis semua teks antarmuka dalam Bahasa Indonesia yang wajar.

## Warna (token CSS, jangan pakai nilai lain)
Terang:
--kertas: #F3EFE6 (latar)
--kertas-2: #E9E4D8 (panel)
--tinta: #1C1B18 (teks utama)
--tinta-2: #5B574E (teks sekunder)
--garis: #CFC8B8 (garis 1px)
--aksen: #B3402A (merah bata; hanya aksi utama dan penanda penting)
--lumut: #3F6B4F (berhasil)
--kunyit: #A8741A (peringatan)
Gelap:
--kertas: #1A1916, --kertas-2: #23211D, --tinta: #ECE7DA, --tinta-2: #A39E91, --garis: #3A372F, --aksen: #E0674F, --lumut: #7FB08F, --kunyit: #D9A441
Satu warna aksen saja. Jangan menambah warna lain. Periksa kontras teks minimal 4,5:1 dengan alat pemeriksa, bukan perkiraan.

## Huruf
- Judul: Newsreader (serif), berat 600.
- Teks antarmuka: IBM Plex Sans.
- Kode, flag, terminal: IBM Plex Mono.
- Skala: 14 / 16 / 20 / 28 / 40 px. Teks isi 16 px, tabel 14 px, tinggi baris 1,5.
- Host file font sendiri (self-host), tanpa CDN, supaya privasi terjaga dan demo tetap jalan tanpa internet.

## Tata letak
- Rata kiri. Lebar baca maksimal 68 karakter.
- Sudut 2 sampai 4 px. Garis 1 px. Tanpa bayangan.
- Padat seperti tabel dan daftar. Pakai kartu hanya untuk objek yang memang berdiri sendiri (misalnya satu tantangan), dengan garis tipis tanpa bayangan.
- Navigasi samping berupa teks, bukan deretan ikon.
- Judul halaman serif besar dengan satu baris keterangan kecil di bawahnya.
- Layar terbagi (Pemandu di kiri, bilik di kanan) memakai pembagi 1 px yang bisa digeser. Di layar sempit, tampilkan satu panel dengan penukar.

## Komponen
- Tombol utama: solid warna aksen. Tombol sekunder: hanya garis. Satu tombol utama per layar.
- Lencana: cap persegi kecil bertepi garis seperti stempel, bukan medali berkilau.
- Status bilik: titik kecil ditambah teks, misalnya "berjalan, sisa 58 menit".
- Terminal dan blok kode hanya muncul di tempat yang benar-benar terminal atau kode. Jangan dipakai sebagai dekorasi.
- Ikon hanya bila menambah makna: satu set (Lucide), 16 px, goresan 1,5, selalu bersama label teks.
- Pemandu tidak punya maskot, avatar robot, atau ikon kilau. Cukup label teks "Pemandu".

## Gerak
Durasi 120 sampai 160 ms dan hanya untuk perubahan status. Hormati prefers-reduced-motion. Tanpa parallax dan tanpa animasi masuk yang berlebihan.

## Teks antarmuka (microcopy)
Kalimat biasa, spesifik, tanpa seruan dan emoji.
Benar: "Bilik siap. Sisa waktu 58 menit."
Salah: "Yeay! Petualanganmu dimulai!"
Benar: "Flag salah. Sisa 4 percobaan dalam menit ini."
Salah: "Oops, coba lagi ya!"
Benar: "Belum ada tantangan di tingkat ini."
Salah: "Wah, kosongnya!"

## Dilarang keras (ciri tampilan buatan AI)
- Gradasi ungu-biru, teks bergradasi, blob melayang.
- Glassmorphism, efek blur kaca, neon, dan glow.
- Hero besar dengan slogan generik dan dua tombol.
- Tiga kartu fitur berderet dengan ikon di atasnya.
- Bento grid, sudut sangat bulat di semua elemen, bayangan lembut di mana-mana.
- Tema hitam-hijau ala "hacker".
- Emoji sebagai ikon, ilustrasi 3D orang, foto stok, mockup perangkat.
- Statistik palsu, testimoni palsu, logo klien palsu.
- Label "Powered by AI" dengan ikon kilau.
- Teks ketik animasi untuk slogan.
- Lorem ipsum atau nama contoh seperti "John Doe". Gunakan data seed realistis berbahasa Indonesia.

## Konten
Beranda menampilkan keadaan nyata: tantangan yang tersedia, progres pengguna, dan pengumuman kelas. Bukan halaman promosi.

## Logo
Wordmark "kancil" huruf kecil bergaya serif, dengan satu celah (potongan kecil) pada huruf c. Tanpa gambar hewan di antarmuka utama.

## Aksesibilitas
Fokus terlihat jelas (garis 2 px warna aksen), seluruh fungsi bisa dipakai dengan keyboard, target sentuh minimal 40 px di layar sentuh, dan warna tidak menjadi satu-satunya penanda status.

## Uji sebelum dianggap selesai
1. Ambil tangkapan layar tiap halaman dan buang semua elemen yang ada hanya karena "biasanya ada".
2. Cetak hitam-putih: apakah hierarkinya masih jelas?
3. Cek daftar larangan di atas satu per satu.

---

# Identitas v2 (seluruh situs, satu tema gelap)

Berlaku sejak 22 November 2026 untuk semua halaman. Hanya ada satu tema: hijau gelap. Tidak ada mode terang, tidak ada saklar tema, dan `prefers-color-scheme` tidak diikuti; `color-scheme: dark` dipasang pada `html`. Bagian v1 di atas tidak berlaku bila bertentangan; bagian yang tidak disebut di sini tetap berlaku.

## Nama
Nama tampil dibaca dari satu konstanta konfigurasi (nama, tagline, subjudul). Nilai sementara boleh berbeda dari nama produk di `KEPUTUSAN.md` butir 1. Jangan menulis nama itu di banyak tempat.

## Warna (token CSS)
Semua warna lewat token; tidak ada nilai yang ditulis langsung di komponen.

| Token | Nilai | Dipakai untuk |
| --- | --- | --- |
| `--green` | `#0b2f2a` | sidebar, navbar kaca, teks di atas tombol terang, banner |
| `--green2` | `#14594d` | tombol utama dashboard, batang grafik, ikon dan label kecil |
| `--mint` | `#a8f0dc` | ring fokus di latar gelap, sorotan teks hero, tombol utama landing, progress bar |
| `--accent` | `#e8553a` | titik peringatan, saklar aktif, glow hangat |
| `--danger` | `#ef4444` | status bahaya, gagal, tingkat Sulit |
| `--warn` | `#f59e0b` | tingkat Sedang, peringatan ringan |

Teks `#eaf6f1` (`--ink`), teks redup `rgba(234,246,241,.62)` (`--muted`). Latar: `radial-gradient(circle at 50% 0%,#0f4a42 0%,#0a2e29 32%,#05120f 65%,#030908 100%)` dengan `background-attachment: fixed`. Kartu: `rgba(255,255,255,.06)`, garis `rgba(255,255,255,.14)`, radius 20px, bayangan `0 10px 30px rgb(0 0 0 / .25)`, tanpa efek kaca, naik 5px saat hover (Forest Glass, KEPUTUSAN butir 32). Status: `--ok` `#a8f0dc` dengan `--ok-bg` `rgba(168,240,220,.14)`, `--bad-bg` `rgba(239,68,68,.16)`, `--warn-bg` `rgba(245,158,11,.16)`; baris tabel `--row` `rgba(255,255,255,.05)`; garis tombol `--btn-border` `rgba(255,255,255,.22)`. Token ada di `public/css/identitas-v2.css`; nama tampil di `config/identitas.php`; logo di `resources/views/partials/logo-v2.blade.php`.

Tingkat kesulitan: Pemula dan Dasar memakai `--mint`, Menengah memakai `--warn`, Mahir dan Ahli memakai `--danger`. Badge berlatar pudar dari warnanya sendiri dan selalu disertai teks tingkat. Kontras teks minimal WCAG AA, dihitung dengan rumus WCAG di `IdentitasV2Test`, bukan diperkirakan. Karena hanya ada tema gelap, pengecualian AA mode terang (butir 26) tidak berlaku lagi dan dihapus; semua pasangan teks harus lulus 4,5:1 terhadap latar gelap.

## Huruf dan bentuk
Inter 400, 500, 600, 700, di-host sendiri di `public/fonts/`, cadangan `system-ui`. H1 hero `clamp(38px,6.4vw,76px)` dengan letter-spacing -.035em; H2 `clamp(28px,4vw,44px)`. Eyebrow 12px kapital, letter-spacing .16em, warna `--mint`. Kartu radius 20px, tombol dan pil 999px, tombol formulir dan input 8px (input halaman masuk 14px). Ikon garis (stroke 1.8, ujung bulat) 18 sampai 20px, SVG inline. Kode, perintah, dan IP memakai monospace sistem.

## Efek kaca
Hanya di navbar landing dan sidebar dashboard. Navbar `rgba(11,47,42,.58)`, sidebar `rgba(11,47,42,.88)`, garis `rgba(255,255,255,.22)`, `backdrop-filter: blur(22px) saturate(150%)`, highlight putih 1px di sisi atas. Glow oranye lembut hanya di 34% bawah sidebar. Wajib ada warna solid cadangan bila `backdrop-filter` tidak didukung. Kaca tidak dipakai di komponen lain.

## Logo
Satu komponen SVG yang mudah diganti: perisai (stroke `--mint` 3.5, tanpa isi) berisi prompt `>_` (`>` mint, `_` `--accent`). Wordmark mengikuti nama dari konstanta. Ini menggantikan wordmark serif v1 hanya di landing dan dashboard.

## Isi landing
Urutan: Hero, Tentang, Tantangan, Cara kerja, ajakan bertindak, footer. Cara kerja mengikuti alur modul di `KEPUTUSAN.md` butir 4 (Pahami, Briefing, Lab, Perbaiki, Jelaskan). Kategori dan tantangan yang ditampilkan hanya yang benar-benar ada di katalog. Tidak ada bagian testimoni. Angka di hero hanya dari data nyata; bila tidak ada, bagian itu dihilangkan. Navbar melayang dengan menu aktif mengikuti scroll (`IntersectionObserver`) dan mega-menu yang bisa ditutup dengan Esc, klik di luar, atau klik item.

## Isi dashboard
Maksimal tiga blok per layar: ringkasan angka, kartu Lanjutkan, dan satu daftar aktivitas. Grafik 7 hari dan kemampuan per kategori pindah ke halaman Progres. Menu memakai istilah di `KEPUTUSAN.md` butir 1 dan hanya rute yang ada; tanpa papan peringkat global, sertifikat, atau komunitas. Sidebar 268px terbuka, 72px ciut (animasi lebar 0.35 detik), tombol ciut dengan `aria-expanded`, tooltip saat hover dan fokus pada mode ciut, default ciut di layar sempit. Tidak ada saklar tema.

## Gerak
Easing `cubic-bezier(.22,.8,.24,1)`, transisi besar `cubic-bezier(.65,0,.35,1)`. Semua animasi mati atau langsung tampil bila `prefers-reduced-motion`. Animasi tidak menahan konten nyata lebih dari sekitar 5 detik dan tidak membuat tata letak melompat.
- Intro pertama kali buka: sekali per perangkat, ada tombol Lewati, Esc, dan klik. Teks nama diketik, lalu perisai tergambar, lalu overlay terbuka dengan lingkaran membesar dari pojok kiri atas. Satu fungsi `render(t)` berbasis `requestAnimationFrame`. Penanda "sudah diputar" disimpan dalam `try/catch`.
- Sambutan setelah login sukses: sekali per login, tidak tampil saat refresh atau login gagal, bar muatnya mengikuti pemuatan data dashboard yang nyata (minimum 1,5 detik, maksimum 4 detik, tetap lanjut bila gagal). `role="status"` dan `aria-live="polite"`; fokus dipindah ke judul dashboard sesudahnya.
- Navbar turun saat dimuat, scroll reveal sekali, hover kartu naik 4 sampai 6px, penghitung angka 1 sampai 1,4 detik dengan nilai akhir sama persis dengan data, batang grafik dan progress bar tumbuh, titik "live" berdenyut.
- Penanda sambutan hanya berupa bendera boolean; jangan menyimpan data pengguna, token, atau nama di `localStorage` atau `sessionStorage`.

## Larangan v1 yang dicabut hanya untuk landing dan dashboard
Gradasi latar, glow terbatas, efek kaca (hanya navbar dan sidebar), hero dengan dua tombol, kartu statistik berderet, sudut radius 24px, bayangan lembut, ikon pada navigasi samping, dan teks ketik pada intro.

## Larangan yang tetap berlaku
Statistik, testimoni, dan logo klien palsu; lorem ipsum dan nama contoh; emoji sebagai ikon; foto stok, ilustrasi 3D orang, dan mockup perangkat; label "Powered by AI"; gradasi ungu-biru dan teks bergradasi; blob melayang; neon. Data contoh yang bertanda sementara tidak diizinkan (keputusan pemilik, 22 November 2026).

## Kerangka dan komponen halaman peserta (A1, Desember 2026)
- Semua halaman peserta memakai `layouts/peserta.blade.php`: sidebar kaca di kiri, satu kolom konten di kanan. Halaman hanya mengisi `title`, `aktif` (kunci menu), dan `konten`. Bilah atas `universal-navbar` tidak dipakai lagi untuk peserta.
- Komponen bersama ada di `public/css/komponen.css` dan hanya membaca token `identitas-v2.css` (tanpa nilai warna mentah): `k-halaman`, `k-btn` (`--utama`, `--kecil`), `k-lencana` (`--ok`, `--peringatan`, `--bahaya`), `k-kartu`, `k-kisi`, `k-tabel`, `k-langkah`, `k-isian`.
- Tidak ada warna biru. `globals.css` dijaga oleh `StudentShellTest`; berkas CSS lain dibersihkan saat halamannya dimigrasikan (A2, A3). Aksi utama memakai `--primario` (`#14594d`).
- Gaya satu kali pakai tidak ditulis lewat atribut `style=""`; pakai kelas komponen.
- Halaman dosen dan akun (`partials/app-shell`) memakai sidebar yang sama dengan peserta; menunya mengikuti peran (dosen: Kelas dan evaluasi, Kuis kelas, Tantangan; admin: Dashboard Admin, Tantangan). Tombol keluar ada di dasar sidebar. Berkas admin memakai palet yang sama (`StaffStylesTest` menjaga tidak ada biru atau ungu di CSS dan tampilan).
