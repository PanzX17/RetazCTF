@extends('layouts.base')

@section('title', 'Beranda Mahasiswa - '.config('identitas.nama'))

@section('body')
@php
  $solvedCount = 0;
  $totalScore = 0;
  $masteryCount = 0;
  $nextChallenge = null;

  foreach ($challenges as $c) {
    if (!empty($c['solved'])) {
      $solvedCount++;
      $totalScore += (int) ($c['finalScore'] ?? 0);
      if (!empty($c['masteryBadge'])) {
        $masteryCount++;
      }
    } elseif ($nextChallenge === null) {
      $nextChallenge = $c;
    }
  }

  $totalChallenges = count($challenges);
  $percentComplete = $totalChallenges > 0 ? round(($solvedCount / $totalChallenges) * 100) : 0;

  ob_start();
@endphp

<div class="page-header" style="margin-bottom: 24px;">
  <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
    <div>
      <h1 class="heading-xl">Beranda Mahasiswa</h1>
      <p class="page-subtitle">
        Pusat aktivitas pembelajaran keamanan siber, kurikulum terstruktur, dan analisis ancaman siber terkini.
      </p>
    </div>
    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
      <button
        type="button"
        class="btn-secondary btn-sm"
        onclick="window.openReflectiveProfileModal('reflective-profile-modal')"
        style="display: inline-flex; align-items: center; gap: 6px; font-weight: 500;"
        title="Buka Kartu Profil Reflektif 3D"
      >
        <span style="width: 8px; height: 8px; border-radius: 50%; background: var(--lumut);"></span>
        <span>Kartu Identitas Siber</span>
      </button>
      <span class="stamp-badge font-mono" style="font-size: 13px;">
        Tingkat: {{ $overview['skillLevel'] ?? 'Pemula' }}
      </span>
      <span class="stamp-badge font-mono" style="font-size: 13px; color: var(--aksen); border-color: var(--aksen);">
        {{ $totalScore }} Poin
      </span>
    </div>
  </div>
</div>

<div style="display: flex; flex-direction: column; gap: 32px;">
  <!-- 0. Notifikasi Bilik Praktikum Aktif (Jika Ada) -->
  @if (!empty($activeInstance))
    <section class="panel" style="background: rgba(46, 125, 50, 0.08); border: 1px solid var(--lumut); border-left: 6px solid var(--lumut); padding: 18px 22px;">
      <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 14px;">
          <span style="width: 12px; height: 12px; border-radius: 50%; background: var(--lumut); box-shadow: 0 0 8px var(--lumut); display: inline-block;"></span>
          <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
              <strong style="font-size: 15px; color: var(--tinta);">Bilik Praktikum Sedang Aktif</strong>
              <span class="stamp-badge font-mono" style="color: var(--lumut); border-color: var(--lumut); font-size: 11px;">BERJALAN</span>
              <span class="font-mono text-xs text-muted">ID: {{ $activeInstance->challenge_id }}</span>
            </div>
            <div class="text-xs text-muted" style="margin-top: 3px;">
              Alamat lab: <code class="font-mono" style="color: var(--tinta);">{{ $activeInstance->fake_address }}</code> | Kedaluwarsa: <span class="font-mono">{{ $activeInstance->expires_at }}</span>
            </div>
          </div>
        </div>
        <div style="display: flex; gap: 10px; align-items: center;">
          <a href="/tantangan/{{ $activeInstance->challenge_id }}/lanjut" class="btn-primary btn-sm" style="background: var(--lumut); border-color: var(--lumut);">
            Masuk ke Bilik Praktikum &rarr;
          </a>
          <a href="/bilik" class="btn-secondary btn-sm">
            Kerangka Layar Terbagi
          </a>
        </div>
      </div>
    </section>
  @endif

  <!-- Widget Gabung Kelas Praktikum ala PIN Kahoot -->
  <section class="panel" style="background: linear-gradient(135deg, rgba(168, 240, 220, 0.05) 0%, rgba(16, 185, 129, 0.05) 100%); border: 1px solid var(--garis); padding: 20px 24px; border-radius: 8px;">
    <div style="display: flex; justify-content: space-between; align-items: center; gap: 20px; flex-wrap: wrap;">
      <div style="max-width: 580px;">
        <div style="display: inline-flex; align-items: center; gap: 6px; padding: 2px 8px; background: rgba(168, 240, 220, 0.1); border: 1px solid rgba(168, 240, 220, 0.25); border-radius: 4px; margin-bottom: 8px;">
          <span style="font-family: var(--font-mono); font-size: 11px; font-weight: 700; color: var(--aksen); letter-spacing: 0.5px;">GABUNG RUANG KELAS PRAKTIKUM</span>
        </div>
        <h3 class="heading-md" style="margin: 0 0 6px; font-size: 18px;">
          Punya Token Kelas dari Dosen atau Guru?
        </h3>
        <p class="text-sm text-muted" style="margin: 0; line-height: 1.5;">
          Masukkan kode token kelas (contoh: <code class="font-mono" style="color: var(--aksen);">KCL-CYBER2026</code>) untuk membuka kurikulum praktikum kelas dan terdaftar di papan peringkat.
        </p>
      </div>

      <form id="widget-join-class-form" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
        <input
          type="text"
          id="widget-join-token-input"
          placeholder="KCL-CYBER2026"
          required
          minlength="8"
          maxlength="64"
          style="padding: 10px 14px; font-family: var(--font-mono); font-size: 14.5px; font-weight: 600; text-transform: uppercase; background: var(--latar); border: 1px solid var(--garis); border-radius: 6px; color: var(--tinta); width: 190px; letter-spacing: 0.8px;"
        />
        <button
          type="submit"
          id="widget-join-token-submit"
          class="btn-primary"
          style="padding: 10px 18px; font-size: 14px; white-space: nowrap;"
        >
          <span>Gabung Kelas</span>
        </button>
      </form>
    </div>
    <div id="widget-join-msg" style="display: none; margin-top: 14px; padding: 10px 14px; border-radius: 6px; font-size: 13.5px;"></div>
  </section>

  <!-- 1. Banner "Siap Naik Tingkat?" (Inspirasi TryHackMe "Ready to level up?") -->
  <section class="panel" style="background: linear-gradient(135deg, var(--latar-kartu) 0%, var(--latar-elevasi) 100%); border: 1px solid var(--garis); border-left: 6px solid var(--aksen); padding: 24px; position: relative;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; flex-wrap: wrap;">
      <div style="max-width: 680px; display: flex; flex-direction: column; gap: 12px;">
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
          <span class="stamp-badge" style="background: var(--latar); font-weight: 600;">
            Kurikulum Praktikum Aktif
          </span>
          <span class="stamp-badge font-mono">
            {{ $solvedCount }}/{{ $totalChallenges }} Tantangan Selesai ({{ $percentComplete }}%)
          </span>
          @if ($masteryCount > 0)
            <span class="stamp-badge" style="color: var(--kunyit); border-color: var(--kunyit);">
              {{ $masteryCount }} Lencana Penguasaan
            </span>
          @endif
        </div>

        <h2 class="heading-lg" style="margin: 0; font-size: clamp(20px, 3vw, 26px);">
          Siap Naik Tingkat Praktikum Keamanan Siber?
        </h2>

        <p class="text-body" style="margin: 0; color: var(--tinta-2); line-height: 1.5;">
          Praktikkan eksploitasi di bilik kontainer mandiri terisolasi (gVisor). Mintalah bimbingan petunjuk bertingkat dari Pemandu AI tanpa pembocoran solusi, lalu perbaiki kode sumber rentan untuk meraih skor penuh dan lencana penguasaan.
        </p>

        <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap; margin-top: 6px;">
          @if ($nextChallenge !== null)
            <a href="/tantangan/{{ $nextChallenge['id'] }}/lanjut" class="btn-primary" data-testid="continue-learning-btn">
              Lanjutkan Praktikum: {{ $nextChallenge['title'] }} &rarr;
            </a>
          @endif

          <a href="/tantangan" class="btn-secondary" data-testid="open-challenges-catalog-link">
            Buka Katalog Tantangan &rarr;
          </a>

          <a href="/placement-quiz" class="btn-secondary" data-testid="open-placement-quiz-link">
            Ikuti Placement Quiz
          </a>

          <a href="/progres" class="btn-secondary">
            Lihat Progres Pribadi
          </a>

          <a href="/bilik" class="btn-secondary" data-testid="open-split-workspace-link">
            Buka Kerangka Layar Terbagi
          </a>
        </div>
      </div>

      <!-- Kartu Ringkasan Cepat di Sisi Kanan Banner -->
      <div style="min-width: 200px; display: flex; flex-direction: column; gap: 8px; background: var(--latar); padding: 16px; border: 1px solid var(--garis); border-radius: var(--radius-sm);">
        <div class="text-xs text-muted" style="text-transform: uppercase; font-weight: 600;">Statistik Ringkas</div>
        <div style="display: flex; justify-content: space-between; align-items: baseline;">
          <span class="text-sm">Total Skor:</span>
          <strong class="font-mono text-base" style="color: var(--aksen);">{{ $totalScore }}</strong>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: baseline;">
          <span class="text-sm">Tantangan:</span>
          <strong class="font-mono text-base">{{ $solvedCount }}/{{ $totalChallenges }}</strong>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: baseline;">
          <span class="text-sm">Lencana:</span>
          <strong class="font-mono text-base">{{ $masteryCount }}</strong>
        </div>
        <div style="display: flex; justify-content: space-between; align-items: baseline;">
          <span class="text-sm">Tingkat:</span>
          <strong class="text-sm">{{ $overview['skillLevel'] ?? 'Pemula' }}</strong>
        </div>
      </div>
    </div>
  </section>

  <!-- 2. Jalur Pembelajaran Saya (Inspirasi TryHackMe "My Learning" track) -->
  <section aria-labelledby="learning-tracks-heading">
    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 16px; gap: 12px; flex-wrap: wrap;">
      <div>
        <h2 id="learning-tracks-heading" class="heading-lg" style="margin: 0;">Jalur Pembelajaran Saya</h2>
        <p class="text-sm text-muted" style="margin: 4px 0 0;">
          Modul kurikulum berjenjang dari observasi dasar hingga remedi kerentanan web.
        </p>
      </div>
      <a href="/tantangan" class="btn-secondary btn-sm" data-testid="view-all-challenges-btn">
        Lihat Semua Tantangan &rarr;
      </a>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap: 16px;">
      <!-- Modul 0: Observasi Web & Fondasi -->
      <div class="panel" style="display: flex; flex-direction: column; gap: 12px; border-top: 3px solid var(--tinta);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
          <div>
            <span class="stamp-badge" style="margin-bottom: 4px;">Modul 0</span>
            <h3 class="heading-md" style="margin: 0;">Observasi Web &amp; HTTP</h3>
          </div>
          <span class="stamp-badge font-mono">Tingkat 0</span>
        </div>
        <p class="text-sm text-muted" style="margin: 0; line-height: 1.5;">
          Melatih pemahaman request/response, inspeksi header HTTP, dan pengamatan pola komunikasi klien-peladen.
        </p>
        <div style="margin-top: auto; padding-top: 12px; border-top: 1px solid var(--garis); display: flex; justify-content: space-between; align-items: center;">
          <span class="text-xs font-mono text-muted">00-pengenalan-http</span>
          <a href="/tantangan/00-pengenalan-http/lanjut" class="btn-secondary btn-sm">Mulai Modul &rarr;</a>
        </div>
      </div>

      <!-- Modul 1: Kontrol Akses & Kesalahan Konfigurasi -->
      <div class="panel" style="display: flex; flex-direction: column; gap: 12px; border-top: 3px solid var(--kunyit);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
          <div>
            <span class="stamp-badge" style="margin-bottom: 4px;">Modul 1</span>
            <h3 class="heading-md" style="margin: 0;">Kontrol Akses &amp; Konfigurasi</h3>
          </div>
          <span class="stamp-badge font-mono">Tingkat 1</span>
        </div>
        <p class="text-sm text-muted" style="margin: 0; line-height: 1.5;">
          Menganalisis berkas cadangan server yang terlupa (.bak) dan membongkar kelemahan Insecure Direct Object References (IDOR).
        </p>
        <div style="margin-top: auto; padding-top: 12px; border-top: 1px solid var(--garis); display: flex; justify-content: space-between; align-items: center;">
          <span class="text-xs font-mono text-muted">2 Tantangan</span>
          <a href="/tantangan/03-dokumen-idor/lanjut" class="btn-secondary btn-sm">Buka Modul &rarr;</a>
        </div>
      </div>

      <!-- Modul 2: Injeksi & Kriptografi Aplikasi Web -->
      <div class="panel" style="display: flex; flex-direction: column; gap: 12px; border-top: 3px solid var(--aksen);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
          <div>
            <span class="stamp-badge" style="margin-bottom: 4px;">Modul 2</span>
            <h3 class="heading-md" style="margin: 0;">Injeksi &amp; Kriptografi</h3>
          </div>
          <span class="stamp-badge font-mono">Tingkat 2</span>
        </div>
        <p class="text-sm text-muted" style="margin: 0; line-height: 1.5;">
          Eksploitasi dan remedi celah Reflected XSS, bypass otentikasi SQL Injection, dan perbaikan hash sandi lemah.
        </p>
        <div style="margin-top: auto; padding-top: 12px; border-top: 1px solid var(--garis); display: flex; justify-content: space-between; align-items: center;">
          <span class="text-xs font-mono text-muted">3 Tantangan</span>
          <a href="/tantangan/04-masuk-tanpa-sandi-sqli/lanjut" class="btn-secondary btn-sm">Buka Modul &rarr;</a>
        </div>
      </div>
    </div>
  </section>

  <!-- 3. Buletin Intelijen Ancaman & Berita Serangan Siber Terkini (TryHackMe Feed) -->
  <section id="berita-siber" aria-labelledby="threat-feed-heading">
    <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 16px; gap: 12px; flex-wrap: wrap;">
      <div>
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
          <span style="display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: var(--lumut);"></span>
          <span class="text-xs font-mono" style="color: var(--lumut); text-transform: uppercase; font-weight: 600;">Feed Intelijen Aktif</span>
        </div>
        <h2 id="threat-feed-heading" class="heading-lg" style="margin: 0;">Buletin Ancaman Siber &amp; Kerentanan Terkini</h2>
        <p class="text-sm text-muted" style="margin: 4px 0 0;">
          Laporan kerentanan dunia nyata dan insiden siber terkini untuk dipelajari di laboratorium {{ config('identitas.nama') }}.
        </p>
      </div>

      <button id="refresh-threats-btn" class="btn-secondary btn-sm" type="button" style="display: flex; align-items: center; gap: 6px;">
        <svg id="refresh-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/>
        </svg>
        <span>Segarkan Buletin</span>
      </button>
    </div>

    <div id="threat-feed-container" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px;">
      @if (!empty($threats))
        @foreach (array_slice($threats, 0, 3) as $item)
          <article class="panel" style="display: flex; flex-direction: column; justify-content: space-between; gap: 12px; border-left: 4px solid {{ $item['severity'] === 'Kritis' ? 'var(--aksen)' : ($item['severity'] === 'Tinggi' ? 'var(--kunyit)' : 'var(--garis)') }};">
            <div style="display: flex; flex-direction: column; gap: 8px;">
              <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; flex-wrap: wrap;">
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                  <span class="stamp-badge" style="font-weight: 600; {{ $item['severity'] === 'Kritis' ? 'color: var(--aksen); border-color: var(--aksen)' : '' }}">
                    Keparahan: {{ $item['severity'] }}
                  </span>
                  <span class="stamp-badge font-mono" style="font-size: 11px;">{{ $item['owasp_category'] }}</span>
                  @if (!empty($item['cve_id']))
                    <span class="stamp-badge font-mono" style="font-size: 11px; background: var(--latar-elevasi);">{{ $item['cve_id'] }}</span>
                  @endif
                </div>
                <span class="text-xs text-muted font-mono">{{ $item['published_at'] }}</span>
              </div>

              <h3 class="heading-md" style="margin: 0; font-size: 17px; line-height: 1.35;">
                {{ $item['title'] }}
              </h3>

              <p class="text-sm" style="margin: 0; color: var(--tinta-2); line-height: 1.5;">
                {{ $item['summary'] }}
              </p>

              <div style="padding: 10px 12px; background: var(--latar); border: 1px solid var(--garis); border-radius: var(--radius-sm); font-size: 12px; display: flex; flex-direction: column; gap: 6px;">
                <div><strong>Dampak:</strong> {{ $item['impact'] }}</div>
                <div><strong>Mitigasi:</strong> {{ $item['mitigation'] }}</div>
              </div>
            </div>

            @if (!empty($item['related_challenge_id']))
              <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 10px; border-top: 1px solid var(--garis); margin-top: 4px;">
                <span class="text-xs text-muted font-mono">{{ $item['source'] }}</span>
                <a href="/tantangan/{{ $item['related_challenge_id'] }}/lanjut" class="btn-secondary btn-sm" style="font-size: 12px;">
                  Praktikkan Remediasi &rarr;
                </a>
              </div>
            @else
              <div style="display: flex; justify-content: flex-start; padding-top: 8px; border-top: 1px solid var(--garis);">
                <span class="text-xs text-muted font-mono">{{ $item['source'] }}</span>
              </div>
            @endif
          </article>
        @endforeach
      @endif
    </div>
  </section>

  <!-- 4. Kompatibilitas E2E & Sesi Praktikum -->
  <section class="section-block" aria-labelledby="challenges-heading" style="display: none;">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; gap: 12px; flex-wrap: wrap;">
      <h2 id="challenges-heading" class="heading-lg">Tantangan Praktikum</h2>
      <span class="stamp-badge">Tingkat Saat Ini: {{ $overview['skillLevel'] }}</span>
    </div>

    <div class="empty-state" data-testid="empty-challenges-state">
      <h3 class="empty-state-title">
        Belum ada tantangan di tingkat ini.
      </h3>
      <p class="empty-state-body">
        Katalog tantangan (Tingkat Pemula hingga Ahli) akan tersedia setelah dosen pengampu
        membuka sesi praktikum pada Fase 2. Anda sudah dapat meninjau kerangka ruang kerja
        layar terbagi sekarang.
      </p>
    </div>
  </section>

  <!-- 5. Pengumuman Kelas -->
  <section class="section-block" aria-labelledby="announcements-heading">
    <h2 id="announcements-heading" class="heading-lg" style="margin-bottom: 12px">
      Pengumuman Kelas
    </h2>
    <div class="empty-state" data-testid="empty-announcements-state">
      <h3 class="empty-state-title">
        Belum ada pengumuman di kelas ini.
      </h3>
      <p class="empty-state-body">
        Informasi jadwal praktikum dan instruksi dari dosen pengampu akan muncul di bagian ini.
      </p>
    </div>
  </section>

  <!-- 6. Keanggotaan Kelas -->
  <section class="section-block" aria-labelledby="classes-heading">
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; gap: 12px; flex-wrap: wrap;">
      <h2 id="classes-heading" class="heading-lg">
        Keanggotaan Kelas ({{ count($overview['enrollments']) }})
      </h2>
      <a href="/daftar" class="btn-secondary btn-sm">
        Gabung Kelas Lain dengan Token
      </a>
    </div>

    @if (count($overview['enrollments']) === 0)
      <div class="empty-state">
        <h3 class="empty-state-title">Anda belum terdaftar di kelas mana pun.</h3>
        <p class="empty-state-body">
          Gunakan token kelas yang dibagikan oleh dosen pengampu untuk bergabung ke kelas praktikum.
        </p>
      </div>
    @else
      <div style="display: flex; flex-direction: column; gap: 12px">
        @foreach ($overview['enrollments'] as $item)
          <div
            class="panel"
            style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;"
            data-testid="enrolled-class-card"
          >
            <div>
              <div class="heading-md">{{ $item['className'] }}</div>
              <div class="text-sm text-muted" style="margin-top: 4px">
                Dosen Pengampu: {{ $item['lecturerName'] }}
              </div>
            </div>
            <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 6px">
              <span class="stamp-badge">{{ $item['period'] }}</span>
              <span class="text-xs text-muted font-mono">
                Terdaftar {{ \Carbon\CarbonImmutable::parse($item['joinedAt'])->locale('id')->translatedFormat('d M Y') }}
              </span>
            </div>
          </div>
        @endforeach
      </div>
    @endif
  </section>

  <!-- 7. Status Kesepakatan & Privasi -->
  <section class="section-block" aria-labelledby="consent-status-heading">
    <h2 id="consent-status-heading" class="heading-lg" style="margin-bottom: 12px">
      Status Kesepakatan &amp; Privasi
    </h2>
    <div class="panel" style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
      <div>
        <div class="text-body" style="font-weight: 500">
          Aturan Main: Disetujui
        </div>
        <div class="text-sm text-muted" style="margin-top: 2px">
          Partisipasi Riset Akademik:
          {{ $overview['researchConsent'] ? 'Bersedia (Data Teranonimkan)' : 'Tidak Disertakan dalam Riset' }}
        </div>
      </div>
      <a href="/aturan-main" class="btn-secondary btn-sm">
        Ubah Pilihan Riset
      </a>
    </div>
  </section>
</div>

@push('scripts')
<script>
  (function() {
    var refreshBtn = document.getElementById("refresh-threats-btn");
    var refreshIcon = document.getElementById("refresh-icon");
    var container = document.getElementById("threat-feed-container");

    if (refreshBtn && container) {
      refreshBtn.addEventListener("click", async function() {
        refreshBtn.disabled = true;
        if (refreshIcon) refreshIcon.classList.add("spin-anim");

        try {
          var res = await fetch("/api/threat-intelligence");
          var data = await res.json();
          if (data && data.ok && Array.isArray(data.items)) {
            renderThreatItems(data.items.slice(0, 3));
          }
        } catch (e) {
          console.warn("Gagal menyegarkan buletin intelijen ancaman:", e);
        } finally {
          refreshBtn.disabled = false;
          if (refreshIcon) refreshIcon.classList.remove("spin-anim");
        }
      });
    }

    function renderThreatItems(items) {
      container.innerHTML = "";
      items.forEach(function(item) {
        var article = document.createElement("article");
        article.className = "panel";
        article.style.display = "flex";
        article.style.flexDirection = "column";
        article.style.gap = "10px";
        article.style.borderLeft = "4px solid " + (item.severity === "Kritis" ? "var(--aksen)" : (item.severity === "Tinggi" ? "var(--kunyit)" : "var(--garis)"));

        var header = document.createElement("div");
        header.style.display = "flex";
        header.style.justifyContent = "space-between";
        header.style.alignItems = "flex-start";
        header.style.gap = "12px";
        header.style.flexWrap = "wrap";

        header.innerHTML =
          '<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">' +
            '<span class="stamp-badge" style="font-weight: 600; ' + (item.severity === "Kritis" ? "color: var(--aksen); border-color: var(--aksen);" : "") + '">Keparahan: ' + escapeHtml(item.severity) + '</span>' +
            '<span class="stamp-badge font-mono">' + escapeHtml(item.owasp_category) + '</span>' +
            (item.cve_id ? '<span class="stamp-badge font-mono" style="background: var(--latar-elevasi);">' + escapeHtml(item.cve_id) + '</span>' : '') +
          '</div>' +
          '<span class="text-xs text-muted font-mono">' + escapeHtml(item.published_at) + ' · ' + escapeHtml(item.source) + '</span>';

        var title = document.createElement("h3");
        title.className = "heading-md";
        title.style.margin = "0";
        title.textContent = item.title;

        var summary = document.createElement("p");
        summary.className = "text-body";
        summary.style.margin = "0";
        summary.style.color = "var(--tinta-2)";
        summary.textContent = item.summary;

        var impactBox = document.createElement("div");
        impactBox.style.padding = "10px 14px";
        impactBox.style.background = "var(--latar)";
        impactBox.style.border = "1px solid var(--garis)";
        impactBox.style.borderRadius = "var(--radius-sm)";
        impactBox.style.fontSize = "13px";
        impactBox.style.display = "flex";
        impactBox.style.flexDirection = "column";
        impactBox.style.gap = "6px";
        impactBox.innerHTML =
          '<div><strong>Dampak Serangan:</strong> ' + escapeHtml(item.impact) + '</div>' +
          '<div><strong>Rekomendasi Mitigasi:</strong> ' + escapeHtml(item.mitigation) + '</div>';

        article.appendChild(header);
        article.appendChild(title);
        article.appendChild(summary);
        article.appendChild(impactBox);

        if (item.related_challenge_id) {
          var btnDiv = document.createElement("div");
          btnDiv.style.display = "flex";
          btnDiv.style.justifyContent = "flex-end";
          btnDiv.style.marginTop = "4px";
          btnDiv.innerHTML = '<a href="/tantangan/' + escapeHtml(item.related_challenge_id) + '/lanjut" class="btn-secondary btn-sm" style="font-size: 13px;">Praktikkan Remediasi Tantangan Ini &rarr;</a>';
          article.appendChild(btnDiv);
        }

        container.appendChild(article);
      });
    }

    function escapeHtml(str) {
      if (!str) return "";
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    }

    // Join Class via Kahoot-style PIN Token
    var joinForm = document.getElementById('widget-join-class-form');
    if (joinForm) {
      var tokenInput = document.getElementById('widget-join-token-input');
      var joinBtn = document.getElementById('widget-join-token-submit');
      var msgBox = document.getElementById('widget-join-msg');

      joinForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        var token = tokenInput ? tokenInput.value.trim() : '';
        if (!token) return;

        joinBtn.disabled = true;
        joinBtn.innerHTML = '<span>Memeriksa...</span>';
        msgBox.style.display = 'none';

        try {
          var res = await fetch('/api/classes/join-by-token', {
            method: 'POST',
            headers: {
              'content-type': 'application/json',
              'x-requested-with': 'XMLHttpRequest'
            },
            body: JSON.stringify({ joinToken: token })
          });
          var data = await res.json();
          if (!res.ok || !data.ok) {
            msgBox.className = 'notice-box notice-error';
            msgBox.textContent = data.message || 'Token tidak valid atau telah kedaluwarsa.';
            msgBox.style.display = 'block';
            return;
          }

          msgBox.className = 'notice-box notice-success';
          msgBox.textContent = data.message + ' Kelas: ' + (data.className || '') + ' (' + (data.lecturerName || '') + '). Memuat ulang halaman...';
          msgBox.style.display = 'block';
          setTimeout(function() {
            window.location.reload();
          }, 1200);
        } catch (err) {
          msgBox.className = 'notice-box notice-error';
          msgBox.textContent = 'Gagal menghubungi peladen. Silakan coba kembali.';
          msgBox.style.display = 'block';
        } finally {
          joinBtn.disabled = false;
          joinBtn.innerHTML = '<span>Gabung Kelas</span>';
        }
      });
    }
  })();
</script>
@endpush

@php
  $slotContent = ob_get_clean();
@endphp

@include('partials.app-shell', [
  'user' => $user,
  'currentPath' => 'beranda',
  'slotContent' => $slotContent,
])
@endsection
