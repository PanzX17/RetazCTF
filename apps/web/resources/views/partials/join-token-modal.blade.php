{{-- Quick "join class" dialog. Styles and script live in files so the markup carries no inline styling. --}}
@push('styles')
  <link rel="stylesheet" href="@aset('/css/token-kelas.css')" />
@endpush
@push('scripts')
  <script src="@aset('/js/token-kelas.js')" defer></script>
@endpush

<div id="quick-join-token-modal" class="auth-modal-backdrop tk-latar" aria-hidden="true" data-tutup-latar>
  <div class="auth-modal-dialog tk-dialog" role="dialog" aria-modal="true" aria-labelledby="tk-judul">
    <button type="button" class="auth-modal-close" data-tutup-token aria-label="Tutup" title="Tutup dialog">&times;</button>

    <div class="tk-kepala">
      <div class="tk-ikon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M13.8 12H3"/>
        </svg>
      </div>
      <div>
        <h3 id="tk-judul" class="tk-judul">Gabung ruang kelas</h3>
        <span class="tk-redup">Masukkan token kelas dari dosen</span>
      </div>
    </div>

    <p class="tk-redup tk-teks">
      Token kelas (contoh: <code class="tk-kode">KCL-CYBER2026</code>) menghubungkan akun Anda ke daftar praktikan kelas dan membuka papan peringkat kelas.
    </p>

    <div id="modal-join-feedback" class="tk-umpan" role="status" hidden></div>

    <form id="modal-join-token-form" class="tk-form">
      <div class="tk-medan">
        <label for="modal-join-token-input" class="tk-label">Kode token kelas</label>
        <input type="text" id="modal-join-token-input" class="tk-isian" placeholder="KCL-CYBER2026" required minlength="6" maxlength="64" autocomplete="off" />
      </div>

      <div class="tk-aksi">
        <button type="button" class="btn-secondary btn-sm" data-tutup-token>Batal</button>
        <button type="submit" id="modal-join-submit-btn" class="btn-primary btn-sm">Gabung kelas &rarr;</button>
      </div>
    </form>
  </div>
</div>
