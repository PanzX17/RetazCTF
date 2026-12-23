@extends('layouts.base')

@section('title', 'Briefing: ' . $modul['title'] . ' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
@endpush

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'tantangan'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah">
      @include('partials.modul-langkah', ['aktif' => 'briefing'])

      <header class="modul-kepala">
        <p class="modul-label">Tahap 2 dari 5 &middot; Tingkat {{ $modul['skillLevel'] }}</p>
        <h1 class="modul-judul">{{ $modul['title'] }}</h1>
        <p class="modul-keterangan">Baca misinya dulu. Pertanyaan tugas muncul satu per satu di Lab.</p>
      </header>

      <section class="modul-blok" data-blok="misi" aria-labelledby="judul-misi">
        <h2 id="judul-misi" class="modul-sub">Misi</h2>
        <p class="modul-teks">{{ $modul['story'] }}</p>
        <dl class="modul-fakta">
          @if ($modul['minutes'] !== null)
            <div><dt>Perkiraan waktu</dt><dd>{{ $modul['minutes'] }} menit</dd></div>
          @endif
          <div>
            <dt>Bilik</dt>
            <dd>
              @if ($modul['hasBilik'])
                Aktif {{ $modul['bilikMinutes'] }} menit, bisa diperpanjang.
              @else
                Tantangan ini tidak memakai bilik.
              @endif
            </dd>
          </div>
        </dl>
      </section>

      <section class="modul-blok" data-blok="tugas" aria-labelledby="judul-tugas">
        <h2 id="judul-tugas" class="modul-sub">Tugas</h2>
        <table class="modul-tabel">
          <caption class="modul-sr">Daftar tugas, jenis jawaban, dan poin</caption>
          <thead>
            <tr><th scope="col">Tugas</th><th scope="col">Jenis jawaban</th><th scope="col">Poin</th></tr>
          </thead>
          <tbody>
            @foreach ($modul['tasks'] as $task)
              <tr data-tugas="{{ $task['number'] }}">
                <th scope="row">Tugas {{ $task['number'] }}</th>
                <td>{{ $task['kind'] }}</td>
                <td>{{ $task['points'] }} poin</td>
              </tr>
            @endforeach
          </tbody>
          @if (count($modul['tasks']) > 1)
            <tfoot>
              <tr><th scope="row" colspan="2">Total</th><td>{{ $modul['totalPoints'] }} poin</td></tr>
            </tfoot>
          @endif
        </table>
      </section>

      <section class="modul-blok" data-blok="aturan" aria-labelledby="judul-aturan">
        <h2 id="judul-aturan" class="modul-sub">Skor dan bantuan</h2>
        <ul class="modul-daftar">
          @if (count($modul['hintCosts']) > 0)
            <li>
              Tiap tugas punya {{ count($modul['hintCosts']) }} petunjuk yang dibuka berurutan. Setiap petunjuk yang dibuka mengurangi poin tugas itu:
              @foreach ($modul['hintCosts'] as $hint)
                {{ $hint['name'] }} {{ $hint['cost'] }}@if (! $loop->last), @else.@endif
              @endforeach
            </li>
          @else
            <li>Tantangan ini belum memiliki petunjuk.</li>
          @endif
          <li>Nilai dan kemajuan terpisah: menyelesaikan tugas dengan semua petunjuk terbuka tetap membuka tugas berikutnya.</li>
          <li>Pemandu hanya memberi arahan bertahap sesuai petunjuk yang sudah Anda buka, bukan jawabannya.</li>
        </ul>
      </section>

      <div class="modul-aksi">
        <a class="btn-primary" data-aksi-utama href="/tantangan/{{ rawurlencode($modul['id']) }}/lab">{{ $modul['hasBilik'] ? 'Buka Lab' : 'Mulai tugas' }}</a>
      </div>
    </div>
  </main>
</div>
@endsection
