@extends('layouts.base')

@section('title', 'Verifikasi 2FA Admin - '.config('identitas.nama'))

@section('body')
<div class="auth-layout" style="background: var(--kertas); min-height: 100vh;">
  <header class="launch-header" style="border-bottom: 1px solid var(--garis); background: var(--kertas-2);">
    <div class="launch-container launch-nav-wrap">
      <div style="display: flex; align-items: center; gap: 16px;">
        <a href="{{ \App\Support\AdminLoginPath::to() }}" aria-label="RetazCTF Admin, kembali ke masuk" style="display:inline-flex;align-items:center;text-decoration:none;">
          <img
            src="/brand/retazctf-lockup.png"
            alt="RetazCTF"
            width="140"
            height="36"
            style="height:36px;width:auto;max-width:140px;object-fit:contain;display:block;"
          />
        </a>
      </div>
    </div>
  </header>

  <main id="main-content" class="auth-main" style="max-width: 480px; margin: 60px auto 80px; padding: 0 20px;">
    <div style="margin-bottom: 28px; text-align: left;">
      <span class="stamp-badge font-mono text-xs" style="color: var(--aksen); border-color: var(--aksen); margin-bottom: 10px; display: inline-block;">
        VERIFIKASI KEAMANAN TINGKAT TINGGI
      </span>
      <h1 class="heading-xl" style="font-size: 28px; margin: 0 0 8px;">
        Verifikasi Kode TOTP Admin
      </h1>
      <p class="text-body text-muted" style="font-size: 14.5px; line-height: 1.55; margin: 0;">
        Masukkan 6 digit kode dari aplikasi autentikator terdaftar untuk membuka akses administratif.
      </p>
    </div>

    @if ($errors->any())
      <div class="notice-box notice-error" style="margin-bottom: 20px;">
        <strong>Verifikasi ditolak: </strong>
        <span>{{ $errors->first() }}</span>
      </div>
    @endif

    @if ($allowDevMock && $devTotpCode)
      <div class="panel" style="padding: 16px 20px; border: 1px solid var(--aksen); background: var(--kertas-2); border-radius: 4px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
          <div>
            <div class="text-xs text-muted font-mono">Simulasi Kode TOTP Aktif:</div>
            <div class="font-mono" style="font-size: 20px; font-weight: 700; color: var(--aksen); letter-spacing: 2px;">
              {{ $devTotpCode }}
            </div>
          </div>
          <button type="button" id="btn-fill-totp" class="admin-btn" data-code="{{ $devTotpCode }}" style="font-size: 12.5px;">
            Gunakan Kode Ini
          </button>
        </div>
      </div>
    @endif

    <form action="{{ \App\Support\AdminLoginPath::base() }}/mfa" method="POST" class="panel form-stack" style="padding: 24px; border: 1px solid var(--garis); background: var(--kertas-2); border-radius: 4px;">
      @csrf

      <div class="form-field">
        <label for="admin-totp-input" class="form-label" style="font-size: 13.5px;">
          Kode Autentikator 6 Digit
        </label>
        <span class="form-hint" style="font-size: 12px; margin-bottom: 6px;">
          Buka aplikasi autentikator di perangkat Anda.
        </span>
        <input
          id="admin-totp-input"
          name="code"
          type="text"
          inputmode="numeric"
          required
          pattern="^[0-9]{6}$"
          maxlength="6"
          autocomplete="one-time-code"
          placeholder="000000"
          class="form-input font-mono"
          style="font-size: 18px; letter-spacing: 4px; text-align: center;"
          autofocus
        />
      </div>

      <div style="margin-top: 14px;">
        @if (config('admin.trusted_device_days') > 0)
        <label class="text-xs" style="display: flex; gap: 8px; align-items: center; margin-bottom: 14px;">
          <input type="checkbox" name="percaya" value="1" />
          Percayai perangkat ini {{ config('admin.trusted_device_days') }} hari. Jangan centang di komputer bersama.
        </label>
      @endif

      <button type="submit" class="btn-primary" style="width: 100%; justify-content: center;">
          Verifikasi dan Masuk ke Dashboard
        </button>
      </div>
    </form>
  </main>
</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  document.getElementById('btn-fill-totp')?.addEventListener('click', function() {
    var code = this.getAttribute('data-code');
    var input = document.getElementById('admin-totp-input');
    if (input && code) {
      input.value = code;
      input.focus();
    }
  });
</script>
@endpush
@endsection

