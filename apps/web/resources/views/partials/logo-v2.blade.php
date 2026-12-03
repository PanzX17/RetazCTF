{{--
  Logo RetazCTF (identity v2): diamond mark icon.
  Replaces the provisional SVG shield placeholder.
  Params: $size (px, default 32), $tampilkanNama (bool, default true).
--}}
@php
  $nama = config('identitas.nama');
  $ukuran = (int) ($size ?? 32);
  $denganNama = (bool) ($tampilkanNama ?? true);
@endphp
<span class="v2-logo">
  <img
    src="/brand/retazctf-icon.png"
    alt="RetazCTF"
    width="{{ $ukuran }}"
    height="{{ $ukuran }}"
    style="width:{{ $ukuran }}px;height:{{ $ukuran }}px;object-fit:contain;display:inline-block;vertical-align:middle;flex-shrink:0;"
    @if ($denganNama) aria-hidden="true" @else role="img" aria-label="{{ $nama }}" @endif
  />
  @if ($denganNama)
    <span class="v2-logo-name">{{ $nama }}</span>
  @endif
</span>
