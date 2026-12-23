<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>@yield('title', 'Admin - '.config('identitas.nama'))</title>
  <meta name="description" content="Dashboard Administratif {{ config('identitas.nama') }} - Laboratorium Keamanan Siber." />
  <meta name="color-scheme" content="dark" />
  <meta name="csrf-token" content="{{ csrf_token() }}" />
  <link rel="icon" type="image/png" sizes="32x32" href="/brand/favicon-32x32.png" />
  <link rel="icon" type="image/png" sizes="16x16" href="/brand/favicon-16x16.png" />
  <link rel="apple-touch-icon" sizes="180x180" href="/brand/apple-touch-icon.png" />
  <script src="@aset('/js/csrf.js')"></script>
  <script src="@aset('/js/admin-actions.js')"></script>
  <link rel="stylesheet" href="@aset('/css/fonts.css')" />
  <link rel="stylesheet" href="@aset('/css/globals.css')" />
  <link rel="stylesheet" href="@aset('/css/reflective-card.css')" />
  <script src="@aset('/js/reflective-card.js')"></script>
  <link rel="stylesheet" href="@aset('/css/admin-shell.css')" />
  @stack('styles')
  <link rel="stylesheet" href="@aset('/css/admin.css')" />
  <link rel="stylesheet" href="@aset('/css/retaz-intro.css')" />
  <link rel="stylesheet" href="@aset('/css/admin-polish.css')" />
  <script nonce="{{ \App\Support\Csp::nonce() }}">
    // Sebelum render: keadaan sidebar ciut dan penanda animasi masuk (admin-motion.js).
    (function () {
      var h = document.documentElement;
      try {
        if (localStorage.getItem("admin-side-ciut") === "1" && window.matchMedia("(min-width: 1025px)").matches) {
          h.setAttribute("data-admin-side", "ciut");
        }
      } catch (e) {}
      if (!window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
        h.classList.add("admin-anim");
        // Pengaman: konten tidak pernah tertahan tersembunyi bila skrip gerak gagal dimuat.
        window.setTimeout(function () { h.classList.add("admin-anim-jalan"); }, 4000);
      }
    })();
  </script>
</head>
<body>
  {{-- Varian singkat setelah login admin berhasil; tidak ada intro pada navigasi biasa. --}}
  <script src="@aset('/js/retaz-intro.js')" data-retaz-masuk="{{ session('retaz_masuk') ? '1' : '' }}"></script>
  <div class="admin-app-wrapper">

    {{-- Bilah Sisi Kiri (Sidebar Navigasi) --}}
    <aside class="admin-sidebar" id="adminSidebar">
      <button type="button" class="admin-side-toggle" data-admin-side-toggle aria-controls="adminSidebar" aria-expanded="true" aria-label="Ciutkan sidebar">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.4" d="M15 18l-6-6 6-6" /></svg>
      </button>
      {{-- Header Sidebar: Logo & Label --}}
      <div class="admin-sidebar-header">
        <a href="{{ \App\Support\AdminLoginPath::to() }}" aria-label="RetazCTF Admin, kembali ke ringkasan" style="display:inline-flex;align-items:center;text-decoration:none;">
          <img
            class="admin-side-ikon"
            src="/brand/retazctf-icon.png"
            alt=""
            width="32"
            height="32"
            style="height:32px;width:32px;object-fit:contain;"
          />
          <img
            class="admin-side-lockup"
            src="/brand/retazctf-lockup.png"
            alt="RetazCTF"
            width="140"
            height="36"
            style="height:36px;width:auto;max-width:140px;object-fit:contain;display:block;"
          />
        </a>

        <button type="button" class="admin-mobile-toggle" data-click="toggleAdminSidebar" data-args='[false]' aria-label="Tutup Bilah Sisi">
          <svg style="width: 16px; height: 16px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      {{-- Navigasi Berkelompok --}}
      <nav class="admin-sidebar-nav" aria-label="Navigasi Utama Admin">

        {{-- Grup: Utama --}}
        <div class="admin-nav-section-title">Menu Utama</div>
        <a href="{{ \App\Support\AdminLoginPath::to() }}" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('dasbor')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
          </svg>
          <span>Ringkasan</span>
        </a>

        <a href="{{ \App\Support\AdminLoginPath::base() }}/pengguna" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('pengguna*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
          <span>Pengguna &amp; Dosen</span>
        </a>

        <a href="{{ \App\Support\AdminLoginPath::base() }}/tantangan" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('tantangan*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
          </svg>
          <span>Tantangan &amp; AI Generator</span>
        </a>
        <a href="{{ \App\Support\AdminLoginPath::base() }}/tinjauan" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('tinjauan*')) ? 'active' : '' }}">
          <svg class="w-4 h-4" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z" />
          </svg>
          <span>Tinjauan Kuis</span>
        </a>

        {{-- Grup: Operasi Keamanan SOC --}}
        <div class="admin-nav-section-title">Operasi Keamanan</div>
        <a href="{{ \App\Support\AdminLoginPath::base() }}/soc" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('soc')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
          </svg>
          <span>Ruang Kontrol SOC</span>
        </a>

        <a href="{{ \App\Support\AdminLoginPath::base() }}/soc/kasus" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('soc/kasus*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          <span>Kasus SOC</span>
        </a>

        <a href="{{ \App\Support\AdminLoginPath::base() }}/pengawas" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('pengawas*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
          </svg>
          <span>Pengawas</span>
        </a>

        {{-- Grup: Pengaturan Tampilan --}}
        <div class="admin-nav-section-title">Tampilan &amp; Konten</div>
        <a href="{{ \App\Support\AdminLoginPath::base() }}/tampilan/mitra" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('tampilan*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
          </svg>
          <span>Mitra &amp; Teknologi</span>
        </a>

        {{-- Grup: Tata Kelola Sistem --}}
        <div class="admin-nav-section-title">Tata Kelola &amp; Audit</div>
        <a href="{{ \App\Support\AdminLoginPath::base() }}/audit" class="admin-sidebar-link {{ request()->is(\App\Support\AdminLoginPath::pattern('audit*')) ? 'active' : '' }}">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
          </svg>
          <span>Log Audit Rantai</span>
        </a>
      </nav>

      {{-- Footer Sidebar: Identitas Admin & Logout --}}
      <div class="admin-sidebar-footer">
        <button
          type="button"
          class="reflective-avatar-trigger"
          data-click="openReflectiveProfileModal" data-args='["admin-reflective-profile-modal"]'
          title="Klik untuk melihat Kartu Identitas Siber Reflektif"
          aria-label="Lihat Profil Reflektif"
          style="padding: 6px; margin-bottom: 6px;"
        >
          <div class="reflective-avatar-trigger-badge" style="width: 34px; height: 34px; font-size: 14px; background: linear-gradient(135deg, var(--primario) 0%, var(--primario-hover) 100%);">
            A
          </div>
          <div class="admin-side-teks" style="min-width: 0; flex: 1;">
            <div class="text-xs" style="font-weight: 600; color: var(--tinta); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
              Admin Owner
            </div>
            <div class="font-mono text-xs text-muted" style="font-size: 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
              {{ $adminUser['email'] ?? config('admin.owner_email') }}
            </div>
            <div style="font-size: 10px; color: var(--aksen); font-weight: 500; margin-top: 2px;">
              Kartu Reflektif &rarr;
            </div>
          </div>
        </button>

        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-top: 6px; border-top: 1px dashed var(--garis);">
          <div style="display: flex; align-items: center; gap: 6px;">
          </div>

          <form action="{{ \App\Support\AdminLoginPath::base() }}/logout" method="POST" style="margin: 0;">
            @csrf
            <button type="submit" class="admin-btn" style="padding: 4px 10px; font-size: 12px;">
              Keluar
            </button>
          </form>
        </div>
      </div>
    </aside>

    {{-- Latar Belakang Modal Sisi Mobile --}}
    <div class="admin-sidebar-backdrop" id="sidebarBackdrop" data-click="toggleAdminSidebar" data-args='[false]'></div>

    {{-- Area Konten & Bilah Atas --}}
    <div class="admin-content-area">

      {{-- Bilah Atas Ringkas (Topbar) --}}
      <header class="admin-topbar">
        <div class="admin-topbar-left">
          <button type="button" class="admin-mobile-toggle" data-click="toggleAdminSidebar" data-args='[true]' aria-label="Buka Bilah Sisi Navigasi">
            <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>

          <span class="admin-topbar-breadcrumb">
            @if(request()->is(\App\Support\AdminLoginPath::pattern('soc')))
              RUANG KONTROL SOC
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('soc/kasus*')))
              MANAJEMEN KASUS SOC
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('pengguna*')))
              MANAJEMEN PENGGUNA &amp; DOSEN
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('tantangan*')))
              MANAJEMEN TANTANGAN &amp; AI GENERATOR
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('tinjauan*')))
              TINJAUAN KUIS DOSEN
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('tampilan*')))
              PENGATURAN TAMPILAN MITRA
            @elseif(request()->is(\App\Support\AdminLoginPath::pattern('audit*')))
              LOG AUDIT RANTAI HASH
            @else
              RINGKASAN OPERASIONAL
            @endif
          </span>
        </div>

        <div class="admin-topbar-right">
          <a
            href="/"
            class="admin-btn"
            style="padding: 5px 12px; font-size: 12.5px; text-decoration: none;"
            title="Buka Tampilan Halaman Utama Platform"
          >
            <svg style="width: 14px; height: 14px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            <span>Ke Beranda Platform</span>
          </a>

          @if (app(\App\Services\MaintenanceMode::class)->isActive())
            <span class="mode-badge-darurat font-mono">PEMELIHARAAN AKTIF</span>
          @endif
        </div>
      </header>

      {{-- Konten Dinamis Halaman --}}
      <main id="main-content" class="admin-main">
        @if (session('success'))
          <div class="notice-box notice-success" style="margin-bottom: 24px;">
            <strong>Berhasil: </strong>
            <span>{{ session('success') }}</span>
          </div>
        @endif

        @if (session('error'))
          <div class="notice-box notice-error" style="margin-bottom: 24px;">
            <strong>Perhatian: </strong>
            <span>{{ session('error') }}</span>
          </div>
        @endif

        @yield('content')
      </main>

      {{-- Footer Halaman --}}
      <footer class="admin-footer">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
          <span>{{ config('identitas.nama') }} Laboratorium Virtual Keamanan Siber &middot; Subdomain Administratif Terisolasi</span>
          <span class="font-mono">Integritas Audit: Berantai Hash SHA-256</span>
        </div>
      </footer>
    </div>

  </div>

  <script nonce="{{ \App\Support\Csp::nonce() }}">
    function toggleAdminSidebar(open) {
      var sidebar = document.getElementById('adminSidebar');
      var backdrop = document.getElementById('sidebarBackdrop');
      if (!sidebar) return;

      if (open === undefined) {
        open = !sidebar.classList.contains('open');
      }

      if (open) {
        sidebar.classList.add('open');
        if (backdrop) backdrop.classList.add('active');
      } else {
        sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('active');
      }
    }
  </script>
  <!-- Modal Kartu Profil Reflektif Admin -->
  <div
    id="admin-reflective-profile-modal"
    class="reflective-profile-modal-backdrop"
    aria-hidden="true"
    data-backdrop-click="closeReflectiveProfileModal" data-args='["admin-reflective-profile-modal"]'
  >
    <div class="reflective-profile-modal-dialog">
      <button
        type="button"
        class="reflective-profile-close-btn"
        data-click="closeReflectiveProfileModal" data-args='["admin-reflective-profile-modal"]'
        aria-label="Tutup"
        title="Tutup Kartu"
      >
        &times;
      </button>
      @include('partials.reflective-card', [
        'name' => 'Admin Owner SOC',
        'role' => 'Principal Security Administrator',
        'badge' => 'Admin Tertinggi',
        'idLabel' => 'KODE IDENTITAS ADMIN',
        'idValue' => 'KCL-SOC-SEC01',
        'status' => 'MFA Aktif',
        'statusColor' => 'var(--aksen)',
        'width' => 320,
        'height' => 480,
        'tint' => '#ffffff',
        'metalness' => 1.0,
        'roughness' => 0.25,
      ])
    </div>
  </div>

  <script src="@aset('/js/admin-motion.js')"></script>
  @stack('scripts')
</body>
</html>
