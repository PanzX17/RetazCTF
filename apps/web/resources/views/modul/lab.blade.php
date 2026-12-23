@extends('layouts.base')

@section('title', 'Lab: ' . $lab['title'] . ' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
  <link rel="stylesheet" href="@aset('/css/lab.css')" />
@endpush

@php
  $bilik = $lab['bilik'];
  $aksi = $lab['primary'];
  $help = $lab['help'];
  $messages = $lab['messages'];
@endphp

@section('body')
<div class="lab-halaman" data-lab
     data-challenge-id="{{ $lab['id'] }}"
     data-mode="{{ $lab['hasBilik'] ? 'lab' : 'content' }}"
     data-next="{{ $lab['next'] }}"
     data-lanjut-label="{{ $lab['nextLabel'] }}"
     @if ($lab['task'] !== null) data-tugas-id="{{ $lab['task']['id'] }}" @endif>

  <header class="lab-kepala">
    <div class="lab-kepala-kiri">
      @include('partials.wordmark', ['href' => '/tantangan'])
      <span class="lab-tingkat">Tingkat {{ $lab['skillLevel'] }}</span>
    </div>
    <div class="lab-kepala-kanan">
      @if ($lab['hasBilik'])
        <p class="lab-status" role="status" data-status-bilik>
          <span class="lab-titik {{ $bilik !== null ? 'is-aktif' : '' }}" aria-hidden="true" data-titik></span>
          <span data-status-teks>
            @if ($bilik !== null)
              berjalan, sisa {{ (int) ceil($bilik['remainingSeconds'] / 60) }} menit
            @else
              belum ada bilik aktif
            @endif
          </span>
        </p>
      @endif
      <a class="btn-secondary btn-sm" href="/tantangan">Keluar dari Lab</a>
    </div>
  </header>

  @include('partials.modul-langkah', ['aktif' => 'lab'])

  <main id="main-content" class="lab-utama {{ $lab['hasBilik'] ? '' : 'lab-satu-zona' }}">
    <h1 class="lab-judul">{{ $lab['title'] }}</h1>

    <div class="lab-tab" role="tablist" aria-label="Zona Lab" data-tab-bar>
      <button type="button" role="tab" id="tab-misi" aria-controls="zona-misi" aria-selected="true" data-tab="misi">Misi</button>
      @if ($lab['hasBilik'])
        <button type="button" role="tab" id="tab-bilik" aria-controls="zona-bilik" aria-selected="false" tabindex="-1" data-tab="bilik">Bilik</button>
      @endif
      <button type="button" role="tab" id="tab-bantuan" aria-controls="zona-bantuan" aria-selected="false" tabindex="-1" data-tab="bantuan">Bantuan</button>
    </div>

    <section class="lab-zona" id="zona-misi" data-blok="misi" data-zona="misi" data-aktif="true" aria-labelledby="tab-misi" role="tabpanel">
      <h2 id="judul-misi" class="modul-sub">Misi</h2>
      <p class="modul-teks">{{ $lab['story'] }}</p>

      @if ($lab['task'] !== null)
        <div class="lab-tugas" data-tugas>
          <p class="lab-tugas-posisi" data-tugas-posisi>Tugas {{ $lab['task']['number'] }} dari {{ $lab['task']['total'] }} &middot; <span data-tugas-poin>{{ $lab['task']['points'] }}</span> poin</p>
          <p class="modul-teks" data-tugas-pertanyaan>{{ $lab['task']['question'] }}</p>
        </div>
      @elseif ($lab['hasBilik'])
        <p class="modul-teks lab-tugas" data-tugas>Tugas: jalankan bilik, temukan flag di aplikasi sasaran, lalu kirimkan di bawah.</p>
      @endif

      <form id="lab-form" class="lab-isian" novalidate data-form @if ($aksi['action'] === 'lanjut') hidden @endif>
        <label for="lab-isian" data-isian-label>{{ $lab['hasBilik'] ? 'Flag' : 'Jawaban' }}</label>
        <input id="lab-isian" name="isian" type="text" autocomplete="off" spellcheck="false" maxlength="160" data-isian
               placeholder="{{ $lab['hasBilik'] ? 'Tempel flag dari bilik di sini' : 'Ketik jawaban Anda' }}"
               @if ($aksi['action'] === 'spawn') disabled @endif />
        <p class="lab-petunjuk-isian">{{ $lab['hasBilik'] ? 'Flag berawalan KANCIL dan unik untuk bilik Anda. Batas 5 kali per menit.' : 'Huruf besar dan kecil tidak dibedakan. Batas 5 percobaan per menit.' }}</p>
      </form>

      <p class="lab-umpan" role="status" aria-live="polite" data-umpan></p>
    </section>

    @if ($lab['hasBilik'])
      <section class="lab-zona" id="zona-bilik" data-blok="bilik" data-zona="bilik" role="tabpanel" aria-labelledby="tab-bilik">
        <h2 class="modul-sub">Bilik</h2>
        <p class="modul-teks">Bilik adalah salinan aplikasi sasaran yang terisolasi dan hanya milik Anda. Bilik berhenti sendiri saat waktunya habis.</p>

        <dl class="lab-fakta">
          <div>
            <dt>Sisa waktu</dt>
            <dd class="lab-waktu" data-timer data-sisa-detik="{{ $bilik['remainingSeconds'] ?? 0 }}">
              @if ($bilik !== null) {{ sprintf('%02d:%02d', intdiv($bilik['remainingSeconds'], 60), $bilik['remainingSeconds'] % 60) }} @else - @endif
            </dd>
          </div>
        </dl>

        @if ($lab['kotak']['tersedia'])
          <div class="lab-kotak" data-kotak-wadah>
            <label class="lab-kotak-pilih" @if ($bilik !== null) hidden @endif data-kotak-pilih>
              <input type="checkbox" data-pakai-kotak />
              Jalankan bersama Kotak Serang (desktop Kali di peramban)
            </label>
            @if ($lab['kotak']['alat'] !== [])
              <p class="lab-catatan">Alat yang disarankan: {{ implode(', ', $lab['kotak']['alat']) }}. Di dalam desktop, aplikasi sasaran ada di http://sasaran:8080.</p>
            @endif
            @if (request()->query('kotak') === 'tidak-aktif')
              <p class="lab-umpan" data-jenis="galat">Kotak Serang tidak aktif. Desktop berhenti sendiri setelah 15 menit tidak dibuka atau saat bilik berakhir. Matikan bilik, lalu jalankan lagi bersama Kotak Serang.</p>
            @endif
          </div>
        @endif

        <div class="lab-bilik-aksi">
          <a class="btn-secondary" data-buka-bilik target="_blank" rel="noopener noreferrer" href="{{ $bilik['url'] ?? '#' }}" @if ($bilik === null) hidden @endif>Buka aplikasi sasaran di tab baru</a>
          @if ($lab['kotak']['tersedia'])
            <a class="btn-secondary" data-buka-kotak target="_blank" rel="noopener noreferrer" href="/tantangan/{{ rawurlencode($lab['id']) }}/kotak" @if (! ($bilik['kotak'] ?? false)) hidden @endif>Buka Kotak Serang di tab baru</a>
          @endif
          <button type="button" class="btn-secondary" data-perpanjang @if ($bilik === null) hidden @endif>Perpanjang waktu</button>
          <button type="button" class="btn-secondary" data-matikan @if ($bilik === null) hidden @endif>Matikan bilik</button>
        </div>
      </section>
    @endif

    <section class="lab-zona" id="zona-bantuan" data-blok="bantuan" data-zona="bantuan" role="tabpanel" aria-labelledby="tab-bantuan">
      <h2 class="modul-sr">Bantuan</h2>

      <div data-petunjuk-wadah data-mode-petunjuk="{{ $help['mode'] }}">
        <h3 class="lab-sub2">Petunjuk</h3>
        <p class="lab-catatan" data-petunjuk-info>
          @if ($help['done'])
            Semua tugas selesai. Petunjuk tidak diperlukan lagi.
          @elseif ($help['mode'] === 'legacy')
            Petunjuk dibuka berurutan. Skor maksimal saat ini: <span data-skor-maks>{{ $help['projected'] }}</span> dari {{ $help['base'] }} poin.
          @else
            Petunjuk dibuka berurutan dan mengurangi poin tugas ini.
          @endif
        </p>
        <ol class="lab-petunjuk-daftar" data-petunjuk-daftar>
          @foreach ($help['hints'] as $hint)
            <li class="lab-petunjuk" data-petunjuk="{{ $hint['level'] }}" data-terbuka="{{ $hint['unlocked'] ? 'true' : 'false' }}">
              <div class="lab-petunjuk-kepala">
                <strong>Petunjuk {{ $hint['level'] }} &middot; {{ $hint['name'] }}</strong>
                <span class="lab-pengurang">mengurangi {{ $hint['cost'] }}% poin</span>
              </div>
              @if ($hint['unlocked'])
                <p class="modul-teks" data-petunjuk-teks>{{ $hint['text'] }}</p>
              @else
                <button type="button" class="btn-secondary" data-buka-petunjuk data-level="{{ $hint['level'] }}" data-pengurang="{{ $hint['cost'] }}" @if (! $hint['canUnlock']) disabled @endif>Buka petunjuk {{ $hint['level'] }}</button>
                @if (! $hint['canUnlock'])
                  <span class="lab-catatan" data-petunjuk-catatan>Buka petunjuk sebelumnya lebih dulu.</span>
                @endif
              @endif
            </li>
          @endforeach
        </ol>
        <p class="lab-umpan" role="status" aria-live="polite" data-petunjuk-status></p>
      </div>

      <div class="lab-pemandu">
        <h3 class="lab-sub2">Pemandu</h3>
        <p class="lab-catatan">Arahan bertahap, bukan jawaban. Bisa keliru, jadi uji sendiri di bilik.</p>
        <ol class="lab-pesan" data-pesan aria-label="Percakapan dengan Pemandu">
          @forelse ($messages as $message)
            <li data-peran="{{ $message['role'] }}">
              <span class="lab-pengirim">{{ $message['role'] === 'user' ? 'Anda' : 'Pemandu' }}</span>
              <p>{{ $message['text'] }}</p>
            </li>
          @empty
            <li class="lab-kosong" data-kosong>Belum ada percakapan.</li>
          @endforelse
        </ol>
        <div class="lab-kirim">
          <form class="lab-form-pemandu" data-form-pemandu novalidate>
            <label for="lab-prompt">Pertanyaan untuk Pemandu</label>
            <textarea id="lab-prompt" rows="2" maxlength="2000" data-prompt></textarea>
            <button type="submit" class="btn-secondary" data-kirim-pemandu>Kirim ke Pemandu</button>
          </form>
          <p class="lab-umpan" role="status" aria-live="polite" data-pemandu-status></p>
        </div>
      </div>
    </section>

    <div class="lab-aksi">
      <button type="submit" form="lab-form" class="btn-primary" data-aksi-utama data-aksi="{{ $aksi['action'] }}">{{ $aksi['label'] }}</button>
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="@aset('/js/lab.js')" defer></script>
  <script src="@aset('/js/lab-bantuan.js')" defer></script>
@endpush
