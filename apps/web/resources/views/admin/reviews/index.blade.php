@extends('admin.layouts.admin-shell')

@section('title', 'Tinjauan Kuis - Panel Admin '.config('identitas.nama'))

@section('content')
<div class="space-y-6">
  <div>
    <h1 class="text-xl font-bold text-white">Tinjauan Kuis Dosen</h1>
    <p class="text-xs text-slate-400 mt-1">Setujui atau tolak kuis sebelum dilihat mahasiswa. Isi kuis hanya diubah oleh dosennya.</p>
  </div>

  @if (session('success'))
    <div role="status" class="p-3 rounded text-xs bg-emerald-950/80 text-emerald-300 border border-emerald-800">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div role="alert" class="p-3 rounded text-xs bg-rose-950/60 text-rose-200 border border-rose-800">{{ session('error') }}</div>
  @endif

  <section class="border border-slate-800 rounded-lg p-4 space-y-3" aria-labelledby="judul-antrean">
    <h2 id="judul-antrean" class="text-sm font-bold text-white">Menunggu tinjauan ({{ $quizzes->count() }})</h2>
    @forelse ($quizzes as $quiz)
      <div class="flex items-center justify-between gap-3 border-t border-slate-800 pt-3">
        <div>
          <div class="text-sm font-semibold text-white">{{ $quiz->title }}</div>
          <div class="text-[11px] text-slate-400">{{ $quiz->full_name }} · {{ \Carbon\CarbonImmutable::parse($quiz->updated_at, 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
        </div>
        <a href="{{ route('admin.reviews.show', $quiz->id) }}" class="px-3 py-1.5 text-xs text-slate-200 bg-slate-800 border border-slate-700 rounded">Tinjau</a>
      </div>
    @empty
      <p class="text-xs text-slate-400">Tidak ada kuis yang menunggu.</p>
    @endforelse
  </section>

  <section class="border border-slate-800 rounded-lg p-4 space-y-3" aria-labelledby="judul-sakelar">
    <h2 id="judul-sakelar" class="text-sm font-bold text-white">Kewajiban tinjauan: {{ $required ? 'aktif' : 'mati' }}</h2>
    <p class="text-xs text-slate-400">
      {{ $required
          ? 'Kuis yang diajukan dosen menunggu persetujuan Anda.'
          : 'Kuis yang diajukan dosen langsung terbit. Kuis yang sudah ada di antrean tetap menunggu keputusan Anda.' }}
    </p>
    <form method="POST" action="{{ route('admin.reviews.requirement') }}" class="flex flex-wrap items-end gap-3"
          data-confirm="{{ $required ? 'Matikan kewajiban tinjauan? Kuis dosen akan terbit tanpa Anda periksa.' : 'Wajibkan tinjauan lagi?' }}">
      @csrf
      <input type="hidden" name="wajib" value="{{ $required ? '0' : '1' }}" />
      <div>
        <label for="review-totp" class="block text-[11px] text-slate-400 mb-1">Kode autentikator (6 angka)</label>
        <input id="review-totp" name="totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" required pattern="^[0-9]{6}$" maxlength="6"
               class="bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-1.5" />
      </div>
      <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-slate-200 bg-slate-800 border border-slate-700 rounded">
        {{ $required ? 'Matikan kewajiban' : 'Wajibkan tinjauan' }}
      </button>
    </form>
  </section>
</div>
@endsection
