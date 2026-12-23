@extends('layouts.base')

@section('title', 'Jelaskan: ' . $jl['title'] . ' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
@endpush

@php
  $saved = $jl['saved'];
  $aksi = $saved !== null ? ['lanjut', 'Selesai, kembali ke Tantangan'] : ['kirim', 'Kirim penjelasan'];
@endphp

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'tantangan'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah" data-jelaskan
         data-challenge-id="{{ $jl['id'] }}"
         data-next="/tantangan"
         data-versi-maks="{{ $jl['maxVersions'] }}">
      @include('partials.modul-langkah', ['aktif' => 'jelaskan'])

      <header class="modul-kepala">
        <p class="modul-label">Tahap 5 dari 5 &middot; Tingkat {{ $jl['skillLevel'] }}</p>
        <h1 class="modul-judul">{{ $jl['title'] }}</h1>
        <p class="modul-keterangan">Ulangi alurnya, baca rangkumannya, lalu jelaskan dengan kata-kata Anda sendiri.</p>
      </header>

      <section class="modul-blok" data-blok="replay" aria-labelledby="judul-replay"
               @if (count($jl['steps']) > 0) data-animasi data-total="{{ count($jl['steps']) }}" data-url="/api/challenges/{{ rawurlencode($jl['id']) }}/modul/jelaskan/animasi-selesai" @endif>
        <h2 id="judul-replay" class="modul-sub">Ulangi alur serangan</h2>
        @include('modul._animasi', ['steps' => $jl['steps'], 'actors' => $jl['actors']])
      </section>

      <section class="modul-blok" data-blok="rangkuman" aria-labelledby="judul-rangkuman">
        <h2 id="judul-rangkuman" class="modul-sub">Rangkuman</h2>
        @if ($jl['cards'] === null)
          <p class="modul-teks modul-kosong">Rangkuman untuk tantangan ini belum tersedia.</p>
        @else
          <div class="modul-rangkuman">
            @foreach ($jl['cards'] as $key => $card)
              <article class="modul-kartu-ringkas" data-kartu="{{ $key }}">
                <h3>{{ $card['title'] }}</h3>
                @foreach ($card['items'] as $item)
                  <p><strong>{{ $item['label'] }}.</strong> {{ $item['text'] }}@if (count($item['motif']) > 0) <span class="modul-motif">Motif: {{ implode(', ', $item['motif']) }}</span>@endif</p>
                @endforeach
              </article>
            @endforeach
          </div>
        @endif
      </section>

      <section class="modul-blok" data-blok="penjelasan" aria-labelledby="judul-penjelasan">
        <h2 id="judul-penjelasan" class="modul-sub">Penjelasan Anda</h2>
        <p class="modul-teks">Tulis 3 sampai 5 kalimat: apa celahnya, apa dampaknya, dan bagaimana memperbaikinya. Penjelasan ini dapat dibaca dosen dan dianalisis layanan AI untuk memberi saran. Saran itu bukan nilai: dosen yang menilai.</p>

        <form class="modul-form" data-form novalidate>
          <label for="penjelasan">Penjelasan</label>
          <textarea id="penjelasan" name="penjelasan" rows="6" maxlength="{{ $jl['limits']['maxChars'] }}" data-penjelasan
                    @if ($saved !== null) readonly @endif
                    aria-describedby="penjelasan-hitung penjelasan-umpan">{{ $saved['text'] ?? '' }}</textarea>
          <p class="modul-catatan" id="penjelasan-hitung" data-hitung>0 kalimat, 0 karakter</p>
          <p class="modul-catatan" data-peringatan hidden>Lebih dari 5 kalimat boleh, tetapi usahakan tetap ringkas.</p>
        </form>

        <p class="modul-umpan" id="penjelasan-umpan" role="status" aria-live="polite" data-umpan></p>
        <p class="modul-catatan" data-versi="{{ $saved['version'] ?? 0 }}" @if ($saved === null) hidden @endif>
          Tersimpan sebagai versi <span data-versi-angka>{{ $saved['version'] ?? 0 }}</span> dari maksimal {{ $jl['maxVersions'] }}. Versi terakhir yang dipakai.
        </p>
        <div>
          <button type="button" class="btn-secondary" data-ubah @if ($saved === null) hidden @endif>Ubah penjelasan</button>
          <button type="button" class="btn-secondary" data-saran @if ($saved === null || $jl['suggestion'] !== null) hidden @endif>Minta saran otomatis</button>
        </div>
        <div class="modul-saran" data-saran-kotak @if ($jl['suggestion'] === null) hidden @endif>
          <h3 class="modul-sub">Saran otomatis, bukan nilai</h3>
          <p class="modul-teks" data-saran-teks>{{ $jl['suggestion']['feedback'] ?? '' }}</p>
        </div>
      </section>

      <div class="modul-aksi">
        <button type="button" class="btn-primary" data-aksi-utama data-aksi="{{ $aksi[0] }}">{{ $aksi[1] }}</button>
      </div>
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="@aset('/js/kalimat.js')" defer></script>
  <script src="@aset('/js/modul-pahami.js')" defer></script>
  <script src="@aset('/js/jelaskan.js')" defer></script>
@endpush
