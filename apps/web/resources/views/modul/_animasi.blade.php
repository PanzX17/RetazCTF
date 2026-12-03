{{-- Isi animasi alur serangan (pelaku, langkah, kendali). Dipakai Pahami dan Jelaskan; pemanggil menyediakan <section>, data-animasi, serta $steps dan $actors. --}}
@if (count($steps) === 0)
  <p class="modul-teks modul-kosong">Animasi alur serangan untuk tantangan ini belum tersedia.</p>
@else
  @if (count($actors) > 0)
    <p class="modul-pelaku">Pelaku: {{ implode(', ', $actors) }}</p>
  @endif
  <ol class="modul-langkah-daftar">
    @foreach ($steps as $i => $step)
      <li data-langkah="{{ $i + 1 }}">
        <span class="modul-arah">{{ $step['from'] }} &rarr; {{ $step['to'] }}</span>
        <span class="modul-langkah-teks">{{ $step['text'] }}</span>
      </li>
    @endforeach
  </ol>
  <div class="modul-kendali">
    <button type="button" class="btn-secondary" data-langkah-berikutnya>Langkah berikutnya</button>
    <p class="modul-status" role="status" aria-live="polite" data-status>Langkah 1 dari {{ count($steps) }}</p>
  </div>
@endif
