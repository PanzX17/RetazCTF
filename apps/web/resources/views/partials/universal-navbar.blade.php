<header class="launch-header">
  <div class="launch-container launch-nav-wrap">
    <div style="display: flex; align-items: center; gap: 20px;">
      <a href="/" class="thm-brand" aria-label="{{ config('identitas.nama') }}, Beranda" style="text-decoration:none;">
        <img
          src="/brand/retazctf-lockup.png"
          alt="RetazCTF"
          width="160"
          height="38"
          style="height:38px;width:auto;max-width:160px;object-fit:contain;display:block;flex-shrink:0;"
        />
      </a>

      <nav class="launch-nav-links hide-mobile" aria-label="Navigasi Utama Platform">
        <a href="/" class="launch-nav-link {{ ($activeNav ?? '') === 'beranda' ? 'active' : '' }}" @if(($activeNav ?? '') === 'beranda') aria-current="page" @endif>
          {{ !empty($user) ? 'Beranda' : 'Profil Platform' }}
        </a>
        <a href="/belajar" class="launch-nav-link {{ ($activeNav ?? '') === 'belajar' ? 'active' : '' }}" @if(($activeNav ?? '') === 'belajar') aria-current="page" @endif>
          Belajar
        </a>
        <a href="/tantangan" class="launch-nav-link {{ ($activeNav ?? '') === 'tantangan' ? 'active' : '' }}" @if(($activeNav ?? '') === 'tantangan') aria-current="page" @endif @if(empty($user)) data-open-auth-modal="mahasiswa" @endif>
          Tantangan
        </a>
        <a href="/ruang-tanya" class="launch-nav-link {{ ($activeNav ?? '') === 'ruang-tanya' ? 'active' : '' }}" @if(($activeNav ?? '') === 'ruang-tanya') aria-current="page" @endif @if(empty($user)) data-open-auth-modal="mahasiswa" @endif>
          Ruang Tanya
        </a>
      </nav>
    </div>

    <div class="thm-actions">

      @if (!empty($user))
        @if (($user['role'] ?? '') === 'admin')
          <a
            href="{{ \App\Support\AdminLoginPath::to() }}"
            class="launch-btn-primary"
            style="min-height: 38px; padding: 7px 16px; font-size: 13px; display: inline-flex; align-items: center; gap: 7px; background: rgba(179, 64, 42, 0.15); color: var(--aksen); border: 1px solid var(--aksen); text-decoration: none;"
            title="Buka Dashboard Administratif &amp; SOC"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/>
              <path d="m9 12 2 2 4-4"/>
            </svg>
            <span style="font-weight: 600;">Dashboard Admin</span>
          </a>
        @elseif (($user['role'] ?? '') === 'dosen')
          <a
            href="/dosen"
            class="launch-btn-primary"
            style="min-height: 38px; padding: 7px 16px; font-size: 13px; display: inline-flex; align-items: center; gap: 7px; background: rgba(63, 107, 79, 0.15); color: var(--lumut); border: 1px solid var(--lumut); text-decoration: none;"
            title="Buka Portal Dosen &amp; Pengajar"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M22 10v6M2 10l10-5 10 5-10 5z"/>
              <path d="M6 12v5c3 3 9 3 12 0v-5"/>
            </svg>
            <span style="font-weight: 600;">Portal Dosen</span>
          </a>
        @else
          <button
            type="button"
            class="launch-btn-secondary"
            style="min-height: 38px; padding: 7px 16px; font-size: 13px; display: inline-flex; align-items: center; gap: 6px;"
            onclick="window.openJoinTokenModal()"
            title="Masukkan Token Kelas Praktikum"
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M13.8 12H3"/>
            </svg>
            <span>Masuk Token Kelas</span>
          </button>
        @endif

        <a href="/profil" class="launch-btn-primary {{ ($activeNav ?? '') === 'profil' ? 'active-profile' : '' }}" style="min-height: 38px; padding: 6px 14px; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--aksen);" title="Halaman Profil Anda">
          <span style="width: 22px; height: 22px; border-radius: 50%; background: rgba(255,255,255,0.25); display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 11px;">
            {{ mb_strtoupper(mb_substr(trim($user['fullName']), 0, 1)) }}
          </span>
          <span>{{ $user['fullName'] }}</span>
        </a>
      @else
        <a href="/masuk" class="launch-btn-secondary" style="min-height: 38px; padding: 7px 16px; font-size: 13.5px;" data-testid="nav-login-btn" data-open-auth-modal="mahasiswa">
          Masuk
        </a>
        <a href="/daftar" class="launch-btn-primary" style="min-height: 38px; padding: 7px 18px; font-size: 13.5px;" data-testid="nav-register-btn">
          <span>Daftar Akun</span>
        </a>
      @endif
    </div>
  </div>
</header>

