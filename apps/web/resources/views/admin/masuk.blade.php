@extends('layouts.base')

@section('title', 'Masuk Portal Administratif - '.config('identitas.nama'))

@section('body')
<div class="auth-layout" style="background: var(--kertas); min-height: 100vh;">
  <header class="launch-header" style="border-bottom: 1px solid var(--garis); background: var(--kertas-2);">
    <div class="launch-container launch-nav-wrap">
      <div style="display: flex; align-items: center; gap: 16px;">
        <a href="{{ \App\Support\AdminLoginPath::base() }}" aria-label="RetazCTF Admin, kembali ke halaman masuk" style="display:inline-flex;align-items:center;text-decoration:none;">
          <img
            src="/brand/retazctf-lockup.png"
            alt="RetazCTF"
            width="160"
            height="38"
            style="height:38px;width:auto;max-width:160px;object-fit:contain;display:block;"
          />
        </a>
      </div>
    </div>
  </header>

  <main id="main-content" class="auth-main" style="max-width: 480px; margin: 60px auto 80px; padding: 0 20px;">
    <div style="margin-bottom: 28px; text-align: left;">
      <span class="stamp-badge font-mono text-xs" style="color: var(--aksen); border-color: var(--aksen); margin-bottom: 10px; display: inline-block;">
        AKSES PEMILIK TUNGGAL
      </span>
      <h1 class="heading-xl" style="font-size: 28px; margin: 0 0 8px;">
        Masuk Portal Administratif
      </h1>
      <p class="text-body text-muted" style="font-size: 14.5px; line-height: 1.55; margin: 0;">
        Halaman ini hanya untuk satu email pemilik sistem. Tidak ada pendaftaran.
      </p>
    </div>

    @if ($initialError)
      <div class="notice-box notice-error" style="margin-bottom: 20px;">
        <strong>Perhatian: </strong>
        <span>{{ $initialError }}</span>
      </div>
    @endif

    <div class="panel" style="padding: 24px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px; margin-bottom: 24px;">
      <p class="text-xs text-muted" style="margin: 0 0 18px; line-height: 1.5;">
        Hanya akun pemilik sistem yang dapat masuk. Gunakan akun Google pemilik.
      </p>

      <div style="display: flex; flex-direction: column; gap: 12px;">
        <a href="/api/auth/google/start?admin=1" class="btn-primary" style="justify-content: center; text-decoration: none;">
          Masuk dengan Google (Akun Pemilik)
        </a>
      </div>
    </div>

    @if ($allowDevMock)
      <div class="panel" style="padding: 20px; border: 1px dashed var(--garis); background: var(--kertas); border-radius: 4px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
          <span class="font-mono text-xs text-muted">SIMULASI LOKAL PENGEMBANGAN</span>
          <span class="stamp-badge font-mono text-xs">APP_ENV=local</span>
        </div>
        <p class="text-xs text-muted" style="margin: 0 0 14px; line-height: 1.5;">
          Fitur pengujian lokal untuk login instan sebagai akun pemilik terdaftar tanpa sambungan Google OAuth riil.
        </p>

        <form action="{{ \App\Support\AdminLoginPath::base() }}/dev-login" method="POST">
          @csrf
          <button type="submit" class="btn-secondary" style="width: 100%; justify-content: center; font-size: 13.5px;">
            Masuk sebagai Pemilik Admin
          </button>
        </form>
      </div>
    @endif
  </main>
</div>
@endsection

