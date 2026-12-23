@extends('layouts.base')

@section('title', 'Pahami: ' . $modul['title'] . ' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
@endpush

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'tantangan'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah">
      @include('partials.modul-langkah', ['aktif' => 'pahami'])

      <header class="modul-kepala">
        <p class="modul-label">Tahap 1 dari 5 &middot; Tingkat {{ $modul['skillLevel'] }}</p>
        <h1 class="modul-judul">{{ $modul['title'] }}</h1>
        <p class="modul-keterangan">Pahami dulu apa yang diserang dan mengapa serangannya berhasil, sebelum membuka bilik.</p>
      </header>

      <section class="modul-blok" data-blok="cerita" aria-labelledby="judul-cerita">
        <h2 id="judul-cerita" class="modul-sub">Latar cerita</h2>
        <p class="modul-teks">{{ $modul['story'] }}</p>
      </section>

      <section class="modul-blok" data-blok="kartu" aria-labelledby="judul-kartu">
        <h2 id="judul-kartu" class="modul-sub">Kartu Serangan</h2>
        @if ($modul['card'] === null)
          <p class="modul-teks modul-kosong">Kartu Serangan untuk tantangan ini belum tersedia.</p>
        @else
          <dl class="modul-kartu">
            @foreach ($modul['card'] as $slot)
              <div class="modul-slot" data-slot="{{ $slot['key'] }}">
                <dt>{{ $slot['label'] }}</dt>
                <dd>
                  {{ $slot['text'] }}
                  @if (count($slot['motif']) > 0)
                    <span class="modul-motif">Motif: {{ implode(', ', $slot['motif']) }}</span>
                  @endif
                </dd>
              </div>
            @endforeach
          </dl>
        @endif
      </section>

      <section class="modul-blok" data-blok="animasi" aria-labelledby="judul-animasi" @if ($modul['videoSimulation']) data-video-simulasi @endif
               @if (count($modul['steps']) > 0) data-animasi data-total="{{ count($modul['steps']) }}" data-url="/api/challenges/{{ rawurlencode($modul['id']) }}/modul/pahami/animasi-selesai" @endif>
        <h2 id="judul-animasi" class="modul-sub">Alur serangan</h2>
        @include('modul._animasi', ['steps' => $modul['steps'], 'actors' => $modul['actors']])
      </section>

      <div class="modul-aksi">
        <a class="btn-primary" data-aksi-utama href="/tantangan/{{ rawurlencode($modul['id']) }}/briefing">Lanjut ke Briefing</a>
      </div>
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="@aset('/js/modul-pahami.js')" defer></script>
@endpush
