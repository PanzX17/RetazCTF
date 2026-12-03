@extends('layouts.base')

@section('title', 'Verifikasi Email - '.config('identitas.nama'))

@section('body')
<main style="padding: 32px 16px; max-width: 560px; margin: 0 auto;">
  <h1 class="heading-xl">Verifikasi Email</h1>
  <p class="page-subtitle">Tekan tombol di bawah untuk memastikan alamat email ini milik Anda.</p>

  <div id="verify-error" class="notice-box notice-error" role="alert" style="display: none; margin-bottom: 16px;">
    <strong>Galat: </strong><span id="verify-error-text"></span>
  </div>
  <div id="verify-ok" class="notice-box notice-success" role="status" style="display: none; margin-bottom: 16px;">
    <strong>Berhasil: </strong><span>Email Anda terverifikasi. Silakan masuk.</span>
  </div>

  <button id="verify-btn" type="button" class="btn-primary">Verifikasi Email Saya</button>
  <a id="verify-login" href="/masuk" class="btn-secondary btn-sm" style="display: none; margin-left: 8px;">Masuk</a>
</main>
@endsection

@push('scripts')
<script>
  (function () {
    var token = @json($token);
    var btn = document.getElementById("verify-btn");
    btn.addEventListener("click", function () {
      btn.disabled = true;
      fetch("/api/auth/verify-email", {
        method: "POST",
        headers: { "Content-Type": "application/json", "Accept": "application/json" },
        body: JSON.stringify({ token: token })
      }).then(function (res) {
        return res.json().then(function (data) { return { status: res.status, data: data }; });
      }).then(function (resp) {
        if (resp.data.ok) {
          document.getElementById("verify-ok").style.display = "block";
          document.getElementById("verify-login").style.display = "inline-block";
          btn.style.display = "none";
        } else {
          document.getElementById("verify-error-text").textContent = resp.data.message || "Verifikasi gagal.";
          document.getElementById("verify-error").style.display = "block";
          btn.disabled = false;
        }
      }).catch(function () {
        document.getElementById("verify-error-text").textContent = "Terjadi gangguan jaringan.";
        document.getElementById("verify-error").style.display = "block";
        btn.disabled = false;
      });
    });
  })();
</script>
@endpush
