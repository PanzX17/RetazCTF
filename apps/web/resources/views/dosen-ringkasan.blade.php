@extends('layouts.base')

@section('title', 'Ringkasan Kelas - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="/css/modul.css" />
@endpush

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'dosen'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah" data-dosen-ringkasan data-class-id="{{ $classId }}">
      <header class="modul-kepala">
        <p class="modul-label"><a href="/dosen">Kembali ke Dasbor Dosen</a></p>
        <h1 class="modul-judul">Ringkasan kelas</h1>
        <p class="modul-keterangan">{{ $className }}. Ringkasan dibuat dari data agregat tanpa nama dan tanpa isi percakapan. Semuanya hanya usulan; Anda yang memutuskan.</p>
      </header>

      <section class="modul-blok" data-blok="ringkasan" aria-labelledby="judul-ringkasan">
        <h2 id="judul-ringkasan" class="modul-sub">Ringkasan dari asisten AI</h2>
        <p class="modul-teks" data-ringkasan role="status" aria-live="polite">Memuat...</p>
        <div data-rincian></div>
        <button type="button" class="btn-secondary btn-sm" data-buat>Buat ringkasan baru</button>
      </section>

      <section class="modul-blok" data-blok="aturan" aria-labelledby="judul-aturan">
        <h2 id="judul-aturan" class="modul-sub">Pembanding: aturan ambang</h2>
        <p class="modul-teks" data-aturan-ket></p>
        <div data-aturan></div>
      </section>

      <section class="modul-blok" data-blok="draf" aria-labelledby="judul-draf">
        <h2 id="judul-draf" class="modul-sub">Draf umpan balik</h2>
        <p class="modul-teks" data-draf-ket>Draf tidak dikirim ke mahasiswa sebelum Anda menyetujuinya.</p>
        <div data-draf></div>
      </section>
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="/js/dosen-ringkasan.js" defer></script>
@endpush
