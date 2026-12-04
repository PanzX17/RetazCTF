  <section class="v2-section" id="tantangan" aria-labelledby="v2-judul-tantangan">
    <div class="v2-container">
      <div class="v2-head">
        <span class="v2-eyebrow">Tantangan</span>
        <h2 class="v2-h2" id="v2-judul-tantangan">Celah yang sering muncul di dunia nyata.</h2>
        <p>Tantangan yang tersedia saat ini, lengkap dengan kategori OWASP Top 10 dan tingkatnya.</p>
      </div>

      @if (!empty($tantangan))
        <ul class="v2-grid v2-grid--3">
          @foreach ($tantangan as $t)
            <li class="v2-card v2-card--lift v2-challenge">
              <div class="v2-challenge__meta">
                <span class="v2-pill v2-level--{{ $t['tingkatSlug'] }}">{{ $t['tingkat'] }}</span>
                @if ($t['kategori'] !== '')
                  <span class="v2-challenge__cat v2-mono">{{ $t['kategori'] }}</span>
                @endif
              </div>
              <h3>{{ $t['judul'] }}</h3>
              @if ($t['ringkasan'] !== '')
                <p>{{ $t['ringkasan'] }}</p>
              @endif
              <a href="/tantangan/{{ $t['id'] }}" class="v2-link"@if (empty($sesiAdmin)) data-open-auth-modal="mahasiswa" @endif>Buka tantangan <span aria-hidden="true">→</span></a>
            </li>
          @endforeach
        </ul>
        <p class="v2-more"><a href="/tantangan" class="v2-link" data-open-auth-modal="mahasiswa">Lihat semua tantangan <span aria-hidden="true">→</span></a></p>
      @else
        <p class="v2-dim">Belum ada tantangan yang diterbitkan.</p>
      @endif
    </div>
  </section>
