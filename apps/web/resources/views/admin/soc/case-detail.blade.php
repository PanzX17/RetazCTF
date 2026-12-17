@extends('admin.layouts.admin-shell')

@section('title', 'Detail Kasus ' . $case->case_number . ' - SOC '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .soc-root {
    background-color: var(--kertas-2);
    color: var(--tinta);
    border-radius: 8px;
    padding: 24px;
    border: 1px solid var(--garis);
  }
  .soc-badge-critical { background-color: rgb(var(--darurat-rgb) / 0.15); color: rgb(var(--darurat-rgb)); border: 1px solid rgb(var(--darurat-rgb) / 0.4); }
  .soc-badge-high { background-color: rgb(var(--peringatan-rgb) / 0.15); color: rgb(var(--peringatan-rgb)); border: 1px solid rgb(var(--peringatan-rgb) / 0.4); }
  .soc-badge-medium { background-color: rgb(var(--peringatan-rgb) / 0.15); color: rgb(var(--peringatan-rgb)); border: 1px solid rgb(var(--peringatan-rgb) / 0.4); }
  .soc-badge-low { background-color: rgb(var(--ok-rgb) / 0.15); color: rgb(var(--ok-rgb)); border: 1px solid rgb(var(--ok-rgb) / 0.4); }
  .soc-badge-open { background-color: rgb(var(--darurat-rgb) / 0.12); color: rgb(var(--darurat-terang-rgb)); border: 1px solid rgb(var(--darurat-rgb)); }
  .soc-badge-investigating { background-color: rgb(var(--peringatan-rgb) / 0.12); color: rgb(var(--peringatan-terang-rgb)); border: 1px solid rgb(var(--peringatan-rgb)); }
  .soc-badge-resolved { background-color: rgb(var(--ok-rgb) / 0.12); color: rgb(var(--ok-terang-rgb)); border: 1px solid rgb(var(--ok-rgb)); }
  .soc-badge-banned { background-color: rgb(var(--netral-rgb) / 0.15); color: rgb(var(--netral-terang-rgb)); border: 1px solid rgb(var(--netral-rgb)); }
</style>
@endpush

@section('content')
<div class="soc-root space-y-6">

  {{-- Navigasi Kembali & Header --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-4">
    <div>
      <a href="{{ route('admin.soc.cases') }}" class="text-xs text-slate-400 hover:text-slate-200 inline-flex items-center gap-1 mb-2">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        Kembali ke Daftar Kasus
      </a>
      <div class="flex items-center gap-3">
        <span class="font-mono text-base font-bold text-amber-400 bg-slate-800 px-2.5 py-1 rounded border border-slate-700">
          {{ $case->case_number }}
        </span>
        <h1 class="text-xl font-bold tracking-tight text-white">{{ $case->title }}</h1>
      </div>
    </div>

    <div class="flex items-center gap-2">
      <span class="px-2.5 py-1 rounded text-xs font-mono font-semibold uppercase tracking-wider soc-badge-{{ $case->severity }}">
        Tingkat: {{ $case->severity }}
      </span>
      <span class="px-2.5 py-1 rounded text-xs font-mono font-medium soc-badge-{{ $case->status }}">
        Status: {{ ucfirst($case->status) }}
      </span>
    </div>
  </div>

  {{-- Baris Dua Kolom: Ringkasan Subjek & Deskripsi --}}
  <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

    {{-- Kolom Kiri: Profil Mahasiswa / Subjek --}}
    <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-5 space-y-4">
      <h2 class="text-xs uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-700/70 pb-2">
        Subjek Pengguna
      </h2>

      @if($case->user)
        <div class="space-y-2 text-xs">
          <div>
            <span class="text-slate-400 block text-[11px]">Nama Lengkap:</span>
            <span class="font-medium text-slate-100 text-sm">{{ $case->user->full_name }}</span>
          </div>

          <div>
            <span class="text-slate-400 block text-[11px]">Alamat Email:</span>
            <span class="font-mono text-slate-200">{{ $case->user->email }}</span>
          </div>

          <div>
            <span class="text-slate-400 block text-[11px]">Profesi / Peran:</span>
            <span class="text-slate-300">{{ $case->user->profession ?? 'Mahasiswa' }} (Peran: {{ $case->user->role }})</span>
          </div>

          <div>
            <span class="text-slate-400 block text-[11px]">Status Akun Saat Ini:</span>
            <span class="font-mono px-2 py-0.5 rounded text-[11px] {{ $case->user->status === 'suspended' ? 'bg-red-950 text-red-300 border border-red-800' : 'bg-slate-700 text-slate-200' }}">
              {{ $case->user->status }}
            </span>
          </div>

          @if($case->user->suspended_until)
            <div>
              <span class="text-slate-400 block text-[11px]">Penangguhan Berlaku Hingga:</span>
              <span class="font-mono text-red-400">{{ $case->user->suspended_until }}</span>
            </div>
            <div>
              <span class="text-slate-400 block text-[11px]">Alasan Penangguhan Akun:</span>
              <span class="text-red-300 italic">{{ $case->user->suspension_reason }}</span>
            </div>
          @endif
        </div>
      @else
        <p class="text-xs text-slate-500 italic">Identitas pengguna tidak ditemukan atau telah dihapus.</p>
      @endif

      {{-- Form Keputusan Cepat --}}
      <div class="border-t border-slate-700/70 pt-4 space-y-3">
        <h3 class="text-xs uppercase tracking-wider font-semibold text-slate-300">
          Tindakan & Keputusan
        </h3>

        <form method="POST" action="{{ route('admin.soc.cases.status', $case->id) }}" class="space-y-3">
          @csrf

          <div>
            <label for="detailStatusSelect" class="block text-[11px] text-slate-400 mb-1">Status Baru:</label>
            <select id="detailStatusSelect" name="status" data-change="toggleDetailBan" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded p-2 focus:outline-none">
              <option value="open" {{ $case->status === 'open' ? 'selected' : '' }}>Terbuka (Open)</option>
              <option value="investigating" {{ $case->status === 'investigating' ? 'selected' : '' }}>Investigasi</option>
              <option value="resolved" {{ $case->status === 'resolved' ? 'selected' : '' }}>Selesai (Resolved)</option>
              <option value="banned" {{ $case->status === 'banned' ? 'selected' : '' }}>Sanksi Banned</option>
            </select>
          </div>

          <div id="detailBanBox" class="{{ $case->status === 'banned' ? '' : 'hidden' }} space-y-2 bg-red-950/30 p-2.5 rounded border border-red-900/60">
            <label for="detailBanDays" class="block text-[11px] text-red-300 font-semibold">Durasi Sanksi (Hari):</label>
            <input type="number" id="detailBanDays" name="ban_duration_days" value="30" min="1" max="365" class="w-full bg-slate-900 border border-red-800 text-xs text-slate-100 rounded p-1.5 focus:outline-none" />
          </div>

          <div>
            <label for="detailNotes" class="block text-[11px] text-slate-400 mb-1">Catatan Admin <span class="text-red-400">*</span>:</label>
            <textarea id="detailNotes" name="admin_notes" rows="3" required minlength="5" placeholder="Alasan keputusan teknis..." class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded p-2 focus:outline-none">{{ $case->admin_notes }}</textarea>
          </div>

          <button type="submit" class="w-full py-2 bg-red-400 hover:bg-red-300 text-slate-950 rounded text-xs font-bold transition-colors">
            Perbarui Status & Rekam Audit
          </button>
        </form>
      </div>
    </div>

    {{-- Kolom Kanan: Detail Deskripsi & Data Bukti Metadata --}}
    <div class="md:col-span-2 space-y-5">
      <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-5 space-y-3">
        <h2 class="text-xs uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-700/70 pb-2">
          Deskripsi & Temuan Insiden
        </h2>
        <div class="text-xs text-slate-200 leading-relaxed whitespace-pre-wrap">
          {{ $case->description }}
        </div>
      </div>

      {{-- Data Bukti Metadata --}}
      <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-5 space-y-3">
        <h2 class="text-xs uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-700/70 pb-2">
          Data Bukti Sinyal (Evidence Metadata JSON)
        </h2>
        <pre class="bg-slate-950 p-3 rounded text-[11.5px] font-mono text-emerald-400 overflow-x-auto border border-slate-900"><code>{{ json_encode($case->evidence_metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</code></pre>
      </div>

      {{-- Catatan Penanganan Sebelumnya --}}
      @if($case->admin_notes)
        <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-5 space-y-2">
          <h2 class="text-xs uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-700/70 pb-2">
            Riwayat Catatan Administrator
          </h2>
          <div class="text-xs text-amber-200 bg-slate-900/60 p-3 rounded border border-slate-700">
            {{ $case->admin_notes }}
          </div>
          @if($case->resolver)
            <div class="text-[11px] text-slate-500">
              Diputuskan oleh: <span class="font-mono text-slate-400">{{ $case->resolver->email }}</span> pada {{ $case->resolved_at?->format('Y-m-d H:i') }}
            </div>
          @endif
        </div>
      @endif

      {{-- Log Peristiwa Keamanan Terkait (security_events) --}}
      <div class="bg-slate-800/80 border border-slate-700/80 rounded-lg p-5 space-y-3">
        <h2 class="text-xs uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-700/70 pb-2">
          Peristiwa Keamanan Terkait (Maksimal 20 Log Terakhir)
        </h2>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-slate-300">
            <thead class="bg-slate-900 text-slate-400 text-[10.5px] uppercase">
              <tr>
                <th class="py-2 px-3">Tipe Event</th>
                <th class="py-2 px-3">Sumber</th>
                <th class="py-2 px-3">Keparahan</th>
                <th class="py-2 px-3">Waktu Kejadian</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
              @forelse($relatedEvents as $ev)
                <tr class="hover:bg-slate-900/40">
                  <td class="py-2 px-3 font-mono text-[11px] text-slate-200">{{ $ev->event_type }}</td>
                  <td class="py-2 px-3 text-slate-400">{{ $ev->source }}</td>
                  <td class="py-2 px-3">
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-mono soc-badge-{{ $ev->severity }}">
                      {{ $ev->severity }}
                    </span>
                  </td>
                  <td class="py-2 px-3 font-mono text-[11px] text-slate-400">{{ $ev->created_at }}</td>
                </tr>
              @empty
                <tr>
                  <td colspan="4" class="py-4 text-center text-slate-500 italic">
                    Belum ada log security_events yang tertaut langsung dengan ID kasus atau pengguna ini.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

    </div>

  </div>

</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  function toggleDetailBan(status) {
    var box = document.getElementById('detailBanBox');
    if (status === 'banned') {
      box.classList.remove('hidden');
    } else {
      box.classList.add('hidden');
    }
  }
</script>
@endpush
@endsection

