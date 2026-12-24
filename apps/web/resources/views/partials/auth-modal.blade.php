<!-- Pop-up Modal Login dengan Efek Background Blur -->
<div
  id="auth-modal"
  class="auth-modal-backdrop"
  role="dialog"
  aria-modal="true"
  aria-labelledby="auth-modal-title"
  aria-hidden="true"
>
  <div class="auth-modal-dialog">
    <div class="auth-modal-card">
      <button
        type="button"
        id="auth-modal-close-btn"
        class="auth-modal-close"
        aria-label="Tutup jendela masuk"
      >
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="18" y1="6" x2="6" y2="18"/>
          <line x1="6" y1="6" x2="18" y2="18"/>
        </svg>
      </button>

      <div style="margin-bottom: 20px;">
        <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; background: var(--aksen-dim); border: 1px solid var(--garis); border-radius: 999px; margin-bottom: 10px;">
          <span style="width: 6px; height: 6px; border-radius: 50%; background: var(--aksen); display: inline-block;"></span>
          <span class="font-mono" style="font-size: 11px; color: var(--aksen); font-weight: 600;">AKSES RESMI {{ strtoupper((string) config('identitas.nama')) }}</span>
        </div>
        <h2 id="auth-modal-title" class="heading-md" style="font-size: 21px; margin: 0 0 6px;">
          Masuk ke Laboratorium
        </h2>
        <p id="modal-role-subtitle" class="text-xs text-muted" style="margin: 0; line-height: 1.5;">
          Akses arena praktikum keamanan siber, bilik kontainer mandiri terisolasi, dan bimbingan Pemandu AI.
        </p>
      </div>

      <!-- Role Selector Tabs: Memisahkan Gerbang Mahasiswa & Dosen/Mentor -->
      <div class="auth-role-tabs" role="tablist" aria-label="Pilih Peran Pengguna">
        <button
          type="button"
          id="modal-tab-mahasiswa"
          class="auth-role-tab active"
          role="tab"
          aria-selected="true"
        >
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 10v6M2 10l10-5 10 5-10 5z"/>
            <path d="M6 12v5c3 3 9 3 12 0v-5"/>
          </svg>
          <span>Mahasiswa &amp; Siswa</span>
        </button>
        <button
          type="button"
          id="modal-tab-dosen"
          class="auth-role-tab"
          role="tab"
          aria-selected="false"
        >
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/>
            <path d="M6 6h10"/>
          </svg>
          <span>Dosen &amp; Guru Mentor</span>
        </button>
      </div>

      <div
        id="modal-verify-notice"
        class="notice-box notice-success"
        role="status"
        style="display: none; margin-bottom: 16px;"
      >
        Akun berhasil dibuat. Kami mengirim tautan verifikasi ke email Anda, buka tautan itu untuk mengaktifkan akun. Periksa juga folder Spam bila tidak kunjung muncul.
      </div>

      <div
        id="modal-auth-error-notice"
        class="notice-box notice-error"
        role="alert"
        style="{{ session('auth_error') ? '' : 'display: none;' }} margin-bottom: 16px;"
        data-pesan-awal="{{ session('auth_error') }}"
      >
        <strong>Masuk ditolak: </strong>
        <span id="modal-auth-error-text">{{ session('auth_error') }}</span>
      </div>

      <!-- Unified Standard Login Form -->
      <form
        id="modal-login-form"
        action="/api/auth/login"
        method="POST"
        class="form-stack"
        novalidate
      >
        @csrf
        <input type="hidden" id="modal-selected-role" name="targetRole" value="mahasiswa" />

        <div class="form-field">
          <label for="modal-login-email" id="modal-email-label" class="form-label" style="font-size: 13px; font-weight: 500;">
            Alamat Email
          </label>
          <input
            id="modal-login-email"
            name="email"
            type="email"
            required
            autocomplete="email"
            placeholder="contoh: nama@email.com"
            class="form-input"
          />
          <div class="field-error-msg">Masukkan format alamat email yang benar.</div>
        </div>

        <div class="form-field">
          <div style="display: flex; justify-content: space-between; align-items: baseline;">
            <label for="modal-login-password" class="form-label" style="font-size: 13px; font-weight: 500;">
              Kata Sandi
            </label>
          </div>
          <input
            id="modal-login-password"
            name="password"
            type="password"
            autocomplete="current-password"
            placeholder="Masukkan kata sandi akun"
            class="form-input"
          />
        </div>

        <button
          type="submit"
          class="auth-btn-primary"
          id="modal-login-submit"
          style="margin-top: 4px; width: 100%; justify-content: center;"
        >
          <span id="modal-submit-label">Masuk ke Laboratorium</span>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="5" y1="12" x2="19" y2="12"/>
            <polyline points="12 5 19 12 12 19"/>
          </svg>
        </button>
      </form>

      <!-- Divider -->
      <div style="display: flex; align-items: center; margin: 18px 0 16px; gap: 12px;">
        <div style="flex: 1; height: 1px; background: var(--garis);"></div>
        <span style="font-size: 12px; color: var(--tinta-2); text-transform: lowercase;">atau</span>
        <div style="flex: 1; height: 1px; background: var(--garis);"></div>
      </div>

      <!-- SSO Google Button -->
      <div style="display: flex; flex-direction: column; gap: 12px;">
        <a href="/api/auth/google/start" class="launch-btn-google" style="min-height: 40px; font-size: 13px;">
          <svg width="18" height="18" viewBox="0 0 24 24">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
          </svg>
          <span id="modal-sso-label">Masuk dengan Google</span>
        </a>

        <!-- Footer Switcher Link -->
        <div id="modal-footer-mhs" style="text-align: center; margin-top: 6px; font-size: 13px; color: var(--tinta-2);">
          <span>Belum punya akun?</span>
          <a href="/daftar" style="color: var(--aksen); font-weight: 500; text-decoration: none; margin-left: 4px;">
            Daftar Akun Baru &rarr;
          </a>
        </div>

        <div id="modal-footer-dosen" style="display: none; text-align: center; margin-top: 6px; font-size: 13px; color: var(--tinta-2);">
          <span>Ingin gerbang khusus pengajar?</span>
          <a href="/dosen/masuk" style="color: var(--aksen); font-weight: 500; text-decoration: none; margin-left: 4px;">
            Buka Halaman Masuk Dosen &rarr;
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="@aset('/js/kirim-ulang-verifikasi.js')"></script>
<script>
  (function() {
    var modal = document.getElementById('auth-modal');
    var closeBtn = document.getElementById('auth-modal-close-btn');
    var tabMhs = document.getElementById('modal-tab-mahasiswa');
    var tabDosen = document.getElementById('modal-tab-dosen');
    var selectedRoleInput = document.getElementById('modal-selected-role');
    var emailLabel = document.getElementById('modal-email-label');
    var emailInput = document.getElementById('modal-login-email');
    var subtitle = document.getElementById('modal-role-subtitle');
    var submitLabel = document.getElementById('modal-submit-label');
    var footerMhs = document.getElementById('modal-footer-mhs');
    var footerDosen = document.getElementById('modal-footer-dosen');
    var errorNotice = document.getElementById('modal-auth-error-notice');
    var errorText = document.getElementById('modal-auth-error-text');
    var verifyNotice = document.getElementById('modal-verify-notice');
    var form = document.getElementById('modal-login-form');
    var submitBtn = document.getElementById('modal-login-submit');

    // Switch Role Function
    function setRole(role) {
      if (errorNotice) errorNotice.style.display = 'none';
      if (verifyNotice) verifyNotice.style.display = 'none';
      if (role === 'dosen') {
        if (tabDosen) tabDosen.classList.add('active');
        if (tabMhs) tabMhs.classList.remove('active');
        if (selectedRoleInput) selectedRoleInput.value = 'dosen';
        if (emailLabel) emailLabel.textContent = 'Alamat Email Pengajar atau Mentor';
        if (emailInput) emailInput.placeholder = 'contoh: pengajar@email.com';
        if (subtitle) subtitle.textContent = 'Portal evaluasi pengajar, pembuatan token bergabung kelas, dan pemantauan praktikum.';
        if (submitLabel) submitLabel.textContent = 'Masuk ke Portal Pengajar';
        if (footerMhs) footerMhs.style.display = 'none';
        if (footerDosen) footerDosen.style.display = 'block';
      } else {
        if (tabMhs) tabMhs.classList.add('active');
        if (tabDosen) tabDosen.classList.remove('active');
        if (selectedRoleInput) selectedRoleInput.value = 'mahasiswa';
        if (emailLabel) emailLabel.textContent = 'Alamat Email';
        if (emailInput) emailInput.placeholder = 'contoh: nama@email.com';
        if (subtitle) subtitle.textContent = 'Akses arena praktikum keamanan siber, bilik kontainer mandiri terisolasi, dan bimbingan Pemandu AI.';
        if (submitLabel) submitLabel.textContent = 'Masuk ke Laboratorium';
        if (footerMhs) footerMhs.style.display = 'block';
        if (footerDosen) footerDosen.style.display = 'none';
      }
    }

    if (tabMhs) tabMhs.addEventListener('click', function() { setRole('mahasiswa'); });
    if (tabDosen) tabDosen.addEventListener('click', function() { setRole('dosen'); });

    // Open Modal globally
    window.openAuthModal = function(role) {
      if (!modal) return;
      setRole(role || 'mahasiswa');
      modal.classList.add('is-open');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      setTimeout(function() {
        if (emailInput) emailInput.focus();
      }, 100);
    };

    // Close Modal
    window.closeAuthModal = function() {
      if (!modal) return;
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    };

    if (closeBtn) closeBtn.addEventListener('click', window.closeAuthModal);

    // Close on click outside
    if (modal) {
      modal.addEventListener('click', function(e) {
        if (e.target === modal) {
          window.closeAuthModal();
        }
      });
    }

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && modal && modal.classList.contains('is-open')) {
        window.closeAuthModal();
      }
    });

    // Form Submission
    if (form) {
      form.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (errorNotice) errorNotice.style.display = 'none';

        var email = emailInput ? emailInput.value.trim() : '';
        var passwordInput = document.getElementById('modal-login-password');
        var password = passwordInput ? passwordInput.value : '';

        if (!email) {
          if (errorText) errorText.textContent = 'Alamat email wajib diisi.';
          if (errorNotice) errorNotice.style.display = 'block';
          if (emailInput) emailInput.focus();
          return;
        }

        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<span>Memverifikasi...</span>';
        }

        try {
          var res = await fetch('/api/auth/login', {
            method: 'POST',
            headers: {
              'content-type': 'application/json',
              'x-requested-with': 'XMLHttpRequest'
            },
            body: JSON.stringify({ email: email, password: password })
          });
          var data = await res.json();
          if (!res.ok || !data.ok) {
            if (errorText) {
              if (data.code === 'EMAIL_NOT_VERIFIED' && window.RetazVerifikasi) window.RetazVerifikasi.render(errorText, data, email);
              else errorText.textContent = data.message || 'Gagal memverifikasi identitas. Periksa kembali alamat email Anda.';
            }
            if (errorNotice) errorNotice.style.display = 'block';
            return;
          }
          // Login berhasil menurut peladen dan tujuannya dashboard: halaman itu memutar transisi
          // singkat (retaz-intro.js). Login gagal tidak pernah sampai ke baris ini.
          var tujuan = data.redirectTo || '/beranda';
          if (/^\/(beranda|dosen)?$/.test(tujuan)) {
            try { sessionStorage.setItem('retaz_masuk', '1'); } catch (e) { /* tanpa transisi */ }
          }
          window.location.href = tujuan;
        } catch (err) {
          if (errorText) errorText.textContent = 'Tidak dapat menghubungi peladen otentikasi. Coba lagi beberapa saat.';
          if (errorNotice) errorNotice.style.display = 'block';
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            var targetLabel = selectedRoleInput && selectedRoleInput.value === 'dosen' ? 'Masuk ke Portal Pengajar' : 'Masuk ke Laboratorium';
            submitBtn.innerHTML = `<span>${targetLabel}</span><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>`;
          }
        }
      });
    }

    // Attach open modal to any element with data-open-auth-modal
    document.addEventListener('click', function(e) {
      var target = e.target.closest('[data-open-auth-modal]');
      if (target) {
        e.preventDefault();
        var role = target.getAttribute('data-open-auth-modal') || 'mahasiswa';
        window.openAuthModal(role);
      }
    });

    // Auto-open modal if URL query parameter asks for login
    document.addEventListener('DOMContentLoaded', function() {
      try {
        var params = new URLSearchParams(window.location.search);
        if (params.has('masuk') || params.has('buka_masuk') || params.has('auth_modal')) {
          var role = params.get('peran') || params.get('role') || (params.get('masuk') === 'dosen' ? 'dosen' : 'mahasiswa');
          window.openAuthModal(role);
          // Opening the modal clears notices; bring back the one the server sent.
          if (errorNotice && errorNotice.getAttribute('data-pesan-awal')) errorNotice.style.display = 'block';
          if (verifyNotice && params.get('verifikasi') === '1') verifyNotice.style.display = 'block';
        }
      } catch (e) {
        // Fallback for older browsers
      }
    });
  })();
</script>

