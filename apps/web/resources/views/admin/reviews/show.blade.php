@extends('admin.layouts.admin-shell')

@section('title', 'Tinjau Kuis - Panel Admin '.config('identitas.nama'))

@section('content')
<div class="space-y-6">
  <div>
    <a href="{{ route('admin.reviews.index') }}" class="text-xs text-slate-400">&larr; Kembali ke antrean</a>
    <h1 class="text-xl font-bold text-white mt-1">{{ $quiz->title }}</h1>
    <p class="text-xs text-slate-400 mt-1">{{ $lecturer }} · {{ $classes->implode(', ') ?: 'Belum ada kelas' }} · {{ $quiz->owasp_category }} · {{ $quiz->skill_level }} · {{ $quiz->estimated_minutes }} menit</p>
  </div>

  <section class="border border-slate-800 rounded-lg p-4 space-y-2 text-xs text-slate-200" aria-labelledby="judul-cerita">
    <h2 id="judul-cerita" class="text-sm font-bold text-white">Cerita dan kartu serangan</h2>
    <p>{{ $quiz->summary }}</p>
    <p class="whitespace-pre-line">{{ $quiz->story }}</p>
    <dl class="space-y-1">
      @foreach (['target' => 'Target', 'celah' => 'Celah', 'cara_kerja' => 'Cara kerja', 'keuntungan' => 'Keuntungan penyerang', 'pertahanan' => 'Pertahanan'] as $key => $label)
        <div><dt class="inline font-semibold text-slate-400">{{ $label }}:</dt> <dd class="inline">{{ $card[$key] ?? '-' }}</dd></div>
      @endforeach
    </dl>
  </section>

  <section class="border border-slate-800 rounded-lg p-4 space-y-3 text-xs text-slate-200" aria-labelledby="judul-tugas">
    <h2 id="judul-tugas" class="text-sm font-bold text-white">Tugas dan petunjuk</h2>
    <p class="text-slate-400">Kunci jawaban tidak ditampilkan karena hanya disimpan sebagai hash.</p>
    @foreach ($tasks as $i => $task)
      <div class="border-t border-slate-800 pt-3">
        <div class="font-semibold">Tugas {{ $i + 1 }} ({{ $task['base_points'] }} poin): {{ $task['question'] }}</div>
        <ol class="list-decimal pl-5 mt-1 text-slate-300">
          @foreach ($task['hints'] as $hint)
            <li>{{ $hint }}</li>
          @endforeach
        </ol>
      </div>
    @endforeach
  </section>

  <section class="border border-slate-800 rounded-lg p-4" aria-labelledby="judul-keputusan">
    <h2 id="judul-keputusan" class="text-sm font-bold text-white">Keputusan</h2>
    @if ($errors->any())
      <p role="alert" class="text-xs text-rose-300 mt-2">{{ $errors->first() }}</p>
    @endif
    <form method="POST" action="{{ route('admin.reviews.decide', $quiz->id) }}" class="space-y-3 mt-2">
      @csrf
      <input type="hidden" name="versi" value="{{ $quiz->updated_at }}" />
      <div>
        <label for="catatan" class="block text-[11px] text-slate-400 mb-1">Catatan untuk dosen (wajib saat menolak)</label>
        <textarea id="catatan" name="catatan" rows="2" maxlength="500" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2">{{ old('catatan') }}</textarea>
      </div>
      <div class="flex gap-3">
        <button type="submit" name="keputusan" value="setujui" class="px-4 py-2 text-xs font-bold text-slate-950 bg-emerald-400 rounded">Setujui dan terbitkan</button>
        <button type="submit" name="keputusan" value="tolak" class="px-4 py-2 text-xs font-semibold text-slate-200 bg-slate-800 border border-slate-700 rounded">Tolak</button>
      </div>
    </form>
  </section>
</div>
@endsection
