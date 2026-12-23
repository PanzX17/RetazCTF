@extends('layouts.base')

@section('title', 'Masuk - '.config('identitas.nama'))

@push('styles')
<link rel="stylesheet" href="@aset('/css/auth.css')" />
@endpush

@section('body')
<div class="auth-layout">
  <header class="launch-header">
    <div class="launch-container launch-nav-wrap">
      <div style="display: flex; align-items: center; gap: 20px;">
        @include('partials.wordmark', ['href' => '/'])
        <a href="/" class="launch-btn-secondary" style="min-height: 38px; padding: 6px 16px; font-size: 13.5px; text-decoration: none;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="m15 18-6-6 6-6"/>
          </svg>
          <span>Kembali ke Beranda</span>
        </a>
      </div>
    </div>
  </header>

  <div class="auth-stage-wrapper">
    <!-- Ambient cyber background with dynamic glowing orbs & grid -->
    <div class="auth-ambient-canvas" aria-hidden="true">
      <div class="auth-grid-texture"></div>
      <div class="auth-orb auth-orb-primary"></div>
      <div class="auth-orb auth-orb-secondary"></div>
      <div class="auth-orb auth-orb-accent"></div>
    </div>

    <main id="main-content" class="auth-main" style="position: relative; z-index: 1;">
      <!-- Title & Category Badge -->
      <div class="auth-anim-entry-1" style="text-align: center; margin-bottom: 28px;">
        <div style="display: inline-flex; align-items: center; gap: 7px; padding: 5px 14px; background: rgba(168, 240, 220, 0.08); border: 1px solid rgba(168, 240, 220, 0.25); border-radius: 999px; margin-bottom: 14px; box-shadow: 0 2px 8px rgba(168, 240, 220, 0.08);">
          <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--aksen); display: inline-block; box-shadow: 0 0 6px var(--aksen);"></span>
          <span class="font-mono" style="font-size: 11.5px; color: var(--aksen); font-weight: 600; letter-spacing: 0.8px;">LABORATORIUM KEAMANAN SIBER</span>
        </div>
        <h1 class="heading-xl" style="font-size: 28px; line-height: 1.25; margin: 0 0 10px;">
          Masuk ke Laboratorium
        </h1>
        <p class="page-subtitle" style="font-size: 15px; line-height: 1.6; max-width: 440px; margin: 0 auto; color: var(--tinta-2);">
          Laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa, siswa, dan pengajar.
        </p>
      </div>

      <!-- Modern Glassmorphism Card -->
      <div class="auth-modern-card auth-anim-entry-2">
        <div class="auth-card-radiance" aria-hidden="true"></div>

        <div
          id="auth-error-notice"
          class="notice-box notice-error"
          role="alert"
          data-testid="auth-error-notice"
          style="{{ $initialError ? '' : 'display: none;' }}"
        >
          <strong>Masuk ditolak: </strong>
          <span id="auth-error-text">{{ $initialError }}</span>
        </div>

        <div class="auth-anim-entry-3">
          <h2 class="heading-md" style="margin-bottom: 8px; font-size: 19px;">
            Masuk ke Akun Anda
          </h2>
          <p class="text-body text-muted" style="margin: 0 0 20px; font-size: 14px; line-height: 1.55;">
            Gunakan alamat email Anda untuk mengakses laboratorium.
          </p>

          <!-- Standard Login Form -->
          <form
            id="login-form"
            action="/api/auth/login"
            method="POST"
            class="form-stack"
            novalidate
          >
            @csrf
            <div class="form-field">
              <label for="login-email" class="form-label" style="font-size: 13.5px; font-weight: 500;">
                Alamat Email
              </label>
              <input
                id="login-email"
                name="email"
                type="email"
                required
                autocomplete="email"
                placeholder="contoh: nama@email.com"
                class="form-input"
                data-testid="login-email-input"
              />
              <div class="field-error-msg">Masukkan format alamat email yang benar.</div>
            </div>

            <div class="form-field">
              <div style="display: flex; justify-content: space-between; align-items: baseline;">
                <label for="login-password" class="form-label" style="font-size: 13.5px; font-weight: 500;">
                  Kata Sandi
                </label>
              </div>
              <input
                id="login-password"
                name="password"
                type="password"
                autocomplete="current-password"
                placeholder="Masukkan kata sandi akun"
                class="form-input"
                data-testid="login-password-input"
              />
            </div>

            <button
              type="submit"
              class="auth-btn-primary"
              id="login-submit-btn"
              data-testid="dev-login-submit"
              style="margin-top: 6px; width: 100%; justify-content: center;"
            >
              <span>Masuk ke Laboratorium</span>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="5" y1="12" x2="19" y2="12"/>
                <polyline points="12 5 19 12 12 19"/>
              </svg>
            </button>
          </form>

          <!-- Visual Divider -->
          <div style="display: flex; align-items: center; margin: 22px 0 18px; gap: 14px;">
            <div style="flex: 1; height: 1px; background: var(--garis);"></div>
            <span style="font-size: 12.5px; color: var(--tinta-2); text-transform: lowercase;">atau masuk dengan</span>
            <div style="flex: 1; height: 1px; background: var(--garis);"></div>
          </div>

          <!-- Google SSO & Registration Links -->
          <div style="display: flex; flex-direction: column; gap: 12px;">
            <a href="/api/auth/google/start" class="launch-btn-google">
              <svg width="18" height="18" viewBox="0 0 24 24">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
              </svg>
              <span>Masuk dengan Google</span>
            </a>

            <a href="/daftar" class="auth-btn-secondary">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--tinta-2);">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <line x1="19" y1="8" x2="19" y2="14"/>
                <line x1="22" y1="11" x2="16" y2="11"/>
              </svg>
              <span>Daftar Akun Baru</span>
            </a>

            <div class="kancil-auth-footer-link" style="margin-top: 4px;">
              <span>Dosen atau Guru Mentor?</span>
              <a href="/dosen">Portal Pengajar &rarr;</a>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/kirim-ulang-verifikasi.js')"></script>
<script>
  (function() {
    var form = document.getElementById("login-form");
    if (!form) return;
    var errNotice = document.getElementById("auth-error-notice");
    var errText = document.getElementById("auth-error-text");
    var submitBtn = document.getElementById("login-submit-btn");
    var emailInput = document.getElementById("login-email");

    form.addEventListener("submit", async function(e) {
      e.preventDefault();
      if (errNotice) errNotice.style.display = "none";

      var email = emailInput ? emailInput.value.trim() : "";
      var passwordInput = document.getElementById("login-password");
      var password = passwordInput ? passwordInput.value : "";
      if (!email) {
        if (errText) errText.textContent = "Alamat email wajib diisi.";
        if (errNotice) errNotice.style.display = "block";
        if (emailInput) emailInput.focus();
        return;
      }

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = "<span>Memverifikasi identitas...</span>";
      }

      try {
        var res = await fetch("/api/auth/login", {
          method: "POST",
          headers: { 
            "content-type": "application/json",
            "x-requested-with": "XMLHttpRequest"
          },
          body: JSON.stringify({ email: email, password: password })
        });
        var data = await res.json();
        if (!res.ok || !data.ok) {
          if (errText) {
            if (data.code === "EMAIL_NOT_VERIFIED" && window.RetazVerifikasi) window.RetazVerifikasi.render(errText, data, email);
            else errText.textContent = data.message || "Gagal memverifikasi identitas. Periksa kembali alamat email Anda.";
          }
          if (errNotice) errNotice.style.display = "block";
          return;
        }
        window.location.href = data.redirectTo || "/beranda";
      } catch (err) {
        if (errText) errText.textContent = "Tidak dapat menghubungi peladen otentikasi. Coba lagi beberapa saat.";
        if (errNotice) errNotice.style.display = "block";
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = `<span>Masuk ke Laboratorium</span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>`;
        }
      }
    });
  })();
</script>
@endpush
