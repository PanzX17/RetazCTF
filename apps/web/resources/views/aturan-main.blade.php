@extends('layouts.base')

@section('title', 'Aturan Main & Persetujuan Riset - '.config('identitas.nama'))

@section('body')
<div class="auth-layout">
  <header class="top-bar">
    @include('partials.wordmark', ['href' => $defaultRedirect])
    <div style="display: flex; align-items: center; gap: 12px">
      <span class="text-sm text-muted">{{ $user['email'] }}</span>
    </div>
  </header>

  <main id="main-content" class="auth-main" style="align-items: flex-start">
    <div class="reading-container">
      @if (empty($user['tosAcceptedAt']))
        <div style="display: inline-flex; align-items: center; gap: 8px; padding: 4px 14px; background: rgba(168, 240, 220, 0.08); border: 1px solid rgba(168, 240, 220, 0.25); border-radius: 999px; margin-bottom: 12px;">
          <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--aksen); display: inline-block;"></span>
          <span class="font-mono" style="font-size: 11px; color: var(--aksen); font-weight: 600; letter-spacing: 0.8px;">LANGKAH TERAKHIR PENDAFTARAN</span>
        </div>
      @endif
      <div class="page-header">
        <h1 class="heading-xl">Aturan Main dan Persetujuan Penelitian</h1>
        <p class="page-subtitle">
          @if (empty($user['tosAcceptedAt']))
            Satu langkah lagi untuk menyelesaikan pendaftaran akun Anda. Harap baca dan setujui kesepakatan penggunaan laboratorium sebelum mengakses arena praktikum.
          @else
            Harap baca kesepakatan timbal balik berikut sebelum memasuki ruang praktikum keamanan siber.
          @endif
        </p>
      </div>

      <form id="consent-form" class="form-stack">
        <div
          id="consent-error-notice"
          class="notice-box notice-error"
          role="alert"
          data-testid="consent-error-notice"
          style="display: none;"
        >
          <strong>Gagal menyimpan: </strong>
          <span id="consent-error-text"></span>
        </div>

        <section class="panel" aria-labelledby="tos-heading">
          <div
            style="
              display: flex;
              align-items: center;
              justify-content: space-between;
              margin-bottom: 12px;
            "
          >
            <h2 id="tos-heading" class="heading-lg">
              1. Aturan Main Penggunaan Laboratorium
            </h2>
            <span class="stamp-badge">Wajib Disetujui</span>
          </div>

          <div
            class="text-body"
            style="display: flex; flex-direction: column; gap: 12px"
          >
            <p style="margin: 0">
              Laboratorium virtual {{ config('identitas.nama') }} menyediakan aplikasi rentan yang sengaja dibuat di dalam
              bilik terisolasi untuk tujuan akademik. Demi keselamatan bersama, berlaku aturan
              timbal balik berikut:
            </p>
            <ul style="margin: 0; padding-left: 20px; display: flex; flex-direction: column; gap: 8px">
              <li>
                <strong>Kewajiban Mahasiswa:</strong> Pengujian eksploitasi hanya boleh diarahkan ke
                sasaran di dalam bilik milik Anda sendiri. Dilarang menyerang infrastruktur platform
                {{ config('identitas.nama') }}, jaringan luar, atau bilik milik pengguna lain, serta dilarang membagikan flag
                maupun kunci jawaban.
              </li>
              <li>
                <strong>Kewajiban Pengelola Platform:</strong> Menyediakan bilik sasaran yang
                terisolasi, melindungi kerahasiaan identitas Anda, dan menyediakan prosedur banding
                yang adil apabila akun Anda terkena pembatasan otomatis.
              </li>
              <li>
                <strong>Pencatatan Keamanan:</strong> Aktivitas percobaan masuk, pengiriman flag, dan
                anomali bilik dicatat untuk menjaga keandalan laboratorium dan mencegah penyalahgunaan.
              </li>
            </ul>
          </div>

          <div
            style="
              margin-top: 20px;
              padding-top: 16px;
              border-top: 1px solid var(--garis);
            "
          >
            <label class="checkbox-row" for="tos-accepted">
              <input
                id="tos-accepted"
                name="tosAccepted"
                type="checkbox"
                @if (! empty($user['tosAcceptedAt'])) checked @endif
                data-testid="tos-checkbox"
              />
              <div>
                <div class="text-body" style="font-weight: 500">
                  Saya telah membaca, memahami, dan menyetujui Aturan Main Laboratorium {{ config('identitas.nama') }}.
                </div>
                <div class="text-sm text-muted">
                  Persetujuan ini wajib diberikan sebelum mengakses tantangan dan bilik.
                </div>
              </div>
            </label>
          </div>
        </section>

        <section class="panel" aria-labelledby="research-heading">
          <div
            style="
              display: flex;
              align-items: center;
              justify-content: space-between;
              margin-bottom: 12px;
            "
          >
            <h2 id="research-heading" class="heading-lg">
              2. Persetujuan Partisipasi Riset Akademik (Opsional)
            </h2>
            <span class="stamp-badge">Terpisah &amp; Opsional</span>
          </div>

          <div
            class="text-body"
            style="display: flex; flex-direction: column; gap: 12px"
          >
            <p style="margin: 0">
              Proyek {{ config('identitas.nama') }} merupakan bagian dari penelitian skripsi mengenai efektivitas Pemandu AI
              bertahap dan verifikasi perbaikan kode dalam pembelajaran keamanan siber.
            </p>
            <ul style="margin: 0; padding-left: 20px; display: flex; flex-direction: column; gap: 8px">
              <li>
                <strong>Data yang Dianalisis bila Setuju:</strong> Waktu penyelesaian tantangan,
                tingkat petunjuk yang dibuka, dan hasil uji perbaikan kode yang telah dipseudonimkan
                (tanpa nama asli dan tanpa alamat email).
              </li>
              <li>
                <strong>Tidak Memengaruhi Nilai atau Akses:</strong> Menolak partisipasi riset sama
                sekali tidak mengurangi hak akses Anda ke seluruh fitur {{ config('identitas.nama') }} maupun penilaian mata
                kuliah. Anda dapat mengubah pilihan ini kapan saja melalui halaman ini.
              </li>
            </ul>
          </div>

          <fieldset
            style="
              margin: 20px 0 0;
              padding: 16px 0 0;
              border: 0;
              border-top: 1px solid var(--garis);
              display: flex;
              flex-direction: column;
              gap: 12px;
            "
          >
            <legend class="sr-only">Pilihan persetujuan riset</legend>

            <label class="checkbox-row" for="research-consent-yes">
              <input
                id="research-consent-yes"
                name="researchConsent"
                type="checkbox"
                value="yes"
                @if (($user['researchConsent'] ?? false) === true) checked @endif
                data-testid="research-consent-checkbox"
              />
              <div>
                <div class="text-body" style="font-weight: 500">
                  Ya, saya bersedia menyumbangkan data aktivitas belajar secara teranonimkan
                  (pseudonim) untuk penelitian akademik.
                </div>
                <div class="text-sm text-muted">
                  Biarkan tidak dicentang bila Anda tidak ingin data aktivitas Anda disertakan dalam
                  pengolahan data penelitian (Anda tetap dapat mengikuti praktikum sepenuhnya).
                </div>
              </div>
            </label>
          </fieldset>
        </section>

        <div style="display: flex; gap: 12px; align-items: center">
          <button
            id="consent-submit-btn"
            type="submit"
            class="btn-primary"
            data-testid="save-consent-btn"
          >
            {{ empty($user['tosAcceptedAt']) ? 'Setujui Aturan Main & Selesaikan Pendaftaran' : 'Simpan Perubahan Persetujuan' }}
          </button>
        </div>
      </form>
    </div>
  </main>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var form = document.getElementById("consent-form");
    var tosCheckbox = document.getElementById("tos-accepted");
    var yesRadio = document.getElementById("research-consent-yes");
    var errNotice = document.getElementById("consent-error-notice");
    var errText = document.getElementById("consent-error-text");
    var submitBtn = document.getElementById("consent-submit-btn");
    var defaultRedirect = @json($defaultRedirect);
    var defaultBtnLabel = @json(empty($user['tosAcceptedAt']) ? 'Setujui Aturan Main & Selesaikan Pendaftaran' : 'Simpan Perubahan Persetujuan');

    form.addEventListener("submit", async function(e) {
      e.preventDefault();
      errNotice.style.display = "none";

      if (!tosCheckbox.checked) {
        errText.textContent = "Anda wajib menyetujui Aturan Main untuk menggunakan laboratorium.";
        errNotice.style.display = "block";
        return;
      }

      submitBtn.disabled = true;
      submitBtn.textContent = "Menyimpan persetujuan...";

      try {
        var res = await fetch("/api/onboarding/consent", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({
            tosAccepted: true,
            researchConsent: Boolean(yesRadio && yesRadio.checked)
          })
        });
        var data = await res.json();
        if (!res.ok || !data.ok) {
          errText.textContent = data.message || "Gagal menyimpan persetujuan.";
          errNotice.style.display = "block";
          return;
        }
        window.location.href = data.redirectTo || defaultRedirect;
      } catch (err) {
        errText.textContent = "Tidak dapat menghubungi peladen. Silakan coba lagi.";
        errNotice.style.display = "block";
      } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = defaultBtnLabel;
      }
    });
  })();
</script>
@endpush
