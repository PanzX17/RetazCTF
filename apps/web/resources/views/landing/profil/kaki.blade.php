<footer class="v2-footer v2-on-dark">
  <div class="v2-container">
    <div class="v2-footer__grid">
      <div>
        <a href="/" class="v2-footer__brand" aria-label="{{ config('identitas.nama') }}, beranda">
          @include('partials.logo-v2', ['size' => 28])
        </a>
        <p class="v2-footer__note">Laboratorium virtual keamanan siber berbahasa Indonesia. Proyek riset tugas akhir.</p>
      </div>
      <nav aria-label="Platform">
        <h3>Platform</h3>
        <ul>
          <li><a href="/">Profil</a></li>
          <li><a href="/belajar"@if (empty($sesiAdmin)) data-open-auth-modal="mahasiswa" @endif>Belajar dan kurikulum</a></li>
          <li><a href="/tantangan" data-open-auth-modal="mahasiswa">Katalog tantangan</a></li>
          <li><a href="/placement-quiz" data-open-auth-modal="mahasiswa">Placement quiz</a></li>
        </ul>
      </nav>
      <nav aria-label="Panduan dan kebijakan">
        <h3>Panduan</h3>
        <ul>
          <li><a href="/aturan-main" data-open-auth-modal="mahasiswa">Aturan main dan integritas</a></li>
          <li><a href="/aturan-main" data-open-auth-modal="mahasiswa">Persetujuan penelitian</a></li>
          <li><a href="/banding" data-open-auth-modal="mahasiswa">Prosedur banding akun</a></li>
        </ul>
      </nav>
      <nav aria-label="Akses">
        <h3>Akses</h3>
        <ul>
          <li><a href="/masuk" data-open-auth-modal="mahasiswa">Masuk</a></li>
          <li><a href="/daftar">Daftar akun baru</a></li>
          <li><a href="/dosen/masuk">Portal dosen dan mentor</a></li>
        </ul>
      </nav>
    </div>
    <div class="v2-footer__bottom">
      <span>© 2026 Laboratorium Keamanan Siber Kampus</span>
      <span>Tantangan mengacu pada OWASP Top 10 (2021)</span>
    </div>
  </div>
</footer>
