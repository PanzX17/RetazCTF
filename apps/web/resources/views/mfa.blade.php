@extends('layouts.base')

@section('title', 'Verifikasi MFA Admin - '.config('identitas.nama'))

@section('body')
<div class="auth-layout">
  <header class="top-bar">
    @include('partials.wordmark', ['href' => '/masuk'])
  </header>

  <main id="main-content" class="auth-main">
    <div class="auth-card">
      <div class="page-header">
        <h1 class="heading-xl">Verifikasi MFA Admin</h1>
        <p class="page-subtitle">
          Akun dengan peran admin ({{ $user['email'] }}) wajib menyelesaikan verifikasi autentikator dua faktor (TOTP) sebelum mengakses platform.
        </p>
      </div>

      <div>
        <div
          id="mfa-error-notice"
          class="notice-box notice-error"
          role="alert"
          style="display: none;"
        >
          <strong>Verifikasi gagal: </strong>
          <span id="mfa-error-text"></span>
        </div>

        @if (!empty($allowDevMock) && !empty($devTotpCode))
          <div class="panel" style="margin-bottom: 24px; padding: 20px 24px; border-left: 4px solid var(--aksen); background: rgba(168, 240, 220, 0.08);">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
              <div>
                <span class="stamp-badge font-mono" style="font-size: 11px; margin-bottom: 6px; display: inline-block;">Simulasi Mode Lokal</span>
                <div style="font-size: 14.5px; color: var(--tinta-2);">
                  Kode TOTP aktif: <strong class="font-mono" style="font-size: 18px; color: var(--aksen); letter-spacing: 2px;">{{ $devTotpCode }}</strong>
                </div>
                <div class="text-xs text-muted font-mono" style="margin-top: 4px;">
                  Kunci Rahasia Base32: {{ $devSecret }}
                </div>
              </div>
              <button
                type="button"
                id="dev-auto-fill-totp-btn"
                class="btn-secondary"
                data-code="{{ $devTotpCode }}"
                style="min-height: 38px; padding: 6px 16px; font-size: 13.5px;"
              >
                Gunakan Kode TOTP Ini
              </button>
            </div>
          </div>
        @endif

        <form id="mfa-form" class="panel form-stack">
          <div class="form-field">
            <label for="mfa-code" class="form-label">
              Kode Autentikator (6 Angka)
            </label>
            <span id="mfa-code-hint" class="form-hint">
              Masukkan 6 digit angka dari aplikasi autentikator Anda.
            </span>
            <input
              id="mfa-code"
              name="code"
              type="text"
              inputmode="numeric"
              required
              pattern="^[0-9]{6}$"
              maxlength="6"
              autocomplete="one-time-code"
              placeholder="000000"
              aria-describedby="mfa-code-hint"
              class="form-input font-mono"
            />
            <div class="field-error-msg">Kode autentikator wajib terdiri dari 6 angka.</div>
          </div>

          <div style="display: flex; gap: 12px; flex-wrap: wrap">
            <button id="mfa-submit-btn" type="submit" class="btn-primary">
              Verifikasi Kode MFA
            </button>
          </div>
        </form>
      </div>
    </div>
  </main>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var form = document.getElementById("mfa-form");
    var errNotice = document.getElementById("mfa-error-notice");
    var errText = document.getElementById("mfa-error-text");
    var submitBtn = document.getElementById("mfa-submit-btn");
    var autoFillBtn = document.getElementById("dev-auto-fill-totp-btn");

    if (autoFillBtn) {
      autoFillBtn.addEventListener("click", function() {
        var code = autoFillBtn.getAttribute("data-code");
        var input = document.getElementById("mfa-code");
        if (input && code) {
          input.value = code;
          input.focus();
        }
      });
    }

    form.addEventListener("submit", async function(e) {
      e.preventDefault();
      errNotice.style.display = "none";
      submitBtn.disabled = true;
      submitBtn.textContent = "Memeriksa kode...";

      try {
        var code = document.getElementById("mfa-code").value;
        var res = await fetch("/api/auth/mfa", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ code: code })
        });
        var data = await res.json();
        if (!res.ok || !data.ok) {
          errText.textContent = data.message || "Kode MFA tidak sesuai.";
          errNotice.style.display = "block";
          return;
        }
        window.location.href = data.redirectTo || "/beranda";
      } catch (err) {
        errText.textContent = "Gagal menghubungi peladen. Silakan coba kembali.";
        errNotice.style.display = "block";
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = "Verifikasi Kode MFA";
      }
    });
  })();
</script>
@endpush

