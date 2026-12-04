@extends('admin.layouts.admin-shell')

@section('title', 'Ringkasan - Dashboard Admin '.config('identitas.nama'))

@section('content')
<div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 28px;">
  <div>
    <h1 class="heading-xl" style="font-size: 28px; margin: 0 0 6px;">
      Ringkasan Operasional Sistem
    </h1>
    <p class="text-body text-muted" style="margin: 0; font-size: 14.5px;">
      Portal kendali administratif tunggal platform laboratorium keamanan siber {{ config('identitas.nama') }}.
    </p>
  </div>

  <div style="display: flex; gap: 10px; align-items: center;">
    <span class="font-mono text-xs text-muted" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 5px 10px; border-radius: 3px;">
      Sesi Aktif: <strong>{{ ceil($remainingSeconds / 60) }}m tersisa</strong>
    </span>
  </div>
</div>

<!-- Stat Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 32px;">
  <div class="admin-stat-card">
    <div class="text-xs text-muted" style="margin-bottom: 6px;">Total Pengguna</div>
    <div class="font-mono heading-lg" style="font-size: 26px;" data-hitung>{{ number_format($stats['total_users']) }}</div>
    <div class="text-xs text-muted" style="margin-top: 4px;">{{ $stats['active_students'] }} mahasiswa aktif</div>
  </div>

  <div class="admin-stat-card">
    <div class="text-xs text-muted" style="margin-bottom: 6px;">Katalog Tantangan</div>
    <div class="font-mono heading-lg" style="font-size: 26px;" data-hitung>{{ number_format($stats['total_challenges']) }}</div>
    <div class="text-xs text-muted" style="margin-top: 4px;">Tantangan terverifikasi</div>
  </div>

  <div class="admin-stat-card">
    <div class="text-xs text-muted" style="margin-bottom: 6px;">Bilik Kontainer Aktif</div>
    <div class="font-mono heading-lg" style="font-size: 26px; color: {{ $stats['active_instances'] > 0 ? 'var(--aksen)' : 'var(--lumut)' }};" data-hitung>
      {{ number_format($stats['active_instances']) }}
    </div>
    <div class="text-xs text-muted" style="margin-top: 4px;">Node lab terisolasi</div>
  </div>

  <div class="admin-stat-card">
    <div class="text-xs text-muted" style="margin-bottom: 6px;">Entri Log Audit</div>
    <div class="font-mono heading-lg" style="font-size: 26px; color: var(--lumut);" data-hitung>{{ number_format($stats['total_audit_logs']) }}</div>
    <div class="text-xs text-muted" style="margin-top: 4px;">Berantai hash SHA-256</div>
  </div>
</div>

<!-- Mode Pemeliharaan -->
<div class="panel" style="margin-bottom: 24px; padding: 24px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
  <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
    <h2 style="font-size: 20px; margin: 0;">Mode Pemeliharaan:</h2>
    @if ($maintenanceActive)
      <span class="mode-badge-darurat font-mono">AKTIF</span>
    @else
      <span class="mode-badge-harian font-mono">MATI</span>
    @endif
  </div>
  <p class="text-body text-muted" style="margin: 0 0 14px; font-size: 14px; line-height: 1.55;">
    @if ($maintenanceActive)
      Hanya akun Anda yang dapat mengakses situs. Pengunjung lain melihat halaman pemeliharaan.
    @else
      Pakai saat memperbarui atau menutup aplikasi. Semua pengguna selain admin akan melihat halaman pemeliharaan. Bilik yang sedang berjalan tetap berakhir sesuai waktunya.
    @endif
  </p>

  <form action="{{ \App\Support\AdminLoginPath::base() }}/pemeliharaan" method="POST" style="margin: 0; display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end;" data-confirm="{{ $maintenanceActive ? 'Buka kembali situs untuk semua pengguna?' : 'Tutup situs untuk semua pengguna selain admin?' }}">
    @csrf
    <input type="hidden" name="aktif" value="{{ $maintenanceActive ? '0' : '1' }}" />
    @if ($maintenanceActive)
      <button type="submit" class="admin-btn">Matikan Mode Pemeliharaan</button>
    @else
      <div class="form-field" style="margin: 0;">
        <label for="maintenance-totp" class="form-label">Kode autentikator (6 angka)</label>
        <input id="maintenance-totp" name="totp_code" type="text" inputmode="numeric" autocomplete="one-time-code" required pattern="^[0-9]{6}$" maxlength="6" class="form-input font-mono" />
      </div>
      <button type="submit" class="admin-btn admin-btn-danger">Aktifkan Mode Pemeliharaan</button>
    @endif
  </form>
</div>

<!-- Grid Panel Rekomendasi: Pengawas AI Circuit Breaker & Pusat Pemeliharaan Sistem -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 32px;">
  <!-- Panel 1: Pengawas Keamanan AI & Saklar Darurat (Circuit Breaker) -->
  <div class="panel" style="padding: 22px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
          <h2 style="font-size: 19px; margin: 0;">Pengawas Keamanan AI</h2>
          @if (!empty($aiStats['circuit_breaker']))
            <span class="mode-badge-darurat font-mono" style="font-size: 11px;">SAKLAR DIBEKUKAN</span>
          @else
            <span class="mode-badge-harian font-mono" style="font-size: 11px;">AKTIF NORMAL</span>
          @endif
        </div>
        <p class="text-body text-muted" style="margin: 0; font-size: 13.5px; line-height: 1.5;">
          Kendali saklar pembeku Pemandu AI (Circuit Breaker) untuk mitigasi penyalahgunaan atau lonjakan kuota tak wajar.
        </p>
      </div>
    </div>

    <!-- Mini Telemetri AI -->
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin: 16px 0; background: var(--kertas); padding: 12px; border: 1px solid var(--garis); border-radius: 3px;">
      <div>
        <div class="text-xs text-muted">Pesan Hari Ini</div>
        <div class="font-mono" style="font-size: 18px; font-weight: 600; margin-top: 2px;">{{ number_format($aiStats['messages_today'] ?? 0) }}</div>
      </div>
      <div>
        <div class="text-xs text-muted">Pelanggaran Dicegah</div>
        <div class="font-mono" style="font-size: 18px; font-weight: 600; color: {{ ($aiStats['rejections_today'] ?? 0) > 0 ? 'var(--aksen)' : 'var(--lumut)' }}; margin-top: 2px;">
          {{ number_format($aiStats['rejections_today'] ?? 0) }}
        </div>
      </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px;">
      <span class="font-mono text-xs text-muted">Penyedia: {{ strtoupper($aiStats['provider'] ?? 'MOCK') }}</span>
      <form action="{{ \App\Support\AdminLoginPath::base() }}/ai/circuit-breaker" method="POST" style="margin: 0;" data-confirm="{{ !empty($aiStats['circuit_breaker']) ? 'Nyalakan kembali seluruh layanan Pemandu AI?' : 'PERINGATAN: Membekukan saklar AI akan menghentikan seluruh respon Pemandu AI untuk mahasiswa. Lanjutkan?' }}">
        @csrf
        @if (!empty($aiStats['circuit_breaker']))
          <button type="submit" class="admin-btn admin-btn-primary" style="font-size: 13px;">
            Nyalakan Kembali AI
          </button>
        @else
          <button type="submit" class="admin-btn admin-btn-danger" style="font-size: 13px;">
            Bekukan Pemandu AI
          </button>
        @endif
      </form>
    </div>
  </div>

  <!-- Panel 2: Pusat Pemeliharaan Sistem & Sesi (System Hygiene) -->
  <div class="panel" style="padding: 22px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 14px;">
      <div>
        <h2 style="font-size: 19px; margin: 0 0 4px;">Pusat Pemeliharaan Sistem</h2>
        <p class="text-body text-muted" style="margin: 0; font-size: 13.5px; line-height: 1.5;">
          Sanitasi berkala untuk integritas performa basis data, pembersihan sesi kedaluwarsa, dan higienitas akun.
        </p>
      </div>
    </div>

    <!-- Mini Telemetri Sesi -->
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin: 16px 0; background: var(--kertas); padding: 12px; border: 1px solid var(--garis); border-radius: 3px;">
      <div>
        <div class="text-xs text-muted">Sesi Pengguna Aktif</div>
        <div class="font-mono" style="font-size: 18px; font-weight: 600; color: var(--lumut); margin-top: 2px;">
          {{ number_format($sessionStats['active'] ?? 0) }}
        </div>
      </div>
      <div>
        <div class="text-xs text-muted">Sesi Kedaluwarsa</div>
        <div class="font-mono" style="font-size: 18px; font-weight: 600; color: {{ ($sessionStats['expired'] ?? 0) > 0 ? 'var(--aksen)' : 'var(--tinta-2)' }}; margin-top: 2px;">
          {{ number_format($sessionStats['expired'] ?? 0) }}
        </div>
      </div>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 16px;">
      <a href="{{ \App\Support\AdminLoginPath::base() }}/pengguna" class="admin-btn" style="font-size: 13px;" title="Kelola dan bersihkan akun dummy di menu Pengguna">
        Kelola &amp; Purge Pengguna &rarr;
      </a>
      <form action="{{ \App\Support\AdminLoginPath::base() }}/system/prune-sessions" method="POST" style="margin: 0;">
        @csrf
        <button type="submit" class="admin-btn" style="font-size: 13px;" {{ ($sessionStats['expired'] ?? 0) === 0 ? 'disabled' : '' }}>
          Bersihkan Sesi Kedaluwarsa
        </button>
      </form>
    </div>
  </div>
</div>

<!-- 5 Entri Terakhir Log Audit -->
<div style="margin-top: 36px;">
  <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 14px;">
    <h2 style="font-size: 20px; margin: 0;">
      Aktivitas Audit Rantai Terkini
    </h2>
    <a href="{{ \App\Support\AdminLoginPath::base() }}/audit" class="admin-btn" style="font-size: 13px;">
      Buka Seluruh Log Audit &rarr;
    </a>
  </div>

  <table class="admin-table">
    <thead>
      <tr>
        <th style="width: 60px;">ID</th>
        <th style="width: 170px;">Waktu</th>
        <th style="width: 90px;">Mode</th>
        <th style="width: 180px;">Aksi</th>
        <th>Aktor & Target</th>
        <th style="width: 140px;">Hash Terakhir</th>
      </tr>
    </thead>
    <tbody>
      @forelse ($latestAudits as $audit)
        <tr>
          <td class="font-mono text-muted">{{ $audit->id }}</td>
          <td class="font-mono text-xs">{{ $audit->created_at?->format('Y-m-d H:i:s') }}</td>
          <td>
            <span class="font-mono text-xs {{ $audit->operational_mode === 'darurat' ? 'mode-badge-darurat' : 'mode-badge-harian' }}">
              {{ strtoupper($audit->operational_mode) }}
            </span>
          </td>
          <td><code class="font-mono" style="font-size: 12.5px;">{{ $audit->action }}</code></td>
          <td class="text-xs">
            <div>Aktor: <strong>{{ $audit->actor_email }}</strong></div>
            <div class="text-muted">Target: {{ $audit->target_type }}{{ $audit->target_id ? ':' . $audit->target_id : '' }}</div>
          </td>
          <td class="font-mono text-xs" title="{{ $audit->current_hash }}">
            {{ substr($audit->current_hash, 0, 10) }}...
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="6" style="text-align: center; color: var(--tinta-2); padding: 24px;">
            Belum ada aktivitas tercatat pada tabel admin_audit.
          </td>
        </tr>
      @endforelse
    </tbody>
  </table>
</div>
@endsection

