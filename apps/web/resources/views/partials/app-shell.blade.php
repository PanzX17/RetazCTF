@php
  if ($user['role'] === 'admin') {
    $navItems = [
      ['href' => \App\Support\AdminLoginPath::to(), 'label' => 'Dashboard SOC', 'key' => 'soc'],
      ['href' => '/tantangan', 'label' => 'Tantangan', 'key' => 'tantangan'],
      ['href' => '/ruang-tanya', 'label' => 'Ruang Tanya', 'key' => 'ruang-tanya'],
      ['href' => '/bilik', 'label' => 'Kerangka Bilik', 'key' => 'bilik'],
    ];
  } elseif ($user['role'] === 'dosen') {
    $navItems = [
      ['href' => '/dosen', 'label' => 'Kelas & Evaluasi', 'key' => 'dosen'],
      ['href' => '/tantangan', 'label' => 'Tantangan', 'key' => 'tantangan'],
      ['href' => '/ruang-tanya', 'label' => 'Ruang Tanya', 'key' => 'ruang-tanya'],
      ['href' => '/bilik', 'label' => 'Kerangka Bilik', 'key' => 'bilik'],
    ];
  } else {
    $navItems = [
      ['href' => '/', 'label' => 'Beranda', 'key' => 'beranda'],
      ['href' => '/tantangan', 'label' => 'Tantangan', 'key' => 'tantangan'],
      ['href' => '/profil', 'label' => 'Profil & Progres', 'key' => 'profil'],
      ['href' => '/ruang-tanya', 'label' => 'Ruang Tanya', 'key' => 'ruang-tanya'],
      ['href' => '/bilik', 'label' => 'Kerangka Bilik', 'key' => 'bilik'],
    ];
  }
@endphp
<div class="app-shell">
  <aside class="side-nav" aria-label="Navigasi utama">
    <div>
      @include('partials.wordmark', ['href' => $user['role'] === 'admin' ? \App\Support\AdminLoginPath::to() : ($user['role'] === 'dosen' ? '/dosen' : '/')])
      <div class="text-sm text-muted" style="margin-top: 4px">
        Laboratorium Keamanan Siber
      </div>
    </div>

    <nav class="nav-list" aria-label="Menu platform">
      @foreach ($navItems as $item)
        <a
          href="{{ $item['href'] }}"
          class="nav-link"
          @if (($currentPath ?? '') === $item['key']) aria-current="page" @endif
        >
          {{ $item['label'] }}
        </a>
      @endforeach
    </nav>

    <div
      style="
        margin-top: auto;
        padding-top: 16px;
        border-top: 1px solid var(--garis);
        display: flex;
        flex-direction: column;
        gap: 12px;
      "
    >
      <a
        href="/profil"
        class="reflective-avatar-trigger"
        title="Buka Halaman Profil & Rekam Jejak"
        aria-label="Lihat Profil"
        style="text-decoration: none;"
      >
        <div class="reflective-avatar-trigger-badge">
          {{ mb_strtoupper(mb_substr(trim($user['fullName']), 0, 1)) }}
        </div>
        <div style="min-width: 0; flex: 1;">
          <div class="text-sm" style="font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--tinta);">
            {{ $user['fullName'] }}
          </div>
          <div class="text-xs text-muted" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
            {{ $user['email'] }}
          </div>
          <div style="margin-top: 4px; display: flex; gap: 4px; align-items: center; flex-wrap: wrap;">
            <span class="stamp-badge font-mono" style="font-size: 10px; padding: 1px 5px;">{{ $user['role'] }}</span>
            <span style="font-size: 11px; color: var(--aksen); font-weight: 500;">Profil &amp; Skor &rarr;</span>
          </div>
        </div>
      </a>

      <div style="display: flex; flex-direction: column; gap: 8px">
        <form action="/api/auth/logout" method="POST">
          @csrf
          <button
            type="submit"
            class="btn-secondary btn-sm"
            style="width: 100%"
          >
            Keluar dari Sesi
          </button>
        </form>
      </div>
    </div>
  </aside>

  <main id="main-content" class="shell-main">
    {!! $slotContent ?? ($slot ?? '') !!}
  </main>
</div>

<!-- Modal Kartu Profil Reflektif (React Bits ReflectiveCard) untuk seluruh user di dashboard -->
<div
  id="reflective-profile-modal"
  class="reflective-profile-modal-backdrop"
  aria-hidden="true"
  onclick="if (event.target === this) window.closeReflectiveProfileModal('reflective-profile-modal')"
>
  <div class="reflective-profile-modal-dialog">
    <button
      type="button"
      class="reflective-profile-close-btn"
      onclick="window.closeReflectiveProfileModal('reflective-profile-modal')"
      aria-label="Tutup"
      title="Tutup Kartu"
    >
      &times;
    </button>
    @include('partials.reflective-card', [
      'user' => $user,
      'width' => 320,
      'height' => 480,
      'tiltStrength' => 14,
      'metalness' => 1.0,
      'roughness' => 0.28,
      'blurStrength' => 6.0,
      'glare' => 0.6,
      'shine' => 1.2,
    ])
  </div>
</div>

