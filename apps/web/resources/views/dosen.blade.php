@extends('layouts.base')

@section('title', 'Beranda Dosen - '.config('identitas.nama'))

@section('body')
@php
  ob_start();
@endphp
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
  <div>
    <h1 class="heading-xl">Beranda Dosen</h1>
    <p class="page-subtitle">
      Kelola kelas praktikum, pantau progres mahasiswa, tinjau sinyal integritas akademik, dan ekspor data penelitian.
    </p>
  </div>
  <div style="display: flex; gap: 8px; flex-wrap: wrap">
    <a href="/dosen/kuis" class="btn-secondary btn-sm">Kuis kelas</a>
    <button
      type="button"
      class="btn-secondary btn-sm"
      onclick="window.openReflectiveProfileModal('reflective-profile-modal')"
      style="display: inline-flex; align-items: center; gap: 6px; font-weight: 500;"
      title="Buka Kartu Profil Reflektif 3D"
    >
      <span style="width: 8px; height: 8px; border-radius: 50%; background: var(--lumut);"></span>
      <span>Kartu Identitas Pengajar</span>
    </button>
  </div>
</div>

<div>
  <div
    id="lecturer-error-notice"
    class="notice-box notice-error"
    role="alert"
    style="display: none;"
  >
    <strong>Galat: </strong>
    <span id="lecturer-error-text"></span>
  </div>

  <div
    id="lecturer-success-notice"
    class="notice-box notice-success"
    role="status"
    style="display: none;"
  >
    <strong>Berhasil: </strong>
    <span id="lecturer-success-text"></span>
  </div>

  <div
    id="new-token-banner"
    class="notice-box notice-success"
    role="status"
    data-testid="newly-created-token-banner"
    style="display: none;"
  >
    <div style="margin-bottom: 8px">
      <strong id="new-token-banner-title"></strong>: Salin dan bagikan kode ini kepada mahasiswa. Demi keamanan, kode utuh hanya ditampilkan satu kali.
    </div>
    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap">
      <code
        id="new-token-value"
        class="font-mono"
        style="
          font-size: 16px;
          font-weight: 500;
          padding: 6px 12px;
          border: 1px solid var(--garis);
          border-radius: var(--radius-container);
          background-color: var(--kertas);
        "
        data-testid="newly-created-token-value"
      ></code>
      <button
        id="copy-new-token-btn"
        type="button"
        class="btn-secondary btn-sm"
      >
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect width="14" height="14" x="8" y="8" rx="2" ry="2"></rect>
          <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"></path>
        </svg>
        <span id="copy-new-token-label">Salin Token</span>
      </button>
    </div>
  </div>

  <!-- Section 1: Monitoring Progres Kelas & Integritas -->
  @if (!empty($initialClasses))
    <section class="section-block" aria-labelledby="class-monitoring-heading">
      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px">
        <div>
          <h2 id="class-monitoring-heading" class="heading-lg" style="margin: 0">
            Pemantauan Kelas & Integritas
          </h2>
          <div class="text-sm text-muted" style="margin-top: 4px">
            Pilih kelas untuk melihat matriks ketuntasan, capaian OWASP 2021, dan sinyal anti-curang.
          </div>
        </div>

        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap">
          <select id="selected-class-dropdown" class="form-select" style="min-width: 200px" data-testid="class-selector">
            @foreach ($initialClasses as $cls)
              <option value="{{ $cls['id'] }}">{{ $cls['name'] }} ({{ $cls['period'] }})</option>
            @endforeach
          </select>

          <button
            id="toggle-leaderboard-btn"
            type="button"
            class="btn-secondary btn-sm"
            data-testid="toggle-leaderboard-btn"
          >
            Papan Peringkat: Memuat...
          </button>

          <a id="penjelasan-link" href="#" class="btn-secondary btn-sm">Penjelasan mahasiswa</a>

          <a id="ringkasan-link" href="#" class="btn-secondary btn-sm">Ringkasan kelas</a>

          <a
            id="export-grades-btn"
            href="#"
            class="btn-secondary btn-sm"
            data-testid="export-grades-btn"
          >
            Unduh Nilai (CSV)
          </a>

          <a
            id="export-research-btn"
            href="#"
            class="btn-secondary btn-sm"
            data-testid="export-research-btn"
          >
            Ekspor Data Riset (CSV)
          </a>
        </div>
      </div>

      <!-- Class Progress Matrix -->
      <div class="panel" style="margin-bottom: 20px">
        <h3 class="heading-md" style="margin-bottom: 12px">Matriks Progres Mahasiswa</h3>
        <div id="progress-matrix-container" class="table-wrapper" tabindex="0" role="region" aria-label="Matriks progres mahasiswa">
          <table class="data-table" data-testid="class-progress-table">
            <thead>
              <tr id="matrix-head-row">
                <th scope="col">Mahasiswa</th>
                <th scope="col" style="text-align: right">Total Skor</th>
                <th scope="col" style="text-align: center">Lencana</th>
                <!-- Challenge columns populated via script -->
              </tr>
            </thead>
            <tbody id="matrix-body">
              <tr>
                <td colspan="4" class="text-muted text-center" style="padding: 16px">Memuat matriks progres...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- OWASP Top 10 Breakdown -->
      <div class="panel" style="margin-bottom: 20px">
        <h3 class="heading-md" style="margin-bottom: 12px">Pemetaan Capaian Kategori OWASP (2021)</h3>
        <div id="owasp-summary-container" class="table-wrapper" tabindex="0" role="region" aria-label="Ringkasan kategori OWASP">
          <table class="data-table" data-testid="owasp-summary-table">
            <thead>
              <tr>
                <th scope="col">Kategori OWASP</th>
                <th scope="col" style="text-align: center">Tantangan</th>
                <th scope="col" style="text-align: center">Tuntas Kelas</th>
                <th scope="col" style="text-align: right">Persentase</th>
              </tr>
            </thead>
            <tbody id="owasp-summary-body">
              <tr>
                <td colspan="4" class="text-muted text-center" style="padding: 16px">Memuat data OWASP...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Anti-Cheat Review Signals -->
      <div class="panel" style="margin-bottom: 20px">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px; flex-wrap: wrap; gap: 8px">
          <div>
            <h3 class="heading-md" style="margin: 0">Daftar Tinjauan Integritas</h3>
            <div class="text-xs text-muted" style="margin-top: 4px">
              Sinyal tinjauan integritas (bukan vonis otomatis - membutuhkan verifikasi manual dosen).
            </div>
          </div>
          <span class="stamp-badge">Tinjauan Manusia</span>
        </div>

        <div id="integrity-signals-container" class="table-wrapper" tabindex="0" role="region" aria-label="Sinyal tinjauan integritas">
          <table class="data-table" data-testid="integrity-signals-table">
            <thead>
              <tr>
                <th scope="col">Sinyal</th>
                <th scope="col">Mahasiswa Terkait</th>
                <th scope="col">Tantangan</th>
                <th scope="col">Keterangan</th>
                <th scope="col">Waktu Deteksi</th>
              </tr>
            </thead>
            <tbody id="integrity-signals-body">
              <tr>
                <td colspan="5" class="text-muted text-center" style="padding: 16px">Memuat sinyal integritas...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Exam mode signals (class-token challenges): raw data only -->
      <div class="panel" style="margin-bottom: 20px">
        <div style="margin-bottom: 12px">
          <h3 class="heading-md" style="margin: 0">Sinyal Mode Ujian (Tantangan Token Kelas)</h3>
          <div class="text-xs text-muted" style="margin-top: 4px">
            Data mentah untuk Anda nilai sendiri, bukan vonis. Pindah tab, keluar layar penuh, dan menyalin teks soal bisa terjadi pada mahasiswa yang jujur. Pencatatan tidak bisa mendeteksi tangkapan layar.
            Diurutkan berdasarkan jumlah jenis sinyal.
          </div>
        </div>
        <div id="exam-integrity-container" class="table-wrapper" tabindex="0" role="region" aria-label="Sinyal mode ujian">
          <table class="data-table" data-testid="exam-integrity-table">
            <thead>
              <tr>
                <th scope="col">Tantangan</th>
                <th scope="col">Mahasiswa</th>
                <th scope="col">Pindah tab</th>
                <th scope="col">Keluar layar penuh</th>
                <th scope="col">Salin teks soal</th>
                <th scope="col">Waktu bilik ke flag</th>
                <th scope="col">Sesi bersamaan</th>
                <th scope="col">Peristiwa terakhir</th>
              </tr>
            </thead>
            <tbody id="exam-integrity-body">
              <tr>
                <td colspan="8" class="text-muted text-center" style="padding: 16px">Memuat sinyal mode ujian...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Class Appeals Review Queue -->
      <div class="panel" style="margin-bottom: 20px">
        <h3 class="heading-md" style="margin-bottom: 12px">Antrean Permohonan Banding Mahasiswa Kelas</h3>
        <div id="class-appeals-container" class="table-wrapper" tabindex="0" role="region" aria-label="Antrean permohonan banding kelas">
          <table class="data-table" data-testid="class-appeals-table">
            <thead>
              <tr>
                <th scope="col">Mahasiswa</th>
                <th scope="col">Alasan Penangguhan</th>
                <th scope="col">Sanggahan Mahasiswa</th>
                <th scope="col" style="text-align: right">Tindakan</th>
              </tr>
            </thead>
            <tbody id="class-appeals-body">
              <tr>
                <td colspan="4" class="text-muted text-center" style="padding: 16px">Memuat antrean banding kelas...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  @endif

  <!-- Section 2: Buat Kelas Baru -->
  <section class="section-block" aria-labelledby="create-class-heading">
    <h2 id="create-class-heading" class="heading-lg" style="margin-bottom: 12px">
      Buat Kelas Baru
    </h2>

    <form id="create-class-form" class="panel form-stack">
      <div class="form-field">
        <label for="class-name" class="form-label">
          Nama Kelas Mata Kuliah
        </label>
        <span id="class-name-hint" class="form-hint">
          Cantumkan nama mata kuliah dan kode paralel kelas (minimal 3 karakter).
        </span>
        <input
          id="class-name"
          name="name"
          type="text"
          required
          minlength="3"
          maxlength="120"
          placeholder="Contoh: Keamanan Aplikasi Web A"
          aria-describedby="class-name-hint"
          class="form-input"
        />
        <div class="field-error-msg">Nama kelas minimal terdiri dari 3 karakter.</div>
      </div>

      <div class="form-field">
        <label for="class-period" class="form-label">
          Periode Akademik
        </label>
        <span id="class-period-hint" class="form-hint">
          Semester dan tahun ajaran pelaksanaan kelas.
        </span>
        <input
          id="class-period"
          name="period"
          type="text"
          required
          minlength="3"
          maxlength="60"
          placeholder="Genap 2026/2027"
          value="Genap 2026/2027"
          aria-describedby="class-period-hint"
          class="form-input"
        />
        <div class="field-error-msg">Periode akademik wajib diisi.</div>
      </div>

      <div>
        <button
          id="create-class-btn"
          type="submit"
          class="btn-primary"
          data-testid="create-class-submit"
        >
          Buat Kelas Baru
        </button>
      </div>
    </form>
  </section>

  <!-- Section 3: Daftar Kelas dan Token Gabung -->
  <section class="section-block" aria-labelledby="class-list-heading">
    <h2 id="class-list-heading" class="heading-lg" style="margin-bottom: 12px">
      Daftar Kelas dan Token Gabung (<span id="classes-count">{{ count($initialClasses) }}</span>)
    </h2>

    <div id="classes-container" style="display: flex; flex-direction: column; gap: 20px"></div>
  </section>
</div>
@php
  $slotContent = ob_get_clean();
@endphp

@include('partials.app-shell', [
  'user' => $user,
  'currentPath' => 'dosen',
  'slotContent' => $slotContent,
])
@endsection

@push('scripts')
<script>
  (function() {
    var classesData = @json($initialClasses);
    var container = document.getElementById("classes-container");
    var countEl = document.getElementById("classes-count");
    var errNotice = document.getElementById("lecturer-error-notice");
    var errText = document.getElementById("lecturer-error-text");
    var okNotice = document.getElementById("lecturer-success-notice");
    var okText = document.getElementById("lecturer-success-text");
    var banner = document.getElementById("new-token-banner");
    var bannerTitle = document.getElementById("new-token-banner-title");
    var bannerValue = document.getElementById("new-token-value");
    var copyBtn = document.getElementById("copy-new-token-btn");
    var copyLabel = document.getElementById("copy-new-token-label");
    var currentRawToken = "";

    var classDropdown = document.getElementById("selected-class-dropdown");
    var toggleLeaderboardBtn = document.getElementById("toggle-leaderboard-btn");
    var exportResearchBtn = document.getElementById("export-research-btn");

    function escapeHtml(str) {
      return String(str ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    function formatDateId(isoStr) {
      if (!isoStr) return "-";
      var d = new Date(isoStr);
      return d.toLocaleDateString("id-ID", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
      });
    }

    function renderClasses() {
      countEl.textContent = String(classesData.length);
      if (classesData.length === 0) {
        container.innerHTML =
          '<div class="empty-state">' +
            '<h3 class="empty-state-title">Belum ada kelas yang dibuat.</h3>' +
            '<p class="empty-state-body">Buat kelas pertama Anda pada formulir di atas, lalu terbitkan token gabung untuk dibagikan kepada mahasiswa.</p>' +
          '</div>';
        return;
      }

      var html = "";
      for (var i = 0; i < classesData.length; i++) {
        var cls = classesData[i];
        var captionId = "caption-tokens-" + cls.id;
        html +=
          '<article class="panel" data-testid="lecturer-class-card" data-class-id="' + escapeHtml(cls.id) + '">' +
            '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:16px;">' +
              '<div>' +
                '<h3 class="heading-md">' + escapeHtml(cls.name) + '</h3>' +
                '<div class="text-sm text-muted" style="margin-top:4px;">' +
                  'Periode: ' + escapeHtml(cls.period) + ' · Mahasiswa terdaftar: ' + Number(cls.studentCount) + ' orang' +
                '</div>' +
              '</div>' +
              '<span class="stamp-badge">' + escapeHtml(cls.period) + '</span>' +
            '</div>' +
            '<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;padding-top:16px;border-top:1px solid var(--garis);margin-bottom:16px;">' +
              '<div class="form-field" style="min-width:160px;">' +
                '<label for="ttl-' + escapeHtml(cls.id) + '" class="text-xs text-muted">Masa Berlaku Token</label>' +
                '<select id="ttl-' + escapeHtml(cls.id) + '" class="form-select">' +
                  '<option value="24">24 Jam (1 Hari)</option>' +
                  '<option value="72">72 Jam (3 Hari)</option>' +
                  '<option value="168" selected>168 Jam (7 Hari)</option>' +
                  '<option value="336">336 Jam (14 Hari)</option>' +
                '</select>' +
              '</div>' +
              '<div class="form-field" style="width:160px;">' +
                '<label for="quota-' + escapeHtml(cls.id) + '" class="text-xs text-muted">Batas Kuota Mahasiswa</label>' +
                '<input id="quota-' + escapeHtml(cls.id) + '" type="number" min="1" max="500" placeholder="60" class="form-input font-mono" />' +
              '</div>' +
              '<button type="button" class="btn-secondary generate-token-btn" data-class-id="' + escapeHtml(cls.id) + '" data-class-name="' + escapeHtml(cls.name) + '" data-testid="generate-token-btn-' + escapeHtml(cls.id) + '">' +
                'Terbitkan Token Gabung' +
              '</button>' +
            '</div>';

        if (!cls.tokens || cls.tokens.length === 0) {
          html += '<div class="text-sm text-muted">Belum ada token gabung yang diterbitkan untuk kelas ini.</div>';
        } else {
          html +=
            '<div tabindex="0" role="region" aria-labelledby="' + escapeHtml(captionId) + '" class="table-wrapper">' +
              '<table class="data-table">' +
                '<caption id="' + escapeHtml(captionId) + '">' +
                  'Riwayat token gabung untuk kelas ' + escapeHtml(cls.name) +
                '</caption>' +
                '<thead>' +
                  '<tr>' +
                    '<th scope="col">Awalan Token</th>' +
                    '<th scope="col">Berlaku Hingga</th>' +
                    '<th scope="col">Pemakaian</th>' +
                    '<th scope="col">Status</th>' +
                    '<th scope="col">Tindakan</th>' +
                  '</tr>' +
                '</thead>' +
                '<tbody>';

          for (var j = 0; j < cls.tokens.length; j++) {
            var tok = cls.tokens[j];
            var isExpired = new Date(tok.expiresAt).getTime() <= Date.now();
            var isRevoked = tok.revokedAt !== null;
            var statusLabel = isRevoked ? "Dicabut" : (isExpired ? "Kedaluwarsa" : "Aktif");
            var badgeClass = (!isRevoked && !isExpired) ? "stamp-badge stamp-badge-success" : "stamp-badge";
            var quotaText = tok.usedCount + " / " + (tok.maxUses !== null ? tok.maxUses : "Tanpa batas");

            html +=
              '<tr>' +
                '<th scope="row" class="font-mono">' + escapeHtml(tok.tokenPrefix) + '...</th>' +
                '<td class="font-mono text-xs">' + escapeHtml(formatDateId(tok.expiresAt)) + '</td>' +
                '<td class="font-mono text-xs">' + escapeHtml(quotaText) + '</td>' +
                '<td><span class="' + badgeClass + '">' + statusLabel + '</span></td>' +
                '<td>' +
                  ((!isRevoked && !isExpired)
                    ? '<button type="button" class="btn-secondary btn-sm revoke-token-btn" data-class-id="' + escapeHtml(cls.id) + '" data-token-id="' + escapeHtml(tok.id) + '">Cabut Token</button>'
                    : '<span class="text-xs text-muted">Tidak aktif</span>') +
                '</td>' +
              '</tr>';
          }

          html += '</tbody></table></div>';
        }

        html += '</article>';
      }

      container.innerHTML = html;
      attachTokenListeners();
    }

    function attachTokenListeners() {
      document.querySelectorAll(".generate-token-btn").forEach(function(btn) {
        btn.onclick = async function() {
          var cid = btn.getAttribute("data-class-id");
          var cname = btn.getAttribute("data-class-name");
          var ttlVal = document.getElementById("ttl-" + cid).value;
          var quotaVal = document.getElementById("quota-" + cid).value;
          btn.disabled = true;
          try {
            var body = { ttlHours: parseInt(ttlVal, 10) };
            if (quotaVal && quotaVal.trim() !== "") {
              body.maxUses = parseInt(quotaVal, 10);
            }
            var res = await fetch("/api/classes/" + cid + "/tokens", {
              method: "POST",
              headers: { "content-type": "application/json" },
              body: JSON.stringify(body)
            });
            var data = await res.json();
            if (!res.ok || !data.ok) {
              errText.textContent = data.message || "Gagal menerbitkan token.";
              errNotice.style.display = "block";
              return;
            }
            currentRawToken = data.rawToken;
            bannerTitle.textContent = "Token Baru untuk " + cname;
            bannerValue.textContent = data.rawToken;
            banner.style.display = "block";
            await refreshClasses();
          } catch (e) {
            errText.textContent = "Gagal menghubungi peladen.";
            errNotice.style.display = "block";
          } finally {
            btn.disabled = false;
          }
        };
      });

      document.querySelectorAll(".revoke-token-btn").forEach(function(btn) {
        btn.onclick = async function() {
          var cid = btn.getAttribute("data-class-id");
          btn.disabled = true;
          try {
            var res = await fetch("/api/classes/" + cid + "/tokens", { method: "DELETE" });
            var data = await res.json();
            if (!res.ok || !data.ok) {
              errText.textContent = data.message || "Gagal mencabut token.";
              errNotice.style.display = "block";
              return;
            }
            await refreshClasses();
          } catch (e) {
            errText.textContent = "Gagal menghubungi peladen.";
            errNotice.style.display = "block";
          } finally {
            btn.disabled = false;
          }
        };
      });
    }

    async function loadClassData(classId) {
      if (!classId) return;

      document.getElementById("export-grades-btn").href = "/api/classes/" + encodeURIComponent(classId) + "/export-grades";
      exportResearchBtn.href = "/api/classes/" + encodeURIComponent(classId) + "/export-research";
      document.getElementById("penjelasan-link").href = "/dosen/kelas/" + encodeURIComponent(classId) + "/penjelasan";
      document.getElementById("ringkasan-link").href = "/dosen/kelas/" + encodeURIComponent(classId) + "/ringkasan";

      try {
        var pRes = await fetch("/api/classes/" + encodeURIComponent(classId) + "/progress");
        var pData = await pRes.json();
        if (pData.ok) {
          renderProgressMatrix(pData);
          renderOwaspSummary(pData.owaspSummary);
          updateLeaderboardBtn(pData.class.leaderboardEnabled);
        }

        var sRes = await fetch("/api/classes/" + encodeURIComponent(classId) + "/integrity-signals");
        var sData = await sRes.json();
        if (sData.ok) {
          renderIntegritySignals(sData.signals);
        }

        var eRes = await fetch("/api/classes/" + encodeURIComponent(classId) + "/exam-integrity");
        var eData = await eRes.json();
        if (eData.ok) {
          renderExamIntegrity(eData.challenges);
        }

        var aRes = await fetch("/api/appeals?classId=" + encodeURIComponent(classId));
        var aData = await aRes.json();
        if (aData.ok) {
          renderClassAppeals(aData.appeals);
        }
      } catch (e) {
        // Log silently
      }
    }

    function updateLeaderboardBtn(enabled) {
      if (!toggleLeaderboardBtn) return;
      toggleLeaderboardBtn.setAttribute("data-enabled", enabled ? "1" : "0");
      toggleLeaderboardBtn.textContent = enabled ? "Papan Peringkat: Aktif" : "Papan Peringkat: Nonaktif";
      if (enabled) {
        toggleLeaderboardBtn.style.color = "var(--lumut)";
      } else {
        toggleLeaderboardBtn.style.color = "var(--aksen)";
      }
    }

    function renderProgressMatrix(data) {
      var headRow = document.getElementById("matrix-head-row");
      var body = document.getElementById("matrix-body");
      if (!headRow || !body) return;

      var challenges = data.challenges || [];
      var students = data.students || [];

      var headHtml = '<th scope="col">Mahasiswa</th><th scope="col" style="text-align:right">Total Skor</th><th scope="col" style="text-align:center">Lencana</th>';
      for (var c = 0; c < challenges.length; c++) {
        headHtml += '<th scope="col" style="text-align:center" class="text-xs">' + escapeHtml(challenges[c].title) + '</th>';
      }
      headRow.innerHTML = headHtml;

      if (students.length === 0) {
        body.innerHTML = '<tr><td colspan="' + (3 + challenges.length) + '" class="text-muted text-center" style="padding:16px">Belum ada mahasiswa terdaftar di kelas ini.</td></tr>';
        return;
      }

      var bHtml = "";
      for (var s = 0; s < students.length; s++) {
        var st = students[s];
        bHtml += '<tr><td><div style="font-weight:500">' + escapeHtml(st.name) + '</div><div class="text-xs font-mono text-muted">' + escapeHtml(st.email) + '</div></td>';
        bHtml += '<td style="text-align:right;font-weight:600" class="font-mono">' + Number(st.totalScore) + '</td>';
        bHtml += '<td style="text-align:center" class="font-mono">' + Number(st.badgesCount) + '</td>';

        for (var k = 0; k < challenges.length; k++) {
          var chId = challenges[k].id;
          var prog = st.challenges[chId] || { solved: false, highestHintLevel: 0, patchStatus: "none" };
          var badgeText = "Belum";
          var badgeCls = "stamp-badge";
          if (prog.patchStatus === "passed") {
            badgeText = "Patch Lulus";
            badgeCls = "stamp-badge stamp-badge-success";
          } else if (prog.solved) {
            badgeText = "Flag Benar";
            badgeCls = "stamp-badge stamp-badge-success";
          } else if (prog.highestHintLevel > 0) {
            badgeText = "Hint L" + prog.highestHintLevel;
          }

          bHtml += '<td style="text-align:center"><span class="' + badgeCls + '" style="font-size:11px">' + badgeText + '</span></td>';
        }
        bHtml += '</tr>';
      }
      body.innerHTML = bHtml;
    }

    function renderOwaspSummary(owasp) {
      var body = document.getElementById("owasp-summary-body");
      if (!body) return;
      if (!owasp || owasp.length === 0) {
        body.innerHTML = '<tr><td colspan="4" class="text-muted text-center" style="padding:16px">Belum ada data OWASP.</td></tr>';
        return;
      }
      var html = "";
      for (var i = 0; i < owasp.length; i++) {
        var item = owasp[i];
        html += '<tr><td><span style="font-weight:500">' + escapeHtml(item.category) + '</span></td>';
        html += '<td style="text-align:center" class="font-mono">' + Number(item.totalChallenges) + '</td>';
        html += '<td style="text-align:center" class="font-mono">' + Number(item.solvedCount) + '</td>';
        html += '<td style="text-align:right;font-weight:600" class="font-mono">' + Number(item.completionPercent) + '%</td></tr>';
      }
      body.innerHTML = html;
    }

    function renderIntegritySignals(signals) {
      var body = document.getElementById("integrity-signals-body");
      if (!body) return;
      if (!signals || signals.length === 0) {
        body.innerHTML = '<tr><td colspan="5" class="text-muted text-center" style="padding:16px">Tidak terdeteksi anomali pada kelas ini.</td></tr>';
        return;
      }
      var html = "";
      for (var i = 0; i < signals.length; i++) {
        var sig = signals[i];
        var badgeCls = sig.severity === "high" ? "stamp-badge stamp-badge-error" : "stamp-badge";
        html += '<tr><td><span class="' + badgeCls + '">' + escapeHtml(sig.title) + '</span></td>';
        html += '<td style="font-weight:500">' + escapeHtml(sig.studentName) + '</td>';
        html += '<td class="font-mono text-xs">' + escapeHtml(sig.challengeId) + '</td>';
        html += '<td class="text-sm">' + escapeHtml(sig.description) + '</td>';
        html += '<td class="font-mono text-xs text-muted">' + escapeHtml(formatDateId(sig.detectedAt)) + '</td></tr>';
      }
      body.innerHTML = html;
    }

    var EXAM_KIND_LABEL = { tab_hidden: "tab disembunyikan", tab_visible: "kembali ke tab", fullscreen_exit: "keluar layar penuh", copy_task: "salin teks soal" };

    function renderExamIntegrity(challenges) {
      var body = document.getElementById("exam-integrity-body");
      if (!body) return;
      var html = "";
      for (var i = 0; i < (challenges || []).length; i++) {
        var ch = challenges[i];
        for (var j = 0; j < ch.students.length; j++) {
          var st = ch.students[j];
          var solve = st.solveTime
            ? st.solveTime.evidence.seconds + " dtk (median " + st.solveTime.evidence.median + " dtk, " + escapeHtml(st.solveTime.method) + ")"
            : "-";
          var recent = [];
          for (var k = 0; k < Math.min(st.events.length, 5); k++) {
            var ev = st.events[k];
            recent.push(escapeHtml(formatDateId(ev.at)) + " " + escapeHtml(EXAM_KIND_LABEL[ev.kind] || ev.kind) + (ev.durationMs ? " (" + Math.round(ev.durationMs / 1000) + " dtk)" : ""));
          }
          html += "<tr><td class=\"font-mono text-xs\">" + escapeHtml(ch.title) + "</td>";
          html += "<td style=\"font-weight:500\">" + escapeHtml(st.studentName) + "</td>";
          html += "<td>" + Number(st.counts.tab_hidden) + "x, " + Number(st.hiddenSeconds) + " dtk</td>";
          html += "<td>" + Number(st.counts.fullscreen_exit) + "x</td>";
          html += "<td>" + Number(st.counts.copy_task) + "x</td>";
          html += "<td class=\"text-sm\">" + solve + "</td>";
          html += "<td>" + Number(st.activeSessions) + (st.distinctIps === null ? "" : " (" + Number(st.distinctIps) + " IP berbeda)") + "</td>";
          html += "<td class=\"text-xs text-muted\">" + (recent.join("<br>") || "-") + "</td></tr>";
        }
      }
      body.innerHTML = html || '<tr><td colspan="8" class="text-muted text-center" style="padding:16px">Belum ada sinyal pada tantangan token kelas ini.</td></tr>';
    }

    function renderClassAppeals(appeals) {
      var body = document.getElementById("class-appeals-body");
      if (!body) return;
      if (!appeals || appeals.length === 0) {
        body.innerHTML = '<tr><td colspan="4" class="text-muted text-center" style="padding:16px">Tidak ada permohonan banding dari mahasiswa kelas ini.</td></tr>';
        return;
      }
      var html = "";
      for (var i = 0; i < appeals.length; i++) {
        var ap = appeals[i];
        html += '<tr id="class-appeal-row-' + ap.id + '">';
        html += '<td><div style="font-weight:500">' + escapeHtml(ap.userName) + '</div><div class="text-xs font-mono text-muted">' + escapeHtml(ap.userEmail) + '</div></td>';
        html += '<td class="text-sm">' + escapeHtml(ap.suspensionReason || "-") + '</td>';
        html += '<td class="text-sm">' + escapeHtml(ap.reason) + '</td>';
        html += '<td style="text-align:right">';
        if (ap.status === "pending") {
          html += '<div style="display:flex;gap:6px;justify-content:flex-end">';
          html += '<button type="button" class="btn-secondary btn-sm review-cls-appeal-btn" data-appeal-id="' + ap.id + '" data-decision="approved" style="color:var(--lumut)">Setujui</button>';
          html += '<button type="button" class="btn-secondary btn-sm review-cls-appeal-btn" data-appeal-id="' + ap.id + '" data-decision="rejected" style="color:var(--aksen)">Tolak</button>';
          html += '</div>';
        } else {
          html += '<span class="stamp-badge">' + (ap.status === "approved" ? "Disetujui" : "Ditolak") + '</span>';
        }
        html += '</td></tr>';
      }
      body.innerHTML = html;
      attachAppealListeners();
    }

    function attachAppealListeners() {
      document.querySelectorAll(".review-cls-appeal-btn").forEach(function(btn) {
        btn.onclick = async function() {
          var apId = btn.getAttribute("data-appeal-id");
          var decision = btn.getAttribute("data-decision");
          var notes = window.prompt("Catatan peninjauan banding (opsional):", "");
          if (notes === null) return;
          btn.disabled = true;
          try {
            var res = await fetch("/api/appeals/" + encodeURIComponent(apId) + "/review", {
              method: "POST",
              headers: { "content-type": "application/json" },
              body: JSON.stringify({ decision: decision, resolutionNotes: notes })
            });
            var data = await res.json();
            if (!res.ok || !data.ok) {
              errText.textContent = data.message || "Gagal meninjau permohonan.";
              errNotice.style.display = "block";
            } else {
              okText.textContent = "Permohonan banding berhasil " + (decision === "approved" ? "disetujui." : "ditolak.");
              okNotice.style.display = "block";
              if (classDropdown) {
                loadClassData(classDropdown.value);
              }
            }
          } catch (e) {
            errText.textContent = "Gagal menghubungi peladen.";
            errNotice.style.display = "block";
          } finally {
            btn.disabled = false;
          }
        };
      });
    }

    if (toggleLeaderboardBtn) {
      toggleLeaderboardBtn.addEventListener("click", async function() {
        if (!classDropdown) return;
        var classId = classDropdown.value;
        toggleLeaderboardBtn.disabled = true;
        try {
          var res = await fetch("/api/classes/" + encodeURIComponent(classId) + "/leaderboard-toggle", {
            method: "POST"
          });
          var data = await res.json();
          if (data.ok) {
            updateLeaderboardBtn(data.leaderboardEnabled);
            okText.textContent = "Visibilitas papan peringkat kelas berhasil diubah.";
            okNotice.style.display = "block";
          }
        } catch (e) {
          errText.textContent = "Gagal mengubah status papan peringkat.";
          errNotice.style.display = "block";
        } finally {
          toggleLeaderboardBtn.disabled = false;
        }
      });
    }

    if (classDropdown) {
      classDropdown.addEventListener("change", function() {
        loadClassData(classDropdown.value);
      });
      loadClassData(classDropdown.value);
    }

    async function refreshClasses() {
      var res = await fetch("/api/classes", { cache: "no-store" });
      if (!res.ok) return;
      var data = await res.json();
      if (data.ok && Array.isArray(data.classes)) {
        classesData = data.classes;
        renderClasses();
      }
    }

    renderClasses();

    var createForm = document.getElementById("create-class-form");
    var createBtn = document.getElementById("create-class-btn");

    createForm.addEventListener("submit", async function(e) {
      e.preventDefault();
      errNotice.style.display = "none";
      createBtn.disabled = true;
      createBtn.textContent = "Membuat kelas...";

      try {
        var nameVal = document.getElementById("class-name").value;
        var periodVal = document.getElementById("class-period").value;
        var res = await fetch("/api/classes", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ name: nameVal, period: periodVal })
        });
        var data = await res.json();
        if (!res.ok || !data.ok) {
          errText.textContent = data.message || "Gagal membuat kelas baru.";
          errNotice.style.display = "block";
          return;
        }
        createForm.reset();
        document.getElementById("class-name").value = "";
        document.getElementById("class-period").value = "Genap 2026/2027";
        await refreshClasses();
      } catch (err) {
        errText.textContent = "Gagal menghubungi peladen.";
        errNotice.style.display = "block";
      } finally {
        createBtn.disabled = false;
        createBtn.textContent = "Buat Kelas Baru";
      }
    });

    copyBtn.addEventListener("click", async function() {
      if (!currentRawToken) return;
      try {
        await navigator.clipboard.writeText(currentRawToken);
        copyLabel.textContent = "Tersalin";
        setTimeout(function() {
          copyLabel.textContent = "Salin Token";
        }, 2000);
      } catch (err) {
        copyLabel.textContent = "Gagal";
      }
    });
  })();
</script>
@endpush
