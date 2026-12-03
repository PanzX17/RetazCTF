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

<!-- Mode Operasional Panel -->
<div class="panel" style="margin-bottom: 24px; padding: 24px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
  <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
    <div style="max-width: 720px;">
      <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 8px;">
        <h2 style="font-size: 20px; margin: 0;">Mode Operasional:</h2>
        @if ($operationalMode === 'darurat')
          <span class="mode-badge-darurat font-mono">DARURAT</span>
        @else
          <span class="mode-badge-harian font-mono">HARIAN</span>
        @endif
      </div>
      <p class="text-body text-muted" style="margin: 0; font-size: 14px; line-height: 1.55;">
        @if ($operationalMode === 'darurat')
          Sistem sedang berjalan dalam <strong>Mode Darurat</strong>. Seluruh tindakan destruktif diizinkan dengan pengawasan tinggi. Semua tindakan dicatat khusus pada audit insiden.
        @else
          Sistem berjalan dalam <strong>Mode Harian</strong> standar. Operasi rutin berjalan normal dengan pembatasan tindakan destruktif masal.
        @endif
      </p>
    </div>

    <div>
      @if ($operationalMode === 'darurat')
        <form action="/admin/mode/switch" method="POST" style="margin: 0;">
          @csrf
          <input type="hidden" name="target_mode" value="harian" />
          <button type="submit" class="admin-btn admin-btn-primary">
            Kembali ke Mode Harian
          </button>
        </form>
      @else
        <button type="button" class="admin-btn admin-btn-danger" data-display="emergency-modal:block">
          Aktifkan Mode Darurat
        </button>
      @endif
    </div>
  </div>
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
      <form action="/admin/ai/circuit-breaker" method="POST" style="margin: 0;" data-confirm="{{ !empty($aiStats['circuit_breaker']) ? 'Nyalakan kembali seluruh layanan Pemandu AI?' : 'PERINGATAN: Membekukan saklar AI akan menghentikan seluruh respon Pemandu AI untuk mahasiswa. Lanjutkan?' }}">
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
      <a href="/admin/pengguna" class="admin-btn" style="font-size: 13px;" title="Kelola dan bersihkan akun dummy di menu Pengguna">
        Kelola &amp; Purge Pengguna &rarr;
      </a>
      <form action="/admin/system/prune-sessions" method="POST" style="margin: 0;">
        @csrf
        <button type="submit" class="admin-btn" style="font-size: 13px;" {{ ($sessionStats['expired'] ?? 0) === 0 ? 'disabled' : '' }}>
          Bersihkan Sesi Kedaluwarsa
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Modal Aktivasi Mode Darurat -->
<div id="emergency-modal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.65); z-index: 100; align-items: center; justify-content: center; padding: 20px;">
  <div style="background: var(--kertas); border: 2px solid var(--aksen); max-width: 500px; width: 100%; margin: 80px auto; padding: 28px; border-radius: 4px; box-sizing: border-box;">
    <h3 style="font-size: 22px; color: var(--aksen); margin: 0 0 12px;">
      Konfirmasi Pengaktifan Mode Darurat
    </h3>
    <p class="text-body text-muted" style="font-size: 14px; line-height: 1.5; margin: 0 0 18px;">
      Mode Darurat hanya digunakan saat penanganan insiden keamanan aktif. Pengaktifan mewajibkan pencatatan alasan tertulis dan autentikasi ulang kode TOTP.
    </p>

    <form action="/admin/mode/switch" method="POST" class="form-stack">
      @csrf
      <input type="hidden" name="target_mode" value="darurat" />

      <div class="form-field">
        <label for="emergency-reason" class="form-label">Alasan Pengaktifan (Minimal 15 Karakter)</label>
        <textarea
          id="emergency-reason"
          name="reason"
          rows="3"
          required
          minlength="15"
          placeholder="Jelaskan alasan insiden atau kebutuhan operasional darurat..."
          class="form-input"
          style="font-family: inherit; font-size: 13.5px;"
        ></textarea>
      </div>

      <div class="form-field">
        <label for="emergency-totp" class="form-label">Kode TOTP Autentikasi Ulang (6 Angka)</label>
        <input
          id="emergency-totp"
          name="totp_code"
          type="text"
          required
          pattern="^[0-9]{6}$"
          maxlength="6"
          placeholder="000000"
          class="form-input font-mono"
          style="font-size: 16px; letter-spacing: 2px;"
        />
      </div>

      <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
        <button type="button" class="admin-btn" data-display="emergency-modal:none">
          Batal
        </button>
        <button type="submit" class="admin-btn admin-btn-danger">
          Konfirmasi Aktifkan Darurat
        </button>
      </div>
    </form>
  </div>
</div>

<!-- 5 Entri Terakhir Log Audit -->
<div style="margin-top: 36px;">
  <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 14px;">
    <h2 style="font-size: 20px; margin: 0;">
      Aktivitas Audit Rantai Terkini
    </h2>
    <a href="/admin/audit" class="admin-btn" style="font-size: 13px;">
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

