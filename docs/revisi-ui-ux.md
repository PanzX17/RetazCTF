# RetazCTF: Review dan Revisi UI/UX

Nov 1, 2026 · @irfan

## 1. Ringkasan temuan

Saya meninjau dua berkas yang Anda kirim (`DOKUMENTASI_UI_UX_LENGKAP.md` dan `REVIEW_DAN_REVISI_UI_UX.md`), bukan tampilan yang sedang berjalan. Jika Anda melampirkan tangkapan layar tiap halaman, saya bisa mencocokkan temuan di bawah dengan kenyataannya.

Penilaian Anda tepat: yang menumpuk terutama kepadatan isi per layar, bukan sekadar jarak piksel. Dokumen sudah menyebut jarak antar-seksi 88 sampai 96 px, tetapi beranda memuat sepuluh blok dan panel kiri bilik kerja memuat lima blok bertumpuk.

Tiga prioritas:

1. **Kurangi isi per layar.** Beranda dari 10 blok menjadi 5, bilik kerja satu tahap satu fokus, dan dashboard dibagi menjadi tab (bagian 4 dan 5).
2. **Pilih satu sistem visual.** Kedua dokumen mendeskripsikan sistem yang berbeda, dan pola ala Launch UI (glow, gradasi, blur, mockup macOS, pita logo, grid delapan fitur) kembali ke ciri tampilan generik yang Anda minta dihindari sejak awal (bagian 3).
3. **Koreksi klaim yang berlebihan sebelum sidang.** "100% terisolasi", "10 kategori OWASP", logo BSSN dan CSIRT, serta nilai heuristik 5/5 yang dinilai sendiri pasti ditanyakan penguji (bagian 7).

Animasi ditambahkan sebagai lapisan fungsional yang kecil (bagian 6), lengkap dengan kode CSS dan JS siap pakai. Prompt untuk menerapkan semuanya lewat Antigravity ada di bagian 8.

## 2. Yang sudah baik dan perlu dipertahankan

Beberapa keputusan UX Anda kuat, dan revisi di bawah tidak menyentuhnya.

- **Nol emoji dan ikon vektor garis.** Konsisten dan sejalan dengan brief awal.
- **Dasar aksesibilitas.** Fokus terlihat, skip link, elemen HTML semantik, dan atribut aria.
- **Status bilik selalu terlihat.** Timer, status, perpanjang, dan hancurkan ada di tempat yang jelas.
- **Konfirmasi sebelum petunjuk dibuka,** sehingga potongan poin tidak mengejutkan mahasiswa.
- **Rumus skor transparan** dengan contoh hitung di halaman progres.
- **Privasi berlapis.** Asisten dosen melihat data tersensor, dan ekspor riset memakai pseudonim hanya dari pengguna yang menyetujui consent.
- **Sinyal kecurangan sebagai daftar tinjauan,** bukan vonis otomatis.
- **Banding untuk akun yang ditangguhkan,** dan log penyerang disanitasi sebelum tampil di SOC.
- **Tombol kembali di `/masuk` dan `/daftar`** menutup jebakan navigasi.
- **Pembedaan istilah** Ruang Tanya (halaman) dan Pemandu AI (fitur di bilik) sudah jelas.

## 3. Arah visual: satu sistem, bukan dua

Kedua berkas mendeskripsikan sistem visual yang berbeda, bahkan di dalam satu berkas yang sama.

| Aspek | DOKUMENTASI\_UI\_UX\_LENGKAP | REVIEW\_DAN\_REVISI\_UI\_UX |
| --- | --- | --- |
| Palet | Bagian 4 memakai Cyber Blue (`#00aeff`); bagian 5 memakai kertas, tinta, dan bata ditambah hijau neon `#a3e635` | Cyber Blue `#020021` dengan tombol gradasi `#0052ff` ke `#002db3` |
| Huruf judul | Newsreader (serif) | IBM Plex Sans berbobot 700 sampai 800 |
| Aksen tombol utama | Hijau neon dan gradasi biru, keduanya disebut | Gradasi biru |
| Navigasi | Ikon vertikal di atas label ala TryHackMe | Header lengket dengan blur |
| Jumlah halaman | 17 (termasuk `/banding`) | 16 (tanpa `/banding`) |

Akibatnya tidak jelas mana yang benar-benar berjalan di `globals.css`. Jadikan CSS satu-satunya sumber kebenaran, lalu tulis ulang kedua dokumen dari token di sana.

### Keputusan yang saya sarankan

Brief awal Anda meminta tampilan non-AI dan anti slop. Beranda ala Launch UI dengan glow, gradasi, blur, mockup macOS, dan pita logo memuat hampir semua ciri tampilan generik itu, dan penguji akan mengenalinya sebagai template. Saran saya: **pertahankan arah biru gelap yang sudah Anda pilih** (sah dan nyaman di mata), tetapi ratakan: satu aksen, tanpa gradasi, glow, dan blur. Kembali ke palet kertas hangat dari brief awal juga konsisten; yang tidak konsisten adalah mencampur keduanya.

Token yang diusulkan. Rasio kontras saya hitung dengan rumus WCAG terhadap `--kertas`, bukan diperkirakan.

| Token | Gelap | Terang | Kontras (gelap / terang) | Dipakai untuk |
| --- | --- | --- | --- | --- |
| `--kertas` | `#0B1020` | `#F6F8FC` | n/a | Latar halaman |
| `--kertas-2` | `#121A2F` | `#FFFFFF` | n/a | Panel dan header |
| `--garis` | `#26314D` | `#D5DCEA` | n/a | Garis 1 px |
| `--tinta` | `#EAEFF8` | `#0B1020` | 16,4 : 1 / 17,8 : 1 | Teks utama |
| `--tinta-2` | `#9AA6BF` | `#4A5672` | 7,7 : 1 / 6,9 : 1 | Teks sekunder |
| `--aksen` | `#00AEFF` | `#005EA3` | 7,7 : 1 / 6,3 : 1 | Tautan, fokus, penanda aktif |
| `--tombol` | `#0046D9` | `#0046D9` | Teks putih di atasnya 7,3 : 1 | Tombol utama, warna solid |
| `--lumut` | `#34D399` | `#047857` | 9,9 : 1 / 5,2 : 1 | Berhasil |
| `--kunyit` | `#F59E0B` | `#92400E` | 8,8 : 1 / 6,7 : 1 | Peringatan |
| `--bata` | `#F87171` | `#B91C1C` | 6,8 : 1 / 6,1 : 1 | Galat dan gagal |

Aturan pemakaian:

- **Satu aksen** (`--aksen`). Hijau hanya untuk status berhasil. Hijau neon dan hijau ala TryHackMe dihapus.
- **Tombol utama warna solid** `--tombol`, tanpa gradasi dan tanpa bayangan pendar.
- **Header solid** dengan garis bawah 1 px, tanpa blur.
- **Huruf:** IBM Plex Sans untuk antarmuka, IBM Plex Mono untuk kode, Newsreader hanya untuk judul halaman publik. Bobot judul 600, bukan 800, dan judul hero maksimal 56 px.

### Pola tampilan generik yang perlu dibuang

| Pola | Ada di | Ganti dengan |
| --- | --- | --- |
| Hero dengan pill badge dan tiga tombol | Landing | Judul, satu kalimat, satu tombol utama, satu tautan teks |
| Pendaran radial di belakang konsol | Landing, banner penutup | Latar datar `--kertas-2` dengan garis 1 px |
| Header buram (backdrop blur) | Semua halaman | Header solid |
| Tombol gradasi dengan bayangan pendar | Tombol utama | Warna solid satu nada |
| Bingkai mockup macOS (tiga titik) | Landing | Tangkapan layar asli bilik, atau diagram arsitektur |
| Pita logo lembaga | Landing | Hapus (lihat bagian 7) |
| Grid 8 fitur beraikon | Landing | Tiga atau lima baris teks bernomor tanpa ikon |
| Strip empat angka besar | Landing | Hapus, atau angka nyata dari database |
| Banner "Ready to level up?" | Beranda mahasiswa | Blok "Lanjutkan" satu tantangan, berbahasa Indonesia |
| Hijau neon sebagai aksen kedua | Navigasi, tombol | Satu aksen saja |
| Ikon di atas label pada navigasi atas | Header | Label teks; ikon hanya di sidebar |

Akordion FAQ berbasis `<details>` tidak termasuk pola yang dibuang: ia fungsional dan sudah mudah diakses.

## 4. Mengapa terasa rapat dan menumpuk

Jarak antar-seksi sudah dinaikkan, tetapi isi per layar belum dikurangi. Ada tiga penyebab.

### 1. Terlalu banyak blok per halaman

| Halaman | Sekarang | Target |
| --- | --- | --- |
| Beranda publik `/` | 10 blok: hero, konsol, pita logo, grid 8 fitur, 4 metrik, buletin, FAQ, banner penutup, footer, ditambah header | 5 blok |
| Beranda mahasiswa | 4 komponen ditambah ringkasan metrik di atasnya | 3 blok |
| Bilik kerja, kolom kiri | 5 blok bertumpuk: informasi, kontrol bilik, tab Pemandu dengan petunjuk dan chat, formulir flag | Satu tahap, satu fokus |
| `/dosen` | 6 panel dalam satu halaman | 4 tab |
| `/soc` | 5 panel dalam satu halaman | 4 tab |

### 2. Semua elemen berbobot visual sama

Kartu bertepi, lencana, pill, badge, dan ikon ada di mana-mana. Tanpa hierarki, mata tidak punya tempat istirahat. Aturannya:

- Satu elemen utama per layar.
- Kartu hanya untuk objek yang berdiri sendiri, misalnya satu tantangan. Tidak ada kartu di dalam kartu.
- Maksimal dua jenis lencana. Hapus lencana yang mengulang informasi yang sudah ada di dekatnya.

### 3. Jarak hanya diatur antar-seksi

Jarak di dalam komponen (judul ke isi, antar-kartu, antar-baris tabel) belum punya aturan, sehingga terasa sesak walau antar-seksi sudah lega. Skala 4 piksel berikut mengatur semuanya:

| Token | Nilai | Dipakai untuk |
| --- | --- | --- |
| `--s-1` | 4 px | Ikon ke label |
| `--s-2` | 8 px | Antar lencana, antar baris kecil |
| `--s-3` | 12 px | Judul kecil ke isinya, antar tombol |
| `--s-4` | 16 px | Antar paragraf, padding input |
| `--s-5` | 24 px | Padding kartu (minimum), jarak antar kartu |
| `--s-6` | 32 px | Padding kartu besar, antar grup di dalam seksi |
| `--s-7` | 48 px | Antar blok di dalam seksi |
| `--s-8` | 72 px | Antar seksi di ponsel dan tablet |
| `--s-9` | 120 px | Antar seksi di desktop |

Aturan tata letak:

- **Satu ide per seksi,** dengan tinggi seksi landing minimal 70% tinggi layar.
- **Lebar baca maksimal 68 karakter** (`max-width: 68ch`).
- **Maksimal 3 kolom kartu;** di bawah 1024 px menjadi 1 atau 2 kolom.
- **Padding halaman** 24 px di ponsel, 48 px di tablet, 80 px di desktop. Lebar konten maksimal 1120 px untuk halaman publik dan 1280 px untuk dashboard.
- **Tinggi baris tabel** 48 sampai 56 px, tinggi tombol 44 sampai 48 px.

Dokumen Anda menyebut jarak antar-seksi 88 sampai 96 px dan padding kartu 28 sampai 32 px, tetapi Anda masih merasa rapat. Ukur nilai aktualnya di devtools (tab Computed) sebelum percaya angka di dokumen: bisa jadi nilai itu tertimpa aturan CSS lain.

## 5. Revisi tata letak per halaman

| Halaman | Revisi |
| --- | --- |
| `/` Beranda publik | Dari 10 menjadi 5 blok: (1) hero berisi judul, satu kalimat, satu tombol utama, satu tautan teks; (2) cara kerja 5 tahap sebagai garis waktu bernomor; (3) cuplikan bilik berupa tangkapan layar asli atau diagram arsitektur; (4) FAQ; (5) ajakan penutup dan footer. Buletin ancaman pindah ke halaman sendiri atau keluar dari MVP. |
| `/belajar` | Satu garis waktu 5 tahap, silabus sebagai tabel enam baris (bukan enam kartu), tingkat kemahiran sebagai deretan teks. |
| `/masuk`, `/daftar` | Sudah baik. Cukup satu kartu di tengah dengan lebar maksimal 440 px dan token spasi baru. |
| `/beranda` | Tiga blok: "Lanjutkan" (satu tantangan), "Tantangan berikutnya" (tiga baris tabel), "Progres" (satu baris ringkas). Hapus banner "Ready to level up?" dan pindahkan buletin. |
| `/tantangan` | Tabel dengan filter, bukan deretan kartu. Kolom: judul, kategori, tingkat, status, poin. |
| `/progres` | Skor total di atas, rumus dan contoh hitung dalam satu kartu, riwayat sebagai tabel, lencana di bagian bawah. |
| `/dosen` | Empat tab: Kelas dan token, Matriks, Sinyal tinjauan, Ekspor. |
| `/soc` | Empat tab: Ringkasan, Lalu lintas, Bilik, Banding. |
| Ponsel | Bilik kerja menjadi satu panel dengan bilah bawah Misi, Pemandu, Bilik. |

### Bilik kerja (`/tantangan/{id}`)

Ini halaman yang paling menumpuk, jadi ia mendapat perombakan paling besar. Sketsa di bawah menunjukkan tahap 2 (Serang).

&#91;embedded content: tata letak bilik kerja · satu tahap satu fokus\]

Perubahannya:

- **Kontrol bilik naik ke bilah atas.** Status dan timer selalu terlihat. Perpanjang dan Hancurkan masuk ke menu. Saat bilik belum aktif, panel kanan menampilkan tombol Jalankan bilik beserta estimasi waktu spawn.
- **Stepper empat tahap** (Pahami, Serang, Analisis, Perbaiki) menggantikan panel kanan yang terpisah. Panel kanan menampilkan bilik di tahap 1 dan 2, lalu editor kode di tahap 3 dan 4.
- **Kolom kiri hanya dua tab:** Misi dan Pemandu. Petunjuk bertingkat dan chat hanya ada di tab Pemandu, dengan jumlah petunjuk yang sudah dibuka sebagai penanda di tab.
- **Formulir flag menempel di dasar kolom kiri,** jadi selalu terjangkau tanpa menggulir.
- **Tahap yang terkunci tampil redup beserta alasannya.** Analisis Kode dan Verifikasi Patch baru terbuka setelah flag benar.

Ukuran uji yang konkret: tahap Serang harus tampil utuh tanpa menggulir kolom kiri pada layar 1366 × 768.

## 6. Animasi

Animasi di RetazCTF harus menjawab satu pertanyaan: apa yang berubah, dan mengapa pengguna perlu tahu? Gerak yang hanya mempercantik adalah ciri tampilan generik, jadi semua animasi di bawah menyampaikan urutan, status, atau umpan balik.

### Prinsip

- **Fungsional dulu.** Gerak menunjukkan urutan, sebab-akibat, atau status. Tidak ada gerak dekoratif.
- **Cepat.** Umpan balik 140 sampai 220 ms, reveal 520 ms, dan hanya hitung naik angka yang mencapai 800 ms.
- **Hanya `transform` dan `opacity`,** ditambah warna dan `grid-template-rows` untuk panel buka-tutup. Jangan menganimasikan `height`, `top`, atau `left`.
- **Sekali saja.** Reveal dan hitung naik berjalan satu kali per kunjungan. Satu-satunya gerak yang berulang adalah denyut status "mempersiapkan".
- **Konten selalu terlihat tanpa JavaScript,** dan semua gerak mati saat `prefers-reduced-motion: reduce`.
- **Gerak tidak membawa makna sendirian.** Status tetap ditulis sebagai teks.

### Inventaris animasi

| Elemen | Efek | Durasi | Alasan |
| --- | --- | --- | --- |
| Hero saat dimuat | Judul, kalimat, dan tombol muncul berurutan (pudar masuk dan naik 16 px) | 520 ms, jeda 70 ms | Menunjukkan urutan baca |
| Seksi saat digulir | Muncul sekali saat masuk layar | 520 ms | Tidak mengejutkan karena hanya sekali |
| Garis waktu 5 tahap | Garis tumbuh dari kiri, titik terisi berurutan | 900 ms | Menunjukkan urutan proses dari serang ke bertahan |
| Wordmark `kancil` | Celah pada huruf c membuka satu kali saat dimuat | 600 ms | Tanda khas yang bermakna "celah" |
| Tautan dan tombol | Garis bawah tumbuh, panah bergeser 3 px, tombol turun 1 px saat ditekan | 140 sampai 220 ms | Umpan balik interaksi |
| Tab Misi dan Pemandu | Penanda bergeser, isi pudar silang | 200 dan 160 ms | Menjaga orientasi |
| Petunjuk Pemandu dibuka | Panel mengembang, teks muncul | 220 ms | Menunjukkan sebab-akibat |
| Dialog konfirmasi petunjuk | Pudar masuk dan skala 0,98 ke 1; latar menggelap tanpa blur | 160 ms | Fokus tanpa efek berat |
| Flag salah | Goyang tiga kali, sejauh 4 px | 320 ms | Galat terasa tanpa teks tambahan |
| Flag benar | Centang tergambar, lalu tahap Analisis Kode terbuka | 400 ms dan 280 ms | Menandai kemajuan |
| Status bilik | Titik berdenyut hanya saat mempersiapkan; timer berubah ke kunyit di bawah 10 menit | 1,4 s berulang; 520 ms | Status terbaca tanpa berkedip |
| Hasil verifikasi patch | Uji eksploit dan uji fungsi muncul berurutan dengan penanda memeriksa, lalu LULUS atau GAGAL | 180 ms per baris | Menunjukkan dua uji berjalan bertahap |
| Skor di `/progres` | Angka menghitung naik, komponen rumus muncul berurutan | 800 ms | Menjelaskan asal skor |
| Tabel dan leaderboard | Baris muncul berurutan, maksimal 8 baris | 30 ms jeda | Tabel panjang tidak berat |

Animasi khas yang menyatukan konsep produk: di garis waktu `/belajar`, garis memiliki jeda (celah) di antara tahap Serang dan tahap Perbaiki, lalu celah itu menutup saat tahap Verifikasi Patch tercapai. Efek ini menceritakan alur RetazCTF: celah ditemukan, lalu ditutup.

**Dilarang:** parallax, partikel, glow berdenyut, teks mengetik, animasi latar, dan gerak berulang selain status mempersiapkan.

### Cara memasang

Simpan sebagai `public/css/kancil-motion.css` dan `public/js/kancil-motion.js`, lalu muat di layout utama. Tambahkan satu baris kecil di `<head>` agar konten tetap terlihat bila JavaScript mati:

```html
<script>document.documentElement.classList.add('js')</script>
```

Pakai atribut di Blade:

```html
<div class="hero" data-stagger>
  <h1>Laboratorium Virtual Keamanan Siber</h1>
  <p>Satu kalimat penjelasan.</p>
  <a class="btn" href="/daftar">Daftar dengan token <span class="arrow">&rarr;</span></a>
</div>

<section class="timeline" data-reveal>...</section>
<span data-count="125">125</span>
```

### kancil-motion.css

```css
:root {
  --dur-1: 140ms;
  --dur-2: 220ms;
  --dur-3: 520ms;
  --ease-out: cubic-bezier(.2, .7, .2, 1);
  --ease-in-out: cubic-bezier(.65, 0, .35, 1);
}

/* 1. Reveal saat masuk viewport. Konten tetap terlihat bila JS mati. */
.js [data-reveal] {
  opacity: 0;
  transform: translateY(16px);
  transition: opacity var(--dur-3) var(--ease-out), transform var(--dur-3) var(--ease-out);
  transition-delay: calc(var(--i, 0) * 70ms);
}
.js [data-reveal].is-in { opacity: 1; transform: none; }

/* 2. Tautan: garis bawah tumbuh dari kiri */
.link-u {
  background: linear-gradient(currentColor, currentColor) 0 100% / 0 1px no-repeat;
  transition: background-size var(--dur-2) var(--ease-out);
}
.link-u:hover, .link-u:focus-visible { background-size: 100% 1px; }

/* 3. Tombol */
.btn {
  transition: background-color var(--dur-1) var(--ease-out),
              border-color var(--dur-1) var(--ease-out),
              transform var(--dur-1) var(--ease-out);
}
.btn:active { transform: translateY(1px); }
.btn .arrow { display: inline-block; transition: transform var(--dur-2) var(--ease-out); }
.btn:hover .arrow, .btn:focus-visible .arrow { transform: translateX(3px); }

/* 4. Buka-tutup panel tanpa menganimasikan height */
.collapse {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows var(--dur-2) var(--ease-out);
}
.collapse.is-open { grid-template-rows: 1fr; }
.collapse > .inner { min-height: 0; overflow: hidden; }

/* 5. Umpan balik flag */
@keyframes shake {
  0%, 100% { transform: translateX(0); }
  20% { transform: translateX(-4px); }
  40% { transform: translateX(4px); }
  60% { transform: translateX(-3px); }
  80% { transform: translateX(3px); }
}
.is-wrong { animation: shake 320ms var(--ease-in-out); }
.check path { stroke-dasharray: 24; stroke-dashoffset: 24; }
.is-ok .check path { animation: draw 400ms var(--ease-out) forwards; }
@keyframes draw { to { stroke-dashoffset: 0; } }

/* 6. Status bilik */
@keyframes pulse { 50% { opacity: .35; } }
.dot[data-state="provisioning"] { animation: pulse 1.4s ease-in-out infinite; }
.timer { transition: color var(--dur-3) var(--ease-out); }
.timer.is-low { color: var(--kunyit); }

/* 7. Garis waktu: garis tumbuh, titik terisi berurutan */
.js .timeline .line {
  transform: scaleX(0);
  transform-origin: left;
  transition: transform 900ms var(--ease-in-out);
}
.js .timeline.is-in .line { transform: scaleX(1); }
.js .timeline .node {
  opacity: .3;
  transition: opacity var(--dur-2) var(--ease-out);
  transition-delay: calc(var(--i, 0) * 160ms + 200ms);
}
.js .timeline.is-in .node { opacity: 1; }

/* 8. Reduced motion */
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: .01ms !important;
    transition-delay: 0ms !important;
  }
  .js [data-reveal] { opacity: 1; transform: none; }
  .js .timeline .line { transform: none; }
  .js .timeline .node { opacity: 1; }
}
```

### kancil-motion.js

Skrip ini sudah saya periksa sintaksnya, tetapi belum saya jalankan di peramban dengan halaman Anda. Uji dulu di `http://127.0.0.1:8001`.

```js
(() => {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const canObserve = 'IntersectionObserver' in window;

  // Beri indeks stagger pada anak dari [data-stagger]
  document.querySelectorAll('[data-stagger]').forEach((parent) => {
    Array.from(parent.children).forEach((child, i) => {
      child.style.setProperty('--i', String(Math.min(i, 8)));
      child.setAttribute('data-reveal', '');
    });
  });

  // Reveal saat masuk viewport (sekali saja)
  const targets = document.querySelectorAll('[data-reveal]');
  if (reduce || !canObserve) {
    targets.forEach((el) => el.classList.add('is-in'));
  } else {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        io.unobserve(entry.target);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
    targets.forEach((el) => io.observe(el));
  }

  // Hitung naik angka (sekali, saat terlihat). Nilai akhir tetap ada di HTML.
  document.querySelectorAll('[data-count]').forEach((el) => {
    const end = Number(el.dataset.count);
    if (Number.isNaN(end)) return;
    if (reduce || !canObserve) {
      el.textContent = String(end);
      return;
    }
    el.textContent = '0';
    const io = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return;
      io.disconnect();
      const start = performance.now();
      const duration = 800;
      const tick = (now) => {
        const p = Math.min((now - start) / duration, 1);
        el.textContent = String(Math.round(end * (1 - Math.pow(1 - p, 3))));
        if (p < 1) requestAnimationFrame(tick);
      };
      requestAnimationFrame(tick);
    }, { threshold: 0.6 });
    io.observe(el);
  });

  // Umpan balik flag: RetazCTF.feedback(elemen, 'ok' | 'wrong')
  window.RetazCTF = window.RetazCTF || {};
  window.RetazCTF.feedback = (el, state) => {
    el.classList.remove('is-ok', 'is-wrong');
    void el.offsetWidth;
    el.classList.add(state === 'ok' ? 'is-ok' : 'is-wrong');
  };
})();
```

## 7. Temuan substansi sebelum sidang

Bagian ini bukan soal tampilan, tetapi hal-hal yang paling mungkin dipertanyakan penguji. Semua temuan berasal dari isi dua berkas Anda, bukan dari aplikasi yang berjalan.

### Klaim yang tidak bisa dibuktikan

| Klaim di dokumen | Masalah | Ganti dengan |
| --- | --- | --- |
| "100% Terisolasi Sandbox" (landing dan strip metrik) | Tidak ada sandbox yang 100% aman. gVisor memperkecil permukaan serangan, tidak menghilangkannya, dan penguji keamanan pasti menyoalnya | "Terisolasi di sandbox gVisor, tanpa akses internet" |
| "10 Kategori OWASP" | Silabus hanya 6 modul dan metrik di sebelahnya menulis "6+ Tantangan" | Angka nyata dari database, atau hapus |
| Pita logo OWASP, BSSN RI, CSIRT Sektor Pendidikan, Google gVisor, NIST NVD, Kampus Merdeka | Logo lembaga di posisi ini terbaca sebagai kemitraan atau dukungan. Tanpa izin, penguji bisa menilainya menyesatkan, dan logo juga punya aturan pemakaian sendiri | Hapus logo. Di footer tulis teks "Merujuk pada OWASP Top 10 dan NVD" |
| "Feed Intelijen Aktif (CSIRT & BSSN)" | Kecuali data benar-benar ditarik dari sumber itu, ini klaim yang keliru. Fitur ini juga di luar ruang lingkup MVP | Hapus, atau sebut sumber sebenarnya (misalnya NVD) dengan waktu sinkron terakhir |
| "Aksesibilitas Penuh WCAG" dan "Palet Siber Nyaman di Mata" sebagai fitur | Klaim pemasaran tanpa bukti audit di halaman | Hapus dari beranda. Taruh hasil audit di lampiran skripsi |

### Kontras dan WCAG

Saya menghitung ulang kontras dari nilai hex di dokumen Anda dengan rumus WCAG (bukan dari CSS yang berjalan).

| Pasangan | Tertulis di dokumen | Hitungan saya |
| --- | --- | --- |
| Putih terhadap `#020021` | 16,5 : 1 (untuk `#f8fafc`) | 20,5 : 1 (putih murni) |
| `#94a3b8` terhadap `#020021` | 4,8 : 1 | 8,0 : 1 |
| `#00aeff` terhadap `#020021` | 6,8 : 1 | 8,3 : 1 |
| Teks putih pada tombol `#0052ff` | 8,2 : 1 | 5,8 : 1 |

Karena tiga dari empat angka tidak cocok, tampaknya angka itu tidak dihitung dengan alat. Yang paling penting: tombol utama hanya lolos AA (4,5 : 1), bukan AAA (7 : 1) seperti tersirat di tabel. Teks putih di ujung terang gradasi tombol bahkan lebih rendah dari ujung gelapnya, dan solusinya sudah ada di bagian 3 (warna solid `#0046D9`, 7,3 : 1).

Kesalahan label lain:

- **Kriteria 1.4.3 adalah level AA,** bukan AAA. Kontras AAA adalah kriteria 1.4.6 dengan syarat 7 : 1 untuk teks biasa.
- **Kriteria 2.5.5 (Target Size, Enhanced) meminta 44 × 44 px,** bukan 48. Angka 48 berasal dari pedoman Material, bukan WCAG. Kriteria level AA (2.5.8, mulai WCAG 2.2) hanya meminta 24 × 24 px.
- **Status LULUS pada semua baris belum didukung bukti.** Jalankan axe DevTools atau Lighthouse, uji keyboard menyeluruh, dan satu uji dengan pembaca layar (NVDA atau VoiceOver). Alat otomatis hanya menemukan sebagian masalah, jadi hasilnya dilengkapi uji manual.

### Inkonsistensi antar-dokumen

| Hal | Kondisi | Tindakan |
| --- | --- | --- |
| Jumlah halaman | 17 di satu berkas (dengan `/banding`), 16 di berkas lain | Samakan setelah tabel rute dihitung dari `routes/web.php` |
| Palet dan huruf judul | Dua sistem berbeda (bagian 3) | Satu sumber: `globals.css` |
| Menu tamu | Matriks peran menyebut Buletin Siber, Metodologi, dan Placement; header landing menyebut Profil Platform, Belajar, Tantangan, Ruang Tanya, Aturan Main | Samakan dengan header yang sebenarnya |
| Tantangan dan Ruang Tanya untuk tamu | Tamu tidak boleh membukanya, tetapi tautannya ada di header publik | Putuskan perilakunya: arahkan ke `/masuk` dengan tautan kembali, atau tampilkan pratinjau baca-saja |
| Placement quiz | "5 soal", tetapi enam topik disebut | Pilih salah satu: 5 soal dengan 5 topik, atau 6 soal |
| Placement quiz wajib atau tidak | Wajib bagi mahasiswa baru, tetapi heuristik 7 menyebut mahasiswa berpengalaman bisa langsung ke tingkat mahir | Selaraskan dengan rancangan: kuis menentukan tingkat awal |
| Penomoran bagian | Dua bagian berlabel C | Rapikan |
| Tautan `file:///home/...` | Memuat nama pengguna dan jalur lokal komputer Anda | Hapus sebelum dokumen diserahkan |

### Keamanan yang terlihat dari antarmuka

- **Panel simulasi lokal di `/masuk`** adalah jalan masuk tanpa otentikasi. Pastikan ia tidak pernah muncul di produksi: render hanya bila `APP_ENV=local` dan satu flag eksplisit aktif, dan tambahkan uji yang gagal bila panel tampil di lingkungan lain.
- **Tautan bilik `http://127.0.0.1:39102`** (port dinamis). Di produksi, rancangan mensyaratkan proxy bilik sebagai satu-satunya jalur masuk, dengan cek pemilik dan domain lab terpisah. Port langsung membuka bilik bagi siapa pun yang mengetahui port itu dan mengabaikan kontrol IDOR yang diklaim. Ubah tampilan tautan dan halaman `/bilik` (bagian "pemetaan port") agar mengikuti rancangan.
- **Penangguhan 15 menit dengan banding ke dosen atau admin** terlalu berat untuk blokir sebentar. Beri hitung mundur otomatis, dan sediakan banding hanya untuk blokir yang lebih panjang atau berulang. Waspadai juga penguncian akun korban oleh pihak lain: batasi per pasangan IP dan akun, jangan mengunci akun hanya karena percobaan dari luar.
- **Consent riset berada di halaman kuis.** Pisahkan menjadi langkah sendiri, kotak tidak dicentang secara bawaan, dan tulis jelas bahwa menolak tidak mengurangi akses maupun nilai.
- **Leaderboard hanya bisa disembunyikan dosen.** Beri mahasiswa opsi menampilkan alias, supaya privasinya tidak bergantung pada keputusan dosen.

### Aturan skor

- **Poin A bisa dipenuhi dengan teks asal.** Bonus +25 hanya mensyaratkan nomor baris dan esai minimal 20 karakter. Validasi nomor baris terhadap daftar baris rentan di deskriptor tantangan, dan jangan beri poin otomatis untuk esai; esai cukup masuk daftar tinjauan dosen.
- **Tidak jelas apakah +25 dan +50 dijumlahkan.** Dokumen perancangan menetapkan A sebagai 50% dari P dan hanya bila patch lulus. Tentukan satu aturan dan tulis di dokumen, di halaman `/progres`, dan di uji.

### Evaluasi usabilitas

Sembilan heuristik bernilai 5 dari 5 dan satu 4,5, semuanya dinilai oleh pembuatnya. Evaluasi heuristik yang dapat dipertahankan dilakukan oleh beberapa evaluator independen (umumnya 3 sampai 5), dan tiap temuan diberi tingkat keparahan 0 sampai 4. Nilai sempurna tanpa satu pun temuan akan dipertanyakan.

Usulan: tiga evaluator selain pembuat (misalnya dua teman dan satu dosen) mengisi daftar temuan dengan tingkat keparahan, ditambah uji tugas dengan sekitar lima mahasiswa per putaran (rekomendasi umum Nielsen) dan SUS yang sudah ada di rencana evaluasi. Tabel temuan beserta perbaikannya menjadi bukti yang jauh lebih kuat daripada tabel LULUS.

## 8. Menerapkan revisi lewat Antigravity

Tiga prompt berurutan, masing-masing dimulai dengan Implementation Plan yang Anda setujui dulu. Asumsinya proyek Laravel dengan Blade, sesuai jalur di berkas Anda (`apps/web/public/css/globals.css`). Jika jalur Anda berbeda, sesuaikan. Ekspor dokumen ini ke `docs/revisi-ui-ux.md` agar bisa dirujuk dengan `@docs/revisi-ui-ux.md`.

### Langkah 0: ganti aturan desain

Ganti isi `.agents/rules/desain.md` dengan blok di bawah. Bagian teks antarmuka (microcopy) dan aksesibilitas dari versi sebelumnya tetap berlaku; salin ke bawah blok ini.

```text
---
trigger: glob
globs: "*.blade.php, *.css, *.js"
description: "Aturan tampilan dan gerak RetazCTF: biru gelap datar, satu aksen, satu fokus per layar, animasi fungsional."
---
# Desain RetazCTF (revisi)

## Prinsip
- Satu elemen utama per layar. Maksimal 5 blok di halaman publik dan 3 blok di beranda mahasiswa.
- Datar: tanpa gradasi dekoratif, blur, bayangan pendar, glassmorphism, dan neon.
- Satu aksen (--aksen). Hijau hanya untuk status berhasil.

## Warna (gelap / terang)
--kertas #0B1020 / #F6F8FC
--kertas-2 #121A2F / #FFFFFF
--garis #26314D / #D5DCEA
--tinta #EAEFF8 / #0B1020
--tinta-2 #9AA6BF / #4A5672
--aksen #00AEFF / #005EA3
--tombol #0046D9 (teks putih)
--lumut #34D399 / #047857
--kunyit #F59E0B / #92400E
--bata #F87171 / #B91C1C
Periksa kontras dengan skrip, bukan perkiraan.

## Spasi (skala 4 px)
--s-1 4, --s-2 8, --s-3 12, --s-4 16, --s-5 24, --s-6 32, --s-7 48, --s-8 72, --s-9 120.
Padding kartu minimal 24 px. Tinggi baris tabel 48 sampai 56 px. Tinggi tombol 44 sampai 48 px.
Lebar baca maksimal 68ch. Kontainer 1120 px (publik) dan 1280 px (dashboard). Seksi landing minimal 70vh.
Kartu hanya untuk objek yang berdiri sendiri. Tidak ada kartu di dalam kartu. Maksimal dua jenis lencana.

## Huruf
IBM Plex Sans (antarmuka), IBM Plex Mono (kode), Newsreader hanya untuk judul halaman publik.
Bobot judul 600. Hero maksimal 56 px. Font di-host sendiri.

## Gerak
Hanya fungsional: urutan, status, umpan balik. Pakai kancil-motion.css dan kancil-motion.js; jangan menambah pustaka animasi.
Durasi 140 sampai 220 ms untuk umpan balik, 520 ms untuk reveal. Hanya transform, opacity, warna, grid-template-rows.
Satu kali per kunjungan, kecuali denyut status mempersiapkan. Patuhi prefers-reduced-motion. Konten harus terlihat tanpa JavaScript.
Dilarang: parallax, partikel, glow berdenyut, teks mengetik, animasi latar.

## Dilarang
Hero dengan pill badge dan tiga tombol, pita logo lembaga, grid delapan fitur beraikon, strip angka besar,
mockup macOS, banner "Ready to level up?", emoji, dan klaim tanpa bukti ("100% aman", logo lembaga tanpa izin).
```

### Prompt R1: audit dan token

```text
Revisi UI tahap 1: audit dan token. Baca @AGENTS.md, @.agents/rules/desain.md, dan @docs/revisi-ui-ux.md (bagian 3 dan 4). Susun Implementation Plan dulu dan tunggu persetujuan saya.

Tujuan: satu sumber kebenaran token di apps/web/public/css/globals.css, dan tidak ada lagi gradasi, blur, atau pendar.

Kerjakan:
1. Audit dengan Playwright: ukur padding, margin, dan jarak antar-seksi aktual (getComputedStyle) pada /, /beranda, /tantangan/{id}, /dosen, dan /soc di lebar 375, 768, 1366, dan 1440 px. Simpan tabelnya di docs/bukti/audit-spasi.md. Jangan percaya angka di dokumen; ukur.
2. Ganti token warna dan tambah token spasi --s-1 sampai --s-9 sesuai dokumen revisi. Hapus nilai lama yang tidak dipakai (#a3e635, #9fe826, #020021, gradasi tombol).
3. Hapus semua backdrop-filter, radial-gradient, linear-gradient, dan box-shadow pendar dari CSS dan view Blade. Tombol utama warna solid --tombol. Header solid dengan garis bawah 1 px.
4. Terapkan pemetaan huruf: IBM Plex Sans, IBM Plex Mono, Newsreader hanya untuk judul halaman publik. Bobot judul 600, hero maksimal 56 px. Host sendiri file font.
5. Terapkan skala spasi pada komponen: padding kartu minimal 24 px, tinggi baris tabel 48 sampai 56 px, tinggi tombol 44 sampai 48 px, lebar baca 68ch, kontainer 1120 px (publik) dan 1280 px (dashboard).
6. Tulis skrip yang menghitung kontras WCAG semua pasangan token (teks terhadap latar, aksen terhadap latar, teks putih terhadap --tombol). Simpan hasilnya di docs/bukti/kontras.md. Skrip gagal bila teks biasa di bawah 4,5:1 atau teks besar dan komponen UI di bawah 3:1.

Jangan: mengubah markup halaman atau logika backend di tahap ini.

Kriteria selesai:
- Tidak ada backdrop-filter, radial-gradient, atau linear-gradient tersisa di apps/web/resources dan apps/web/public/css (selain berkas gerak di tahap 3).
- docs/bukti/audit-spasi.md dan docs/bukti/kontras.md ada dan lengkap.
- Walkthrough menampilkan tangkapan layar sebelum dan sesudah untuk tiga halaman.
```

### Prompt R2: kurangi isi per layar

```text
Revisi UI tahap 2: struktur halaman. Baca @AGENTS.md, @.agents/rules/desain.md, dan @docs/revisi-ui-ux.md (bagian 4 dan 5). Susun Implementation Plan dulu.

Tujuan: lebih sedikit isi per layar, satu fokus per tahap, dan bilik kerja yang tidak lagi menumpuk.

Kerjakan:
1. Landing (/): dari 10 menjadi 5 blok. (a) hero berisi judul, satu kalimat, satu tombol utama, satu tautan teks; (b) garis waktu 5 tahap bernomor; (c) cuplikan bilik; (d) FAQ dengan details dan summary; (e) ajakan penutup dan footer. Hapus pita logo, grid 8 fitur, strip metrik, bingkai mockup macOS, buletin ancaman, dan banner penutup beraksen. Untuk cuplikan bilik, hasilkan tangkapan layar asli aplikasi dengan Playwright atau gambar diagram arsitektur SVG; jangan membuat mockup palsu.
2. /beranda: tiga blok (Lanjutkan satu tantangan, Tantangan berikutnya tiga baris tabel, Progres satu baris). Hapus banner "Ready to level up?" dan buletin.
3. /tantangan: tabel dengan filter kategori dan tingkat. Kolom: judul, kategori, tingkat, status, poin.
4. /tantangan/{id}: ikuti wireframe di dokumen revisi. Bilah atas berisi judul, stepper empat tahap (Pahami, Serang, Analisis, Perbaiki), status dan timer bilik. Perpanjang dan Hancurkan masuk ke menu. Kolom kiri hanya dua tab (Misi, Pemandu) dengan formulir flag menempel di dasar. Panel kanan menampilkan bilik di tahap 1 dan 2 dan editor kode di tahap 3 dan 4. Tahap terkunci tampil redup beserta alasannya. Di ponsel: satu panel dengan bilah bawah Misi, Pemandu, Bilik.
5. /dosen dan /soc: bagi menjadi tab (dosen: Kelas dan token, Matriks, Sinyal tinjauan, Ekspor; soc: Ringkasan, Lalu lintas, Bilik, Banding).
6. /belajar: silabus sebagai tabel enam baris, bukan enam kartu.
7. Header publik: hanya label teks, tanpa ikon di atas label. Tautan Tantangan dan Ruang Tanya untuk tamu mengarah ke /masuk dengan parameter kembali.

Jangan: menghapus fitur backend atau mengubah rute. Jangan menambah blok baru di luar daftar.

Kriteria selesai:
- Landing memuat tepat 5 seksi; beranda mahasiswa 3 blok.
- Tahap Serang di /tantangan/{id} tampil utuh tanpa menggulir kolom kiri pada 1366 x 768.
- Tangkapan layar tiap halaman di 375, 768, 1366, dan 1440 px tersimpan di docs/bukti/.
```

### Prompt R3: animasi, koreksi klaim, dan pengujian

```text
Revisi UI tahap 3: animasi, koreksi klaim, dan pengujian. Baca @AGENTS.md, @.agents/rules/desain.md, dan @docs/revisi-ui-ux.md (bagian 6 dan 7). Susun Implementation Plan dulu.

Kerjakan:
1. Tambahkan public/css/kancil-motion.css dan public/js/kancil-motion.js persis seperti di bagian 6 dokumen revisi. Jangan menambah efek atau pustaka lain. Muat di layout utama dan tambahkan di <head>: <script>document.documentElement.classList.add('js')</script>.
2. Terapkan atribut data-stagger, data-reveal, dan data-count sesuai inventaris animasi. Hubungkan RetazCTF.feedback ke formulir flag, kelas is-low pada timer bilik di bawah 10 menit, atribut data-state pada titik status bilik, dan hasil verifikasi patch yang muncul berurutan (uji eksploit lalu uji fungsi).
3. Garis waktu 5 tahap di /belajar dengan celah antara tahap Serang dan Perbaiki yang menutup saat tahap Verifikasi Patch tercapai.
4. Koreksi klaim: hapus "100% Terisolasi", logo lembaga, "10 Kategori OWASP", "Feed Intelijen Aktif (CSIRT & BSSN)", dan "Aksesibilitas Penuh WCAG". Angka yang tampil harus berasal dari database atau dihapus.
5. Panel simulasi lokal di /masuk hanya dirender bila APP_ENV=local dan ENABLE_LOCAL_LOGIN=true. Tambahkan uji yang gagal bila panel muncul di lingkungan lain.
6. Tautan bilik di produksi memakai domain lab lewat proxy (konfigurasi LAB_BASE_DOMAIN), bukan 127.0.0.1 dengan port. Format port langsung hanya untuk APP_ENV=local. Ubah teks halaman /bilik yang menyebut pemetaan port.
7. Pindahkan consent riset menjadi langkah tersendiri setelah kuis, kotak tidak dicentang secara bawaan, dengan teks bahwa menolak tidak mengurangi akses atau nilai.
8. Skor: nomor baris pada Analisis Kode divalidasi terhadap daftar baris rentan di deskriptor tantangan, dan esai tidak menambah poin secara otomatis. Perbarui uji skor.
9. Pengujian Playwright: tangkapan layar tiap halaman di 375, 768, 1366, dan 1440 px dalam mode terang dan gelap; ulangi dengan prefers-reduced-motion: reduce. Jalankan @axe-core/playwright pada halaman utama dan gagalkan uji bila ada pelanggaran serious atau critical.

Jangan: menambah pustaka animasi (GSAP, Lottie, dan sejenisnya) atau efek di luar inventaris.

Kriteria selesai:
- Semua uji lulus dan hasil axe tersimpan di docs/bukti/.
- Dengan JavaScript dimatikan, seluruh konten tetap terlihat.
- Dengan prefers-reduced-motion aktif, tidak ada gerak yang berjalan.
```

### Daftar periksa penerimaan

Periksa sendiri setelah tahap 3 selesai; jangan hanya mempercayai ringkasan agen.

| Pemeriksaan | Cara | Lulus bila |
| --- | --- | --- |
| Tidak ada efek terlarang | `grep -rnE "backdrop-filter\|radial-gradient\|linear-gradient" apps/web/resources apps/web/public/css --exclude=kancil-motion.css` | Tidak ada hasil |
| Jumlah blok | Hitung seksi di landing dan beranda | 5 dan 3 |
| Bilik kerja tanpa menggulir | Playwright di 1366 × 768, tahap Serang | Kolom kiri tidak menggulir |
| Kontras | `docs/bukti/kontras.md` | Teks ≥ 4,5 : 1, komponen UI ≥ 3 : 1 |
| Gerak dimatikan | Emulasi `prefers-reduced-motion` di devtools | Tidak ada gerak, konten terlihat |
| Tanpa JavaScript | Matikan JavaScript di devtools | Seluruh konten terlihat |
| Papan ketik | Tekan Tab dari awal halaman | Cincin fokus terlihat, urutan wajar |
| Klaim | `grep -rniE "100%\|BSSN\|CSIRT" apps/web/resources` | Tidak ada klaim tanpa sumber |
| Login simulasi | Jalankan dengan `APP_ENV=production` | Panel tidak muncul, uji lulus |
| Tautan bilik | Jalankan dengan `APP_ENV=production` | Memakai domain lab, bukan port |
| Skor | Kirim baris acak dan esai asal | Poin A tidak bertambah |
| Lighthouse | Jalankan di halaman utama, catat skor | Target internal: Performance ≥ 90, Accessibility ≥ 95 |

Setelah itu, kirimkan tangkapan layar tiap halaman agar saya bisa mencocokkan temuan dengan tampilan yang sebenarnya, termasuk apakah "rapat dan menumpuk" yang Anda rasakan sudah hilang.
