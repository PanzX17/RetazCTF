@extends('layouts.peserta')

@section('title', 'Tes Penempatan - '.config('identitas.nama'))
@section('aktif', 'belajar')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/placement.css')" />
@endpush

@section('konten')
<div class="k-halaman">
  <header class="k-halaman__kepala">
    <h1 class="k-halaman__judul">Tes penempatan</h1>
    <p class="k-halaman__ket">
      Beberapa pertanyaan singkat untuk menyarankan tingkat awal Anda. Ini hanya saran dan tidak memengaruhi nilai. Anda bisa melewatinya kapan saja.
    </p>
  </header>

  <section class="k-langkah" data-placement aria-live="polite">
    <p class="k-redup" data-pl-memuat>Memuat pertanyaan.</p>
    <noscript><p class="k-redup">Halaman ini membutuhkan JavaScript. Anda tetap bisa memilih tantangan dari <a href="/tantangan">katalog</a>.</p></noscript>
  </section>

  <div><a href="/tantangan" class="k-btn k-btn--kecil" data-pl-lewati>Lewati dulu</a></div>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/placement.js')" defer></script>
@endpush
