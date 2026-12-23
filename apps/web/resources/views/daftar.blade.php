@extends('layouts.base')

@section('title', 'Daftar Akun Baru - '.config('identitas.nama'))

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
    <div class="auth-ambient-canvas" aria-hidden="true">
      <div class="auth-grid-texture"></div>
      <div class="auth-orb auth-orb-primary"></div>
      <div class="auth-orb auth-orb-secondary"></div>
    </div>

    <main id="main-content" class="auth-main" style="position: relative; z-index: 1;">
      <div class="auth-anim-entry-1" style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-flex; align-items: center; gap: 7px; padding: 4px 14px; background: rgba(168, 240, 220, 0.08); border: 1px solid rgba(168, 240, 220, 0.25); border-radius: 999px; margin-bottom: 12px;">
          <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--aksen); display: inline-block;"></span>
          <span class="font-mono" style="font-size: 11px; color: var(--aksen); font-weight: 600; letter-spacing: 0.8px;">PENDAFTARAN RESMI</span>
        </div>
        <h1 class="heading-xl" style="font-size: 26px; line-height: 1.25; margin: 0 0 8px;">
          Buat Akun Laboratorium Baru
        </h1>
        <p class="page-subtitle" style="font-size: 14.5px; line-height: 1.6; max-width: 500px; margin: 0 auto; color: var(--tinta-2);">
          Buka akses praktikum keamanan siber berbahasa Indonesia untuk mahasiswa, siswa, pengajar, dan penggiat keamanan web.
        </p>
      </div>

      <div class="auth-modern-card auth-anim-entry-2" style="max-width: 520px; margin: 0 auto;">
        <div class="auth-card-radiance" aria-hidden="true"></div>

        <div
          id="public-register-error"
          class="notice-box notice-error"
          role="alert"
          style="display: none; margin-bottom: 20px;"
        >
          <strong>Pendaftaran ditolak: </strong>
          <span id="public-register-error-text"></span>
        </div>

        <form id="public-register-form" class="form-stack" novalidate>
          @csrf

          <div class="form-field">
            <label for="reg-name" class="form-label" style="font-size: 13.5px; font-weight: 500;">
              Nama Lengkap
            </label>
            <input
              id="reg-name"
              name="fullName"
              type="text"
              required
              minlength="2"
              maxlength="100"
              placeholder="contoh: Nadia Pratama"
              class="form-input"
            />
          </div>

          <div class="form-field">
            <label for="reg-email" class="form-label" style="font-size: 13.5px; font-weight: 500;">
              Alamat Email
            </label>
            <input
              id="reg-email"
              name="email"
              type="email"
              required
              autocomplete="email"
              placeholder="contoh: nama@email.com"
              class="form-input"
            />
          </div>

          <div class="form-field">
            <label for="reg-profession" class="form-label" style="font-size: 13.5px; font-weight: 500;">
              Profesi / Latar Belakang
            </label>
            <select id="reg-profession" name="profession" class="form-input" style="appearance: auto;">
              <option value="Mahasiswa" selected>Mahasiswa Perguruan Tinggi</option>
              <option value="Siswa SMA/SMK">Pelajar / Siswa SMA atau SMK</option>
              <option value="Guru/Dosen">Guru / Dosen Pengajar</option>
              <option value="Praktisi Keamanan Siber">Praktisi / Peneliti Keamanan Siber</option>
              <option value="Penggiat Umum">Penggiat Umum / Komunitas CTF</option>
            </select>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
            <div class="form-field">
              <label for="reg-password" class="form-label" style="font-size: 13px; font-weight: 500;">
                Kata Sandi
              </label>
              <input
                id="reg-password"
                name="password"
                type="password"
                required
                minlength="8"
                autocomplete="new-password"
                placeholder="Minimal 8 karakter"
                class="form-input"
              />
            </div>

            <div class="form-field">
              <label for="reg-password-confirm" class="form-label" style="font-size: 13px; font-weight: 500;">
                Ulangi Sandi
              </label>
              <input
                id="reg-password-confirm"
                name="passwordConfirmation"
                type="password"
                required
                minlength="8"
                autocomplete="new-password"
                placeholder="Ulangi kata sandi"
                class="form-input"
              />
            </div>
          </div>

          <!-- Token Kelas Praktikum (Opsional) -->
          <div style="margin-top: 4px; padding: 14px 16px; background: rgba(0, 0, 0, 0.18); border: 1px dashed var(--garis); border-radius: 8px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
              <label for="reg-token" class="form-label" style="font-size: 13px; font-weight: 600; margin: 0;">
                Token Kelas Praktikum (Opsional)
              </label>
              <span class="stamp-badge font-mono" style="font-size: 10px; padding: 2px 6px;">OPSIONAL</span>
            </div>
            <p class="text-xs text-muted" style="margin: 0 0 10px; line-height: 1.45;">
              Bila memiliki token kelas resmi dari dosen/guru (contoh: KCL-CYBER2026), masukkan di sini untuk langsung tergabung. Anda juga dapat memasukkannya nanti di dashboard.
            </p>
            <input
              id="reg-token"
              name="joinToken"
              type="text"
              maxlength="64"
              placeholder="contoh: KCL-CYBER2026 (dapat dikosongkan)"
              class="form-input font-mono"
              style="text-transform: uppercase;"
            />
          </div>

          <button
            type="submit"
            id="reg-submit-btn"
            class="auth-btn-primary"
            style="margin-top: 10px; width: 100%; justify-content: center;"
          >
            <span>Daftar Akun dan Buka Laboratorium</span>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <line x1="5" y1="12" x2="19" y2="12"/>
              <polyline points="12 5 19 12 12 19"/>
            </svg>
          </button>
        </form>

        <div style="display: flex; align-items: center; margin: 20px 0 16px; gap: 12px;">
          <div style="flex: 1; height: 1px; background: var(--garis);"></div>
          <span style="font-size: 12px; color: var(--tinta-2); text-transform: lowercase;">atau</span>
          <div style="flex: 1; height: 1px; background: var(--garis);"></div>
        </div>

        <div style="display: flex; flex-direction: column; gap: 12px;">
          <a href="/api/auth/google/start" class="launch-btn-google" style="min-height: 40px; font-size: 13px;">
            <svg width="18" height="18" viewBox="0 0 24 24">
              <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
              <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
              <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
              <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
            </svg>
            <span>Daftar Cepat dengan Akun Google</span>
          </a>

          <div style="text-align: center; margin-top: 6px; font-size: 13px; color: var(--tinta-2);">
            <span>Sudah memiliki akun?</span>
            <a href="/masuk" data-open-auth-modal="mahasiswa" style="color: var(--aksen); font-weight: 500; text-decoration: none; margin-left: 4px;">
              Buka Pop-up Masuk &rarr;
            </a>
          </div>
        </div>
      </div>
    </main>
  </div>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var form = document.getElementById('public-register-form');
    var errNotice = document.getElementById('public-register-error');
    var errText = document.getElementById('public-register-error-text');
    var submitBtn = document.getElementById('reg-submit-btn');

    if (!form) return;

    form.addEventListener('submit', async function(e) {
      e.preventDefault();
      if (errNotice) errNotice.style.display = 'none';

      var name = document.getElementById('reg-name').value.trim();
      var email = document.getElementById('reg-email').value.trim();
      var profession = document.getElementById('reg-profession').value;
      var password = document.getElementById('reg-password').value;
      var confirm = document.getElementById('reg-password-confirm').value;
      var token = document.getElementById('reg-token').value.trim();

      if (!name || name.length < 2) {
        showError('Nama lengkap minimal harus 2 karakter.');
        return;
      }
      if (!email || !email.includes('@')) {
        showError('Masukkan alamat email yang sah.');
        return;
      }
      if (!password || password.length < 8) {
        showError('Kata sandi harus minimal 8 karakter.');
        return;
      }
      if (password !== confirm) {
        showError('Konfirmasi kata sandi tidak cocok.');
        return;
      }

      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Mendaftarkan akun...</span>';
      }

      try {
        var res = await fetch('/api/auth/register-public', {
          method: 'POST',
          headers: {
            'content-type': 'application/json',
            'x-requested-with': 'XMLHttpRequest'
          },
          body: JSON.stringify({
            fullName: name,
            email: email,
            profession: profession,
            password: password,
            joinToken: token || null
          })
        });

        var data = await res.json();
        if (!res.ok || !data.ok) {
          showError(data.message || 'Pendaftaran gagal diproses. Periksa kembali isian formulir.');
          return;
        }

        window.location.href = data.redirectTo || '/aturan-main';
      } catch (err) {
        showError('Terjadi gangguan jaringan atau peladen. Silakan coba sesaat lagi.');
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = `<span>Daftar Akun dan Buka Laboratorium</span><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>`;
        }
      }
    });

    function showError(msg) {
      if (errText) errText.textContent = msg;
      if (errNotice) errNotice.style.display = 'block';
    }
  })();
</script>
@endpush
