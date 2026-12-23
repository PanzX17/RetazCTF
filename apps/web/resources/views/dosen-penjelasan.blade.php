@extends('layouts.peserta')

@section('title', 'Penjelasan Mahasiswa - '.config('identitas.nama'))
@section('aktif', 'dosen')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
@endpush

@section('konten')
    <div class="modul-wadah" data-dosen-penjelasan data-class-id="{{ $classId }}">
      <header class="modul-kepala">
        <p class="modul-label"><a href="/dosen">Kembali ke Dasbor Dosen</a></p>
        <h1 class="modul-judul">Penjelasan mahasiswa</h1>
        <p class="modul-keterangan">{{ $className }}. Skor dari layanan AI hanya saran. Nilai yang berlaku adalah keputusan Anda.</p>
      </header>

      <section class="modul-blok" data-blok="kesepakatan" aria-labelledby="judul-kesepakatan">
        <h2 id="judul-kesepakatan" class="modul-sub">Kesepakatan saran AI dan keputusan Anda</h2>
        <p class="modul-teks" data-kappa role="status" aria-live="polite">Memuat...</p>
      </section>

      <section class="modul-blok" data-blok="daftar" aria-labelledby="judul-daftar">
        <h2 id="judul-daftar" class="modul-sub">Penjelasan terbaru</h2>
        <p class="modul-teks" data-umpan role="status" aria-live="polite"></p>
        <div data-daftar></div>
      </section>
    </div>
@endsection

@push('scripts')
  <script src="@aset('/js/dosen-penjelasan.js')" defer></script>
@endpush
