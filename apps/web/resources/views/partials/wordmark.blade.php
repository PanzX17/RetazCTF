@php
  // The accent sits on the trailing "CTF" when the name has one (KEPUTUSAN butir 31).
  $wmNama = (string) config('identitas.nama');
  $wmAksen = str_ends_with($wmNama, 'CTF') ? 'CTF' : '';
  $wmDepan = $wmAksen === '' ? $wmNama : substr($wmNama, 0, -3);
@endphp
<a href="{{ $href ?? '/' }}" class="wordmark" aria-label="{{ $wmNama }}, kembali ke beranda">
  <span>{{ $wmDepan }}</span>@if ($wmAksen !== '')<span class="wordmark-c">{{ $wmAksen }}</span>@endif
</a>
