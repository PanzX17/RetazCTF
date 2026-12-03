@extends('admin.layouts.admin-shell')

@section('title', 'Ruang Kontrol Operasi Keamanan Siber (SOC) - '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .soc-cockpit {
    background-color: #0b0f19; /* Ultra dark cockpit */
    color: #f1f5f9;
    border-radius: 8px;
    padding: 24px;
    border: 1px solid #1e293b;
  }
  .soc-card {
    background-color: rgba(15, 23, 42, 0.85); /* slate-900 */
    border: 1px solid #1e293b;
    border-radius: 8px;
  }
  .soc-card:hover {
    border-color: #334155;
  }
  .soc-terminal-box {
    background-color: #030712; /* gray-950 / black */
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
  }
  .soc-terminal-scroll::-webkit-scrollbar {
    width: 6px;
    height: 6px;
  }
  .soc-terminal-scroll::-webkit-scrollbar-track {
    background: #030712;
  }
  .soc-terminal-scroll::-webkit-scrollbar-thumb {
    background: #1e293b;
    border-radius: 3px;
  }
  .soc-terminal-scroll::-webkit-scrollbar-thumb:hover {
    background: #334155;
  }
</style>
@endpush

@section('content')
<div class="soc-cockpit space-y-6">

  {{-- Header Ruang Kontrol Operasi Siber --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5">
    <div>
      <div class="flex items-center gap-3">
        <h1 class="text-xl font-bold tracking-tight text-white flex items-center gap-2">
          Ruang Kontrol Operasi Siber (SOC Cockpit)
        </h1>
      </div>
      <p class="text-xs text-slate-400 mt-1">
        Ringkasan peristiwa keamanan yang tercatat di platform.
      </p>
    </div>

    <div class="flex items-center gap-3">
      <a href="{{ route('admin.soc.cases') }}" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white rounded border border-slate-700 text-xs font-medium transition-colors flex items-center gap-1.5">
        <svg class="w-3.5 h-3.5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        Buka Manajemen Kasus ({{ $metrics['open_cases'] ?? 0 }})
      </a>

      <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-mono bg-slate-900 text-slate-300 border border-slate-800">
        <span class="w-2 h-2 rounded-full {{ $adminOperationalMode === 'darurat' ? 'bg-red-500 animate-pulse' : 'bg-emerald-400' }}"></span>
        Mode {{ ucfirst($adminOperationalMode) }}
      </span>
    </div>
  </div>

  {{-- Baris Metrik Ringkasan Utama (3 KPI Cards) --}}
  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div class="soc-card p-4 transition-colors">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span class="uppercase tracking-wider text-[10.5px]">Peristiwa Keamanan (24 Jam)</span>
        <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-sky-400">
        {{ number_format($metrics['total_events_24h'] ?? 0) }}
      </div>
      <p class="text-[11px] text-slate-500 mt-1">Total log teragregasi</p>
    </div>

    <div class="soc-card p-4 transition-colors">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span class="uppercase tracking-wider text-[10.5px]">Anomali & Serangan</span>
        <svg class="w-4 h-4 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
      </div>
      <div class="flex items-baseline gap-2">
        <span class="text-2xl font-mono font-bold text-rose-400">{{ number_format($metrics['anomalies_24h'] ?? 0) }}</span>
        <span class="text-xs font-mono text-rose-500">keparahan tinggi</span>
      </div>
      <p class="text-[11px] text-slate-500 mt-1">Eskalasi brute force & token</p>
    </div>

    <div class="soc-card p-4 transition-colors">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span class="uppercase tracking-wider text-[10.5px]">Bilik Kontainer Aktif</span>
        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-emerald-400">
        {{ number_format($metrics['active_bilik'] ?? 0) }}
      </div>
    </div>
  </div>

  {{-- Daftar peristiwa keamanan yang tercatat --}}
  <div class="soc-card overflow-hidden">
    <div class="bg-slate-900 border-b border-slate-800 px-4 py-3">
      <h2 class="text-sm font-bold text-white">Peristiwa keamanan terakhir</h2>
    </div>

    {{-- Wadah Terminal Log --}}
    <div class="soc-terminal-box p-4 text-xs soc-terminal-scroll max-h-[360px] overflow-y-auto space-y-1.5" id="terminalFeedContainer">
      @forelse($recentLogs as $log)
        <div class="flex items-start gap-2.5 font-mono text-[11.5px] leading-relaxed hover:bg-slate-900/60 p-1 rounded transition-colors">
          {{-- Waktu --}}
          <span class="text-cyan-400 whitespace-nowrap select-none">
            [{{ $log->created_at }}]
          </span>

          {{-- Badge Severity --}}
          @if($log->severity === 'critical')
            <span class="px-1.5 py-0.2 rounded text-[10px] bg-red-950 text-red-300 border border-red-700 font-bold whitespace-nowrap">CRIT</span>
          @elseif($log->severity === 'high')
            <span class="px-1.5 py-0.2 rounded text-[10px] bg-amber-950 text-amber-300 border border-amber-700 font-semibold whitespace-nowrap">HIGH</span>
          @elseif($log->severity === 'medium')
            <span class="px-1.5 py-0.2 rounded text-[10px] bg-yellow-950 text-yellow-300 border border-yellow-800 whitespace-nowrap">WARN</span>
          @else
            <span class="px-1.5 py-0.2 rounded text-[10px] bg-sky-950 text-sky-300 border border-sky-800 whitespace-nowrap">INFO</span>
          @endif

          {{-- Source Node --}}
          <span class="text-slate-500 whitespace-nowrap">
            {{ $log->source }}
          </span>

          {{-- Event Type --}}
          <span class="text-purple-300 font-semibold whitespace-nowrap">
            {{ $log->event_type }}
          </span>

          {{-- Subjek Mahasiswa --}}
          <span class="text-slate-400 whitespace-nowrap">
            ({{ $log->user_email ?? 'Anonim' }})
          </span>

          {{-- Metadata Payload Ter-escape --}}
          <span class="text-slate-300 break-all">
            {{ Str::limit($log->metadata_sanitized, 90) }}
          </span>
        </div>
      @empty
        <div class="text-slate-500 italic py-3 text-center font-mono">
          Belum ada peristiwa keamanan yang tercatat.
        </div>
      @endforelse
    </div>

    {{-- Footer Info Terminal --}}
    <div class="bg-slate-900 border-t border-slate-800 px-4 py-2 flex items-center justify-between text-[11px] font-mono text-slate-500">
      <span>Menampilkan 15 peristiwa terakhir &middot; Dikelola oleh Node 1 Platform</span>
      <a href="{{ route('admin.soc.cases') }}" class="text-amber-400 hover:text-amber-300 underline">
        Eskalasikan ke Kasus Keamanan &rarr;
      </a>
    </div>
  </div>

</div>

@endsection

