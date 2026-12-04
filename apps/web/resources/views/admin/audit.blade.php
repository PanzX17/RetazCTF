@extends('admin.layouts.admin-shell')

@section('title', 'Log Audit Rantai - Dashboard Admin '.config('identitas.nama'))

@section('content')
<div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 24px;">
  <div>
    <h1 class="heading-xl" style="font-size: 28px; margin: 0 0 6px;">
      Log Audit Rantai Administratif
    </h1>
    <p class="text-body text-muted" style="margin: 0; font-size: 14.5px;">
      Rekam jejak tindakan administratif terlindungi secara kriptografis menggunakan rantai hash SHA-256 (tamper-evident).
    </p>
  </div>

  <div>
    <button type="button" class="admin-btn admin-btn-primary" id="btn-run-verify">
      Verifikasi Integritas Rantai
    </button>
  </div>
</div>

<!-- Status Integritas Rantai Banner -->
<div id="verify-banner" class="panel" style="margin-bottom: 24px; padding: 18px 20px; border: 1px solid {{ $verifyResult['valid'] ? 'var(--lumut)' : 'var(--aksen)' }}; background: var(--kertas-2); border-radius: 4px;">
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <div>
      <div style="font-size: 11px; font-weight: 600; letter-spacing: 0.5px; color: {{ $verifyResult['valid'] ? 'var(--lumut)' : 'var(--aksen)' }};" class="font-mono">
        STATUS INTEGRITAS RANTAI
      </div>
      <div style="font-size: 16px; font-weight: 600; margin-top: 4px; color: var(--tinta);">
        {{ $verifyResult['valid'] ? 'TERVERIFIKASI UTUH (TAMPER-FREE)' : 'MANIPULASI DATA TERDETEKSI' }}
      </div>
      <div class="text-xs text-muted" style="margin-top: 4px;">
        {{ $verifyResult['message'] }}
      </div>
    </div>

    <div style="display: flex; gap: 20px; font-size: 12.5px; color: var(--tinta-2);">
      <div>Total Entri: <strong class="font-mono">{{ $verifyResult['total'] }}</strong></div>
      @if ($verifyResult['latest_hash'])
        <div title="{{ $verifyResult['latest_hash'] }}">
          Hash Puncak: <code class="font-mono text-xs">{{ substr($verifyResult['latest_hash'], 0, 12) }}...</code>
        </div>
      @endif
    </div>
  </div>
</div>

<!-- Form Filter -->
<div class="panel" style="margin-bottom: 24px; padding: 14px 18px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
  <form action="{{ \App\Support\AdminLoginPath::base() }}/audit" method="GET" style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap;">
    <div style="flex: 1; min-width: 220px;">
      <label for="filter-action" class="form-label" style="font-size: 12.5px;">Cari Nama Aksi</label>
      <input
        type="text"
        id="filter-action"
        name="action"
        value="{{ $filters['action'] }}"
        placeholder="misal: login, switch, update..."
        class="form-input"
        style="padding: 6px 10px; font-size: 13px;"
      />
    </div>

    <div style="width: 160px;">
      <label for="filter-mode" class="form-label" style="font-size: 12.5px;">Mode Operasional</label>
      <select id="filter-mode" name="mode" class="form-input" style="padding: 6px 10px; font-size: 13px;">
        <option value="">Semua Mode</option>
        <option value="harian" {{ $filters['mode'] === 'harian' ? 'selected' : '' }}>Harian</option>
        <option value="darurat" {{ $filters['mode'] === 'darurat' ? 'selected' : '' }}>Darurat</option>
      </select>
    </div>

    <div>
      <button type="submit" class="admin-btn">Filter</button>
      @if ($filters['action'] || $filters['mode'])
        <a href="{{ \App\Support\AdminLoginPath::base() }}/audit" class="admin-btn" style="margin-left: 4px;">Reset</a>
      @endif
    </div>
  </form>
</div>

<!-- Tabel Log Audit Berantai Hash -->
<table class="admin-table">
  <thead>
    <tr>
      <th style="width: 50px;">ID</th>
      <th style="width: 155px;">Waktu</th>
      <th style="width: 80px;">Mode</th>
      <th style="width: 160px;">Aksi</th>
      <th>Aktor & Target</th>
      <th>Detail Aksi</th>
      <th style="width: 170px;">Rantai Hash (Prev &rarr; Curr)</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($logs as $log)
      <tr>
        <td class="font-mono text-muted text-xs">{{ $log->id }}</td>
        <td class="font-mono text-xs">{{ $log->created_at?->format('Y-m-d H:i:s.v') }}</td>
        <td>
          <span class="font-mono text-xs {{ $log->operational_mode === 'darurat' ? 'mode-badge-darurat' : 'mode-badge-harian' }}">
            {{ strtoupper($log->operational_mode) }}
          </span>
        </td>
        <td><code class="font-mono text-xs" style="color: var(--tinta);">{{ $log->action }}</code></td>
        <td class="text-xs">
          <div><strong>{{ $log->actor_email }}</strong></div>
          <div class="text-muted">{{ $log->target_type }}{{ $log->target_id ? ':' . $log->target_id : '' }}</div>
          <div class="text-muted font-mono" style="font-size: 10.5px;">IP: {{ $log->ip_address }}</div>
        </td>
        <td class="text-xs font-mono" style="max-width: 320px; word-break: break-all; color: var(--tinta-2);">
          {{ json_encode($log->details_sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}
        </td>
        <td class="font-mono text-xs">
          <div class="text-muted" title="Prev: {{ $log->prev_hash }}">
            P: {{ substr($log->prev_hash, 0, 8) }}...
          </div>
          <div style="color: var(--lumut); font-weight: 600;" title="Curr: {{ $log->current_hash }}">
            C: {{ substr($log->current_hash, 0, 8) }}...
          </div>
        </td>
      </tr>
    @empty
      <tr>
        <td colspan="7" style="text-align: center; color: var(--tinta-2); padding: 32px;">
          Tidak ada baris log audit yang cocok dengan kriteria pencarian.
        </td>
      </tr>
    @endforelse
  </tbody>
</table>

<div style="margin-top: 20px;">
  {{ $logs->links() }}
</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  document.getElementById('btn-run-verify')?.addEventListener('click', async function() {
    this.disabled = true;
    this.textContent = 'Memverifikasi...';
    try {
      var res = await fetch('{{ \App\Support\AdminLoginPath::base() }}/audit/verify', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
      });
      var data = await res.json();
      alert('Hasil Verifikasi: ' + (data.valid ? 'SAH & UTUH' : 'MANIPULASI TERDETEKSI') + '\n' + data.message);
      window.location.reload();
    } catch (e) {
      alert('Gagal menghubungi API verifikasi audit.');
    } finally {
      this.disabled = false;
      this.textContent = 'Verifikasi Integritas Rantai';
    }
  });
</script>
@endpush
@endsection

