<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>@yield('title', config('identitas.nama').' - Laboratorium Virtual Keamanan Siber')</title>
  <meta name="description" content="{{ config('identitas.nama') }}: laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa. {{ config('identitas.tagline') }}." />
  <meta property="og:site_name" content="{{ config('identitas.nama') }}" />
  <meta property="og:title" content="@yield('title', config('identitas.nama').' - Laboratorium Virtual Keamanan Siber')" />
  <meta property="og:description" content="{{ config('identitas.subjudul') }}" />
  <meta property="og:type" content="website" />
  <meta name="color-scheme" content="dark" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="/brand/favicon-16x16.png" />
  <link rel="apple-touch-icon" sizes="180x180" href="/brand/apple-touch-icon.png" />
  <script src="@aset('/js/csrf.js')"></script>
  <link rel="stylesheet" href="@aset('/css/fonts.css')" />
  <link rel="stylesheet" href="@aset('/css/retaz-intro.css')" />
  <link rel="stylesheet" href="@aset('/css/globals.css')" />
  <link rel="stylesheet" href="@aset('/css/lattice-loader.css')" />
  <link rel="stylesheet" href="@aset('/css/prompt-bar.css')" />
  <link rel="stylesheet" href="@aset('/css/thought-line.css')" />
  <link rel="stylesheet" href="@aset('/css/reflective-card.css')" />
  <link rel="stylesheet" href="@aset('/css/auth.css')" />
  <script src="@aset('/js/lattice-loader.js')"></script>
  <script src="@aset('/js/prompt-bar.js')"></script>
  <script src="@aset('/js/thought-line.js')"></script>
  <script src="@aset('/js/reflective-card.js')"></script>
  @stack('styles')
</head>
<body>
  {{-- Intro RetazCTF: "penuh" hanya di landing (sekali per sesi), "singkat" hanya setelah login berhasil. --}}
  <script src="@aset('/js/retaz-intro.js')" data-intro="@yield('intro')" data-retaz-masuk="{{ session('retaz_masuk') ? '1' : '' }}"></script>
  <a href="#main-content" class="skip-link">Lewati ke konten utama</a>
  @yield('body')
  @include('partials.auth-modal')
  @stack('scripts')
  @if (! empty($examMode))
    @if ($examMode['fullscreen'])
      {{-- Ajakan masuk layar penuh. Hanya catatan tipis di atas halaman; dua tombol, tidak menutupi apa pun. --}}
      <template id="ajakan-layar-penuh">
        <div class="ujian-ajakan" role="region" aria-label="Mode layar penuh">
          <p class="ujian-ajakan-teks">Tantangan ini dikerjakan dalam layar penuh. Keluar dari layar penuh dicatat untuk ditinjau dosen, dan tidak ada yang diblokir.</p>
          <button type="button" class="ujian-ajakan-tombol" data-ajakan-masuk>Masuk layar penuh</button>
          <button type="button" class="ujian-ajakan-tombol ujian-ajakan-nanti" data-ajakan-nanti>Nanti</button>
        </div>
      </template>
    @endif
    <script src="@aset('/js/integritas-ujian.js')" defer data-exam-challenge="{{ $examMode['challengeId'] }}" data-exam-fullscreen="{{ $examMode['fullscreen'] ? '1' : '0' }}"></script>
  @endif
</body>
</html>
