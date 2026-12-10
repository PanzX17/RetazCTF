@extends('layouts.base')

@section('title', $challenge['title'] . ' - Tantangan '.config('identitas.nama'))

@section('body')
<div class="workspace-root" id="challenge-workspace-root">
  <header class="workspace-header">
    <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
      @include('partials.wordmark', ['href' => '/tantangan'])
      <span class="stamp-badge">{{ $challenge['skillLevel'] }}</span>
      <span class="stamp-badge">{{ $challenge['owaspCategory'] }}</span>
      <span class="font-mono text-sm text-muted">P = {{ $challenge['basePoints'] }} poin</span>
    </div>

    <div style="display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
      <div
        class="status-indicator"
        title="Status bilik sasaran saat ini"
        data-testid="challenge-instance-status"
      >
        <span
          id="topbar-status-dot"
          class="status-dot {{ $challenge['activeInstance'] ? 'status-dot-active' : '' }}"
          aria-hidden="true"
        ></span>
        <span id="topbar-status-text">
          @if ($challenge['activeInstance'])
            berjalan, sisa {{ $challenge['activeInstance']['remainingMinutes'] }} menit
          @else
            belum ada bilik aktif
          @endif
        </span>
      </div>
      <a href="/tantangan" class="btn-secondary btn-sm">
        Kembali ke Katalog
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
      Panel Pemandu &amp; Petunjuk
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
      Panel Bilik &amp; Kirim Flag
    </button>
  </div>

  <main
    id="main-content"
    class="workspace-split-container"
    data-testid="split-container"
  >
    <!-- Panel Kiri: Pemandu (Kosong di Fase 2) & Petunjuk Bertingkat -->
    <section
      id="pane-pemandu"
      class="workspace-pane"
      style="width: 44%;"
      aria-labelledby="pemandu-pane-title"
      data-testid="pane-pemandu"
    >
      <div class="workspace-pane-header">
        <span id="pemandu-pane-title" class="heading-md">
          Pemandu
        </span>
        <span id="left-pct-label" class="text-sm text-muted font-mono">44%</span>
      </div>

      <div class="workspace-pane-body" style="display: flex; flex-direction: column; gap: 24px;">
        <div>
          <h1 class="heading-lg" style="margin-bottom: 8px;">{{ $challenge['title'] }}</h1>
          <div class="text-body" style="white-space: pre-line;">{{ $challenge['description'] }}</div>
        </div>

        <div class="panel">
          <h2 class="heading-md" style="margin-bottom: 8px;">Tujuan Belajar (CPL)</h2>
          <ul style="margin: 0; padding-left: 20px; display: flex; flex-direction: column; gap: 6px;">
            @foreach ($challenge['learningObjectives'] as $obj)
              <li class="text-sm">
                <strong class="font-mono">{{ $obj['code'] }}:</strong> {{ $obj['description'] }}
              </li>
            @endforeach
          </ul>

          <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--garis);">
            <div class="text-sm" style="font-weight: 600; margin-bottom: 6px;">Modul Prasyarat:</div>
            <div style="display: flex; flex-direction: column; gap: 6px;">
              @foreach ($challenge['prerequisites'] as $prereq)
                <div class="text-sm text-muted">
                  <span class="stamp-badge">{{ $prereq['slug'] }}</span>
                  <strong style="color: var(--tinta); margin-left: 6px;">{{ $prereq['title'] }}</strong>:
                  {{ $prereq['summary'] }}
                </div>
              @endforeach
            </div>
          </div>
        </div>

        <!-- Panel Pemandu AI Interaktif (Fase 4) -->
        <div class="panel" data-testid="pemandu-chat-panel">
          <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
            <h2 class="heading-md">Ruang Dialog Pemandu</h2>
            <span class="stamp-badge stamp-badge-success">Aktif</span>
          </div>
          <p class="text-sm text-muted" style="margin: 0 0 12px;">
            Pemandu membimbing pemahaman konsep dan hipotesis serangan Anda tanpa membocorkan jawaban langsung.
          </p>

          <div class="notice-box" style="margin-bottom: 12px; font-size: 12px; padding: 8px 12px; background: var(--latar-kartu); border-left: 3px solid var(--aksen);">
            Jawaban AI dapat mengandung kekeliruan. Selalu verifikasi konsep dan uji secara mandiri di bilik praktikum.
          </div>

          <!-- Tombol Minta Petunjuk Bertingkat Pemandu -->
          <div style="margin-bottom: 14px; padding: 10px; background: var(--latar-elevasi); border: 1px solid var(--garis); border-radius: var(--radius-sm);">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
              <div>
                <strong class="text-sm">Bimbingan Bertingkat:</strong>
                <div class="text-sm text-muted" id="hint-guidance-subtext" style="font-size: 12px;">
                  Minta Pemandu menguraikan konsep, arah, atau langkah sesuai tingkat yang dibuka.
                </div>
              </div>
              <button
                type="button"
                id="request-hint-guidance-btn"
                data-testid="request-hint-guidance-btn"
                class="btn-secondary btn-sm"
              >
                Minta Petunjuk Pemandu
              </button>
            </div>
          </div>

          <!-- Riwayat Percakapan Pemandu -->
          <div
            id="pemandu-chat-messages"
            data-testid="pemandu-chat-messages"
            style="display: flex; flex-direction: column; gap: 12px; max-height: 280px; overflow-y: auto; padding: 10px; background: var(--latar-kartu); border: 1px solid var(--garis); border-radius: var(--radius-sm); margin-bottom: 12px;"
          >
            <div id="pemandu-empty-state" data-testid="pemandu-empty-panel" class="text-sm text-muted" style="text-align: center; padding: 12px 0;">
              Belum ada percakapan dengan Pemandu. Gunakan tombol "Minta Petunjuk Pemandu" atau ketik pertanyaan di bawah.
            </div>
          </div>

          <div
            id="pemandu-error-notice"
            data-testid="pemandu-error-notice"
            class="notice-box notice-box-error"
            style="display: none; margin-bottom: 10px;"
          ></div>

          <!-- Input Chat Pemandu dengan PromptBar Modern -->
          <div style="margin-top: 4px;">
            @include('partials.prompt-bar', [
              'id' => 'pemandu-prompt-bar',
              'placeholder' => 'Tanyakan konsep celah, analisis dugaan, atau minta petunjuk...',
              'textareaId' => 'pemandu-chat-input',
              'sendBtnId' => 'pemandu-chat-send-btn',
              'showModels' => false,
              'showEffort' => true,
              'showAttach' => false,
              'showDictate' => false
            ])
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px;">
              <label style="display: flex; align-items: center; gap: 6px; font-size: 12px; cursor: pointer; color: var(--tinta-pudar);">
                <input type="checkbox" id="include-bilik-content-chk" data-testid="include-bilik-content-chk">
                Sertakan cuplikan keluaran bilik
              </label>
            </div>
          </div>
        </div>

        <!-- Petunjuk Bertingkat (Hint Ladder 3 Tingkat) -->
        <div class="panel" data-testid="hint-ladder-panel">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
            <h2 class="heading-md">Petunjuk Bertingkat</h2>
            <span class="font-mono text-sm text-muted" id="projected-score-badge" data-testid="projected-score-badge">
              Skor maksimal saat ini: {{ $challenge['projectedScore'] }} / {{ $challenge['basePoints'] }} poin
            </span>
          </div>
          <p class="text-sm text-muted" style="margin: 0 0 14px;">
            Petunjuk wajib dibuka secara berurutan dari Tingkat 1 hingga Tingkat 3. Teks petunjuk diambil dari peladen hanya setelah tingkatnya dibuka.
          </p>

          <div
            id="hint-error-notice"
            class="notice-box notice-error"
            role="alert"
            data-testid="hint-error-notice"
            style="display: none;"
          >
            <strong>Pembukaan petunjuk ditolak: </strong>
            <span id="hint-error-text"></span>
          </div>

          <div style="display: flex; flex-direction: column; gap: 12px;">
            @foreach ($challenge['hints'] as $hint)
              @php
                $lvl = $hint['level'];
                $tierLabel = ucfirst($hint['tier']);
              @endphp
              <div
                id="hint-card-{{ $lvl }}"
                style="border: 1px solid var(--garis); border-radius: 3px; padding: 14px; background-color: var(--kertas);"
                data-testid="hint-card-{{ $lvl }}"
              >
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                  <div>
                    <strong class="text-sm">Tingkat {{ $lvl }} ({{ $tierLabel }})</strong>
                    <span class="font-mono text-sm text-muted" style="margin-left: 6px;">
                      Potongan d_hint = {{ $hint['deductionPercent'] }}%
                    </span>
                  </div>
                  <div>
                    @if ($hint['unlocked'])
                      <span class="stamp-badge stamp-badge-warning" id="hint-status-{{ $lvl }}">Sudah Dibuka</span>
                    @else
                      <button
                        type="button"
                        class="btn-secondary btn-sm unlock-hint-btn"
                        data-level="{{ $lvl }}"
                        data-testid="unlock-hint-btn-{{ $lvl }}"
                      >
                        Buka Petunjuk Tingkat {{ $lvl }}
                      </button>
                    @endif
                  </div>
                </div>

                <div
                  id="hint-text-box-{{ $lvl }}"
                  class="text-sm"
                  style="margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--garis); {{ $hint['unlocked'] ? '' : 'display: none;' }}"
                  data-testid="hint-text-{{ $lvl }}"
                >{{ $hint['unlocked'] ? $hint['text'] : '' }}</div>
              </div>
            @endforeach
          </div>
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
      aria-valuenow="44"
      aria-controls="pane-pemandu pane-bilik"
      class="workspace-divider"
      data-testid="split-divider"
    >
      <div class="workspace-divider-line"></div>
    </div>

    <!-- Panel Kanan: Bilik (Stub Orchestrator) & Formulir Kirim Flag -->
    <section
      id="pane-bilik"
      class="workspace-pane"
      style="width: 56%;"
      data-mobile-hidden="true"
      aria-labelledby="bilik-pane-title"
      data-testid="pane-bilik"
    >
      <div class="workspace-pane-header">
        <h2 id="bilik-pane-title" class="heading-md">
          Bilik
        </h2>
        <span id="right-pct-label" class="text-sm text-muted font-mono">56%</span>
      </div>

      <div class="workspace-pane-body" style="display: flex; flex-direction: column; gap: 24px;">
        <!-- Kontrol Bilik Orchestrator -->
        <div class="panel" data-testid="stub-instance-panel">
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
            <div>
              <h3 class="heading-md">Sasaran Bilik (Orchestrator Terisolasi)</h3>
              <p class="text-sm text-muted" style="margin: 4px 0 0;">
                Bilik dijalankan di node lab terisolasi dengan runtime gVisor/runc, cap-drop ALL, seccomp, rootfs baca-saja, dan tanpa akses egress.
              </p>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
              <button
                id="spawn-instance-btn"
                type="button"
                class="btn-primary btn-sm"
                data-testid="spawn-instance-btn"
              >
                {{ $challenge['activeInstance'] ? 'Segarkan Bilik' : 'Buka Bilik Sasaran' }}
              </button>
              <button
                id="extend-instance-btn"
                type="button"
                class="btn-secondary btn-sm"
                style="{{ $challenge['activeInstance'] ? '' : 'display: none;' }}"
                data-testid="extend-instance-btn"
              >
                Perpanjang (+30 Menit)
              </button>
              <button
                id="reset-instance-btn"
                type="button"
                class="btn-secondary btn-sm"
                style="{{ $challenge['activeInstance'] ? '' : 'display: none;' }}"
                data-testid="reset-instance-btn"
              >
                Reset / Matikan
              </button>
            </div>
          </div>

          <div
            id="spawn-progress-notice"
            class="notice-box notice-warning"
            role="status"
            style="display: none; margin-top: 10px;"
            data-testid="spawn-progress-notice"
          >
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; width: 100%;">
              @include('partials.lattice-loader', [
                'id' => 'spawn-lattice-loader',
                'label' => 'Menyiapkan bilik sandbox terisolasi',
                'doneLabel' => 'Bilik siap dalam',
                'errorLabel' => 'Gagal menyiapkan bilik',
                'pattern' => 'orbit',
                'grid' => 3,
                'shape' => 'round',
                'color' => 'var(--aksen)',
                'doneColor' => 'var(--lumut)',
                'fontSize' => 14,
              ])
              <span class="text-xs text-muted font-mono">
                Estimasi bilik siap: <strong id="spawn-countdown-seconds">4</strong> detik
              </span>
            </div>
          </div>

          <div
            id="instance-details-box"
            style="margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--garis); {{ $challenge['activeInstance'] ? '' : 'display: none;' }}"
            data-testid="instance-details-box"
          >
            <div style="display: flex; flex-direction: column; gap: 10px;">
              <div style="display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 8px;">
                <div>
                  <div class="text-sm text-muted">Sisa Waktu Masa Aktif Bilik (TTL):</div>
                  <div class="heading-md font-mono" id="instance-countdown-timer" data-testid="instance-countdown-timer" style="color: var(--aksen); margin-top: 2px;">
                    {{ ($challenge['activeInstance']['remainingMinutes'] ?? 60) }}:00
                  </div>
                </div>
                <div>
                  <a
                    id="open-lab-tab-link"
                    href="{{ $challenge['activeInstance']['fakeAddress'] ?? '#' }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn-primary btn-sm"
                    data-testid="open-lab-tab-link"
                  >
                    Buka Aplikasi Sasaran di Tab Baru
                  </a>
                </div>
              </div>

              <div>
                <div class="text-sm text-muted">Alamat Proxy Bilik Lab:</div>
                <code
                  id="instance-fake-address"
                  class="font-mono text-sm"
                  data-testid="instance-fake-address"
                >{{ $challenge['activeInstance']['fakeAddress'] ?? '' }}</code>
              </div>

            </div>
          </div>
        </div>

        <!-- Formulir Kirim Flag -->
        <div class="panel" data-testid="flag-submission-panel">
          <h3 class="heading-md" style="margin-bottom: 6px;">Kirim Flag</h3>
          <p class="text-sm text-muted" style="margin: 0 0 16px;">
            Batas pengiriman flag adalah 5 kali per menit dengan penundaan bertahap. Flag bersifat unik untuk bilik Anda sendiri.
          </p>

          <div
            id="flag-feedback-notice"
            class="notice-box"
            role="alert"
            data-testid="flag-feedback-notice"
            style="display: none;"
          >
            <span id="flag-feedback-text"></span>
          </div>

          <form id="submit-flag-form" class="form-stack" novalidate>
            <div class="form-field">
              <label for="flag-input" class="form-label">Nilai Flag</label>
              <span id="flag-input-hint" class="form-hint">
                Format flag diawali KANCIL{ diikuti 32 karakter heksadesimal dan ditutup }.
              </span>
              <input
                id="flag-input"
                name="flag"
                type="text"
                required
                autocomplete="off"
                placeholder="KANCIL{...}"
                aria-describedby="flag-input-hint"
                class="form-input font-mono"
                data-testid="flag-input"
              />
              <div class="field-error-msg">Masukkan format flag KANCIL{...} yang valid.</div>
            </div>

            <div>
              <button
                id="submit-flag-btn"
                type="submit"
                class="btn-primary"
                data-testid="submit-flag-btn"
              >
                Kirim Flag
              </button>
            </div>
          </form>
        </div>

        <!-- Rincian Skor Rumus S = P * (1 - d_hint) + A -->
        <div
          id="score-breakdown-panel"
          class="panel"
          data-testid="score-breakdown-panel"
          style="{{ $challenge['userScore'] ? '' : 'display: none;' }}"
        >
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
            <h3 class="heading-md">Rincian Penilaian Tantangan</h3>
            <span class="stamp-badge stamp-badge-success" data-testid="solved-stamp-badge">Tuntas</span>
          </div>
          <p class="text-sm text-muted" style="margin: 0 0 12px;">
            Dihitung di peladen dengan rumus S = P × (1 − d_hint) + A.
          </p>
          <div class="table-wrapper">
            <table class="data-table">
              <caption>Komponen perhitungan skor tantangan</caption>
              <thead>
                <tr>
                  <th scope="col">Komponen</th>
                  <th scope="col">Nilai</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <th scope="row">Poin Dasar Tantangan (P)</th>
                  <td class="font-mono" id="score-val-base" data-testid="score-val-base">
                    {{ $challenge['userScore']['basePoints'] ?? $challenge['basePoints'] }} poin
                  </td>
                </tr>
                <tr>
                  <th scope="row">Potongan Petunjuk Tertinggi (d_hint)</th>
                  <td class="font-mono" id="score-val-dhint" data-testid="score-val-dhint">
                    {{ isset($challenge['userScore']) ? (int) round($challenge['userScore']['hintDeductionRatio'] * 100) : 0 }}%
                    (Tingkat {{ $challenge['userScore']['highestHintLevel'] ?? 0 }})
                  </td>
                </tr>
                <tr>
                  <th scope="row">Poin Analisis Kode (A, Fase 5)</th>
                  <td class="font-mono" id="score-val-analysis" data-testid="score-val-analysis">
                    {{ $challenge['userScore']['codeAnalysisPoints'] ?? 0 }} poin
                  </td>
                </tr>
                <tr>
                  <th scope="row">Skor Akhir (S)</th>
                  <td class="font-mono" style="font-weight: 600;" id="score-val-final" data-testid="score-val-final">
                    {{ $challenge['userScore']['finalScore'] ?? 0 }} poin
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Panel Analisis Kode & Verifikasi Patch (Fase 5) -->
        @if ($challenge['hasCodeAnalysis'])
        <div
          id="code-analysis-panel"
          class="panel"
          data-testid="code-analysis-panel"
          style="{{ $challenge['hasFlagSolved'] ? '' : 'opacity: 0.9;' }}"
        >
          <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
            <h3 class="heading-md">Analisis Kode &amp; Verifikasi Patch</h3>
            <span
              id="patch-status-badge"
              class="stamp-badge {{ ($challenge['latestPatch'] && $challenge['latestPatch']['status'] === 'passed') ? 'stamp-badge-success' : '' }}"
              data-testid="patch-status-badge"
              style="{{ ($challenge['latestPatch'] && $challenge['latestPatch']['status'] === 'passed') ? '' : 'display: none;' }}"
            >
              Lulus (Lencana Penguasaan)
            </span>
          </div>

          <p class="text-sm text-muted" style="margin: 0 0 14px;">
            Setelah flag berhasil ditemukan, tunjukkan pemahaman Anda dengan menunjuk baris rentan (Jalur 1, tanpa poin) atau mengirim patch diff (Jalur 2, poin Analisis Kode diberikan bila patch lulus verifikasi). Verifikasi patch dieksekusi di runner terisolasi tanpa jaringan.
          </p>

          <div
            id="analysis-prerequisite-notice"
            class="notice-box notice-warning"
            role="status"
            style="{{ $challenge['hasFlagSolved'] ? 'display: none;' : '' }} margin-bottom: 14px;"
            data-testid="analysis-prerequisite-notice"
          >
            Temukan dan kirimkan flag yang valid terlebih dahulu untuk mengaktifkan pengujian Analisis Kode dan Patch.
          </div>

          <!-- Pemilih Berkas & Penampil Kode Sumber -->
          <div style="margin-bottom: 16px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
              <label for="analysis-file-selector" class="text-sm" style="font-weight: 600;">Berkas Sumber Tantangan:</label>
              <span class="text-xs text-muted font-mono" id="analysis-file-lang-label">php</span>
            </div>
            <select
              id="analysis-file-selector"
              class="form-input text-sm font-mono"
              style="margin-bottom: 8px;"
              data-testid="analysis-file-selector"
            >
              @foreach ($challenge['analysisFiles'] as $aFile)
                <option value="{{ $aFile['path'] }}">{{ $aFile['path'] }}</option>
              @endforeach
            </select>

            <div style="position: relative;">
              <pre
                id="analysis-code-viewer"
                class="font-mono text-sm"
                data-testid="analysis-source-view"
                style="max-height: 260px; overflow: auto; background-color: var(--kertas); border: 1px solid var(--garis); border-radius: 3px; padding: 10px; margin: 0; white-space: pre;"
              ><code>{{ $challenge['analysisFiles'][0]['content'] ?? '// Memuat kode sumber...' }}</code></pre>
            </div>
          </div>

          <!-- Tab Switcher: Jalur 1 vs Jalur 2 -->
          <div
            class="tab-nav"
            role="tablist"
            style="display: flex; gap: 8px; border-bottom: 1px solid var(--garis); margin-bottom: 16px; padding-bottom: 8px;"
          >
            <button
              id="tab-btn-line"
              type="button"
              role="tab"
              aria-selected="true"
              class="btn-secondary btn-sm"
              style="border-color: var(--aksen); font-weight: 600;"
              data-testid="analysis-tab-line"
            >
              Jalur 1: Tunjuk Baris &amp; Jelaskan
            </button>
            <button
              id="tab-btn-patch"
              type="button"
              role="tab"
              aria-selected="false"
              class="btn-secondary btn-sm"
              data-testid="analysis-tab-patch"
            >
              Jalur 2: Kirim Patch Diff
            </button>
          </div>

          <!-- Formulir Jalur 1: Tunjuk Baris & Jelaskan -->
          <div id="section-path-line" style="display: block;">
            <div class="form-stack">
              <div class="form-field">
                <label for="line-number-input" class="form-label">Nomor Baris Rentan</label>
                <input
                  id="line-number-input"
                  type="number"
                  min="1"
                  placeholder="Contoh: 14"
                  class="form-input font-mono"
                  data-testid="line-number-input"
                  value="{{ ($challenge['latestPatch'] && $challenge['latestPatch']['submissionType'] === 'line_explanation') ? $challenge['latestPatch']['vulnerableLine'] : '' }}"
                />
              </div>

              <div class="form-field">
                <label for="line-explanation-input" class="form-label">Penjelasan Celah &amp; Cara Mitigasinya</label>
                <textarea
                  id="line-explanation-input"
                  rows="3"
                  placeholder="Jelaskan mekanisme kerentanan pada baris tersebut dan bagaimana cara memperbaikinya (minimal 20 karakter)..."
                  class="form-input"
                  data-testid="line-explanation-input"
                >{{ ($challenge['latestPatch'] && $challenge['latestPatch']['submissionType'] === 'line_explanation') ? $challenge['latestPatch']['explanation'] : '' }}</textarea>
              </div>

              <div>
                <button
                  id="submit-line-btn"
                  type="button"
                  class="btn-primary btn-sm"
                  data-testid="submit-line-btn"
                >
                  Kirim Analisis Baris
                </button>
              </div>
            </div>
          </div>

          <!-- Formulir Jalur 2: Kirim Patch Diff -->
          <div id="section-path-patch" style="display: none;">
            <div class="form-stack">
              <div class="form-field">
                <label for="patch-diff-input" class="form-label">Unified Diff Patch</label>
                <span class="form-hint">
                  Hanya berkas yang diizinkan yang boleh diubah. Maksimal 100 baris diff dan 10 KB.
                </span>
                <textarea
                  id="patch-diff-input"
                  rows="7"
                  placeholder="--- a/src/...&#10;+++ b/src/...&#10;@@ ... @@&#10;..."
                  class="form-input font-mono text-sm"
                  data-testid="patch-diff-input"
                >{{ ($challenge['latestPatch'] && $challenge['latestPatch']['submissionType'] === 'patch') ? $challenge['latestPatch']['patchDiff'] : '' }}</textarea>
              </div>

              <div>
                <button
                  id="submit-patch-btn"
                  type="button"
                  class="btn-primary btn-sm"
                  data-testid="submit-patch-btn"
                >
                  Kirim Patch Perbaikan
                </button>
              </div>
            </div>
          </div>

          <!-- Loading State Verifikasi Patch -->
          <div
            id="patch-verifying-loader-box"
            class="notice-box"
            style="display: none; margin-top: 16px; background: rgba(168, 240, 220, 0.08); border-left: 4px solid var(--aksen);"
          >
            @include('partials.lattice-loader', [
              'id' => 'patch-lattice-loader',
              'label' => 'Menjalankan pengujian keamanan di sandbox',
              'doneLabel' => 'Pengujian selesai dalam',
              'errorLabel' => 'Pengujian gagal setelah',
              'pattern' => 'snake',
              'grid' => 3,
              'shape' => 'round',
              'color' => 'var(--aksen)',
              'doneColor' => 'var(--lumut)',
              'errorColor' => 'var(--aksen)',
              'fontSize' => 14,
            ])
          </div>

          <!-- Hasil Verifikasi Analisis / Patch -->
          <div
            id="analysis-result-box"
            class="notice-box {{ ($challenge['latestPatch'] && $challenge['latestPatch']['status'] === 'passed') ? 'notice-success' : (($challenge['latestPatch'] && $challenge['latestPatch']['status'] !== 'passed') ? 'notice-error' : '') }}"
            style="margin-top: 16px; {{ $challenge['latestPatch'] ? '' : 'display: none;' }}"
            data-testid="analysis-result-box"
          >
            <div style="font-weight: 600; margin-bottom: 6px;" id="analysis-result-status">
              @if ($challenge['latestPatch'])
                Status: {{ $challenge['latestPatch']['status'] === 'passed' ? 'LULUS (Terverifikasi)' : ($challenge['latestPatch']['status'] === 'rejected' ? 'DITOLAK' : 'GAGAL') }}
              @endif
            </div>

            <div style="font-size: 13px; display: flex; flex-direction: column; gap: 4px; margin-bottom: 8px;">
              <div id="analysis-result-exploit">
                @if ($challenge['latestPatch'])
                  Uji Eksploitasi: {{ $challenge['latestPatch']['exploitPassed'] ? 'LULUS (Serangan dicegah)' : 'GAGAL (Serangan tembus)' }}
                @endif
              </div>
              <div id="analysis-result-functional">
                @if ($challenge['latestPatch'])
                  Uji Fungsional: {{ $challenge['latestPatch']['functionalPassed'] ? 'LULUS (Fungsi normal terjaga)' : 'GAGAL (Fungsi rusak)' }}
                @endif
              </div>
            </div>

            <div id="analysis-result-feedback" style="font-size: 13px; font-style: italic;">
              {{ $challenge['latestPatch']['feedback'] ?? '' }}
            </div>
          </div>
        </div>
        @endif
      </div>
    </section>
  </main>
</div>
@endsection

@push('scripts')
<script>
  (function() {
    var challengeId = @json($challenge['id']);
    var basePoints = Number(@json($challenge['basePoints']));

    // 1. Pembagi layar terbagi (Split Resizer)
    var MIN_PCT = 28;
    var MAX_PCT = 72;
    var leftPercent = 44;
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

    // 2. Buka Bilik & Kontrol Orchestrator
    var spawnBtn = document.getElementById("spawn-instance-btn");
    var extendBtn = document.getElementById("extend-instance-btn");
    var resetBtn = document.getElementById("reset-instance-btn");
    var detailsBox = document.getElementById("instance-details-box");
    var fakeAddrEl = document.getElementById("instance-fake-address");
    var openLabTabLink = document.getElementById("open-lab-tab-link");
    var flagInput = document.getElementById("flag-input");
    var topbarDot = document.getElementById("topbar-status-dot");
    var topbarText = document.getElementById("topbar-status-text");
    var countdownEl = document.getElementById("instance-countdown-timer");
    var spawnNotice = document.getElementById("spawn-progress-notice");
    var spawnSecEl = document.getElementById("spawn-countdown-seconds");

    var remainingSecondsTotal = Number(@json($challenge['activeInstance'] ? ($challenge['activeInstance']['remainingMinutes'] * 60) : 0));
    var countdownInterval = null;

    function formatTime(totalSec) {
      if (totalSec <= 0) return "00:00 (Kedaluwarsa)";
      var m = Math.floor(totalSec / 60);
      var s = totalSec % 60;
      return (m < 10 ? "0" + m : m) + ":" + (s < 10 ? "0" + s : s);
    }

    function startTimer(seconds) {
      remainingSecondsTotal = seconds;
      if (countdownInterval) clearInterval(countdownInterval);
      if (countdownEl) countdownEl.textContent = formatTime(remainingSecondsTotal);

      countdownInterval = setInterval(function() {
        if (remainingSecondsTotal > 0) {
          remainingSecondsTotal--;
          if (countdownEl) countdownEl.textContent = formatTime(remainingSecondsTotal);
          var m = Math.ceil(remainingSecondsTotal / 60);
          if (topbarText) topbarText.textContent = "berjalan, sisa " + m + " menit";
        } else {
          clearInterval(countdownInterval);
          if (topbarDot) topbarDot.className = "status-dot";
          if (topbarText) topbarText.textContent = "waktu habis, bilik kedaluwarsa";
        }
      }, 1000);
    }

    if (remainingSecondsTotal > 0) {
      startTimer(remainingSecondsTotal);
    }

    if (spawnBtn) {
      spawnBtn.addEventListener("click", async function() {
        spawnBtn.disabled = true;
        spawnBtn.textContent = "Menyiapkan bilik...";
        var spawnLoaderEl = document.getElementById("spawn-lattice-loader");
        var spawnLoader = spawnLoaderEl && window.KancilLatticeLoader
          ? (spawnLoaderEl._latticeLoader || new window.KancilLatticeLoader(spawnLoaderEl))
          : null;
        if (spawnLoader) spawnLoader.setStatus("working");

        if (spawnNotice) {
          spawnNotice.style.display = "block";
          var sec = 4;
          if (spawnSecEl) spawnSecEl.textContent = String(sec);
          var spawnTicker = setInterval(function() {
            sec = Math.max(1, sec - 1);
            if (spawnSecEl) spawnSecEl.textContent = String(sec);
          }, 1000);
        }

        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/instance", {
            method: "POST",
            headers: { "content-type": "application/json" }
          });
          var data = await res.json();
          if (res.ok && data.ok && data.instance) {
            if (spawnLoader) spawnLoader.setStatus("done");
            fakeAddrEl.textContent = data.instance.fakeAddress;
            if (openLabTabLink) openLabTabLink.href = data.instance.fakeAddress || "#";
            detailsBox.style.display = "block";
            if (extendBtn) extendBtn.style.display = "inline-block";
            if (resetBtn) resetBtn.style.display = "inline-block";
            topbarDot.className = "status-dot status-dot-active";
            topbarText.textContent = "berjalan, sisa " + data.instance.remainingMinutes + " menit";
            spawnBtn.textContent = "Segarkan Bilik";
            startTimer(data.instance.remainingMinutes * 60);
            setTimeout(function() {
              if (spawnNotice) spawnNotice.style.display = "none";
            }, 400);
          }
        } catch (err) {
          if (spawnLoader) spawnLoader.setStatus("error");
          setTimeout(function() {
            if (spawnNotice) spawnNotice.style.display = "none";
          }, 600);
          spawnBtn.textContent = "Buka Bilik Sasaran";
        } finally {
          spawnBtn.disabled = false;
        }
      });
    }

    if (extendBtn) {
      extendBtn.addEventListener("click", async function() {
        extendBtn.disabled = true;
        extendBtn.textContent = "Memperpanjang...";
        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/instance/extend", {
            method: "POST",
            headers: { "content-type": "application/json" }
          });
          var data = await res.json();
          if (res.ok && data.ok) {
            startTimer(data.remainingMinutes * 60);
            extendBtn.textContent = "Telah Diperpanjang (+30m)";
            setTimeout(function() {
              extendBtn.textContent = "Perpanjang (+30 Menit)";
              extendBtn.disabled = false;
            }, 3000);
          } else {
            alert(data.message || "Gagal memperpanjang bilik.");
            extendBtn.disabled = false;
            extendBtn.textContent = "Perpanjang (+30 Menit)";
          }
        } catch {
          extendBtn.disabled = false;
          extendBtn.textContent = "Perpanjang (+30 Menit)";
        }
      });
    }

    if (resetBtn) {
      resetBtn.addEventListener("click", async function() {
        if (!confirm("Apakah Anda yakin ingin mematikan / mereset bilik sasaran?")) return;
        resetBtn.disabled = true;
        resetBtn.textContent = "Mematikan...";
        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/instance/reset", {
            method: "POST",
            headers: { "content-type": "application/json" }
          });
          var data = await res.json();
          if (res.ok && data.ok) {
            if (countdownInterval) clearInterval(countdownInterval);
            detailsBox.style.display = "none";
            if (extendBtn) extendBtn.style.display = "none";
            if (resetBtn) resetBtn.style.display = "none";
            topbarDot.className = "status-dot";
            topbarText.textContent = "belum ada bilik aktif";
            spawnBtn.textContent = "Buka Bilik Sasaran";
          }
        } finally {
          resetBtn.disabled = false;
          resetBtn.textContent = "Reset / Matikan";
        }
      });
    }

    // 3. Buka Petunjuk Bertingkat
    var hintErrNotice = document.getElementById("hint-error-notice");
    var hintErrText = document.getElementById("hint-error-text");
    var projectedBadge = document.getElementById("projected-score-badge");

    document.querySelectorAll(".unlock-hint-btn").forEach(function(btn) {
      btn.addEventListener("click", async function() {
        var lvl = Number(btn.getAttribute("data-level"));
        if (hintErrNotice) hintErrNotice.style.display = "none";
        btn.disabled = true;

        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/hints/unlock", {
            method: "POST",
            headers: { "content-type": "application/json" },
            body: JSON.stringify({ level: lvl })
          });
          var data = await res.json();
          if (!res.ok || !data.ok || !data.hint) {
            if (hintErrText) hintErrText.textContent = data.message || "Gagal membuka petunjuk.";
            if (hintErrNotice) hintErrNotice.style.display = "block";
            btn.disabled = false;
            return;
          }

          var textBox = document.getElementById("hint-text-box-" + lvl);
          if (textBox) {
            textBox.textContent = data.hint.text;
            textBox.style.display = "block";
          }
          var badgeSpan = document.createElement("span");
          badgeSpan.className = "stamp-badge stamp-badge-warning";
          badgeSpan.textContent = "Sudah Dibuka";
          btn.replaceWith(badgeSpan);

          if (projectedBadge && typeof data.hint.projectedScore === "number") {
            projectedBadge.textContent = "Skor maksimal saat ini: " + data.hint.projectedScore + " / " + basePoints + " poin";
          }
          highestUnlocked = Math.max(highestUnlocked, lvl);
          updateHintGuidanceBtn();
        } catch (err) {
          if (hintErrText) hintErrText.textContent = "Gagal menghubungi peladen untuk membuka petunjuk.";
          if (hintErrNotice) hintErrNotice.style.display = "block";
          btn.disabled = false;
        }
      });
    });

    // 4. Interaksi Pemandu AI (Fase 4)
    var pemanduMessagesBox = document.getElementById("pemandu-chat-messages");
    var pemanduEmptyState = document.getElementById("pemandu-empty-state");
    var pemanduInput = document.getElementById("pemandu-chat-input");
    var pemanduSendBtn = document.getElementById("pemandu-chat-send-btn");
    var pemanduErrBox = document.getElementById("pemandu-error-notice");
    var requestHintGuidanceBtn = document.getElementById("request-hint-guidance-btn");
    var hintGuidanceSubtext = document.getElementById("hint-guidance-subtext");
    var includeBilikChk = document.getElementById("include-bilik-content-chk");
    var highestUnlocked = Number(@json($challenge['highestHintLevel'] ?? 0));

    var pemanduPromptBarEl = document.getElementById("pemandu-prompt-bar");
    var pemanduPromptBar = pemanduPromptBarEl ? window.KancilPromptBar.init(pemanduPromptBarEl, {
      maxRows: 4,
      onSend: function(text) {
        handlePemanduSend(text);
      }
    }) : null;

    function updateHintGuidanceBtn() {
      if (!requestHintGuidanceBtn) return;
      if (highestUnlocked >= 3) {
        requestHintGuidanceBtn.textContent = "Seluruh Petunjuk Telah Dibuka";
        requestHintGuidanceBtn.disabled = true;
        if (hintGuidanceSubtext) hintGuidanceSubtext.textContent = "Seluruh 3 tingkat petunjuk resmi telah terbuka untuk tantangan ini.";
      } else {
        var nextLvl = highestUnlocked + 1;
        var nextName = nextLvl === 1 ? "Konsep" : (nextLvl === 2 ? "Arah" : "Langkah");
        requestHintGuidanceBtn.textContent = "Minta Petunjuk Tingkat " + nextLvl + " (" + nextName + ")";
        requestHintGuidanceBtn.disabled = false;
        if (hintGuidanceSubtext) hintGuidanceSubtext.textContent = "Minta Pemandu membuka dan menjelaskan petunjuk tingkat " + nextLvl + " (" + nextName + ").";
      }
    }
    updateHintGuidanceBtn();

    function appendPemanduBubble(role, content) {
      if (pemanduEmptyState) pemanduEmptyState.style.display = "none";
      var b = document.createElement("div");
      b.style.display = "flex";
      b.style.flexDirection = "column";
      b.style.gap = "4px";
      b.style.padding = "8px 12px";
      b.style.borderRadius = "var(--radius-sm)";
      b.style.border = "1px solid var(--garis)";
      b.style.background = role === "user" ? "var(--latar-kartu)" : "var(--latar-elevasi)";
      b.style.fontSize = "13px";

      var h = document.createElement("div");
      h.style.display = "flex";
      h.style.justifyContent = "space-between";
      h.style.alignItems = "center";
      var s = document.createElement("strong");
      s.style.color = role === "user" ? "var(--tinta)" : "var(--aksen)";
      s.textContent = role === "user" ? "Mahasiswa" : "Pemandu AI";
      h.appendChild(s);

      var body = document.createElement("div");
      body.style.whiteSpace = "pre-wrap";
      body.style.wordBreak = "break-word";
      body.textContent = content;

      b.appendChild(h);
      b.appendChild(body);
      pemanduMessagesBox.appendChild(b);
      pemanduMessagesBox.scrollTop = pemanduMessagesBox.scrollHeight;
    }

    async function loadPemanduHistory() {
      try {
        var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/chat");
        var data = await res.json();
        if (res.ok && data.ok && Array.isArray(data.messages)) {
          data.messages.forEach(function(m) {
            appendPemanduBubble(m.role, m.content);
          });
        }
      } catch {}
    }
    loadPemanduHistory();

    var isPemanduSending = false;
    async function handlePemanduSend(promptOverride) {
      if (isPemanduSending) return;
      var prompt = (typeof promptOverride === "string" ? promptOverride : (pemanduInput ? pemanduInput.value : "")).trim();
      if (!prompt) return;
      isPemanduSending = true;

      if (pemanduErrBox) {
        pemanduErrBox.style.display = "none";
        pemanduErrBox.textContent = "";
      }

      var untrustedContent = null;
      if (includeBilikChk && includeBilikChk.checked) {
        untrustedContent = "Cuplikan status bilik: Alamat sasaran " + (fakeAddrEl ? fakeAddrEl.textContent : "") + "\nTimer tersisa: " + (countdownEl ? countdownEl.textContent : "");
      }

      if (pemanduPromptBar) {
        pemanduPromptBar.setBusy(true);
      } else if (pemanduInput) {
        pemanduInput.value = "";
      }
      if (pemanduSendBtn) {
        pemanduSendBtn.disabled = true;
      }

      appendPemanduBubble("user", prompt);

      var thinkingBubble = document.createElement("div");
      thinkingBubble.className = "message-row message-assistant";
      thinkingBubble.innerHTML =
        '<div class="message-bubble font-sans" style="display: flex; flex-direction: column; gap: 6px; padding: 12px 16px; border-color: rgba(168, 240, 220, 0.3); background: rgba(168, 240, 220, 0.05); border-radius: var(--radius-sm);">' +
          '<div class="thought-line" data-working data-open="true">' +
            '<button type="button" class="thought-line__head" data-toggle="true" aria-expanded="true">' +
              '<span class="thought-line__glyph" aria-hidden="true">' +
                '<svg width="100%" height="100%" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
                  '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>' +
                '</svg>' +
              '</span>' +
              '<span class="thought-line__label" aria-hidden="true">' +
                '<span class="thought-line__text" data-active="true">' +
                  '<span class="thought-line__breath" data-shimmer="true">Pemandu menganalisis bimbingan...</span>' +
                '</span>' +
                '<span class="thought-line__text thought-line__text--done">Menalar selama</span>' +
              '</span>' +
              '<span class="thought-line__timer" aria-hidden="true">0.0s</span>' +
              '<span class="thought-line__chevron" data-on="true" aria-hidden="true">' +
                '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' +
                  '<polyline points="6 9 12 15 18 9"></polyline>' +
                '</svg>' +
              '</span>' +
              '<span class="thought-line__sr" role="status">Pemandu menganalisis bimbingan...</span>' +
            '</button>' +
            '<div class="thought-line__trace" data-open="true" aria-hidden="false">' +
              '<div class="thought-line__fold">' +
                '<div class="thought-line__steps">' +
                  '<div class="thought-line__step">' +
                    '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                    '<span class="thought-line__step-text">Menginspeksi konteks skenario tantangan</span>' +
                  '</div>' +
                  '<div class="thought-line__step">' +
                    '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                    '<span class="thought-line__step-text">Menyaring agar tidak membocorkan flag &amp; solusi</span>' +
                  '</div>' +
                  '<div class="thought-line__step">' +
                    '<span class="thought-line__mark" aria-hidden="true"><i class="thought-line__pulse"></i></span>' +
                    '<span class="thought-line__step-text">Menyiapkan petunjuk sokratik bertahap</span>' +
                  '</div>' +
                '</div>' +
              '</div>' +
            '</div>' +
          '</div>' +
        '</div>';
      pemanduMessagesBox.appendChild(thinkingBubble);
      pemanduMessagesBox.scrollTop = pemanduMessagesBox.scrollHeight;

      var thoughtLine = window.KancilThoughtLine
        ? window.KancilThoughtLine.init(thinkingBubble.querySelector(".thought-line"), {
            label: "Pemandu menganalisis bimbingan...",
            doneLabel: "Menalar selama",
            steps: [
              "Menginspeksi konteks skenario tantangan",
              "Menyaring agar tidak membocorkan flag & solusi",
              "Menyiapkan petunjuk sokratik bertahap"
            ],
            collapsible: true,
            collapseOnSettle: true,
            showTimer: true
          })
        : null;

      try {
        var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/chat", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ prompt: prompt, untrustedBilikContent: untrustedContent })
        });
        var data = await res.json();
        if (res.ok && data.ok) {
          if (thoughtLine) thoughtLine.settle();
          setTimeout(function() {
            thinkingBubble.remove();
            appendPemanduBubble("assistant", data.reply);
            if (data.rejected && pemanduErrBox) {
              pemanduErrBox.textContent = data.reply;
              pemanduErrBox.style.display = "block";
            }
          }, 300);
        } else {
          if (thoughtLine) thoughtLine.settle();
          setTimeout(function() {
            thinkingBubble.remove();
          }, 500);
          var errMsg = data.message || "Gagal menghubungi Pemandu.";
          if (pemanduErrBox) {
            pemanduErrBox.textContent = errMsg;
            pemanduErrBox.style.display = "block";
          }
        }
      } catch (err) {
        if (thoughtLine) thoughtLine.settle();
        setTimeout(function() {
          thinkingBubble.remove();
        }, 500);
        if (pemanduErrBox) {
          pemanduErrBox.textContent = "Terjadi gangguan jaringan saat menghubungi Pemandu AI.";
          pemanduErrBox.style.display = "block";
        }
      } finally {
        isPemanduSending = false;
        if (pemanduPromptBar) {
          pemanduPromptBar.setBusy(false);
        }
        if (pemanduSendBtn) {
          pemanduSendBtn.disabled = false;
        }
        if (pemanduInput) {
          pemanduInput.focus();
        }
      }
    }

    if (pemanduPromptBarEl) {
      pemanduPromptBarEl.addEventListener("kancil:send", function(ev) {
        if (ev.detail && ev.detail.text) {
          handlePemanduSend(ev.detail.text);
        }
      });
    }

    if (pemanduSendBtn) {
      pemanduSendBtn.addEventListener("click", function() {
        if (!pemanduPromptBar) handlePemanduSend();
      });
    }
    if (pemanduInput) {
      pemanduInput.addEventListener("keydown", function(e) {
        if (!pemanduPromptBar && e.key === "Enter" && (e.ctrlKey || e.metaKey)) {
          e.preventDefault();
          handlePemanduSend();
        }
      });
    }

    if (requestHintGuidanceBtn) {
      requestHintGuidanceBtn.addEventListener("click", async function() {
        if (highestUnlocked >= 3) return;
        var nextLvl = highestUnlocked + 1;
        requestHintGuidanceBtn.disabled = true;
        requestHintGuidanceBtn.textContent = "Membuka petunjuk...";

        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/hints/guidance", {
            method: "POST",
            headers: { "content-type": "application/json" },
            body: JSON.stringify({ level: nextLvl })
          });
          var data = await res.json();
          if (res.ok && data.ok) {
            highestUnlocked = nextLvl;
            updateHintGuidanceBtn();

            // Selaraskan kartu hint di antarmuka
            var textBox = document.getElementById("hint-text-box-" + nextLvl);
            if (textBox && data.hint && data.hint.text) {
              textBox.textContent = data.hint.text;
              textBox.style.display = "block";
            }
            var cardBtn = document.querySelector(".unlock-hint-btn[data-level='" + nextLvl + "']");
            if (cardBtn) {
              var badgeSpan = document.createElement("span");
              badgeSpan.className = "stamp-badge stamp-badge-warning";
              badgeSpan.textContent = "Sudah Dibuka";
              cardBtn.replaceWith(badgeSpan);
            }

            if (projectedBadge && typeof data.projectedScore === "number") {
              projectedBadge.textContent = "Skor maksimal saat ini: " + data.projectedScore + " / " + basePoints + " poin";
            }

            if (data.pemanduReply) {
              appendPemanduBubble("assistant", data.pemanduReply);
            }
          } else {
            if (pemanduErrBox) {
              pemanduErrBox.textContent = data.message || "Gagal meminta bimbingan petunjuk.";
              pemanduErrBox.style.display = "block";
            }
            updateHintGuidanceBtn();
          }
        } catch {
          if (pemanduErrBox) {
            pemanduErrBox.textContent = "Gangguan koneksi saat meminta petunjuk.";
            pemanduErrBox.style.display = "block";
          }
          updateHintGuidanceBtn();
        }
      });
    }

    // 5. Kirim Flag
    var flagForm = document.getElementById("submit-flag-form");
    var submitFlagBtn = document.getElementById("submit-flag-btn");
    var feedbackNotice = document.getElementById("flag-feedback-notice");
    var feedbackText = document.getElementById("flag-feedback-text");
    var scorePanel = document.getElementById("score-breakdown-panel");
    var scoreBase = document.getElementById("score-val-base");
    var scoreDhint = document.getElementById("score-val-dhint");
    var scoreAnalysis = document.getElementById("score-val-analysis");
    var scoreFinal = document.getElementById("score-val-final");

    if (flagForm) {
      flagForm.addEventListener("submit", async function(e) {
        e.preventDefault();
        if (feedbackNotice) feedbackNotice.style.display = "none";
        submitFlagBtn.disabled = true;
        submitFlagBtn.textContent = "Memeriksa flag...";

        try {
          var val = flagInput ? flagInput.value.trim() : "";
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/submit-flag", {
            method: "POST",
            headers: { "content-type": "application/json" },
            body: JSON.stringify({ flag: val })
          });
          var data = await res.json();

          if (!res.ok || !data.ok) {
            feedbackNotice.className = "notice-box notice-error";
            feedbackText.textContent = data.message || "Flag salah.";
            feedbackNotice.style.display = "block";
            return;
          }

          feedbackNotice.className = "notice-box notice-success";
          feedbackText.textContent = data.message;
          feedbackNotice.style.display = "block";

          if (data.score && scorePanel) {
            scoreBase.textContent = data.score.basePoints + " poin";
            var pct = Math.round(Number(data.score.hintDeductionRatio) * 100);
            scoreDhint.textContent = pct + "% (Tingkat " + data.score.highestHintLevel + ")";
            scoreAnalysis.textContent = data.score.codeAnalysisPoints + " poin";
            scoreFinal.textContent = data.score.finalScore + " poin";
            scorePanel.style.display = "block";

            var analysisPrereqNotice = document.getElementById("analysis-prerequisite-notice");
            if (analysisPrereqNotice) analysisPrereqNotice.style.display = "none";
            var codeAnalysisPanel = document.getElementById("code-analysis-panel");
            if (codeAnalysisPanel) codeAnalysisPanel.style.opacity = "1";
          }
        } catch (err) {
          feedbackNotice.className = "notice-box notice-error";
          feedbackText.textContent = "Tidak dapat menghubungi peladen verifikasi flag.";
          feedbackNotice.style.display = "block";
        } finally {
          submitFlagBtn.disabled = false;
          submitFlagBtn.textContent = "Kirim Flag";
        }
      });
    }

    // 6. Analisis Kode & Verifikasi Patch (Fase 5)
    var analysisFilesData = @json($challenge['analysisFiles'] ?? []);
    var fileSelector = document.getElementById("analysis-file-selector");
    var codeViewer = document.getElementById("analysis-code-viewer");
    var tabLineBtn = document.getElementById("tab-btn-line");
    var tabPatchBtn = document.getElementById("tab-btn-patch");
    var sectionLine = document.getElementById("section-path-line");
    var sectionPatch = document.getElementById("section-path-patch");
    var submitLineBtn = document.getElementById("submit-line-btn");
    var submitPatchBtn = document.getElementById("submit-patch-btn");
    var lineInput = document.getElementById("line-number-input");
    var explanationInput = document.getElementById("line-explanation-input");
    var patchDiffInput = document.getElementById("patch-diff-input");
    var resultBox = document.getElementById("analysis-result-box");
    var resultStatus = document.getElementById("analysis-result-status");
    var resultExploit = document.getElementById("analysis-result-exploit");
    var resultFunctional = document.getElementById("analysis-result-functional");
    var resultFeedback = document.getElementById("analysis-result-feedback");
    var patchStatusBadge = document.getElementById("patch-status-badge");

    if (fileSelector && codeViewer) {
      fileSelector.addEventListener("change", function() {
        var selectedPath = fileSelector.value;
        var matched = analysisFilesData.find(function(f) { return f.path === selectedPath; });
        if (matched && codeViewer) {
          codeViewer.textContent = matched.content || "// Berkas kosong";
        }
      });
    }

    if (tabLineBtn && tabPatchBtn && sectionLine && sectionPatch) {
      tabLineBtn.addEventListener("click", function() {
        tabLineBtn.style.borderColor = "var(--aksen)";
        tabLineBtn.style.fontWeight = "600";
        tabLineBtn.setAttribute("aria-selected", "true");
        tabPatchBtn.style.borderColor = "var(--garis)";
        tabPatchBtn.style.fontWeight = "normal";
        tabPatchBtn.setAttribute("aria-selected", "false");
        sectionLine.style.display = "block";
        sectionPatch.style.display = "none";
      });

      tabPatchBtn.addEventListener("click", function() {
        tabPatchBtn.style.borderColor = "var(--aksen)";
        tabPatchBtn.style.fontWeight = "600";
        tabPatchBtn.setAttribute("aria-selected", "true");
        tabLineBtn.style.borderColor = "var(--garis)";
        tabLineBtn.style.fontWeight = "normal";
        tabLineBtn.setAttribute("aria-selected", "false");
        sectionPatch.style.display = "block";
        sectionLine.style.display = "none";
      });
    }

    function renderAnalysisOutcome(data) {
      if (!resultBox) return;
      resultBox.style.display = "block";

      if (data.passed) {
        resultBox.className = "notice-box notice-success";
        if (resultStatus) resultStatus.textContent = "Status: LULUS (Terverifikasi)";
      } else {
        resultBox.className = "notice-box notice-error";
        var st = data.status === "rejected" ? "DITOLAK" : "GAGAL";
        if (resultStatus) resultStatus.textContent = "Status: " + st;
      }

      if (resultExploit) {
        var expPass = data.exploitTest ? data.exploitTest.passed : false;
        var expSum = data.exploitTest ? data.exploitTest.summary : (expPass ? "Serangan dicegah." : "Serangan tembus.");
        resultExploit.textContent = "Uji Eksploitasi: " + (expPass ? "LULUS" : "GAGAL") + " (" + expSum + ")";
      }

      if (resultFunctional) {
        var funcPass = data.functionalTest ? data.functionalTest.passed : false;
        var funcSum = data.functionalTest ? data.functionalTest.summary : (funcPass ? "Fungsi normal terjaga." : "Fungsi terganggu.");
        resultFunctional.textContent = "Uji Fungsional: " + (funcPass ? "LULUS" : "GAGAL") + " (" + funcSum + ")";
      }

      if (resultFeedback) {
        resultFeedback.textContent = data.feedback || "";
      }

      if (data.passed) {
        if (patchStatusBadge) {
          patchStatusBadge.className = "stamp-badge stamp-badge-success";
          patchStatusBadge.textContent = "Lulus (Lencana Penguasaan)";
          patchStatusBadge.style.display = "inline-block";
        }
        if (scoreAnalysis) {
          scoreAnalysis.textContent = (data.pointsAwarded || 0) + " poin";
        }
        if (scoreFinal && data.finalScore !== undefined) {
          scoreFinal.textContent = data.finalScore + " poin";
        }
        if (scorePanel) {
          scorePanel.style.display = "block";
        }
      }
    }

    if (submitLineBtn) {
      submitLineBtn.addEventListener("click", async function() {
        var lineVal = Number(lineInput ? lineInput.value : 0);
        var expVal = explanationInput ? explanationInput.value.trim() : "";
        var targetPath = fileSelector ? fileSelector.value : (analysisFilesData[0] ? analysisFilesData[0].path : "");

        submitLineBtn.disabled = true;
        submitLineBtn.textContent = "Memverifikasi...";

        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/analysis/submit", {
            method: "POST",
            headers: { "content-type": "application/json" },
            body: JSON.stringify({
              submission_type: "line_explanation",
              target_file: targetPath,
              vulnerable_line: lineVal,
              explanation: expVal
            })
          });
          var data = await res.json();
          renderAnalysisOutcome(data);
        } catch {
          renderAnalysisOutcome({
            passed: false,
            status: "rejected",
            exploitTest: { passed: false, summary: "Koneksi terputus" },
            functionalTest: { passed: false, summary: "Koneksi terputus" },
            feedback: "Gagal menghubungi peladen verifikasi analisis kode."
          });
        } finally {
          submitLineBtn.disabled = false;
          submitLineBtn.textContent = "Kirim Analisis Baris";
        }
      });
    }

    if (submitPatchBtn) {
      submitPatchBtn.addEventListener("click", async function() {
        var diffVal = patchDiffInput ? patchDiffInput.value : "";
        var targetPath = fileSelector ? fileSelector.value : (analysisFilesData[0] ? analysisFilesData[0].path : "");

        submitPatchBtn.disabled = true;
        submitPatchBtn.textContent = "Memverifikasi patch...";

        var patchLoaderBox = document.getElementById("patch-verifying-loader-box");
        var patchLoaderEl = document.getElementById("patch-lattice-loader");
        var patchLoader = patchLoaderEl && window.KancilLatticeLoader
          ? (patchLoaderEl._latticeLoader || new window.KancilLatticeLoader(patchLoaderEl))
          : null;
        if (patchLoaderBox) patchLoaderBox.style.display = "block";
        if (patchLoader) patchLoader.setStatus("working");
        if (resultBox) resultBox.style.display = "none";

        try {
          var res = await fetch("/api/challenges/" + encodeURIComponent(challengeId) + "/analysis/submit", {
            method: "POST",
            headers: { "content-type": "application/json" },
            body: JSON.stringify({
              submission_type: "patch",
              target_file: targetPath,
              patch_diff: diffVal
            })
          });
          var data = await res.json();
          if (patchLoader) {
            patchLoader.setStatus(data && data.passed ? "done" : "error");
            setTimeout(function() {
              if (patchLoaderBox) patchLoaderBox.style.display = "none";
              renderAnalysisOutcome(data);
            }, 350);
          } else {
            renderAnalysisOutcome(data);
          }
        } catch {
          if (patchLoader) {
            patchLoader.setStatus("error");
            setTimeout(function() {
              if (patchLoaderBox) patchLoaderBox.style.display = "none";
              renderAnalysisOutcome({
                passed: false,
                status: "rejected",
                exploitTest: { passed: false, summary: "Koneksi terputus" },
                functionalTest: { passed: false, summary: "Koneksi terputus" },
                feedback: "Gagal menghubungi peladen verifikasi patch."
              });
            }, 350);
          } else {
            renderAnalysisOutcome({
              passed: false,
              status: "rejected",
              exploitTest: { passed: false, summary: "Koneksi terputus" },
              functionalTest: { passed: false, summary: "Koneksi terputus" },
              feedback: "Gagal menghubungi peladen verifikasi patch."
            });
          }
        } finally {
          submitPatchBtn.disabled = false;
          submitPatchBtn.textContent = "Kirim Patch Perbaikan";
        }
      });
    }
  })();
</script>
@endpush

