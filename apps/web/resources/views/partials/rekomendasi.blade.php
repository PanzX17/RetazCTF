{{-- Saran tantangan berikutnya dari Penyesuai belajar. Hanya judul, tingkat, dan alasan; tanpa angka rating. --}}
<article class="v2-card v2-continue" data-rekomendasi data-tantangan="{{ $rec['challengeId'] }}" data-metode="{{ $rec['method'] }}" aria-labelledby="judul-rekomendasi">
  <div>
    <p class="v2-eyebrow" id="judul-rekomendasi">Disarankan berikutnya</p>
    <p class="v2-continue__title">
      {{ $rec['title'] }}
      <span class="v2-pill v2-level--{{ strtolower($rec['level']) }}">Tingkat {{ $rec['level'] }}</span>
    </p>
    <p class="v2-dim">{{ $rec['reason'] }}</p>
    <p class="v2-dim v2-small">Ini hanya saran. Anda bebas memilih tantangan lain di katalog.</p>
  </div>
  <a class="v2-btn v2-btn--dashboard" href="/tantangan/{{ rawurlencode($rec['challengeId']) }}/lanjut" data-rekomendasi-buka>Buka tantangan <span aria-hidden="true">→</span></a>
</article>
