@extends('layouts.base')

@section('title', 'Kerangka Bilik & Pemandu - '.config('identitas.nama'))

@section('body')
<div class="workspace-root" id="split-workspace-shell">
  <header class="workspace-header">
    <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap">
      @include('partials.wordmark', ['href' => $backHref])
      <span class="stamp-badge">Kerangka Layar Terbagi</span>
    </div>

    <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap">
      <div class="status-indicator" title="Status bilik sasaran saat ini" data-testid="instance-status-indicator">
        <span class="status-dot" aria-hidden="true"></span>
        <span>belum ada bilik aktif</span>
      </div>
      <a href="{{ $backHref }}" class="btn-primary btn-sm">
        Kembali ke Beranda
      </a>
    </div>
  </header>

  <div
    class="workspace-mobile-switcher"
    role="tablist"
    aria-label="Pilih panel ruang kerja pada layar sempit"
    data-testid="mobile-pane-switcher"
  >
    <button
      id="mobile-tab-pemandu"
      type="button"
      role="tab"
      aria-selected="true"
      aria-controls="pane-pemandu"
      class="tab-switch-btn"
      data-testid="mobile-tab-pemandu"
    >
      Panel Pemandu
    </button>
    <button
      id="mobile-tab-bilik"
      type="button"
      role="tab"
      aria-selected="false"
      aria-controls="pane-bilik"
      class="tab-switch-btn"
      data-testid="mobile-tab-bilik"
    >
      Panel Bilik
    </button>
  </div>

  <main
    id="main-content"
    class="workspace-split-container"
    data-testid="split-container"
  >
    <section
      id="pane-pemandu"
      class="workspace-pane"
      style="width: 38%;"
      aria-labelledby="pemandu-pane-title"
      data-testid="pane-pemandu"
    >
      <div class="workspace-pane-header">
        <h1 id="pemandu-pane-title" class="heading-md">
          Pemandu
        </h1>
        <span id="left-pct-label" class="text-sm text-muted font-mono">38%</span>
      </div>

      <div class="workspace-pane-body">
        <div class="panel">
          <div class="heading-md" style="margin-bottom: 8px;">
            Petunjuk bertahap belum diaktifkan pada fase fondasi ini.
          </div>
          <p class="text-body text-muted" style="margin: 0;">
            Panel kiri ini disiapkan untuk Pemandu AI yang memberikan petunjuk bertahap (Tingkat
            1 hingga 3) tanpa membocorkan flag maupun kunci jawaban. Anda dapat menggeser garis
            pembagi vertikal di tengah layar menggunakan tetikus atau tombol panah kiri/kanan
            pada papan ketik.
          </p>
        </div>
      </div>
    </section>

    <div
      id="split-resizer"
      role="separator"
      tabindex="0"
      aria-orientation="vertical"
      aria-label="Pengatur lebar panel Pemandu dan Bilik"
      aria-valuemin="28"
      aria-valuemax="72"
      aria-valuenow="38"
      aria-controls="pane-pemandu pane-bilik"
      class="workspace-divider"
      data-testid="split-divider"
    >
      <div class="workspace-divider-line"></div>
    </div>

    <section
      id="pane-bilik"
      class="workspace-pane"
      style="width: 62%;"
      data-mobile-hidden="true"
      aria-labelledby="bilik-pane-title"
      data-testid="pane-bilik"
    >
      <div class="workspace-pane-header">
        <h2 id="bilik-pane-title" class="heading-md">
          Bilik
        </h2>
        <span id="right-pct-label" class="text-sm text-muted font-mono">62%</span>
      </div>

      <div class="workspace-pane-body">
        <div class="panel">
          <div class="heading-md" style="margin-bottom: 8px;">
            Belum ada kontainer sasaran yang berjalan.
          </div>
          <p class="text-body text-muted" style="margin: 0;">
            Panel kanan ini disiapkan untuk memuat sasaran bilik terisolasi, kontrol
            perpanjangan waktu, pengiriman flag, serta editor Analisis Kode pada fase
            berikutnya.
          </p>
        </div>
      </div>
    </section>
  </main>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var MIN_PCT = 28;
    var MAX_PCT = 72;
    var leftPercent = 38;
    var isDragging = false;

    var container = document.getElementById("main-content");
    var resizer = document.getElementById("split-resizer");
    var leftLabel = document.getElementById("left-pct-label");
    var rightLabel = document.getElementById("right-pct-label");
    var tabPemandu = document.getElementById("mobile-tab-pemandu");
    var tabBilik = document.getElementById("mobile-tab-bilik");
    var panePemandu = document.getElementById("pane-pemandu");
    var paneBilik = document.getElementById("pane-bilik");

    function clampPercent(val) {
      return Math.min(MAX_PCT, Math.max(MIN_PCT, Math.round(val)));
    }

    function updateSplitWidth(nextPct) {
      leftPercent = clampPercent(nextPct);
      panePemandu.style.width = leftPercent + "%";
      paneBilik.style.width = (100 - leftPercent) + "%";
      resizer.setAttribute("aria-valuenow", String(leftPercent));
      leftLabel.textContent = leftPercent + "%";
      rightLabel.textContent = (100 - leftPercent) + "%";
    }

    resizer.addEventListener("mousedown", function(e) {
      e.preventDefault();
      isDragging = true;
      resizer.setAttribute("data-dragging", "true");
    });

    window.addEventListener("mousemove", function(e) {
      if (!isDragging) return;
      var rect = container.getBoundingClientRect();
      if (rect.width <= 0) return;
      var pct = ((e.clientX - rect.left) / rect.width) * 100;
      updateSplitWidth(pct);
    });

    window.addEventListener("mouseup", function() {
      if (!isDragging) return;
      isDragging = false;
      resizer.setAttribute("data-dragging", "false");
    });

    resizer.addEventListener("keydown", function(e) {
      if (e.key === "ArrowLeft") {
        e.preventDefault();
        updateSplitWidth(leftPercent - 3);
      } else if (e.key === "ArrowRight") {
        e.preventDefault();
        updateSplitWidth(leftPercent + 3);
      } else if (e.key === "Home") {
        e.preventDefault();
        updateSplitWidth(MIN_PCT);
      } else if (e.key === "End") {
        e.preventDefault();
        updateSplitWidth(MAX_PCT);
      }
    });

    tabPemandu.addEventListener("click", function() {
      tabPemandu.setAttribute("aria-selected", "true");
      tabBilik.setAttribute("aria-selected", "false");
      panePemandu.removeAttribute("data-mobile-hidden");
      paneBilik.setAttribute("data-mobile-hidden", "true");
    });

    tabBilik.addEventListener("click", function() {
      tabBilik.setAttribute("aria-selected", "true");
      tabPemandu.setAttribute("aria-selected", "false");
      paneBilik.removeAttribute("data-mobile-hidden");
      panePemandu.setAttribute("data-mobile-hidden", "true");
    });
  })();
</script>
@endpush
