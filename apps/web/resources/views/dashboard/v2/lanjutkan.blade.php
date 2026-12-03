{{-- Block 1: where to continue. A running booth first, then the suggested challenge. --}}
<section class="v2-block" data-dash-block aria-labelledby="v2-judul-lanjutkan">
  <h2 class="v2-h3" id="v2-judul-lanjutkan">Lanjutkan</h2>

  @if (!empty($bilikAktif))
    <article class="v2-card v2-continue">
      <div>
        <p class="v2-eyebrow">Bilik sedang berjalan</p>
        <p class="v2-continue__title">{{ $bilikAktif['judul'] ?? 'Bilik praktikum Anda' }}</p>
        <p class="v2-dim">Sisa waktu {{ $bilikAktif['sisaMenit'] }} menit.</p>
      </div>
      <a href="/tantangan/{{ rawurlencode($bilikAktif['challengeId']) }}/lanjut" class="v2-btn v2-btn--dashboard">Lanjutkan praktikum <span aria-hidden="true">→</span></a>
    </article>
  @endif

  @if (!empty($recommendation))
    @include('partials.rekomendasi', ['rec' => $recommendation])
  @endif

  @if (empty($bilikAktif) && empty($recommendation))
    <article class="v2-card v2-continue">
      <div>
        <p class="v2-continue__title">Belum ada sesi yang berjalan.</p>
        <p class="v2-dim">Buka katalog untuk memilih tantangan pertama.</p>
      </div>
      <a href="/tantangan" class="v2-btn v2-btn--dashboard" data-testid="hero-challenges-btn">Buka katalog <span aria-hidden="true">→</span></a>
    </article>
  @endif
</section>
