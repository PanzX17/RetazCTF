<!-- Modal Masuk Token Kelas Cepat (Quick Join Class Token Modal) -->
<div
  id="quick-join-token-modal"
  class="auth-modal-backdrop"
  aria-hidden="true"
  style="display: none;"
  onclick="if (event.target === this) window.closeJoinTokenModal()"
>
  <div class="auth-modal-dialog" style="max-width: 420px; padding: 24px;">
    <button
      type="button"
      class="auth-modal-close"
      onclick="window.closeJoinTokenModal()"
      aria-label="Tutup"
      title="Tutup dialog"
    >
      &times;
    </button>

    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 12px;">
      <div style="width: 32px; height: 32px; border-radius: 6px; background: var(--aksen-dim); border: 1px solid var(--aksen); color: var(--aksen); display: flex; align-items: center; justify-content: center;">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M13.8 12H3"/>
        </svg>
      </div>
      <div>
        <h3 class="heading-md" style="margin: 0; font-size: 17px;">Gabung Ruang Kelas</h3>
        <span class="text-xs text-muted">Masukkan token kelas dari Dosen</span>
      </div>
    </div>

    <p class="text-xs text-muted" style="margin: 0 0 16px; line-height: 1.5;">
      Token kelas (contoh: <code class="font-mono text-sm" style="color: var(--aksen);">KCL-CYBER2026</code>) menghubungkan akun Anda ke daftar praktikan kelas dan membuka papan peringkat kelas.
    </p>

    <div id="modal-join-feedback" style="display: none; padding: 10px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 14px;"></div>

    <form id="modal-join-token-form" style="display: flex; flex-direction: column; gap: 14px;">
      <div>
        <label for="modal-join-token-input" class="form-label" style="font-size: 13px; font-weight: 600; color: var(--tinta); display: block; margin-bottom: 6px;">
          Kode Token Kelas
        </label>
        <input
          type="text"
          id="modal-join-token-input"
          placeholder="KCL-CYBER2026"
          required
          minlength="6"
          maxlength="64"
          style="width: 100%; padding: 10px 14px; font-family: var(--font-mono); font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; background: var(--latar); border: 1px solid var(--garis); border-radius: 6px; color: var(--tinta);"
        />
      </div>

      <div style="display: flex; gap: 8px; justify-content: flex-end; margin-top: 4px;">
        <button
          type="button"
          class="btn-secondary btn-sm"
          onclick="window.closeJoinTokenModal()"
        >
          Batal
        </button>
        <button
          type="submit"
          id="modal-join-submit-btn"
          class="launch-btn-primary"
          style="min-height: 38px; padding: 6px 18px; font-size: 13.5px;"
        >
          <span>Gabung Kelas &rarr;</span>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
window.openJoinTokenModal = function() {
  var modal = document.getElementById('quick-join-token-modal');
  if (modal) {
    modal.style.display = 'flex';
    // .auth-modal-backdrop stays visibility:hidden until .is-open is set
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
  }
  var input = document.getElementById('modal-join-token-input');
  if (input) setTimeout(function() { input.focus(); }, 50);
};

window.closeJoinTokenModal = function() {
  var modal = document.getElementById('quick-join-token-modal');
  if (modal) {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    modal.style.display = 'none';
  }
};

document.addEventListener('DOMContentLoaded', function() {
  var tokenForm = document.getElementById('modal-join-token-form');
  if (tokenForm) {
    tokenForm.addEventListener('submit', async function(e) {
      e.preventDefault();
      var input = document.getElementById('modal-join-token-input');
      var btn = document.getElementById('modal-join-submit-btn');
      var fb = document.getElementById('modal-join-feedback');
      var tokenVal = (input.value || '').trim();

      if (!tokenVal) return;

      btn.disabled = true;
      btn.style.opacity = '0.7';

      try {
        var res = await fetch('/api/classes/join-by-token', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
          },
          body: JSON.stringify({ joinToken: tokenVal })
        });

        var data = await res.json();
        fb.style.display = 'block';

        if (res.ok && data.ok) {
          fb.style.background = 'rgba(52, 211, 153, 0.12)';
          fb.style.border = '1px solid var(--lumut)';
          fb.style.color = 'var(--lumut)';
          fb.textContent = 'Berhasil bergabung ke kelas! Mengalihkan ke profil...';
          setTimeout(function() {
            window.location.href = '/profil?tab=leaderboard';
          }, 1000);
        } else {
          fb.style.background = 'rgba(248, 113, 113, 0.12)';
          fb.style.border = '1px solid var(--bata)';
          fb.style.color = 'var(--bata)';
          fb.textContent = data.message || 'Token kelas tidak valid atau sudah kedaluwarsa.';
        }
      } catch (err) {
        fb.style.display = 'block';
        fb.style.background = 'rgba(248, 113, 113, 0.12)';
        fb.style.border = '1px solid var(--bata)';
        fb.style.color = 'var(--bata)';
        fb.textContent = 'Koneksi gagal saat memvalidasi token.';
      } finally {
        btn.disabled = false;
        btn.style.opacity = '1';
      }
    });
  }
});
</script>

