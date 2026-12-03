{{-- Glass sidebar of the student dashboard (identity v2). Only real routes; the shared navbar stays for v1 pages. --}}
@php
  $nama = config('identitas.nama');
  $menu = [
    ['href' => '/', 'label' => 'Dashboard', 'key' => 'dashboard', 'icon' => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10'],
    ['href' => '/tantangan', 'label' => 'Tantangan', 'key' => 'tantangan', 'icon' => 'M5 21V4m0 0h11l-2 4 2 4H5', 'dot' => !empty($bilikAktif)],
    ['href' => '/belajar', 'label' => 'Belajar', 'key' => 'belajar', 'icon' => 'M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2zM4 19V5'],
  ];
  $akun = [
    ['href' => '/ruang-tanya', 'label' => 'Ruang Tanya', 'key' => 'ruang-tanya', 'icon' => 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z'],
    ['href' => '/profil', 'label' => 'Profil dan Progres', 'key' => 'profil', 'icon' => 'M20 21a8 8 0 1 0-16 0M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z'],
  ];
  $aktif = $aktif ?? 'dashboard';
  $inisial = mb_strtoupper(mb_substr(trim($user['fullName']), 0, 1));
@endphp
<aside class="v2-side v2-glass v2-glass--side v2-on-dark" data-side data-collapsed="false" aria-label="Navigasi dashboard">
  <div class="v2-side__top">
    <a href="/" class="v2-side__brand" aria-label="{{ $nama }}, dashboard">
      @include('partials.logo-v2', ['size' => 30])
    </a>
    <button type="button" class="v2-side__toggle" data-side-toggle aria-expanded="true" aria-controls="v2-side-nav" aria-label="Ciutkan sidebar">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
    </button>
  </div>

  <nav id="v2-side-nav" class="v2-side__nav" aria-label="Menu peserta">
    <p class="v2-side__label">Belajar</p>
    <ul class="v2-side__list">
      @foreach ($menu as $item)
        <li>
          <a href="{{ $item['href'] }}" class="v2-side__link" data-tip="{{ $item['label'] }}" @if ($aktif === $item['key']) aria-current="page" @endif>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
            <span class="v2-side__text">{{ $item['label'] }}</span>
            @if (!empty($item['dot']))
              <span class="v2-side__dot" role="img" aria-label="Bilik sedang berjalan"></span>
            @endif
          </a>
        </li>
      @endforeach
    </ul>

    <p class="v2-side__label">Akun</p>
    <ul class="v2-side__list">
      @foreach ($akun as $item)
        <li>
          <a href="{{ $item['href'] }}" class="v2-side__link" data-tip="{{ $item['label'] }}" @if ($aktif === $item['key']) aria-current="page" @endif>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
            <span class="v2-side__text">{{ $item['label'] }}</span>
          </a>
        </li>
      @endforeach
      <li>
        <button type="button" class="v2-side__link" data-tip="Masuk token kelas" onclick="window.openJoinTokenModal()">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M13.8 12H3"/></svg>
          <span class="v2-side__text">Masuk token kelas</span>
        </button>
      </li>
    </ul>
  </nav>

  <div class="v2-side__foot">
    <a href="/profil" class="v2-side__user" data-tip="{{ $user['fullName'] }}">
      <span class="v2-side__avatar" aria-hidden="true">{{ $inisial }}</span>
      <span class="v2-side__text v2-side__name">{{ $user['fullName'] }}</span>
    </a>
  </div>
</aside>
