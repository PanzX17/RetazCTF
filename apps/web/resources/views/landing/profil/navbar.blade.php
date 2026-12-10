{{-- Floating glass navbar of the public landing (identity v2). The shared universal-navbar stays for the v1 pages. --}}
@php
  $nama = config('identitas.nama');
  $menu = [
    ['id' => 'beranda', 'label' => 'Beranda', 'icon' => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10'],
    ['id' => 'jaminan', 'label' => 'Jaminan', 'icon' => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10'],
    ['id' => 'alur', 'label' => 'Cara kerja', 'icon' => 'M4 6h16M4 12h16M4 18h10'],
    ['id' => 'tantangan', 'label' => 'Tantangan', 'icon' => 'M5 21V4m0 0h11l-2 4 2 4H5', 'mega' => true],
    ['id' => 'faq', 'label' => 'Tanya jawab', 'icon' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01'],
  ];
@endphp
<header class="v2-nav-wrap">
  <div class="v2-nav v2-glass v2-glass--nav v2-on-dark" data-nav data-open="false">
    <a href="/" class="v2-nav__brand" aria-label="{{ $nama }}, beranda">
      @include('partials.logo-v2', ['size' => 30])
    </a>

    <button type="button" class="v2-nav__burger" data-nav-toggle aria-expanded="false" aria-controls="v2-nav-panel" aria-label="Buka menu">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>

    <div class="v2-nav__panel" id="v2-nav-panel">
      <nav aria-label="Navigasi utama">
        <ul class="v2-nav__list">
          @foreach ($menu as $item)
            <li>
              @if (!empty($item['mega']))
                <button type="button" class="v2-nav__link" data-spy="{{ $item['id'] }}" data-mega-toggle aria-expanded="false" aria-controls="v2-mega-tantangan">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                  {{ $item['label'] }}
                  <svg class="v2-nav__chev" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
              @else
                <a href="#{{ $item['id'] }}" class="v2-nav__link" data-spy="{{ $item['id'] }}">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item['icon'] }}"/></svg>
                  {{ $item['label'] }}
                </a>
              @endif
            </li>
          @endforeach
        </ul>
      </nav>

      <div class="v2-nav__actions">
        @if (! empty($sesiAdmin))
          <a href="{{ \App\Support\AdminLoginPath::to() }}" class="v2-nav__cta" data-testid="nav-admin-btn">Dashboard Admin <span aria-hidden="true">→</span></a>
        @else
          <a href="/masuk" class="v2-nav__login" data-testid="nav-login-btn" data-open-auth-modal="mahasiswa">Masuk</a>
          <a href="/daftar" class="v2-nav__cta" data-testid="nav-register-btn">Mulai berlatih <span aria-hidden="true">→</span></a>
        @endif
      </div>
    </div>

    <div class="v2-mega" id="v2-mega-tantangan" data-mega data-open="false">
      <div class="v2-mega__inner">
        @if (!empty($tantangan))
          <ul class="v2-mega__grid">
            @foreach ($tantangan as $t)
              <li>
                <a href="/tantangan/{{ $t['id'] }}" class="v2-mega__item" data-mega-item @if (empty($sesiAdmin)) data-open-auth-modal="mahasiswa" @endif>
                  @php($teaser = (string) ($t['navTeaser'] ?? ''))
                  @if ($teaser !== '' && mb_strlen($teaser) <= \App\Support\PublicChallengeCard::TEASER_LIMIT)
                    <span class="v2-mega__badge">@if ($t['kategori'] !== '') {{ $t['kategori'] }} · @endif{{ $t['tingkat'] }}</span>
                    <span class="v2-mega__title">{{ $t['judul'] }}</span>
                    <span class="v2-mega__teaser">{{ $teaser }}</span>
                  @else
                    <span class="v2-mega__title">{{ $t['judul'] }}</span>
                    <span class="v2-mega__desc">
                      @if ($t['kategori'] !== '') {{ $t['kategori'] }} · @endif{{ $t['tingkat'] }}
                    </span>
                  @endif
                </a>
              </li>
            @endforeach
          </ul>
          <a href="/tantangan" class="v2-mega__all" data-mega-item data-open-auth-modal="mahasiswa">Lihat semua tantangan <span aria-hidden="true">→</span></a>
        @else
          <p class="v2-mega__empty">Belum ada tantangan yang diterbitkan.</p>
        @endif
      </div>
    </div>
  </div>
</header>
