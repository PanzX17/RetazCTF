{{-- Penanda lima tahap modul. $aktif: pahami|briefing|lab|perbaiki|jelaskan --}}
@php
  $tahap = ['pahami' => 'Pahami', 'briefing' => 'Briefing', 'lab' => 'Lab', 'perbaiki' => 'Perbaiki', 'jelaskan' => 'Jelaskan'];
@endphp
<nav class="modul-langkah" aria-label="Tahap modul">
  <ol>
    @foreach ($tahap as $kunci => $nama)
      <li @if ($kunci === $aktif) aria-current="step" @endif class="{{ $kunci === $aktif ? 'is-aktif' : '' }}"><span>{{ $nama }}</span></li>
    @endforeach
  </ol>
</nav>
