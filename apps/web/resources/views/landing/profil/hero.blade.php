  <section class="v2-hero v2-on-dark" id="beranda" aria-labelledby="v2-judul-hero">
    <span class="v2-hero__glow v2-hero__glow--a" aria-hidden="true"></span>
    <span class="v2-hero__glow v2-hero__glow--b" aria-hidden="true"></span>
    <div class="v2-container v2-hero__inner">
      <p class="v2-tag"><span class="v2-dot" aria-hidden="true"></span>{{ config('identitas.tagline') }}</p>
      <h1 class="v2-h1" id="v2-judul-hero">Laboratorium virtual <span class="v2-highlight">keamanan siber</span> berbahasa Indonesia.</h1>
      <p class="v2-lead">{{ config('identitas.subjudul') }}</p>
      <div class="v2-hero__actions">
        <a href="/daftar" class="v2-btn v2-btn--landing" data-testid="hero-register-btn">Daftar dengan token kelas <span aria-hidden="true">→</span></a>
        <a href="/masuk" class="v2-btn v2-btn--ghost" data-testid="hero-login-btn" data-open-auth-modal="mahasiswa">Masuk akun kampus</a>
      </div>
      <ul class="v2-stats">
        <li class="v2-card v2-stat">
          <span class="v2-stat__num">{{ count($tantangan ?? []) }}</span>
          <span class="v2-stat__label">Tantangan tersedia, masing-masing berjalan di bilik terisolasi.</span>
        </li>
        <li class="v2-card v2-stat">
          <span class="v2-stat__num">3</span>
          <span class="v2-stat__label">Petunjuk bertingkat per tugas: konsep, arah, lalu langkah.</span>
        </li>
        <li class="v2-card v2-stat">
          <span class="v2-stat__num">Unik</span>
          <span class="v2-stat__label">Flag dihitung per mahasiswa dan per bilik, jadi tidak bisa disalin.</span>
        </li>
      </ul>
    </div>
  </section>
