@extends('layouts.base')

@section('title', 'Kuis Kelas - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="/css/modul.css" />
@endpush

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'dosen'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah">
      <header class="modul-kepala">
        <p class="modul-label"><a href="/dosen">Kembali ke Dasbor Dosen</a></p>
        <h1 class="modul-judul">Kuis kelas</h1>
        <p class="modul-keterangan">Kuis hanya terlihat oleh mahasiswa kelas yang Anda pilih, {{ $reviewRequired ? 'setelah disetujui admin' : 'setelah diterbitkan' }}.</p>
      </header>

      <section class="modul-blok" aria-labelledby="judul-daftar">
        <h2 id="judul-daftar" class="modul-sub">Daftar kuis</h2>
        @if (session('success'))
          <div class="notice-box notice-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
          <div class="notice-box notice-error" role="alert">{{ session('error') }}</div>
        @endif
        <p><a href="/dosen/kuis/baru" class="btn-primary btn-sm">Buat kuis baru</a></p>

        @forelse ($quizzes as $quiz)
          <article class="panel">
            <h3 class="heading-md">{{ $quiz->title }}</h3>
            <p class="text-sm text-muted">
              {{ $labels[$quiz->status] ?? $quiz->status }}
              · {{ ($classNames[$quiz->id] ?? collect())->pluck('name')->implode(', ') ?: 'Belum ada kelas' }}
            </p>
            @if ($quiz->review_note)
              <p class="text-sm">Catatan admin: {{ $quiz->review_note }}</p>
            @endif
            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px">
              <a href="/dosen/kuis/{{ $quiz->id }}/ubah" class="btn-secondary btn-sm">Ubah</a>
              @foreach (array_filter([
                  'ajukan' => $quiz->status === 'draft' ? ($reviewRequired ? 'Ajukan tinjauan' : 'Terbitkan') : null,
                  'draf' => $quiz->status !== 'draft' ? 'Jadikan draf' : null,
                  'arsip' => $quiz->status !== 'archived' ? 'Arsipkan' : null,
              ]) as $aksi => $label)
                <form method="POST" action="/dosen/kuis/{{ $quiz->id }}/status">
                  @csrf
                  <input type="hidden" name="aksi" value="{{ $aksi }}" />
                  <button type="submit" class="btn-secondary btn-sm">{{ $label }}</button>
                </form>
              @endforeach
            </div>
          </article>
        @empty
          <p class="modul-teks">Belum ada kuis.</p>
        @endforelse
      </section>
    </div>
  </main>
</div>
@endsection
