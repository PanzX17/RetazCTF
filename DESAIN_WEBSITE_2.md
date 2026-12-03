# DESAIN_WEBSITE_2.md: Gaya "Forest Glass" + animasi, untuk diterapkan di website lain

File ini berdiri sendiri. Salin ke folder proyek website kedua, lalu suruh AI membacanya.
Kode di bagian Lampiran disalin langsung dari dashboard yang sudah jalan, jadi AI tidak perlu menebak warna, ukuran, atau timing.

Cara pakai:

1. Taruh file ini di root proyek website kedua.
2. Salin prompt di bagian 1, isi bagian `[...]`.
3. Minta AI mengerjakan per tahap (urutan di bagian 8), cek hasil tiap tahap sebelum lanjut.

---

## 1. Prompt siap tempel

```text
Baca DESAIN_WEBSITE_2.md sampai selesai (termasuk semua Lampiran) sebelum mengubah apa pun.

Tugas: ubah TAMPILAN website ini ([NAMA WEBSITE], stack: [mis. Laravel Blade / React / Next / HTML biasa])
supaya sangat mirip dengan desain "Forest Glass" di file tersebut, termasuk halaman login,
animasi intro, animasi welcome setelah login, sidebar kaca, dan dashboard.

ATURAN PALING PENTING
1. Yang ditiru HANYA desain dan animasi. Fitur, rute, database, API, logika bisnis, validasi,
   dan hak akses website ini TIDAK boleh diubah, ditambah, atau dihapus.
2. Sebelum menulis kode, inventarisasi fitur yang SUDAH ADA di website ini, lalu buat tabel pemetaan:
   fitur lama -> menu sidebar / kartu statistik / grafik / tabel / form di desain baru.
   Tunjukkan tabel itu ke saya dan tunggu persetujuan.
3. Jangan membuat menu, angka, grafik, atau data contoh untuk fitur yang tidak ada. Kalau sebuah
   komponen desain (mis. grafik) tidak punya data nyata, hilangkan komponennya.
4. Jangan menyalin nama, teks, atau logo "jagain.id". Pakai nama dan logo website ini.
5. Pertahankan name/id/atribut form, token CSRF, dan hook JavaScript yang sudah dipakai fitur lama.
6. Salin nilai CSS dan timing animasi dari Lampiran apa adanya. Ubah hanya yang perlu untuk
   menyesuaikan stack.
7. Kerjakan bertahap sesuai urutan di bagian 8. Setelah tiap tahap, jalankan test/build yang ada
   dan laporkan apa yang sudah dan belum diverifikasi.
```

---

## 2. Karakter desain

| Aspek | Nilai |
| :--- | :--- |
| Suasana | Tenang, hutan teduh: hijau tua + mint, glow peach hangat |
| Kedalaman | Latar gradasi, kartu bersih di atasnya, sidebar kaca melayang |
| Efek kaca/glow | Hanya di latar, sidebar, intro, dan halaman login. Kartu dashboard, tabel, form tetap bersih |
| Bentuk | Kartu radius 20px, sidebar 24px, item menu 14px |
| Font | Dashboard: Fira Sans + Fira Code. Halaman login: Inter |
| Ikon | Lucide, stroke 1.75 |
| Larangan | Emoji, titik berdenyut, badge hiasan, angka palsu, teks di bawah 13px (kecuali teks intro 12px, label seksi sidebar 11px) |

Warna utama: `--green #0b2f2a`, `--green2 #14594d`, `--mint #a8f0dc`, `--accent #e8553a` (hanya titik/badge peringatan), `--danger #ef4444`. Nilai lengkap light/dark ada di Lampiran A.

---

## 3. Alur animasi

### A. Login

| Waktu | Kejadian |
| :--- | :--- |
| 0 s | Latar radial hijau gelap sudah ada sejak HTML pertama (tanpa kilatan putih) |
| 0 – 0,9 s | Garis perisai logo tergambar (`stroke-dashoffset 100 → 0`) |
| 0,5 s | Nama brand naik + muncul |
| 0,75 / 0,85 s | Dua garis miring muncul dan berubah warna |
| 1,0 s | Kartu kaca naik 18px + muncul (0,7 s) |
| 1,25 s + 70ms per item | Isi kartu muncul bergantian (`--i`) |
| Gagal login | Kartu bergetar sekali (500ms), fokus ke kolom yang salah |
| Submit | Spinner di tombol, penanda `sessionStorage['baru-login']` disimpan |

### B. Setelah login: logo, lalu layar "terbuka" dari tengah

| Waktu | Kejadian |
| :--- | :--- |
| 0 s | Layar penuh hijau gelap. Logo besar (120–180px) membesar `.8 → 1.04 → 1` dengan glow mint (0,8 s) |
| 0,45 s | "Selamat datang, [nama]" naik + muncul |
| 0,6 s | Tombol "Lewati" muncul di kanan bawah (opsional, lihat markup) |
| min. 1,4 s | Menunggu data dashboard pertama (paling lama 6 s) |
| +0 | Logo dan teks fade out (0,4 s) |
| +0,3 s | **Dashboard terbuka**: `clip-path: circle(0 at 50vw 50vh) → circle(150vmax at 50vw 50vh)`, 1,2 s, `cubic-bezier(.65,0,.35,1)` |
| bersamaan | Sidebar geser dari kiri (delay 0,45 s), kartu naik bergantian (0,7 s + 60ms per kartu) |
| +0,15 s | Angka statistik dihitung naik dari 0 |

### C. Intro biasa (kunjungan pertama per sesi, bukan setelah login)

| Waktu | Kejadian |
| :--- | :--- |
| 0 s | Latar gelap + 14 partikel mint melayang naik |
| 0,2 s | Logo 54px muncul |
| 0,8 s | Teks "Menyiapkan [NAMA]" |
| 0,9 – 2,2 s | Progress bar 120px terisi |
| 2,5 s | Isi intro fade out |
| 2,9 s | Dashboard terbuka dengan lingkaran dari **pojok kiri atas** (1,3 s) |

Aturan: klik/Esc/Enter/Spasi melewati; `prefers-reduced-motion` mematikan gerak (hanya fade 200ms); dashboard di belakang intro diberi `inert`; putar ulang dengan `?intro=1` atau `appReplayIntro()` di console.

### Cara kerja efek "terbuka"

Overlay intro diam di `z-index: 60`. Dashboard (`#app`) dinaikkan ke `z-index: 70`, diberi latar sendiri, lalu dipotong dengan `clip-path: circle()` yang membesar. Yang terlihat di luar lingkaran adalah overlay, di dalam lingkaran dashboard. Setelah selesai overlay dihapus dan kelas animasi dilepas.

Syarat: `#app` harus punya latar solid selama animasi, kalau tidak intro tembus terlihat.

---

## 4. Tata letak dashboard

```text
┌──────────────┬──────────────────────────────────────────┐
│ (logo) Nama  │  Judul halaman                 [info]    │
│ [Cari Ctrl K]│  deskripsi singkat                       │
│ UTAMA        │  [stat] [stat] [stat] [stat]             │
│  Dashboard   │  [ grafik utama (2/3)   ] [ rincian 1/3] │
│  [fitur] (n) │  [ tabel aktivitas terbaru, lebar penuh ]│
│ WORKSPACE    │                                          │
│  [grup]  v   │                                          │
│   ├─ sub     │                                          │
│   └─ sub  >  │                                          │
│ Mode malam o │                                          │
│ (AB) Nama    │                                          │
└──────────────┴──────────────────────────────────────────┘
```

| Bagian | Kelas / ukuran |
| :--- | :--- |
| Sidebar | 268px terbuka, 72px ciut, jarak 12px dari tepi |
| Konten | `max-w-7xl mx-auto px-4 py-6 lg:px-10 lg:py-10` |
| Header halaman | `h2` 20px + deskripsi 14px redup, margin bawah 24px |
| Kartu statistik | `grid gap-4 sm:grid-cols-2 xl:grid-cols-4`, `.card .card-lift p-5`, `.stat-label`, `.stat-value` |
| Grafik + rincian | `grid gap-6 xl:grid-cols-3`, grafik `xl:col-span-2`, tinggi `h-64` |
| Rincian per kategori | daftar nama + jumlah + bar `h-2 rounded-full bg-track` |
| Tabel | `.card > .card-header + .overflow-x-auto > table.data-table` |
| Halaman form + hasil | `grid gap-6 xl:grid-cols-5` (form 3, hasil 2) |
| Mobile `<640px` | Sidebar jadi rail 72px melayang, dibuka di atas backdrop |

`.card-lift` hanya untuk kartu tampilan, tidak untuk kartu berisi form atau tabel.

Grafik (Chart.js): bar bertumpuk, `borderRadius: 3`, `maxBarThickness: 36`, legend bawah kotak 12px, tanpa grid sumbu X, font 13px. Warna diambil dari token `--danger`, `--ok-bar`, `--grid` dan diperbarui saat tema berganti.

---

## 5. Pemetaan fitur (isi di proyek kedua)

| Slot desain | Di website asal | Di website baru |
| :--- | :--- | :--- |
| Menu UTAMA | Dashboard, Inspeksi trafik, Log forensik | [2–4 fitur yang paling sering dipakai] |
| Menu WORKSPACE | Grup lipat berisi sub-menu, Pengguna & akses | [fitur pengaturan / pengelolaan] |
| Badge angka di menu | Jumlah blokir 24 jam | [angka nyata yang butuh perhatian, atau hilangkan] |
| Titik peringatan | Model AI tidak aktif | [status layanan nyata, atau hilangkan] |
| 4 kartu statistik | Total, diblokir, diizinkan, rasio | [4 angka dari database] |
| Grafik 7 hari | Diblokir vs diizinkan | [data harian yang ada] |
| Rincian kategori | Jenis serangan | [kategori yang ada] |
| Tabel terbaru | Kejadian terbaru | [aktivitas / transaksi terbaru] |
| Popover akun | Peran, status layanan, keluar | [peran, keluar] |

---

## 6. Markup

Ganti `[NAMA]`, menu, dan angka dengan milik website baru. Nama kelas, id, dan atribut `data-*` harus sama karena dipakai CSS dan JS.

### Logo

Boleh ganti bentuknya dengan logo website baru, asalkan path utama tetap berkelas `jl-shield` dengan `pathLength="100"` (supaya bisa "digambar"), dan dua aksennya `jl-s1`, `jl-s2`.

```html
<svg class="jl [kelas tambahan]" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
  <path class="jl-shield" d="M50 6 L88 20 V50 C88 74 72 88 50 96 C28 88 12 74 12 50 V20 Z" pathLength="100" fill="none" stroke="#ffffff" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>
    <line class="jl-s1" x1="40" y1="66" x2="48" y2="34" stroke="#a8f0dc" stroke-width="8" stroke-linecap="round"/>
    <line class="jl-s2" x1="56" y1="66" x2="64" y2="34" stroke="#e8553a" stroke-width="8" stroke-linecap="round"/>
</svg>
```

### `<head>` dashboard (wajib, sebelum CSS/JS)

```html
<script>
(function () {
  var html = document.documentElement;
  try {
    var t = localStorage.getItem('app-theme');
    var dark = t ? t === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;
    html.classList.toggle('dark', dark);
  } catch (e) {}

  var small = matchMedia('(max-width: 639.98px)').matches;
  var saved = null;
  try { saved = localStorage.getItem('app-sidebar'); } catch (e) {}
  html.dataset.sidebar = small || saved === 'collapsed' ? 'collapsed' : 'expanded';

  try {
    var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var forced = /[?&]intro=1\b/.test(location.search);
    var fresh = false;
    var flag = sessionStorage.getItem('baru-login'); // diset halaman login, dipakai sekali
    if (flag !== null) {
      sessionStorage.removeItem('baru-login');
      fresh = Date.now() - Number(flag) < 15000;
    }
    if (fresh) {
      sessionStorage.setItem('app-intro-seen', '1'); // welcome menggantikan intro biasa
      if (reduced) html.classList.add('welcome-fade');
      else html.classList.add('intro-on', 'welcome-on');
    } else if (!reduced && (forced || !sessionStorage.getItem('app-intro-seen'))) {
      html.classList.add('intro-on');
    }
  } catch (e) {}
})();
</script>
<style>
  html.intro-on { background: #030908; }
  html.intro-on #intro { position: fixed; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center;
    background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; }
</style>
```

### Intro / welcome

```html
<div id="intro" role="status" aria-label="Menyiapkan [NAMA]">
  <div class="intro-stage">
    <div class="intro-particles" aria-hidden="true"></div>
    <!-- LOGO di sini, class="jl intro-logo" -->
    <p class="intro-text">Menyiapkan [NAMA]</p>
    <p class="welcome-text" id="welcome-text" data-name="[nama pengguna dari server]"></p>
    <div class="intro-bar" aria-hidden="true"><span></span></div>
  </div>
  <!-- opsional: klik di mana pun pada overlay sudah melewati, tombol ini membuatnya terlihat -->
  <button type="button" class="welcome-skip">Lewati</button>
</div>
```

### Shell + sidebar

```html
<div id="app" class="min-h-screen sm:flex" data-default-view="overview">
  <div class="sb-shell">
    <aside id="sidebar" class="sb" aria-label="Navigasi utama">
      <button type="button" id="sb-collapse" class="sb-collapse" aria-controls="sidebar" aria-expanded="true" aria-label="Ciutkan sidebar">
        <i data-lucide="chevron-left" aria-hidden="true"></i>
      </button>

      <div class="sb-brand">
        <span class="sb-logo" aria-hidden="true"><!-- ikon logo --></span>
        <span class="sb-hide min-w-0">
          <span class="block truncate text-[15px] font-semibold leading-tight text-white">[NAMA]</span>
          <span class="block truncate text-[13px] leading-tight text-white/75">[tagline]</span>
        </span>
      </div>

      <div class="sb-search sb-hide" role="search">
        <i data-lucide="search" aria-hidden="true"></i>
        <label for="sb-search-input" class="sr-only">Cari menu</label>
        <input id="sb-search-input" type="search" placeholder="Cari menu" autocomplete="off">
        <kbd data-shortcut-label aria-hidden="true">Ctrl K</kbd>
      </div>

      <nav class="sb-nav" aria-label="Menu">
        <p class="sb-section"><span class="sb-hide">Utama</span></p>
        <ul class="space-y-1">
          <li>
            <a href="#overview" class="sb-item" data-nav="overview" data-tip="Dashboard" data-search="dashboard">
              <span class="sb-icon"><i data-lucide="layout-dashboard" aria-hidden="true"></i></span>
              <span class="sb-label sb-hide">Dashboard</span>
            </a>
          </li>
        </ul>

        <p class="sb-section"><span class="sb-hide">Workspace</span></p>
        <ul class="space-y-1">
          <li data-nav-group="settings">
            <button type="button" class="sb-item sb-group-btn" aria-expanded="true" aria-controls="nav-group-settings" data-tip="[Grup]" data-search="[grup]">
              <span class="sb-icon"><i data-lucide="globe" aria-hidden="true"></i></span>
              <span class="sb-label sb-hide">[Grup]</span>
              <i data-lucide="chevron-down" class="sb-chevron sb-hide" aria-hidden="true"></i>
            </button>
            <ul id="nav-group-settings" class="sb-sublist sb-hide">
              <li>
                <a href="#sub-a" class="sb-sublink" data-nav="sub-a" data-search="[sub menu]">
                  <span class="sb-sublabel">[Sub menu]</span>
                  <i data-lucide="chevron-right" class="sb-subarrow" aria-hidden="true"></i>
                </a>
              </li>
            </ul>
          </li>
        </ul>
        <p id="sb-search-empty" class="sb-subempty sb-hide" hidden>Tidak ada menu yang cocok.</p>
      </nav>

      <div class="sb-footer">
        <button type="button" class="sb-item sb-switch" data-theme-switch role="switch" aria-checked="false" data-tip="Mode malam">
          <span class="sb-icon"><i data-theme-icon data-lucide="moon" aria-hidden="true"></i></span>
          <span class="sb-label sb-hide">Mode malam</span>
          <span class="sb-track sb-hide" aria-hidden="true"><span></span></span>
        </button>
        <div class="relative">
          <button type="button" id="account-toggle" class="sb-profile" aria-expanded="false" aria-controls="account-popover" data-tip="[nama]">
            <span class="sb-avatar" aria-hidden="true">AB<span class="sb-online bg-emerald-500"></span></span>
            <span class="sb-hide min-w-0 flex-1 text-left">
              <span class="block truncate text-sm font-medium text-white">[nama]</span>
              <span class="block truncate text-[13px] text-white/90">[email]</span>
            </span>
            <span class="sr-only">Menu akun</span>
          </button>
          <div id="account-popover" class="account-popover" hidden>
            <!-- form logout milik website ini, tombol berkelas popover-item -->
          </div>
        </div>
      </div>
    </aside>
  </div>
  <div id="sidebar-backdrop" class="sb-backdrop" hidden></div>

  <div class="app-main min-w-0 flex-1">
    <main class="mx-auto max-w-7xl px-4 py-6 lg:px-10 lg:py-10">
      <section data-view="overview" data-title="Ringkasan" hidden>
        <!-- header halaman, 4 kartu .card .card-lift, grafik, tabel (lihat bagian 4).
             Elemen angka diberi data-stat="..." -->
      </section>
    </main>
  </div>
</div>
<div id="sb-tip" class="sb-tip" role="tooltip" hidden></div>
```

### Login

```html
<body class="au-body">
<main class="au">
  <div class="au-wrap">
    <div class="au-brand">
      <!-- LOGO, class="jl au-logo" -->
      <span class="au-brand-name">[NAMA]</span>
    </div>
    <div class="au-card" id="au-card">
      <h1 class="au-title au-i" style="--i:0">Masuk</h1>
      <p class="au-lead au-i" style="--i:1">[kalimat pengantar]</p>
      <form id="login-form" class="au-form" method="POST" action="[rute login lama]" novalidate>
        <!-- token CSRF -->
        <div class="au-i" style="--i:2">
          <label for="email" class="au-label">Email</label>
          <input id="email" name="email" type="email" class="au-input" autocomplete="username" required autofocus>
        </div>
        <div class="au-i" style="--i:3">
          <label for="password" class="au-label">Kata sandi</label>
          <div class="au-pw">
            <input id="password" name="password" type="password" class="au-input" autocomplete="current-password" required>
            <button type="button" class="au-eye" data-toggle-password aria-label="Tampilkan kata sandi" aria-pressed="false">
              <i data-lucide="eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <!-- jika gagal: <div role="alert" id="au-error" class="au-alert" data-auth-error="email">pesan</div> -->
        <label class="au-remember au-i" style="--i:4"><input type="checkbox" name="remember"> Ingat saya di perangkat ini</label>
        <button type="submit" id="au-submit" class="au-submit au-i" style="--i:5" aria-busy="false">
          <span class="au-spin" aria-hidden="true"></span><span>Masuk</span>
        </button>
      </form>
    </div>
  </div>
</main>
</body>
```

Salin juga blok `<style>` kritis ini ke `<head>` halaman login:

```html
<style>
  html { background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; background-attachment: fixed; color-scheme: dark; }
  body.au-body { margin: 0; background: transparent; }
  .au-card, .au-brand-name { opacity: 0; }
  @media (prefers-reduced-motion: reduce) { .au-card, .au-brand-name { opacity: 1; } }
</style>
```

---

## 7. Penyesuaian stack

- Lampiran A memakai **Tailwind v4** (`@apply`, `@theme`). Install: `tailwindcss @fontsource/fira-sans @fontsource/fira-code @fontsource/inter lucide chart.js`. Sesuaikan baris `@source` dengan folder proyek.
- Tanpa Tailwind: bagian "Glass sidebar" dan "Intro" sudah CSS biasa; hanya `@layer base/components` yang perlu ditulis ulang.
- Tailwind v3: pindahkan `@theme` ke `tailwind.config.js`.
- React/Next/Vue: markup jadi komponen; logika intro dijalankan sekali di effect/mounted; skrip `<head>` tetap harus inline di HTML supaya tidak ada kilatan. Router hash di Lampiran B diganti router bawaan.
- CSS login (`auth.css`) dimuat **hanya** di halaman login.

---

## 8. Urutan pengerjaan

1. Token warna, font, komponen dasar (Lampiran A).
2. Shell + sidebar kaca + mode malam.
3. Halaman dashboard dengan data nyata.
4. Halaman fitur lain: bungkus dengan `.card`, `.btn-*`, `.input`, `.data-table`.
5. Halaman login (Lampiran C dan D).
6. Intro, welcome, dan efek terbuka.
7. Uji: mobile 375px, mode malam, keyboard saja, `prefers-reduced-motion`, refresh setelah login (welcome tidak boleh berulang), password salah.

---

## Lampiran A: CSS dashboard (sidebar, komponen, intro, efek terbuka)

```css
@import 'tailwindcss';
@import '@fontsource/fira-sans/400.css';
@import '@fontsource/fira-sans/500.css';
@import '@fontsource/fira-sans/600.css';
@import '@fontsource/fira-code/400.css';
@import '@fontsource/fira-code/500.css';

@source '../**/*.blade.php';
@source '../**/*.js';

@custom-variant dark (&:where(.dark, .dark *));

@theme {
    --font-sans: 'Fira Sans', ui-sans-serif, system-ui, sans-serif;
    --font-mono: 'Fira Code', ui-monospace, 'Cascadia Code', monospace;

    /*
     * Neutral scale. Every view uses `slate-*`; remapping it here gives the whole app the
     * green-tinted neutrals of the Forest palette without touching markup.
     * Light mode only uses the light end for surfaces, dark mode only the dark end.
     */
    --color-slate-50: var(--n-50);
    --color-slate-100: var(--n-100);
    --color-slate-200: var(--n-200);
    --color-slate-300: var(--n-300);
    --color-slate-400: var(--n-400);
    --color-slate-500: var(--n-500);
    --color-slate-600: var(--n-600);
    --color-slate-700: var(--n-700);
    --color-slate-800: var(--n-800);
    --color-slate-900: var(--n-900);
    --color-slate-950: var(--n-950);

    /* `blue-*` (primary buttons, links, info badges) becomes the brand green. */
    --color-blue-50: #E7F5F0;
    --color-blue-100: #CDEBE0;
    --color-blue-200: #A8F0DC;
    --color-blue-300: #7FD9BF;
    --color-blue-400: #8BE3CA;
    --color-blue-500: #2A9A7C;
    --color-blue-600: #1B7A63;
    --color-blue-700: #14594D;
    --color-blue-800: #0B2F2A;
    --color-blue-900: #0A2622;
    --color-blue-950: #061714;

    /* Status tokens (values per mode in :root / .dark): text-ok, bg-ok-soft, border-danger-line, ... */
    --color-ok: var(--ok);
    --color-ok-soft: var(--ok-soft);
    --color-ok-line: var(--ok-line);
    --color-danger: var(--danger);
    --color-danger-text: var(--danger-text);
    --color-danger-soft: var(--danger-soft);
    --color-danger-line: var(--danger-line);
    --color-track: var(--track);
}

/* Forest palette (same tokens as the landing page) */
:root {
    --green: #0b2f2a;   /* sidebar, text on light buttons */
    --green2: #14594d;  /* primary button, small icons/labels, "allowed" text (light) */
    --mint: #a8f0dc;    /* focus ring, avatar, highlight icons, "allowed" text (dark) */
    --accent: #e8553a;  /* warning dot, active switch, warm glow */
    --danger: #ef4444;  /* blocked, count badge, danger marks */

    /* Neutral scale behind `slate-*`. */
    --n-50: #F3F8F5;
    --n-100: #EAF1ED;
    --n-200: #DBE5E0;
    --n-300: #C2D0C9;
    --n-400: #91A39B;
    --n-500: #6A7B74;
    --n-600: #647570;  /* muted text. Spec #6c7c76 is 4.4:1 on white; nearest tone that reaches 4.5:1 (4.9:1) */
    --n-700: #3C4A44;
    --n-800: #2B3732;
    --n-900: #16231e;  /* primary text */
    --n-950: #0A1613;

    --page-bg: linear-gradient(180deg, #e9f6ef 0%, #f3f1ea 55%, #f8e9de 100%);
    --card-bg: #ffffff;
    --card-border: rgb(20 60 45 / 0.07);
    --card-shadow: 0 10px 30px rgb(20 60 45 / 0.08);
    --card-shadow-hover: 0 16px 36px rgb(20 60 45 / 0.13);
    --grid: rgb(20 60 45 / 0.1);
    --track: #e6efe9;

    --ok: var(--green2);
    --ok-soft: #e3f6ee;
    --ok-line: rgb(20 89 77 / 0.2);
    --ok-bar: #a9dccb;
    /* --danger itself is 3.8:1 on white: fine for bars, dots and the large stat, too light for small text. */
    --danger-text: #b42318;
    --danger-soft: #fdeae6;
    --danger-line: rgb(239 68 68 / 0.28);

    --sb-tint: rgb(11 47 42 / 0.88);
    --focus: var(--green2); /* mint on a light page is ~1.3:1, below the 3:1 a focus ring needs */
}

.dark {
    --n-50: #F1F7F4;
    --n-100: #eaf6f1;  /* primary text */
    --n-200: #CCDBD5;
    --n-300: #A9BEB6;
    --n-400: rgb(234 246 241 / 0.72);  /* muted text. Spec .62 drops to ~4:1 on cards under the bright top of the gradient */
    --n-500: #687E76;
    --n-600: #4A5F57;
    --n-700: #2F433D;
    --n-800: rgb(255 255 255 / 0.14);  /* borders */
    --n-900: #10221E;  /* solid surfaces: popover, dialog */
    --n-950: #08130F;

    --page-bg: radial-gradient(circle at 50% 0%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%);
    --card-bg: rgb(255 255 255 / 0.06);
    --card-border: rgb(255 255 255 / 0.14);
    --card-shadow: 0 10px 30px rgb(0 0 0 / 0.25);
    --card-shadow-hover: 0 16px 36px rgb(0 0 0 / 0.35);
    --grid: rgb(255 255 255 / 0.1);
    --track: rgb(255 255 255 / 0.1);

    --ok: var(--mint);
    --ok-soft: rgb(168 240 220 / 0.14);
    --ok-line: rgb(168 240 220 / 0.3);
    --ok-bar: rgb(168 240 220 / 0.35);
    --danger-text: #fca5a5;
    --danger-soft: rgb(239 68 68 / 0.16);
    --danger-line: rgb(239 68 68 / 0.4);

    --focus: var(--mint);
}

@layer base {
    html { color-scheme: light; -webkit-text-size-adjust: 100%; }
    html.dark { color-scheme: dark; }
    body {
        @apply text-slate-900 dark:text-slate-100 font-sans text-[15px] leading-normal antialiased;
        background: var(--page-bg) fixed;
        background-color: var(--n-50);
    }
    h1, h2, h3 { @apply text-slate-900 dark:text-slate-100 font-semibold; text-wrap: balance; }
    /* no ligatures: '->' must not render as an arrow in copy-paste code */
    code, pre, kbd { @apply font-mono; font-variant-ligatures: none; font-feature-settings: 'liga' 0, 'calt' 0; }
    :focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
    [hidden] { display: none !important; }
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { transition-duration: 0ms !important; animation-duration: 0ms !important; }
    }
}

@layer components {
    .card {
        @apply min-w-0 border rounded-[20px];
        border-color: var(--card-border);
        background-color: var(--card-bg);
        box-shadow: var(--card-shadow);
    }
    /* Only display cards lift; cards holding forms or tables stay put so click targets don't move. */
    .card-lift { transition: transform .25s cubic-bezier(.22,.8,.24,1), box-shadow .25s ease; }
    .card-lift:hover { transform: translateY(-5px); box-shadow: var(--card-shadow-hover); }
    .card-header { @apply flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-200 dark:border-slate-800; }
    .card-title { @apply text-base font-semibold text-slate-900 dark:text-slate-100; }
    .card-body { @apply p-5; }

    .btn {
        @apply inline-flex items-center justify-center gap-2 min-h-10 px-4 rounded-lg text-sm font-medium
               border transition-colors duration-150 cursor-pointer select-none
               disabled:opacity-60 disabled:cursor-not-allowed;
    }
    .btn svg { @apply size-4 shrink-0; }
    .btn-primary { @apply bg-blue-700 border-blue-700 text-white hover:bg-blue-800 hover:border-blue-800 dark:bg-blue-600 dark:border-blue-600 dark:hover:bg-blue-500 dark:hover:border-blue-500; }
    .btn-secondary { @apply bg-white border-slate-300 text-slate-800 hover:bg-slate-100 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-100 dark:hover:bg-slate-700; }
    .btn-danger { @apply bg-white border-danger-line text-danger-text hover:bg-danger-soft dark:bg-danger-soft dark:hover:bg-danger/25; }
    .btn-ghost { @apply bg-transparent border-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800; }
    .btn-sm { @apply min-h-9 px-3 text-sm; }

    .field-label { @apply block text-sm font-medium text-slate-800 dark:text-slate-200 mb-1.5; }
    .field-hint { @apply mt-1.5 text-sm text-slate-600 dark:text-slate-400; }
    .input {
        @apply block w-full min-h-10 px-3 py-2 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-slate-100 text-sm
               placeholder:text-slate-500 dark:placeholder:text-slate-400 transition-colors
               focus:outline-none focus:border-blue-700 dark:focus:border-blue-400 focus:ring-2 focus:ring-blue-700/20 dark:focus:ring-blue-400/20;
    }
    .input-mono { @apply font-mono text-[13px]; }
    .field-error { @apply mt-1.5 text-sm text-danger-text; }

    .badge { @apply inline-flex items-center gap-1 px-2 py-0.5 rounded text-[13px] font-medium whitespace-nowrap border; }
    .badge-blocked { @apply bg-danger-soft text-danger-text border-danger-line; }
    .badge-allowed { @apply bg-ok-soft text-ok border-ok-line; }
    .badge-neutral { @apply bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700; }
    .badge-warn { @apply bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/80 dark:text-amber-200 dark:border-amber-800; }
    .badge-info { @apply bg-blue-50 text-blue-800 border-blue-200 dark:bg-blue-950/80 dark:text-blue-200 dark:border-blue-800; }

    .data-table { @apply w-full text-sm text-left; }
    .data-table th { @apply px-4 py-2.5 font-medium text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-800 whitespace-nowrap; }
    .data-table td { @apply px-4 py-3 border-b border-slate-100 dark:border-slate-800/80 align-top; }
    .data-table tbody tr:last-child td { @apply border-b-0; }
    /* keep .sr-only (position:absolute) labels inside the horizontal scroll container */
    .data-table th, .data-table td { position: relative; }

    .account-popover {
        @apply absolute bottom-full left-0 right-0 z-50 mb-2 rounded-xl border border-slate-200 dark:border-slate-800
               bg-white dark:bg-slate-900 p-1.5 shadow-lg text-left;
        min-width: 232px;
    }
    .popover-item {
        @apply flex w-full items-center gap-2.5 min-h-9 rounded-lg px-2.5 text-sm text-slate-800 dark:text-slate-200 cursor-pointer transition-colors
               hover:bg-slate-100 dark:hover:bg-slate-800;
    }
    .popover-item svg { @apply size-4 shrink-0 text-slate-500 dark:text-slate-400; }

    .segmented { @apply inline-flex p-1 rounded-lg bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700; }
    .segmented button { @apply min-h-9 px-3.5 rounded-md text-sm font-medium text-slate-700 dark:text-slate-300 cursor-pointer transition-colors; }
    .segmented button[aria-selected='true'] { @apply bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 shadow-sm; }

    .code-block { @apply bg-slate-900 dark:bg-slate-950 dark:border dark:border-slate-800 text-slate-100 rounded-lg p-4 font-mono text-[13px] leading-relaxed overflow-x-auto; }

    .chip { @apply inline-flex items-center min-h-9 px-3 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm text-slate-800 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 cursor-pointer transition-colors; }

    .stat-label { @apply text-sm text-slate-600 dark:text-slate-400; }
    .stat-value { @apply mt-1 text-3xl font-semibold tabular-nums text-slate-900 dark:text-slate-100; }
}

/* ═════════════════════════════ Glass sidebar ═════════════════════════════ */

#app { position: relative; }

.sb-shell {
    --sb-w: 268px;
    position: sticky; top: 0; z-index: 40;
    height: 100vh; height: 100dvh;
    flex-shrink: 0;
    width: calc(var(--sb-w) + 24px);
    padding: 12px;
    transition: width .35s cubic-bezier(.4,0,.2,1);
}
html[data-sidebar='collapsed'] .sb-shell { --sb-w: 72px; }

.sb {
    position: relative;
    display: flex; flex-direction: column;
    height: 100%;
    border-radius: 24px;
    background: var(--sb-tint);
    border: 1px solid rgb(255 255 255 / 0.22);
    -webkit-backdrop-filter: blur(22px) saturate(150%);
    backdrop-filter: blur(22px) saturate(150%);
    box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.28), 0 18px 40px -18px rgb(11 47 42 / 0.45), 0 2px 6px rgb(11 47 42 / 0.12);
    color: #fff;
    isolation: isolate;
}
/* warm glow over the bottom 38% */
.sb::before {
    content: '';
    position: absolute; inset: auto 0 0 0; height: 38%;
    border-radius: 0 0 23px 23px;
    background: linear-gradient(to bottom, transparent, rgb(232 140 80 / 0.4));
    pointer-events: none;
    z-index: -1;
}
.sb :focus-visible { outline: 2px solid var(--mint); outline-offset: 2px; }

.sb-collapse {
    position: absolute; top: 30px; right: -14px; z-index: 2;
    display: grid; place-items: center;
    width: 28px; height: 28px; border-radius: 9999px;
    background: #fff; color: var(--green);
    border: 1px solid rgb(11 47 42 / 0.12);
    box-shadow: 0 2px 8px rgb(11 47 42 / 0.25);
    cursor: pointer;
}
.sb-collapse::after { content: ''; position: absolute; inset: -8px; } /* 44px hit area */
.sb-collapse svg { width: 16px; height: 16px; transition: transform .35s cubic-bezier(.4,0,.2,1); }
html[data-sidebar='collapsed'] .sb-collapse svg { transform: rotate(180deg); }
.sb-collapse:focus-visible { outline: 2px solid var(--green2); outline-offset: 2px; }

.sb-brand { display: flex; align-items: center; gap: 12px; padding: 16px 15px 12px; overflow: hidden; }
.sb-logo {
    display: grid; place-items: center; flex-shrink: 0;
    width: 40px; height: 40px; border-radius: 9999px;
    background: var(--green2); color: var(--mint);
    box-shadow: inset 0 0 0 1px rgb(168 240 220 / 0.35);
}
.sb-logo svg { width: 22px; height: 22px; }

.sb-search {
    display: flex; align-items: center; gap: 8px;
    margin: 4px 12px 8px; padding: 0 8px 0 10px; min-height: 40px;
    border-radius: 12px; overflow: hidden;
    background: rgb(255 255 255 / 0.08);
    border: 1px solid rgb(255 255 255 / 0.18);
}
.sb-search:focus-within { border-color: var(--mint); box-shadow: 0 0 0 1px var(--mint); }
.sb-search input:focus-visible { outline: none; } /* the field border above is the focus ring */
.sb-search svg { width: 16px; height: 16px; flex-shrink: 0; color: rgb(255 255 255 / 0.8); }
.sb-search input {
    flex: 1; min-width: 0; background: transparent; border: 0; outline: 0;
    color: #fff; font-size: 14px; padding: 8px 0;
}
.sb-search input::placeholder { color: rgb(255 255 255 / 0.72); }
.sb-search input::-webkit-search-cancel-button { filter: invert(1); }
.sb-search kbd {
    flex-shrink: 0; font-size: 12px; line-height: 1; padding: 4px 6px; border-radius: 6px;
    color: rgb(255 255 255 / 0.85); background: rgb(255 255 255 / 0.1); border: 1px solid rgb(255 255 255 / 0.2);
}

.sb-nav { flex: 1; min-height: 0; overflow-y: auto; overflow-x: hidden; padding: 0 12px 12px; scrollbar-width: thin; scrollbar-color: rgb(255 255 255 / 0.25) transparent; }
.sb-section {
    margin: 14px 0 6px; padding: 0 12px;
    font-size: 11px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase;
    color: rgb(255 255 255 / 0.66);
    white-space: nowrap; min-height: 16px;
}

.sb-item {
    position: relative;
    display: flex; align-items: center; gap: 12px;
    width: 100%; min-height: 44px; padding: 0 10px;
    border-radius: 14px; border: 1px solid transparent;
    color: rgb(255 255 255 / 0.92); font-size: 14px; font-weight: 500;
    white-space: nowrap; overflow: hidden; cursor: pointer; text-align: left;
    transition: background-color .15s, border-color .15s;
}
.sb-item:hover { background: rgb(255 255 255 / 0.08); color: #fff; }
.sb-item[aria-current='page'] {
    color: var(--green);
    background: rgb(255 255 255 / 0.92);
    border-color: rgb(255 255 255 / 0.92);
}
/* the mint ring would vanish against the white pill */
.sb-item[aria-current='page']:focus-visible, .sb-sublink[aria-current='page']:focus-visible { outline-color: #fff; }
.sb-icon { position: relative; display: grid; place-items: center; flex-shrink: 0; width: 26px; }
.sb-icon svg { width: 20px; height: 20px; stroke-width: 1.75; }
.sb-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.sb-badge {
    flex-shrink: 0; min-width: 22px; padding: 2px 7px; border-radius: 9999px;
    font-size: 12px; font-weight: 600; line-height: 16px; text-align: center; font-variant-numeric: tabular-nums;
    background: var(--danger); color: #2a0b04; /* 5.3:1; white would be 3.8:1 */
}
.sb-dot { flex-shrink: 0; width: 8px; height: 8px; border-radius: 9999px; background: var(--accent); box-shadow: 0 0 0 2px rgb(11 47 42 / 0.9); }
/* collapsed: alert moves to the icon corner */
.sb-item[data-alert] .sb-icon::after {
    content: ''; position: absolute; top: -3px; right: -2px;
    width: 8px; height: 8px; border-radius: 9999px; background: var(--accent);
    box-shadow: 0 0 0 2px var(--green);
    opacity: 0; transition: opacity .15s;
}
html[data-sidebar='collapsed'] .sb-item[data-alert] .sb-icon::after { opacity: 1; }

/* ── Tree groups ("Hubungkan website", "Model AI") ── */
.sb-group-btn { font-weight: 600; }
.sb-chevron { width: 16px; height: 16px; flex-shrink: 0; margin-left: auto; transition: transform .15s; }
.sb-group-btn[aria-expanded='true'] .sb-chevron { transform: rotate(180deg); }
[data-nav-group][data-has-active] > .sb-group-btn { background: rgb(255 255 255 / 0.09); color: #fff; }

/* Vertical trunk sits under the parent icon's centre (nav padding 12 + item padding 10 + half the 26px icon box = 23px)
   and stops at the middle of the last item, so the last branch reads as └──. */
.sb-sublist { position: relative; margin: 6px 0 8px 23px; padding-left: 14px; }
.sb-sublist::before {
    content: ''; position: absolute; left: 0; top: 0; bottom: 19px; /* half of the 38px last item */
    width: 1.5px; background: rgb(255 255 255 / 0.18);
}
.sb-sublist > li { position: relative; }
.sb-sublist > li + li { margin-top: 2px; }
.sb-sublist > li::before {
    content: ''; position: absolute; left: -14px; top: 50%;
    width: 10px; height: 1.5px; background: rgb(255 255 255 / 0.18);
}

.sb-sublink {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    min-height: 38px; padding: 0 12px; border-radius: 10px; border: 1px solid transparent;
    /* 0.78 rather than 0.68: keeps >= 4.5:1 where the sublist overlaps the warm glow */
    font-size: 13.5px; font-weight: 500; color: rgb(255 255 255 / 0.78);
    white-space: nowrap; overflow: hidden;
    transition: color .15s, background-color .15s, border-color .15s;
}
.sb-sublink:hover { color: #fff; background: rgb(255 255 255 / 0.06); }
.sb-sublink[aria-current='page'] {
    color: var(--green); font-weight: 600;
    background: rgb(255 255 255 / 0.92);
    border-color: rgb(255 255 255 / 0.92);
}
.sb-sublabel { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.sb-subarrow {
    width: 15px; height: 15px; flex-shrink: 0;
    opacity: 0; transform: translateX(-3px);
    transition: opacity .15s, transform .15s;
}
.sb-sublink[aria-current='page'] .sb-subarrow { opacity: 1; transform: translateX(0); }
.sb-subempty { padding: 6px 12px; font-size: 13px; color: rgb(255 255 255 / 0.75); }

.sb-footer { padding: 10px 12px 14px; border-top: 1px solid rgb(255 255 255 / 0.14); }
.sb-track {
    position: relative; flex-shrink: 0; margin-left: auto;
    width: 36px; height: 20px; border-radius: 9999px;
    background: rgb(255 255 255 / 0.22); border: 1px solid rgb(255 255 255 / 0.3);
    transition: background-color .2s;
}
.sb-track span {
    position: absolute; top: 2px; left: 2px; width: 14px; height: 14px; border-radius: 9999px; background: #fff;
    transition: transform .2s cubic-bezier(.4,0,.2,1);
}
.sb-switch[aria-checked='true'] .sb-track { background: var(--accent); border-color: var(--accent); }
.sb-switch[aria-checked='true'] .sb-track span { transform: translateX(16px); background: #fff; }

.sb-profile {
    display: flex; align-items: center; gap: 10px;
    width: 100%; margin-top: 6px; padding: 8px 6px; min-height: 52px;
    border-radius: 14px; overflow: hidden; cursor: pointer;
}
.sb-profile:hover { background: rgb(255 255 255 / 0.08); }
.sb-avatar {
    position: relative; display: grid; place-items: center; flex-shrink: 0;
    width: 36px; height: 36px; border-radius: 9999px;
    background: var(--mint); color: var(--green); font-size: 13px; font-weight: 600;
}
.sb-online { position: absolute; right: -1px; bottom: -1px; width: 11px; height: 11px; border-radius: 9999px; box-shadow: 0 0 0 2px #3a4a3c; }

/* collapsed state */
html[data-sidebar='collapsed'] .sb-hide { display: none; }
html[data-sidebar='collapsed'] .sb-label {
    display: block; position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap;
}
html[data-sidebar='collapsed'] .sb-brand { padding-inline: 15px; }
html[data-sidebar='collapsed'] .sb-section { margin: 12px 10px 8px; padding: 0; min-height: 0; height: 1px; background: rgb(255 255 255 / 0.22); }
html[data-sidebar='collapsed'] .sb-item { justify-content: center; padding: 0; gap: 0; }
html[data-sidebar='collapsed'] .sb-profile { justify-content: center; padding-inline: 0; }
/* sub-items are hidden in the rail, so the parent carries the full active look */
html[data-sidebar='collapsed'] [data-nav-group][data-has-active] > .sb-group-btn {
    color: var(--green);
    background: rgb(255 255 255 / 0.92);
    border-color: rgb(255 255 255 / 0.92);
}
html[data-sidebar='collapsed'] .account-popover { left: calc(100% + 14px); right: auto; bottom: 0; margin-bottom: 0; }
html[data-sidebar='collapsed'] .sb-nav { padding-inline: 10px; }
html[data-sidebar='collapsed'] .sb-footer { padding-inline: 10px; }

.sb-tip {
    position: fixed; z-index: 60; pointer-events: none;
    padding: 6px 10px; border-radius: 8px; font-size: 13px; font-weight: 500; white-space: nowrap;
    background: var(--green); color: #fff; box-shadow: 0 6px 18px rgb(11 47 42 / 0.3);
    transform: translateY(-50%);
}

.sb-backdrop { position: fixed; inset: 0; z-index: 35; background: rgb(3 9 8 / 0.45); }

/* Phones: sidebar floats over the content as a 72px rail, expanded on demand. */
@media (max-width: 639.98px) {
    .sb-shell { position: fixed; left: 0; top: 0; padding: 8px; width: calc(var(--sb-w) + 16px); }
    .app-main { padding-left: 100px; } /* rail 72 + inset 8 + room for the round toggle */
    .app-main main { padding-left: 0; padding-right: 16px; }
}
@media (min-width: 640px) { .sb-backdrop { display: none !important; } }

/* ═════════════════════════════ Intro ═════════════════════════════ */

#intro { display: none; }
html.intro-on #intro {
    position: fixed; inset: 0; z-index: 60;
    display: flex; align-items: center; justify-content: center;
    background: radial-gradient(circle at center, #0f4a42 0%, #0a2e29 30%, #05120f 62%, #030908 100%);
}
.intro-stage { position: relative; display: flex; flex-direction: column; align-items: center; transition: opacity .4s ease; }
#intro.intro-out .intro-stage { opacity: 0; }
.intro-logo {
    width: 54px; height: 54px; opacity: 0; transform: scale(.8);
    filter: drop-shadow(0 0 14px rgb(168 240 220 / 0.55));
    animation: intro-logo .9s cubic-bezier(.22,.8,.24,1) .2s forwards;
}
.intro-text { margin-top: 18px; font-size: 12px; letter-spacing: .02em; color: rgb(220 240 235 / 0.75); opacity: 0; animation: intro-fade .5s ease .8s forwards; }
.intro-bar { margin-top: 14px; width: 120px; height: 2px; border-radius: 2px; overflow: hidden; background: rgb(168 240 220 / 0.14); opacity: 0; animation: intro-fade .3s ease .9s forwards; }
.intro-bar span { display: block; height: 100%; background: #a8f0dc; transform: scaleX(0); transform-origin: left; animation: intro-bar 1.3s cubic-bezier(.4,0,.2,1) .9s forwards; }
.intro-particles { position: absolute; left: 50%; top: 50%; width: 320px; height: 260px; transform: translate(-50%, -50%); pointer-events: none; }
.intro-particles span {
    position: absolute; width: 3px; height: 3px; border-radius: 9999px; background: #a8f0dc; opacity: 0;
    animation: intro-particle var(--dur) linear var(--delay) infinite;
}
@keyframes intro-logo { to { opacity: 1; transform: scale(1); } }
@keyframes intro-fade { to { opacity: 1; } }
@keyframes intro-bar { to { transform: scaleX(1); } }
@keyframes intro-particle {
    0% { opacity: 0; transform: translateY(0); }
    20% { opacity: .75; }
    100% { opacity: 0; transform: translateY(-90px); }
}

/* Dashboard reveal: circle grows from the top-left corner over the intro. */
#app.app-reveal {
    z-index: 70;
    background: var(--page-bg) fixed;
    background-color: var(--n-50);
    animation: app-reveal 1.3s cubic-bezier(.65,0,.35,1) both;
}
@keyframes app-reveal {
    from { clip-path: circle(0 at 0 0); }
    to { clip-path: circle(150vmax at 0 0); }
}
@media (prefers-reduced-motion: reduce) { html.intro-on #intro { display: none; } }

/* ── Welcome setelah login (memakai ulang #intro; dipicu penanda "baru-login") ── */
.welcome-text, .welcome-skip { display: none; }
html.welcome-on .intro-particles, html.welcome-on .intro-bar, html.welcome-on .intro-text { display: none; }
html.welcome-on .intro-logo {
    width: clamp(120px, 12vw, 180px); height: clamp(120px, 12vw, 180px); overflow: visible;
    animation: welcome-logo .8s cubic-bezier(.22,.8,.24,1) forwards;
}
html.welcome-on .welcome-text {
    display: block; margin-top: 22px; padding: 0 16px; text-align: center; font-size: clamp(20px, 3vw, 28px); font-weight: 700; letter-spacing: -.02em; color: #eaf6f1;
    opacity: 0; animation: welcome-rise .6s cubic-bezier(.22,.8,.24,1) .45s forwards;
}
html.welcome-on .welcome-skip {
    display: block; position: fixed; right: 16px; bottom: 16px; z-index: 61; min-width: 72px; min-height: 40px; padding: 0 18px; cursor: pointer;
    border-radius: 9999px; border: 1px solid rgb(255 255 255 / .3); background: rgb(255 255 255 / .08); color: #fff; font-size: 14px; font-weight: 600;
    opacity: 0; animation: intro-fade .3s ease .6s forwards;
}
.welcome-skip:focus-visible { outline: 2px solid #a8f0dc; outline-offset: 3px; }
@keyframes welcome-logo {
    0% { opacity: 0; transform: scale(.8); filter: drop-shadow(0 0 0 rgb(168 240 220 / 0)); }
    55% { opacity: 1; transform: scale(1.04); filter: drop-shadow(0 0 26px rgb(168 240 220 / .75)); }
    100% { opacity: 1; transform: scale(1); filter: drop-shadow(0 0 14px rgb(168 240 220 / .35)); }
}
@keyframes welcome-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
/* wipe dari tengah layar (dashboard terungkap oleh lingkaran yang membesar) */
html.welcome-on #app.app-reveal { animation: app-reveal-c 1.2s cubic-bezier(.65,0,.35,1) both; }
@keyframes app-reveal-c { from { clip-path: circle(0 at 50vw 50vh); } to { clip-path: circle(150vmax at 50vw 50vh); } }
/* dashboard masuk: sidebar geser dari kiri, kartu bergantian */
#app.welcome-enter .sb-shell { animation: welcome-sb .6s cubic-bezier(.22,.8,.24,1) .45s both; }
#app.welcome-enter .welcome-card { animation: welcome-card .7s cubic-bezier(.22,.8,.24,1) calc(.7s + var(--i, 0) * 60ms) both; }
@keyframes welcome-sb { from { opacity: 0; transform: translateX(-24px); } to { opacity: 1; transform: none; } }
@keyframes welcome-card { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    #app.welcome-enter .sb-shell, #app.welcome-enter .welcome-card { animation: none; }
}
```

---

## Lampiran B: JavaScript shell, tema, intro/welcome, sidebar

Setelah data statistik pertama datang, panggil `resolveDataReady()`, lalu `await introReady` sebelum `countUp()`. Kalau tidak dipanggil, welcome baru terbuka setelah 6 detik.

```js
import {
  createIcons, createElement, LayoutDashboard, ChevronLeft, ChevronRight, ChevronDown,
  Search, Globe, Moon, Sun, LogOut,
} from 'lucide';

// tambahkan ikon lain yang dipakai menu website ini
const ICONS = { LayoutDashboard, ChevronLeft, ChevronRight, ChevronDown, Search, Globe, Moon, Sun, LogOut };

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const nf = new Intl.NumberFormat('id-ID');

function swapIcon(el, Icon) {
  if (!el) return null;
  const svg = createElement(Icon);
  svg.setAttribute('class', el.getAttribute('class') ?? '');
  svg.setAttribute('aria-hidden', 'true');
  if (el.id) svg.id = el.id;
  if (el.hasAttribute('data-theme-icon')) svg.setAttribute('data-theme-icon', '');
  el.replaceWith(svg);
  return svg;
}

// ═════════════════════════════ Theme (Light / Dark) ═════════════════════════════

function syncThemeButtons(dark) {
  $$('[data-theme-toggle]').forEach(btn => {
    const iconEl = $('[data-theme-icon]', btn);
    const labelEl = $('[data-theme-label]', btn);
    swapIcon(iconEl, dark ? Sun : Moon);
    if (labelEl) labelEl.textContent = dark ? 'Mode terang' : 'Mode gelap';
    btn.setAttribute('aria-label', dark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap');
    btn.setAttribute('aria-pressed', String(dark));
  });
  $$('[data-theme-switch]').forEach(sw => {
    swapIcon($('[data-theme-icon]', sw), dark ? Sun : Moon);
    sw.setAttribute('aria-checked', String(dark));
  });
}

function setTheme(dark, persist = true) {
  document.documentElement.classList.toggle('dark', dark);
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
  if (persist) {
    try { localStorage.setItem('app-theme', dark ? 'dark' : 'light'); } catch { /* ignore */ }
  }
  syncThemeButtons(dark);
  window.dispatchEvent(new CustomEvent('app:themechange', { detail: { dark } }));
}

function initTheme() {
  syncThemeButtons(isDark());
  $$('[data-theme-toggle], [data-theme-switch]').forEach(btn => {
    btn.addEventListener('click', () => setTheme(!isDark(), true));
  });
}

// ═════════════════════════════ Intro (once per session) ═════════════════════════════

const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Resolves shortly after the dashboard starts to reveal (or right away when there is no intro).
// Resolves once the first stats response is in (used by the post-login welcome so the dashboard is filled before the wipe).
let resolveDataReady;
const dataReady = new Promise(r => { resolveDataReady = r; });

let introStarted = false; // one-shot guard: the intro/welcome never runs twice
function initIntro(app) {
  const html = document.documentElement;
  const intro = document.getElementById('intro');
  if (html.classList.contains('welcome-fade') && app) {
    // reduced motion after login: no movement, just a 200 ms fade
    html.classList.remove('welcome-fade');
    app.animate?.([{ opacity: 0 }, { opacity: 1 }], { duration: 200, easing: 'ease-out' });
  }
  if (introStarted) return Promise.resolve();
  introStarted = true;
  if (!intro || !app || !html.classList.contains('intro-on')) {
    intro?.remove();
    return Promise.resolve();
  }

  try { sessionStorage.setItem('app-intro-seen', '1'); } catch { /* ignore */ }
  if (/[?&]intro=1\b/.test(location.search)) {
    const url = new URL(location.href);
    url.searchParams.delete('intro');
    history.replaceState(null, '', url.pathname + url.search + url.hash);
  }

  const particles = $('.intro-particles', intro);
  for (let i = 0; i < 14; i++) {
    const p = document.createElement('span');
    p.style.left = `${10 + Math.random() * 80}%`;
    p.style.top = `${35 + Math.random() * 55}%`;
    p.style.setProperty('--dur', `${2.6 + Math.random() * 2}s`);
    p.style.setProperty('--delay', `${Math.random() * 1.6}s`);
    particles.append(p);
  }

  const welcome = html.classList.contains('welcome-on');
  if (welcome) {
    const wt = $('#welcome-text');
    const name = wt?.dataset.name?.trim();
    if (wt) wt.textContent = name ? `Selamat datang, ${name}` : 'Selamat datang';
  }

  app.inert = true;
  const timers = [];
  let revealed = false;
  let resolveReady;
  const ready = new Promise(r => { resolveReady = r; });

  function finish() {
    intro.remove();
    html.classList.remove('intro-on', 'welcome-on');
    app.classList.remove('app-reveal');
    document.removeEventListener('keydown', skip);
  }
  function reveal() {
    if (revealed) return;
    revealed = true;
    timers.forEach(clearTimeout);
    intro.classList.add('intro-out');
    app.inert = false;
    if (welcome) {
      // sidebar geser masuk, lalu kartu bergantian (jeda 60 ms)
      const view = app.querySelector('[data-view]:not([hidden])');
      [...(view?.querySelectorAll('.card') ?? [])].slice(0, 14).forEach((c, i) => {
        c.classList.add('welcome-card');
        c.style.setProperty('--i', i);
      });
      app.classList.add('welcome-enter');
      setTimeout(() => {
        app.classList.remove('welcome-enter');
        app.querySelectorAll('.welcome-card').forEach(c => { c.classList.remove('welcome-card'); c.style.removeProperty('--i'); });
      }, 3200);
    }
    app.classList.add('app-reveal');
    app.addEventListener('animationend', e => { if (e.target === app) finish(); }, { once: true });
    setTimeout(finish, 1500); // fallback if animationend never fires (e.g. tab in background)
    setTimeout(resolveReady, 150);
  }
  function skip(e) {
    if (['Escape', 'Enter', ' '].includes(e.key)) { e.preventDefault(); reveal(); }
  }

  if (welcome) {
    // tampil minimal 1,4 dtk; tunggu data awal paling lama 6 dtk, lalu wipe
    const minShow = new Promise(r => timers.push(setTimeout(r, 1400)));
    const maxWait = new Promise(r => timers.push(setTimeout(r, 6000)));
    const needsData = !!document.querySelector('[data-stat="total"]');
    Promise.all([minShow, needsData ? Promise.race([dataReady, maxWait]) : Promise.resolve()]).then(() => {
      intro.classList.add('intro-out');
      timers.push(setTimeout(reveal, 300));
    });
  } else {
    timers.push(setTimeout(() => intro.classList.add('intro-out'), 2500));
    timers.push(setTimeout(reveal, 2900));
  }
  intro.addEventListener('click', reveal);
  document.addEventListener('keydown', skip);
  return ready;
}

// For testing: replays the intro on the next load.
window.appReplayIntro = () => {
  try { sessionStorage.removeItem('app-intro-seen'); } catch { /* ignore */ }
  location.reload();
};

// Counts an element's number up from 0 with ease-out.
function countUp(el, to, format, duration = 1000) {
  if (!el) return;
  if (prefersReducedMotion() || !Number.isFinite(to) || to === 0) { el.textContent = format(to); return; }
  const start = performance.now();
  const step = now => {
    const t = Math.min(1, (now - start) / duration);
    el.textContent = format(to * (1 - Math.pow(1 - t, 3)));
    if (t < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}

function initShell(root) {
  const views = $$('[data-view]');
  const onEnter = {};
  let current = null;

  // Old hashes from before "Integrasi API" moved under "Hubungkan website".
  const HASH_ALIASES = { docs: 'sites-keys', 'connected-sites': 'sites-keys' };

  // ── Router (hash based, so back/forward and links like #logs work) ──
  function showView(id) {
    if (HASH_ALIASES[id]) {
      id = HASH_ALIASES[id];
      history.replaceState(null, '', `#${id}`);
    }
    // An element id inside a view opens that view and scrolls to the element.
    let anchor = null;
    if (!views.some(v => v.dataset.view === id)) {
      const el = id ? document.getElementById(id) : null;
      const host = el?.closest('[data-view]');
      if (host) { anchor = el; id = host.dataset.view; } else id = root.dataset.defaultView;
    }
    views.forEach(v => { v.hidden = v.dataset.view !== id; });
    $$('[data-nav]').forEach(a => {
      if (a.dataset.nav === id) a.setAttribute('aria-current', 'page');
      else a.removeAttribute('aria-current');
    });
    const title = views.find(v => v.dataset.view === id)?.dataset.title ?? '';
    document.title = `${title} · [NAMA]`;
    // Tree groups: mark the parent of the active sub-item and make sure the item is visible.
    $$('[data-nav-group]').forEach(g => g.toggleAttribute('data-has-active', !!$(`[data-nav="${id}"]`, g)));
    const group = $(`[data-nav="${id}"]`)?.closest('[data-nav-group]');
    if (group) setGroupOpen(group, true, false);
    closeSidebar();
    closeAccount();
    if (anchor) requestAnimationFrame(() => anchor.scrollIntoView({ block: 'start' }));
    else if (current !== id) window.scrollTo({ top: 0 });
    current = id;
    onEnter[id]?.();
  }
  window.addEventListener('hashchange', () => showView(location.hash.slice(1)));

  // ── Glass sidebar: collapse, search, tooltips, account, groups ──
  const html = document.documentElement;
  const sidebar = $('#sidebar');
  const backdrop = $('#sidebar-backdrop');
  const collapseBtn = $('#sb-collapse');
  const tip = $('#sb-tip');
  const phone = window.matchMedia('(max-width: 639.98px)');
  const SIDEBAR_KEY = 'app-sidebar';
  const isCollapsed = () => html.dataset.sidebar === 'collapsed';

  function setCollapsed(collapsed, persist = true) {
    html.dataset.sidebar = collapsed ? 'collapsed' : 'expanded';
    collapseBtn.setAttribute('aria-expanded', String(!collapsed));
    collapseBtn.setAttribute('aria-label', collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar');
    backdrop.hidden = collapsed || !phone.matches;
    hideTip();
    if (collapsed) closeAccount();
    if (persist && !phone.matches) {
      try { localStorage.setItem(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded'); } catch { /* ignore */ }
    }
  }
  function closeSidebar() { if (phone.matches && !isCollapsed()) setCollapsed(true, false); }

  // Tooltip with the item name, only while collapsed. One fixed element so the scrolling nav can't clip it.
  function showTip(el) {
    if (!isCollapsed() || !el.dataset.tip) return;
    const r = el.getBoundingClientRect();
    tip.textContent = el.dataset.tip;
    tip.style.left = `${sidebar.getBoundingClientRect().right + 12}px`;
    tip.style.top = `${r.top + r.height / 2}px`;
    tip.hidden = false;
  }
  function hideTip() { tip.hidden = true; }
  sidebar.addEventListener('pointerover', e => { const el = e.target.closest('[data-tip]'); if (el) showTip(el); });
  sidebar.addEventListener('pointerout', e => { if (e.target.closest('[data-tip]')) hideTip(); });
  sidebar.addEventListener('focusin', e => {
    const el = e.target.closest('[data-tip]');
    if (el && el.matches(':focus-visible')) showTip(el); else hideTip();
  });
  sidebar.addEventListener('focusout', hideTip);
  $('.sb-nav', sidebar).addEventListener('scroll', hideTip, { passive: true });

  // ── Account popover (role, service status, logout) ──
  const accountBtn = $('#account-toggle');
  const accountPop = $('#account-popover');
  function closeAccount(returnFocus = false) {
    if (!accountPop || accountPop.hidden) return;
    accountPop.hidden = true;
    accountBtn.setAttribute('aria-expanded', 'false');
    if (returnFocus) accountBtn.focus();
  }
  accountBtn?.addEventListener('click', () => {
    const open = accountPop.hidden;
    accountPop.hidden = !open;
    accountBtn.setAttribute('aria-expanded', String(open));
    hideTip();
    if (open) $('button', accountPop)?.focus();
  });
  document.addEventListener('click', e => {
    if (accountPop && !accountPop.hidden && !e.target.closest('#account-popover, #account-toggle')) closeAccount();
  });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (accountPop && !accountPop.hidden) closeAccount(true);
    else closeSidebar();
  });

  setCollapsed(isCollapsed(), false);
  collapseBtn.addEventListener('click', () => setCollapsed(!isCollapsed()));
  backdrop.addEventListener('click', () => setCollapsed(true, false));
  phone.addEventListener('change', e => {
    if (e.matches) { setCollapsed(true, false); return; }
    let saved = null;
    try { saved = localStorage.getItem(SIDEBAR_KEY); } catch { /* ignore */ }
    setCollapsed(saved === 'collapsed', false);
  });

  // Search filters the menu; Ctrl/Cmd+K focuses it, Enter opens the first match.
  const search = $('#sb-search-input');
  const isMac = /Mac|iPhone|iPad/.test(navigator.platform);
  $('[data-shortcut-label]').textContent = isMac ? '⌘K' : 'Ctrl K';
  // A group stays visible when its own name or any sub-item matches; a matching group name shows all its sub-items.
  const visibleLinks = () => $$('.sb-nav a[data-search]').filter(a => !a.closest('[hidden]'));
  function filterNav() {
    const q = search.value.trim().toLowerCase();
    const hit = el => !q || el.dataset.search.includes(q);
    $$('.sb-nav > ul > li').forEach(row => {
      const btn = $('.sb-group-btn', row);
      if (!btn) { row.hidden = !hit($('[data-search]', row)); return; }
      const groupHit = hit(btn);
      let anyChild = false;
      $$('.sb-sublist > li', row).forEach(li => {
        const show = groupHit || hit($('[data-search]', li));
        li.hidden = !show;
        anyChild ||= show;
      });
      row.hidden = !anyChild;
      if (q && anyChild) setGroupOpen(row, true, false);
    });
    const shown = visibleLinks().length;
    $$('.sb-nav > ul').forEach(ul => {
      const label = ul.previousElementSibling;
      if (label?.classList.contains('sb-section')) label.hidden = !ul.querySelector(':scope > li:not([hidden])');
    });
    $('#sb-search-empty').hidden = shown > 0;
  }
  search.addEventListener('input', filterNav);
  search.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      visibleLinks()[0]?.click();
    } else if (e.key === 'Escape' && search.value) {
      e.stopPropagation();
      search.value = '';
      filterNav();
    }
  });
  document.addEventListener('keydown', e => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      if (isCollapsed()) setCollapsed(false, !phone.matches);
      search.focus();
      search.select();
    }
  });

  // ── Collapsible nav groups, remembered per browser ──
  const GROUPS_KEY = 'app-nav-groups';
  let collapsedGroups = {};
  try { collapsedGroups = JSON.parse(localStorage.getItem(GROUPS_KEY) || '{}'); } catch { collapsedGroups = {}; }
  function setGroupOpen(group, open, persist = true) {
    $('.sb-group-btn', group).setAttribute('aria-expanded', String(open));
    $('ul', group).hidden = !open;
    if (persist) {
      collapsedGroups[group.dataset.navGroup] = !open;
      try { localStorage.setItem(GROUPS_KEY, JSON.stringify(collapsedGroups)); } catch { /* ignore */ }
    }
  }
  $$('[data-nav-group]').forEach(group => {
    if (collapsedGroups[group.dataset.navGroup]) setGroupOpen(group, false, false);
    $('.sb-group-btn', group).addEventListener('click', e => {
      // Collapsed rail: the group icon opens the sidebar with the group expanded.
      if (isCollapsed()) { setCollapsed(false, !phone.matches); setGroupOpen(group, true); return; }
      setGroupOpen(group, e.currentTarget.getAttribute('aria-expanded') !== 'true');
    });
  });

  // ── Real signals shown in the sidebar ──
  function setNavAlert(key, on, label) {
    $$(`[data-alert-key="${key}"]`).forEach(a => {
      a.toggleAttribute('data-alert', on);
      const name = $('.sb-label', a)?.textContent.trim() ?? '';
      a.dataset.tip = on && label ? `${name} · ${label}` : name;
    });
    $$(`[data-nav-alert="${key}"]`).forEach(dot => { dot.hidden = !on; dot.title = label ?? ''; });
  }
  function setNavBadge(blocked24) {
    const badge = $('[data-nav-badge="blocked24"]');
    if (!badge) return;
    const link = badge.closest('a');
    badge.hidden = !blocked24;
    badge.textContent = blocked24 > 99 ? '99+' : nf.format(blocked24);
    badge.setAttribute('aria-label', `${nf.format(blocked24)} diblokir dalam 24 jam`);
    link.toggleAttribute('data-alert', blocked24 > 0);
    link.dataset.tip = blocked24 ? `Log forensik · ${nf.format(blocked24)} diblokir 24 jam` : '[Menu]';
  }

  showView(location.hash.slice(1));
}

createIcons({ icons: ICONS });
initTheme();
const appRoot = document.getElementById('app');
if (appRoot) {
  const introReady = initIntro(appRoot);
  initShell(appRoot);
  // Muat data dashboard di sini: panggil resolveDataReady(), await introReady, lalu countUp().
}
```

---

## Lampiran C: CSS halaman login

```css
/* Halaman login jagain.id. CSS biasa (tanpa Tailwind), Inter lokal via @fontsource. */
@import '@fontsource/inter/400.css';
@import '@fontsource/inter/500.css';
@import '@fontsource/inter/600.css';
@import '@fontsource/inter/700.css';

:root {
    --green: #0b2f2a; --green2: #14594d; --mint: #a8f0dc; --accent: #e8553a; --danger: #ef4444;
    --au-text: #eaf6f1; --au-dim: rgb(234 246 241 / 0.62);
    --ease: cubic-bezier(.22, .8, .24, 1);
}
*, *::before, *::after { box-sizing: border-box; }
html { background: radial-gradient(circle at 50% 35%, #0f4a42 0%, #0a2e29 32%, #05120f 65%, #030908 100%) #030908; background-attachment: fixed; }
body.au-body {
    margin: 0; min-height: 100vh; color: var(--au-text); -webkit-font-smoothing: antialiased;
    font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 16px; line-height: 1.5;
    background: transparent;
}
h1, h2, p { margin: 0; }
button, input { font: inherit; }
:focus-visible { outline: 2px solid var(--mint); outline-offset: 3px; border-radius: 8px; }

.au { overflow-x: clip; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 32px 16px; }
.au-wrap { width: 100%; max-width: 420px; display: flex; flex-direction: column; align-items: center; gap: 22px; }

/* lockup kecil: perisai + garis miring + tulisan */
.au-brand { display: flex; align-items: center; gap: 12px; }
.au-logo { width: 52px; height: 52px; overflow: visible; }
.au-brand-name { font-size: 24px; font-weight: 700; letter-spacing: -.03em; color: #fff; }
.au-brand-name span { color: var(--mint); }
.au-logo .jl-shield { stroke-dasharray: 100; animation: au-draw .9s var(--ease) both; }
.au-logo .jl-s1 { animation: au-s1 .6s var(--ease) .75s both; }
.au-logo .jl-s2 { animation: au-s2 .6s var(--ease) .85s both; }
@keyframes au-draw {
    0% { stroke-dashoffset: 100; opacity: 0; }
    1% { opacity: 1; }
    100% { stroke-dashoffset: 0; opacity: 1; }
}
@keyframes au-s1 { from { opacity: 0; stroke: #fff; } to { opacity: 1; stroke: #a8f0dc; } }
@keyframes au-s2 { from { opacity: 0; stroke: #a8f0dc; } to { opacity: 1; stroke: #e8553a; } }
.au-brand-name { animation: au-rise .6s var(--ease) .5s both; }

.au-card {
    position: relative; width: 100%; padding: 32px; border-radius: 28px; isolation: isolate;
    background: rgb(255 255 255 / 0.06); border: 1px solid rgb(255 255 255 / 0.14);
    -webkit-backdrop-filter: blur(22px) saturate(150%); backdrop-filter: blur(22px) saturate(150%);
    box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.9), 0 30px 60px -30px rgb(0 0 0 / 0.6);
    animation: au-card-in .7s var(--ease) 1s both;
}
.au-card::before { /* highlight 1px putih di sisi atas, memudar ke samping */
    content: ''; position: absolute; top: -1px; left: 12%; right: 12%; height: 1px;
    background: linear-gradient(90deg, transparent, rgb(255 255 255 / 0.9), transparent); pointer-events: none;
}
.au-card::after { /* glow oranye di sudut bawah */
    content: ''; position: absolute; z-index: -1; right: -60px; bottom: -70px; width: 240px; height: 240px; border-radius: 9999px;
    background: rgb(232 140 80 / 0.28); filter: blur(60px); pointer-events: none;
}
@keyframes au-card-in { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
@keyframes au-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
.au-card .au-i { animation: au-rise .6s var(--ease) calc(1.25s + var(--i, 0) * 70ms) both; }

.au-title { font-size: 28px; font-weight: 700; letter-spacing: -.03em; line-height: 1.15; }
.au-lead { margin-top: 6px; color: var(--au-dim); font-size: 15px; }

.au-form { margin-top: 24px; display: grid; gap: 18px; }
.au-label { display: block; margin-bottom: 7px; font-size: 14px; font-weight: 600; }
.au-input {
    width: 100%; height: 48px; padding: 0 16px; border-radius: 14px; color: var(--au-text);
    background: rgb(255 255 255 / 0.06); border: 1px solid rgb(255 255 255 / 0.18);
    transition: border-color .2s, box-shadow .2s;
}
.au-input::placeholder { color: rgb(234 246 241 / 0.4); }
.au-input:focus { outline: none; border-color: var(--mint); box-shadow: 0 0 0 3px rgb(168 240 220 / 0.25); }
.au-input[aria-invalid="true"] { border-color: #ff9a9a; }
.au-pw { position: relative; }
.au-pw .au-input { padding-right: 52px; }
.au-eye {
    position: absolute; top: 0; right: 0; width: 48px; height: 48px; display: grid; place-items: center;
    background: none; border: 0; border-radius: 14px; color: var(--au-dim); cursor: pointer;
}
.au-eye:hover { color: #fff; }
.au-eye svg { width: 18px; height: 18px; }

.au-remember { display: flex; align-items: center; gap: 10px; font-size: 14px; color: var(--au-dim); cursor: pointer; min-height: 24px; }
.au-remember input { width: 18px; height: 18px; accent-color: var(--mint); }

.au-alert {
    display: flex; gap: 10px; align-items: flex-start; padding: 12px 14px; border-radius: 14px; font-size: 14px;
    color: #ffb4b4; background: rgb(239 68 68 / 0.16); border: 1px solid rgb(239 68 68 / 0.35);
}
.au-alert svg { width: 16px; height: 16px; flex-shrink: 0; margin-top: 2px; }
.au-info { color: var(--mint); background: rgb(168 240 220 / 0.1); border-color: rgb(168 240 220 / 0.3); }

.au-submit {
    display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; height: 50px;
    border: 0; border-radius: 9999px; background: var(--mint); color: var(--green); font-weight: 600; font-size: 16px; cursor: pointer;
    transition: transform .2s var(--ease), box-shadow .2s, opacity .2s;
}
.au-submit:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 12px 24px -12px rgb(168 240 220 / 0.55); }
.au-submit:disabled { cursor: progress; opacity: .85; }
.au-spin { display: none; width: 16px; height: 16px; border-radius: 9999px; border: 2px solid rgb(11 47 42 / 0.3); border-top-color: var(--green); animation: au-spin .7s linear infinite; }
.au-submit[aria-busy="true"] .au-spin { display: block; }
@keyframes au-spin { to { transform: rotate(360deg); } }

.au-demo { width: 100%; margin-top: 2px; padding: 18px; border-radius: 22px; background: rgb(255 255 255 / 0.05); border: 1px solid rgb(255 255 255 / 0.12); animation: au-rise .6s var(--ease) 1.6s both; }
.au-demo h2 { font-size: 14px; font-weight: 600; }
.au-demo p { margin-top: 4px; font-size: 13px; color: var(--au-dim); }
.au-demo code { color: var(--au-text); }
.au-demo ul { list-style: none; margin: 12px 0 0; padding: 0; display: grid; gap: 8px; }
.au-demo button {
    width: 100%; text-align: left; padding: 9px 12px; border-radius: 12px; cursor: pointer; color: var(--au-text);
    background: rgb(255 255 255 / 0.04); border: 1px solid rgb(255 255 255 / 0.14); transition: background-color .2s;
}
.au-demo button:hover { background: rgb(255 255 255 / 0.1); }
.au-demo strong { display: block; font-size: 14px; font-weight: 600; }
.au-demo span { display: block; font-size: 13px; color: var(--au-dim); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation: none !important; transition: none !important; }
    .au-input[aria-invalid="true"] { box-shadow: 0 0 0 2px #ff9a9a; } /* sorotan border merah pengganti shake */
}
@media (max-width: 479.98px) {
    .au-card { padding: 24px 20px; }
}
```

---

## Lampiran D: JavaScript halaman login

Bagian akun demo tidak berefek kalau tidak ada tombol `data-demo-email`; hapus saja di website baru.

```js
// Halaman login: tampilan saja. Autentikasi tetap formulir POST biasa ke server.
import { createIcons, Eye, EyeOff, CircleAlert } from 'lucide';

const ICONS = { Eye, EyeOff, CircleAlert };
createIcons({ icons: ICONS });

const FLAG = 'baru-login';
const $ = (s, r = document) => r.querySelector(s);
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Halaman login dimuat lagi (mis. kredensial salah): bersihkan penanda welcome supaya tidak bocor ke kunjungan dashboard berikutnya.
try { sessionStorage.removeItem(FLAG); } catch (e) {}

const form = $('#login-form');
const card = $('#au-card');
const email = $('#email');
const password = $('#password');
const submit = $('#au-submit');

// tampil/sembunyikan kata sandi
const eye = $('[data-toggle-password]');
eye?.addEventListener('click', () => {
  const show = password.type === 'password';
  password.type = show ? 'text' : 'password';
  eye.setAttribute('aria-pressed', String(show));
  eye.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
  eye.replaceChildren();
  const i = document.createElement('i');
  i.setAttribute('data-lucide', show ? 'eye-off' : 'eye');
  i.setAttribute('aria-hidden', 'true');
  eye.appendChild(i);
  createIcons({ icons: ICONS });
});

// akun demo mengisi formulir (hanya tampil di mode pengembangan)
document.querySelectorAll('[data-demo-email]').forEach((btn) => btn.addEventListener('click', () => {
  email.value = btn.dataset.demoEmail;
  password.value = 'password123';
  submit.focus();
}));

// proses login berjalan: spinner + nonaktif. Penanda welcome baru dipakai dashboard bila server benar-benar mengalihkan ke sana.
function setBusy(busy) {
  submit.disabled = busy;
  submit.setAttribute('aria-busy', String(busy));
}
form?.addEventListener('submit', () => {
  setBusy(true);
  try { sessionStorage.setItem(FLAG, String(Date.now())); } catch (e) {}
});
// kembali lewat bfcache: bersihkan keadaan sibuk
window.addEventListener('pageshow', (e) => { if (e.persisted) { setBusy(false); try { sessionStorage.removeItem(FLAG); } catch (err) {} } });

// galat dari server: getar sekali, fokus ke kolom bermasalah
const alertBox = $('[data-auth-error]');
if (alertBox) {
  const bad = alertBox.dataset.authError === 'password' ? password : email;
  bad.setAttribute('aria-invalid', 'true');
  bad.setAttribute('aria-describedby', 'au-error');
  if (!reduced) {
    card.addEventListener('animationend', function once(e) {
      if (e.target !== card) return;
      card.removeEventListener('animationend', once);
      // WAAPI: tidak menimpa animasi masuk kartu (class CSS akan memutarnya ulang)
      card.animate([
        { transform: 'translateX(0)' }, { transform: 'translateX(-9px)', offset: .15 }, { transform: 'translateX(8px)', offset: .35 },
        { transform: 'translateX(-6px)', offset: .55 }, { transform: 'translateX(4px)', offset: .75 }, { transform: 'translateX(0)' },
      ], { duration: 500 });
    });
  }
  bad.focus();
}
```
