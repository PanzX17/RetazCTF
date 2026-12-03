@extends('layouts.base')

@section('title', 'Permohonan Banding - '.config('identitas.nama'))

@section('body')
@php
  ob_start();
@endphp
<div class="page-header">
  <h1 class="heading-xl">Permohonan Banding Akun</h1>
  <p class="page-subtitle">
    Penegakan aturan sistem berjalan dengan tinjauan manusia. Sanksi akademik tidak pernah dijatuhkan secara otomatis.
  </p>
</div>

<div style="display: flex; flex-direction: column; gap: 24px; max-width: 760px">
  <div
    id="appeal-error-notice"
    class="notice-box notice-error"
    role="alert"
    style="display: none;"
  >
    <strong>Galat: </strong>
    <span id="appeal-error-text"></span>
  </div>

  <div
    id="appeal-success-notice"
    class="notice-box notice-success"
    role="status"
    style="display: none;"
  >
    <strong>Berhasil: </strong>
    <span id="appeal-success-text">Permohonan banding Anda telah dicatat dan sedang dalam antrean peninjauan dosen atau administrator.</span>
  </div>

  <section class="panel" aria-labelledby="status-info-heading">
    <h2 id="status-info-heading" class="heading-md" style="margin-bottom: 12px">
      Status Akun Saat Ini
    </h2>

    <div style="display: flex; flex-direction: column; gap: 8px">
      <div style="display: flex; align-items: center; gap: 8px">
        <span class="text-sm text-muted">Status:</span>
        <span class="stamp-badge {{ $status === 'active' ? 'stamp-badge-success' : '' }}">
          {{ $status === 'suspended' ? 'Ditangguhkan Sementara' : ($status === 'banned' ? 'Dinonaktifkan' : 'Aktif') }}
        </span>
      </div>

      @if (!empty($suspensionReason))
        <div style="margin-top: 8px; padding: 12px; border: 1px solid var(--garis); background-color: var(--kertas); border-radius: var(--radius-container)">
          <div class="text-xs text-muted" style="margin-bottom: 4px">Alasan Penangguhan Sistem:</div>
          <div class="text-sm font-mono">{{ $suspensionReason }}</div>
        </div>
      @endif

      @if (!empty($suspendedUntil))
        <div class="text-xs text-muted" style="margin-top: 4px">
          Batas waktu penangguhan sementara hingga: <span class="font-mono">{{ $suspendedUntil }}</span>
        </div>
      @endif
    </div>

    <div class="text-sm text-muted" style="margin-top: 16px; line-height: 1.6">
      Sistem {{ config('identitas.nama') }} menerapkan pembatasan bertahap untuk mencegah eksploitasi portal. Bila penangguhan ini terjadi akibat kekeliruan pengujian atau koneksi jaringan kampus bersama, silakan tulis penjelasan ringkas di bawah.
    </div>
  </section>

  @if (!empty($pendingAppeal))
    <section class="panel" aria-labelledby="pending-appeal-heading">
      <h2 id="pending-appeal-heading" class="heading-md" style="margin-bottom: 12px">
        Permohonan Banding Sedang Berjalan
      </h2>
      <div class="notice-box" role="status">
        <div style="font-weight: 600; margin-bottom: 4px">Menunggu Peninjauan</div>
        <p class="text-sm" style="margin: 0">
          Anda telah mengajukan banding pada <span class="font-mono">{{ $pendingAppeal['createdAt'] }}</span>. Dosen atau administrator akan meninjau alasan Anda sebelum mengaktifkan kembali akun.
        </p>
      </div>
      <div style="margin-top: 16px; padding: 12px; border: 1px solid var(--garis); background-color: var(--kertas); border-radius: var(--radius-container)">
        <div class="text-xs text-muted" style="margin-bottom: 4px">Isi Sanggahan:</div>
        <div class="text-sm">{{ $pendingAppeal['reason'] }}</div>
      </div>
    </section>
  @else
    <section class="panel" aria-labelledby="form-appeal-heading">
      <h2 id="form-appeal-heading" class="heading-md" style="margin-bottom: 12px">
        Formulir Sanggahan Banding
      </h2>

      <form id="appeal-form" class="form-stack">
        <div class="form-field">
          <label for="appeal-reason" class="form-label">
            Penjelasan atau Sanggahan Anda
          </label>
          <span id="appeal-reason-hint" class="form-hint">
            Jelaskan konteks tindakan Anda (misalnya: tidak sengaja mencoba token kadaluwarsa, sedang mencoba skenario riset, atau kesalahan pengetikan flag). Minimal 10 karakter.
          </span>
          <textarea
            id="appeal-reason"
            name="reason"
            rows="5"
            required
            minlength="10"
            maxlength="2000"
            placeholder="Tuliskan penjelasan Anda secara tenang dan jelas..."
            aria-describedby="appeal-reason-hint"
            class="form-input"
            style="resize: vertical; font-family: var(--font-sans);"
          ></textarea>
        </div>

        <div>
          <button
            id="submit-appeal-btn"
            type="submit"
            class="btn-primary"
            data-testid="submit-appeal-button"
          >
            Kirim Permohonan Banding
          </button>
        </div>
      </form>
    </section>
  @endif

  @if (empty($appealToken))
    <div>
      <a href="/beranda" class="btn-secondary btn-sm">Kembali ke Beranda</a>
    </div>
  @endif
</div>
@php
  $slotContent = ob_get_clean();
@endphp

@if (! empty($appealToken))
  {{-- Opened from the emailed one-time link: no signed-in shell. --}}
  <main style="padding: 32px 16px; max-width: 800px; margin: 0 auto;">{!! $slotContent !!}</main>
@else
  @include('partials.app-shell', [
    'user' => $user,
    'currentPath' => 'banding',
    'slotContent' => $slotContent,
  ])
@endif
@endsection

@push('scripts')
<script>
  (function() {
    var form = document.getElementById("appeal-form");
    if (!form) return;

    var btn = document.getElementById("submit-appeal-btn");
    var errNotice = document.getElementById("appeal-error-notice");
    var errText = document.getElementById("appeal-error-text");
    var okNotice = document.getElementById("appeal-success-notice");

    form.addEventListener("submit", function(e) {
      e.preventDefault();
      errNotice.style.display = "none";
      okNotice.style.display = "none";

      var reason = document.getElementById("appeal-reason").value.trim();
      if (reason.length < 10) {
        errText.textContent = "Alasan banding minimal terdiri dari 10 karakter.";
        errNotice.style.display = "block";
        return;
      }

      btn.disabled = true;
      btn.textContent = "Mengirim...";

      fetch("/api/appeals", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "Accept": "application/json"
        },
        body: JSON.stringify({ reason: reason, token: @json($appealToken ?? null) })
      })
      .then(function(res) {
        return res.json().then(function(data) {
          return { status: res.status, data: data };
        });
      })
      .then(function(resp) {
        btn.disabled = false;
        btn.textContent = "Kirim Permohonan Banding";
        if (!resp.data.ok) {
          errText.textContent = resp.data.message || "Gagal mengirim permohonan banding.";
          errNotice.style.display = "block";
        } else {
          okNotice.style.display = "block";
          form.style.display = "none";
          setTimeout(function() {
            window.location.reload();
          }, 1500);
        }
      })
      .catch(function() {
        btn.disabled = false;
        btn.textContent = "Kirim Permohonan Banding";
        errText.textContent = "Terjadi gangguan jaringan saat mengirim banding.";
        errNotice.style.display = "block";
      });
    });
  })();
</script>
@endpush

