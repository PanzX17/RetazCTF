@extends('admin.layouts.admin-shell')

@section('title', 'Pusat Operasi Keamanan (SOC) - Manajemen Kasus - '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  /* Reset and Tailwind Dark Mode Harmony */
  .soc-root {
    background-color: #0f172a; /* slate-900 */
    color: #f1f5f9; /* slate-100 */
    font-family: inherit;
    border-radius: 8px;
    padding: 24px;
    border: 1px solid #1e293b; /* slate-800 */
  }
  .soc-badge-critical {
    background-color: rgba(239, 68, 68, 0.15);
    color: #f87171;
    border: 1px solid rgba(239, 68, 68, 0.4);
  }
  .soc-badge-high {
    background-color: rgba(249, 115, 22, 0.15);
    color: #fb923c;
    border: 1px solid rgba(249, 115, 22, 0.4);
  }
  .soc-badge-medium {
    background-color: rgba(234, 179, 8, 0.15);
    color: #facc15;
    border: 1px solid rgba(234, 179, 8, 0.4);
  }
  .soc-badge-low {
    background-color: rgba(59, 130, 246, 0.15);
    color: #60a5fa;
    border: 1px solid rgba(59, 130, 246, 0.4);
  }
  .soc-badge-open {
    background-color: rgba(239, 68, 68, 0.12);
    color: #fca5a5;
    border: 1px solid #ef4444;
  }
  .soc-badge-investigating {
    background-color: rgba(234, 179, 8, 0.12);
    color: #fde047;
    border: 1px solid #eab308;
  }
  .soc-badge-resolved {
    background-color: rgba(34, 197, 94, 0.12);
    color: #86efac;
    border: 1px solid #22c55e;
  }
  .soc-badge-banned {
    background-color: rgba(168, 85, 247, 0.15);
    color: #d8b4fe;
    border: 1px solid #a855f7;
  }
</style>
@endpush

@section('content')
<div class="soc-root space-y-6">

  {{-- Header SOC --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5">
    <div>
      <div class="flex items-center gap-3">
        <svg class="w-6 h-6 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
        </svg>
        <h1 class="text-xl font-bold tracking-tight text-white">Pusat Operasi Keamanan (SOC) &middot; Kasus</h1>
      </div>
      <p class="text-xs text-slate-400 mt-1">
        Pemantauan sinyal anomali teragregasi, investigasi pelanggaran aturan laboratorium, dan penetapan sanksi berintegritas audit.
      </p>
    </div>

    <div class="flex items-center gap-3">
      <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded text-xs font-mono bg-slate-800 text-slate-300 border border-slate-700">
        <span class="w-2 h-2 rounded-full {{ $adminOperationalMode === 'darurat' ? 'bg-red-500 animate-pulse' : 'bg-emerald-400' }}"></span>
        Mode {{ ucfirst($adminOperationalMode) }}
      </span>
      <span class="text-xs font-mono text-slate-400 border-l border-slate-800 pl-3">
        Audit ID: Berantai SHA-256
      </span>
    </div>
  </div>

  {{-- Kartu Metrik Indikator --}}
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
    <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-4 transition-colors hover:border-slate-600">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span>Kasus Terbuka</span>
        <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-red-400">{{ $metrics['open'] ?? 0 }}</div>
      <p class="text-[11px] text-slate-500 mt-1">Perlu tinjauan awal</p>
    </div>

    <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-4 transition-colors hover:border-slate-600">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span>Investigasi</span>
        <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-amber-400">{{ $metrics['investigating'] ?? 0 }}</div>
      <p class="text-[11px] text-slate-500 mt-1">Dalam penanganan analis</p>
    </div>

    <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-4 transition-colors hover:border-slate-600">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span>Selesai (Resolved)</span>
        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-emerald-400">{{ $metrics['resolved'] ?? 0 }}</div>
      <p class="text-[11px] text-slate-500 mt-1">Kasus ditutup</p>
    </div>

    <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-4 transition-colors hover:border-slate-600">
      <div class="flex items-center justify-between text-xs text-slate-400 mb-1">
        <span>Sanksi Banned</span>
        <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
        </svg>
      </div>
      <div class="text-2xl font-mono font-bold text-purple-400">{{ $metrics['banned'] ?? 0 }}</div>
      <p class="text-[11px] text-slate-500 mt-1">Akun dibekukan</p>
    </div>
  </div>

  {{-- Filter & Pencarian Bar --}}
  <div class="bg-slate-800/60 border border-slate-800 rounded-lg p-3 flex flex-wrap items-center justify-between gap-3">
    {{-- Tab Filter Status --}}
    <div class="flex items-center gap-1">
      <a href="{{ request()->fullUrlWithQuery(['status' => 'all']) }}" 
         class="px-2.5 py-1 text-xs rounded font-medium transition-colors {{ $statusFilter === 'all' ? 'bg-slate-700 text-white font-semibold' : 'text-slate-400 hover:text-slate-200' }}">
        Semua ({{ $metrics['total'] ?? 0 }})
      </a>
      <a href="{{ request()->fullUrlWithQuery(['status' => 'open']) }}" 
         class="px-2.5 py-1 text-xs rounded font-medium transition-colors {{ $statusFilter === 'open' ? 'bg-red-950/60 text-red-300 font-semibold border border-red-800/60' : 'text-slate-400 hover:text-slate-200' }}">
        Terbuka ({{ $metrics['open'] ?? 0 }})
      </a>
      <a href="{{ request()->fullUrlWithQuery(['status' => 'investigating']) }}" 
         class="px-2.5 py-1 text-xs rounded font-medium transition-colors {{ $statusFilter === 'investigating' ? 'bg-amber-950/60 text-amber-300 font-semibold border border-amber-800/60' : 'text-slate-400 hover:text-slate-200' }}">
        Investigasi ({{ $metrics['investigating'] ?? 0 }})
      </a>
      <a href="{{ request()->fullUrlWithQuery(['status' => 'resolved']) }}" 
         class="px-2.5 py-1 text-xs rounded font-medium transition-colors {{ $statusFilter === 'resolved' ? 'bg-emerald-950/60 text-emerald-300 font-semibold border border-emerald-800/60' : 'text-slate-400 hover:text-slate-200' }}">
        Selesai ({{ $metrics['resolved'] ?? 0 }})
      </a>
      <a href="{{ request()->fullUrlWithQuery(['status' => 'banned']) }}" 
         class="px-2.5 py-1 text-xs rounded font-medium transition-colors {{ $statusFilter === 'banned' ? 'bg-purple-950/60 text-purple-300 font-semibold border border-purple-800/60' : 'text-slate-400 hover:text-slate-200' }}">
        Banned ({{ $metrics['banned'] ?? 0 }})
      </a>
    </div>

    {{-- Filter Dropdown & Search --}}
    <form method="GET" action="{{ route('admin.soc.cases') }}" class="flex items-center gap-2 flex-wrap">
      <input type="hidden" name="status" value="{{ $statusFilter }}" />

      <select name="severity" data-change-submit class="bg-slate-900 border border-slate-700 text-xs text-slate-300 rounded px-2.5 py-1.5 focus:border-slate-500 focus:outline-none">
        <option value="all" {{ $severityFilter === 'all' ? 'selected' : '' }}>Semua Tingkat Keparahan</option>
        <option value="critical" {{ $severityFilter === 'critical' ? 'selected' : '' }}>Kritis (Critical)</option>
        <option value="high" {{ $severityFilter === 'high' ? 'selected' : '' }}>Tinggi (High)</option>
        <option value="medium" {{ $severityFilter === 'medium' ? 'selected' : '' }}>Sedang (Medium)</option>
        <option value="low" {{ $severityFilter === 'low' ? 'selected' : '' }}>Rendah (Low)</option>
      </select>

      <div class="relative">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari kasus, nomor, atau email..." 
               class="bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded pl-7 pr-3 py-1.5 focus:border-slate-500 focus:outline-none w-56 placeholder-slate-500" />
        <svg class="w-3.5 h-3.5 text-slate-500 absolute left-2 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>

      <button type="submit" class="bg-slate-700 hover:bg-slate-600 text-white text-xs px-3 py-1.5 rounded font-medium transition-colors">
        Terapkan
      </button>

      @if($search !== '' || $severityFilter !== 'all' || $statusFilter !== 'all')
        <a href="{{ route('admin.soc.cases') }}" class="text-xs text-slate-400 hover:text-slate-200 underline">
          Reset
        </a>
      @endif
    </form>
  </div>

  {{-- Tabel Kasus SOC --}}
  <div class="border border-slate-800 rounded-lg overflow-hidden bg-slate-950/40">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs text-slate-300">
        <thead class="bg-slate-800/90 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800">
          <tr>
            <th class="py-3 px-4">Nomor & Judul Kasus</th>
            <th class="py-3 px-4">Pengguna / Mahasiswa</th>
            <th class="py-3 px-4">Tipe Anomali</th>
            <th class="py-3 px-4">Keparahan</th>
            <th class="py-3 px-4">Status</th>
            <th class="py-3 px-4">Waktu Laporan</th>
            <th class="py-3 px-4 text-right">Tindakan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800/70">
          @forelse($cases as $case)
            <tr class="hover:bg-slate-800/40 transition-colors">
              {{-- Nomor & Judul --}}
              <td class="py-3 px-4">
                <div class="font-mono font-semibold text-slate-100">{{ $case->case_number }}</div>
                <div class="text-slate-400 text-[11.5px] truncate max-w-xs mt-0.5" title="{{ $case->title }}">
                  {{ $case->title }}
                </div>
              </td>

              {{-- Pengguna --}}
              <td class="py-3 px-4">
                @if($case->user)
                  <div class="font-medium text-slate-200">{{ $case->user->full_name }}</div>
                  <div class="font-mono text-[11px] text-slate-400">{{ $case->user->email }}</div>
                  <div class="text-[10px] text-slate-500 mt-0.5">Status Akun: {{ $case->user->status }}</div>
                @else
                  <span class="text-slate-500 italic">Pengguna Dihapus / Anonim</span>
                @endif
              </td>

              {{-- Tipe Anomali --}}
              <td class="py-3 px-4">
                <span class="font-mono text-[11px] px-2 py-0.5 rounded bg-slate-800 text-slate-300 border border-slate-700">
                  {{ $case->type }}
                </span>
              </td>

              {{-- Keparahan --}}
              <td class="py-3 px-4">
                <span class="px-2 py-0.5 rounded text-[10.5px] font-mono font-semibold uppercase tracking-wider soc-badge-{{ $case->severity }}">
                  {{ $case->severity }}
                </span>
              </td>

              {{-- Status --}}
              <td class="py-3 px-4">
                <span class="px-2 py-0.5 rounded text-[11px] font-mono font-medium soc-badge-{{ $case->status }}">
                  {{ ucfirst($case->status) }}
                </span>
              </td>

              {{-- Waktu --}}
              <td class="py-3 px-4 font-mono text-[11px] text-slate-400 whitespace-nowrap">
                {{ $case->created_at->format('Y-m-d H:i') }}
              </td>

              {{-- Tindakan --}}
              <td class="py-3 px-4 text-right whitespace-nowrap">
                <div class="flex items-center justify-end gap-2">
                  <a href="{{ route('admin.soc.cases.show', $case->id) }}" 
                     class="px-2 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white rounded border border-slate-700 text-xs transition-colors">
                    Detail
                  </a>

                  <button type="button" 
                          data-click="openDecisionModal" data-args="{{ json_encode([(string) $case->id, (string) $case->case_number, (string) $case->status, (string) ($case->user->full_name ?? '')]) }}"
                          class="px-2.5 py-1 bg-slate-700 hover:bg-slate-600 text-white rounded border border-slate-600 text-xs font-medium transition-colors">
                    Keputusan
                  </button>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="py-12 text-center text-slate-500">
                <svg class="w-8 h-8 mx-auto text-slate-600 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                Tidak ada kasus keamanan yang cocok dengan kriteria filter saat ini.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{-- Pagination --}}
    @if($cases->hasPages())
      <div class="px-4 py-3 bg-slate-900 border-t border-slate-800">
        {{ $cases->links() }}
      </div>
    @endif
  </div>

</div>

{{-- Modal Keputusan Kasus (Tailwind Dark Mode) --}}
<div id="decisionModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <div>
        <h3 class="text-base font-bold text-white flex items-center gap-2">
          <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          Keputusan Kasus: <span id="modalCaseNumber" class="font-mono text-amber-300"></span>
        </h3>
        <p class="text-xs text-slate-400 mt-0.5">Subjek: <span id="modalStudentName" class="text-slate-200"></span></p>
      </div>
      <button type="button" data-click="closeDecisionModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">
        &times;
      </button>
    </div>

    <form id="decisionForm" method="POST" action="" class="space-y-4">
      @csrf

      <div>
        <label for="statusSelect" class="block text-xs font-medium text-slate-300 mb-1">
          Tetapkan Status Baru <span class="text-red-400">*</span>
        </label>
        <select id="statusSelect" name="status" data-change="toggleBanFields" 
                class="w-full bg-slate-800 border border-slate-700 text-sm text-slate-200 rounded px-3 py-2 focus:border-slate-500 focus:outline-none">
          <option value="investigating">Investigasi (Sedang Dianalisis)</option>
          <option value="resolved">Selesai (Kasus Ditutup / Tidak Bersalah)</option>
          <option value="banned">Sanksi Banned (Tangguhkan Akun & Cabut Sesi)</option>
        </select>
      </div>

      <div id="banFields" class="hidden bg-red-950/30 border border-red-900/60 rounded p-3 space-y-2">
        <label for="banDuration" class="block text-xs font-semibold text-red-300">
          Durasi Penangguhan Akun (Hari)
        </label>
        <input type="number" id="banDuration" name="ban_duration_days" value="30" min="1" max="365"
               class="w-full bg-slate-900 border border-red-800 text-sm text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
        <p class="text-[11px] text-red-400/90 leading-relaxed">
          Tindakan ini akan mengubah status akun pengguna menjadi 'suspended', menghapus seluruh sesi aktif seketika, dan mencatat sanksi ke rantai hash admin audit.
        </p>
      </div>

      <div>
        <label for="adminNotes" class="block text-xs font-medium text-slate-300 mb-1">
          Catatan Alasan Keputusan Admin <span class="text-red-400">* (Wajib, min 5 karakter)</span>
        </label>
        <textarea id="adminNotes" name="admin_notes" rows="4" required minlength="5" maxlength="2000"
                  placeholder="Tuliskan argumen teknis atau temuan investigasi yang melandasi keputusan ini..."
                  class="w-full bg-slate-800 border border-slate-700 text-sm text-slate-100 rounded p-3 focus:border-slate-500 focus:outline-none placeholder-slate-500"></textarea>
      </div>

      <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-800">
        <button type="button" data-click="closeDecisionModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-medium transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-red-600 hover:bg-red-500 text-white rounded text-xs font-bold transition-colors">
          Simpan Keputusan & Catat ke Audit
        </button>
      </div>
    </form>
  </div>
</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  function openDecisionModal(caseId, caseNumber, currentStatus, studentName) {
    var modal = document.getElementById('decisionModal');
    var form = document.getElementById('decisionForm');
    var numberElem = document.getElementById('modalCaseNumber');
    var studentElem = document.getElementById('modalStudentName');
    var statusSelect = document.getElementById('statusSelect');

    numberElem.textContent = caseNumber;
    studentElem.textContent = studentName || 'Anonim';
    form.action = '/admin/soc/kasus/' + caseId + '/status';

    if (currentStatus === 'open') {
      statusSelect.value = 'investigating';
    } else if (currentStatus === 'investigating') {
      statusSelect.value = 'resolved';
    } else if (currentStatus === 'banned') {
      statusSelect.value = 'banned';
    } else {
      statusSelect.value = currentStatus;
    }

    toggleBanFields(statusSelect.value);
    modal.classList.remove('hidden');
  }

  function closeDecisionModal() {
    var modal = document.getElementById('decisionModal');
    modal.classList.add('hidden');
    document.getElementById('adminNotes').value = '';
  }

  function toggleBanFields(status) {
    var banBox = document.getElementById('banFields');
    if (status === 'banned') {
      banBox.classList.remove('hidden');
    } else {
      banBox.classList.add('hidden');
    }
  }
</script>
@endpush
@endsection

