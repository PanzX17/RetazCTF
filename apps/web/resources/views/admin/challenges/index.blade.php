@extends('admin.layouts.admin-shell')

@section('title', 'Manajemen Tantangan & AI Generator - Panel Admin '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .challenge-panel {
    background-color: var(--kertas-2);
    color: var(--tinta);
    border-radius: 8px;
    padding: 24px;
    border: 1px solid var(--garis);
  }
</style>
@endpush

@section('content')
<div class="challenge-panel space-y-6">

  {{-- Header Halaman --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5">
    <div>
      <div class="flex items-center gap-3">
        <svg class="w-6 h-6 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
        </svg>
        <h1 class="text-xl font-bold tracking-tight text-white">
          Manajemen Tantangan &amp; AI Generator
        </h1>
      </div>
      <p class="text-xs text-slate-400 mt-1">
        Kelola katalog laboratorium virtual, buat tantangan otomatis menggunakan AI Penyusun (Peran 2), dan ekspor spesifikasi YAML.
      </p>
    </div>

    <div class="flex items-center gap-3">
      <a href="{{ \App\Support\AdminLoginPath::base() }}/tantangan/buat"
         class="px-4 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-semibold transition-colors flex items-center gap-2 shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
        </svg>
        <span>Buat Tantangan Baru dengan AI</span>
      </a>
    </div>
  </div>

  {{-- Kartu Ringkasan Metrik --}}
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
    <div class="bg-slate-900/90 border border-slate-800 rounded-lg p-4">
      <div class="text-xs font-medium text-slate-400">Total Tantangan</div>
      <div class="text-2xl font-bold text-white mt-1">{{ number_format($stats['total']) }}</div>
      <div class="text-[11px] text-slate-500 mt-0.5">Seluruh katalog laboratorium</div>
    </div>

    <div class="bg-slate-900/90 border border-slate-800 rounded-lg p-4">
      <div class="text-xs font-medium text-slate-400">Tantangan Aktif / Terbit</div>
      <div class="text-2xl font-bold text-emerald-400 mt-1">{{ number_format($stats['published']) }}</div>
      <div class="text-[11px] text-emerald-500/80 mt-0.5">Dapat diakses mahasiswa</div>
    </div>

    <div class="bg-slate-900/90 border border-slate-800 rounded-lg p-4">
      <div class="text-xs font-medium text-slate-400">Draf &amp; Tinjauan</div>
      <div class="text-2xl font-bold text-amber-400 mt-1">{{ number_format($stats['draft']) }}</div>
      <div class="text-[11px] text-amber-500/80 mt-0.5">Menunggu publikasi dosen/admin</div>
    </div>

    <div class="bg-slate-900/90 border border-slate-800 rounded-lg p-4">
      <div class="text-xs font-medium text-slate-400">Total Skor Tersedia</div>
      <div class="text-2xl font-bold text-sky-400 mt-1">{{ number_format($stats['total_points']) }} <span class="text-xs font-normal text-slate-400">poin</span></div>
      <div class="text-[11px] text-sky-500/80 mt-0.5">Akumulasi bobot praktikum</div>
    </div>
  </div>

  {{-- Formulir Filter & Pencarian --}}
  <div class="bg-slate-900/60 border border-slate-800/80 rounded-lg p-3.5">
    <form method="GET" action="{{ route('admin.challenges.index') }}" class="grid grid-cols-1 md:grid-cols-5 gap-3">
      <div class="md:col-span-2">
        <label for="searchQuery" class="sr-only">Cari Judul / ID</label>
        <div class="relative">
          <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
          </div>
          <input type="text" id="searchQuery" name="q" value="{{ $search }}" placeholder="Cari nama tantangan, ID, atau kategori..."
                 class="w-full pl-9 pr-3 py-2 bg-slate-800 border border-slate-700 rounded text-xs text-slate-200 placeholder-slate-400 focus:outline-none focus:border-slate-500" />
        </div>
      </div>

      <div>
        <select name="kategori" class="w-full py-2 px-3 bg-slate-800 border border-slate-700 rounded text-xs text-slate-200 focus:outline-none focus:border-slate-500">
          <option value="">Semua Kategori OWASP</option>
          @foreach ($categories as $cat)
            <option value="{{ $cat }}" {{ $categoryFilter === $cat ? 'selected' : '' }}>{{ $cat }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <select name="tingkat" class="w-full py-2 px-3 bg-slate-800 border border-slate-700 rounded text-xs text-slate-200 focus:outline-none focus:border-slate-500">
          <option value="">Semua Tingkat</option>
          <option value="Pemula" {{ $levelFilter === 'Pemula' ? 'selected' : '' }}>Pemula</option>
          <option value="Dasar" {{ $levelFilter === 'Dasar' ? 'selected' : '' }}>Dasar</option>
          <option value="Menengah" {{ $levelFilter === 'Menengah' ? 'selected' : '' }}>Menengah</option>
          <option value="Mahir" {{ $levelFilter === 'Mahir' ? 'selected' : '' }}>Mahir</option>
          <option value="Ahli" {{ $levelFilter === 'Ahli' ? 'selected' : '' }}>Ahli</option>
        </select>
      </div>

      <div class="flex items-center gap-2">
        <select name="status" class="w-full py-2 px-3 bg-slate-800 border border-slate-700 rounded text-xs text-slate-200 focus:outline-none focus:border-slate-500">
          <option value="">Semua Status</option>
          <option value="published" {{ $statusFilter === 'published' ? 'selected' : '' }}>Terbit</option>
          <option value="draft" {{ $statusFilter === 'draft' ? 'selected' : '' }}>Draf</option>
          <option value="review" {{ $statusFilter === 'review' ? 'selected' : '' }}>Menunggu tinjauan</option>
          <option value="archived" {{ $statusFilter === 'archived' ? 'selected' : '' }}>Arsip</option>
        </select>

        <button type="submit" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 rounded text-xs font-semibold">
          Filter
        </button>

        @if ($search !== '' || $categoryFilter !== '' || $levelFilter !== '' || $statusFilter !== '')
          <a href="{{ route('admin.challenges.index') }}" class="px-2 py-2 text-slate-400 hover:text-emerald-400 text-xs" title="Reset Filter">
            ✕
          </a>
        @endif
      </div>
    </form>
  </div>

  {{-- Tabel Tantangan --}}
  <div class="border border-slate-800 rounded-lg overflow-hidden">
    @if ($challenges->isEmpty())
      <div class="p-12 text-center text-slate-400 space-y-3">
        <svg class="w-12 h-12 mx-auto text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        <p class="text-sm font-medium">Belum ada tantangan yang cocok dengan kriteria pencarian.</p>
        <a href="{{ \App\Support\AdminLoginPath::base() }}/tantangan/buat" class="inline-flex items-center gap-2 text-xs text-emerald-400 hover:text-emerald-300 font-semibold">
          <span>Buat tantangan sekarang dengan AI &rarr;</span>
        </a>
      </div>
    @else
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-300">
          <thead class="bg-slate-900 border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400 font-mono">
            <tr>
              <th scope="col" class="py-3 px-4">Tantangan &amp; ID</th>
              <th scope="col" class="py-3 px-4">Kategori OWASP</th>
              <th scope="col" class="py-3 px-4">Tingkat</th>
              <th scope="col" class="py-3 px-4">Tugas &amp; Poin</th>
              <th scope="col" class="py-3 px-4">Status</th>
              <th scope="col" class="py-3 px-4 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-800/80">
            @foreach ($challenges as $c)
              <tr class="hover:bg-slate-900/50 transition-colors">
                <td class="py-3.5 px-4">
                  <div class="font-bold text-white text-sm">{{ $c->title }}</div>
                  <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $c->id }}@if ($c->lecturer_id !== null) · Kuis dosen @endif</div>
                  <div class="text-[11px] text-slate-400 mt-1 line-clamp-1 max-w-md">{{ $c->summary }}</div>
                </td>
                <td class="py-3.5 px-4 font-mono text-[11px]">
                  <span class="px-2 py-0.5 bg-slate-800 border border-slate-700 text-slate-300 rounded">
                    {{ $c->owasp_category }}
                  </span>
                </td>
                <td class="py-3.5 px-4">
                  @php
                    $levelClasses = [
                      'Pemula' => 'bg-emerald-950/60 text-emerald-400 border-emerald-800',
                      'Dasar' => 'bg-sky-950/60 text-sky-400 border-sky-800',
                      'Menengah' => 'bg-amber-950/60 text-amber-400 border-amber-800',
                      'Mahir' => 'bg-orange-950/60 text-orange-400 border-orange-800',
                      'Ahli' => 'bg-purple-950/60 text-purple-400 border-purple-800',
                    ];
                  @endphp
                  <span class="px-2 py-0.5 border rounded text-[11px] font-semibold {{ $levelClasses[$c->skill_level] ?? 'bg-slate-800 text-slate-300 border-slate-700' }}">
                    {{ $c->skill_level }}
                  </span>
                  <div class="text-[10.5px] text-slate-500 mt-1">~{{ $c->estimated_minutes }} menit</div>
                </td>
                <td class="py-3.5 px-4">
                  <div class="font-bold text-slate-200">{{ $c->base_points }} <span class="font-normal text-slate-400 text-[10.5px]">poin</span></div>
                  <div class="text-[11px] text-slate-400 mt-0.5">{{ $c->tasks_count }} tugas ({{ $c->hints_count }} petunjuk)</div>
                </td>
                <td class="py-3.5 px-4">
                  @if ($c->status === 'published')
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-emerald-950/60 text-emerald-400 border border-emerald-800">
                      <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                      Terbit
                    </span>
                  @elseif ($c->status === 'draft')
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-amber-950/60 text-amber-400 border border-amber-800">
                      <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                      Draf
                    </span>
                  @elseif ($c->status === 'review')
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-sky-950/60 text-sky-300 border border-sky-800">
                      Menunggu tinjauan
                    </span>
                  @else
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10.5px] font-semibold bg-slate-800 text-slate-400 border border-slate-700">
                      Arsip
                    </span>
                  @endif
                </td>
                <td class="py-3.5 px-4 text-right">
                  <div class="inline-flex items-center gap-2">
                    <a href="{{ route('admin.challenges.export-yaml', $c->id) }}"
                       class="p-1.5 text-slate-400 hover:text-sky-300 bg-slate-800 border border-slate-700 rounded transition-colors"
                       title="Unduh Spesifikasi Berkas YAML">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                      </svg>
                    </a>

                    @if ($c->lecturer_id !== null)
                      @if ($c->status === 'review')
                        <a href="{{ route('admin.reviews.show', $c->id) }}"
                           class="px-2 py-1 text-[11px] text-slate-200 bg-slate-800 border border-slate-700 rounded">Tinjau</a>
                      @endif
                      @if ($c->status !== 'archived')
                        <form action="{{ route('admin.challenges.status', $c->id) }}" method="POST" class="inline">
                          @csrf
                          <input type="hidden" name="status" value="archived">
                          <button type="submit" class="px-2 py-1 text-[11px] text-slate-200 bg-slate-800 border border-slate-700 rounded">Arsipkan</button>
                        </form>
                      @endif
                    @else
                    <a href="/tantangan/{{ $c->id }}" target="_blank" rel="noopener"
                       class="p-1.5 text-slate-400 hover:text-emerald-300 bg-slate-800 border border-slate-700 rounded transition-colors"
                       title="Buka Pratinjau Bilik Praktikum">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                      </svg>
                    </a>
                    @endif

                    @unless ($c->lecturer_id !== null || app(\App\Services\ChallengeDescriptorService::class)->isRepositoryChallengeId($c->id))
                    <a href="{{ route('admin.challenges.edit', $c->id) }}"
                       class="px-2 py-1 text-[11px] text-slate-200 bg-slate-800 border border-slate-700 rounded">Ubah</a>
                    @foreach (['published' => 'Terbitkan', 'draft' => 'Jadikan draf', 'archived' => 'Arsipkan'] as $next => $label)
                      @if ($c->status !== $next)
                        <form action="{{ route('admin.challenges.status', $c->id) }}" method="POST" class="inline">
                          @csrf
                          <input type="hidden" name="status" value="{{ $next }}">
                          <button type="submit" class="px-2 py-1 text-[11px] text-slate-200 bg-slate-800 border border-slate-700 rounded">{{ $label }}</button>
                        </form>
                      @endif
                    @endforeach

                    <form action="{{ route('admin.challenges.delete', $c->id) }}" method="POST"
                          data-confirm="{{ 'Apakah Anda yakin ingin menghapus tantangan \'' . $c->title . '\'? Tindakan ini tidak dapat dibatalkan.' }}"
                          class="inline">
                      @csrf
                      <button type="submit"
                              class="p-1.5 text-slate-400 hover:text-emerald-400 bg-slate-800 border border-slate-700 rounded transition-colors"
                              title="Hapus Tantangan">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                      </button>
                    </form>
                    @endunless
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      <div class="p-4 border-t border-slate-800 bg-slate-950/40">
        {{ $challenges->links() }}
      </div>
    @endif
  </div>

</div>
@endsection

