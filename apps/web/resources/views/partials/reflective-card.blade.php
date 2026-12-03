@php
  $cardUser = $user ?? null;
  $cardName = $name ?? ($cardUser['fullName'] ?? 'Pengguna '.config('identitas.nama'));
  $cardRole = $role ?? (
    isset($cardUser['role'])
      ? ($cardUser['role'] === 'admin'
          ? 'Administrator SOC'
          : ($cardUser['role'] === 'dosen'
              ? 'Dosen & Mentor'
              : 'Mahasiswa Praktikum' . (!empty($cardUser['skillLevel']) ? ' (' . $cardUser['skillLevel'] . ')' : '')))
      : 'Pengguna Terverifikasi'
  );
  $cardBadge = $badge ?? 'Identitas Terverifikasi';
  $cardStatus = $status ?? 'Aktif';
  $cardStatusColor = $statusColor ?? '#22c55e';
  $cardIdLabel = $idLabel ?? 'ID SIBER / SAMARAN';
  $cardIdValue = $idValue ?? ($cardUser['researchPseudonym'] ?? ('KCL-' . substr(md5($cardUser['email'] ?? $cardName), 0, 10)));
  $cardTheme = $theme ?? 'dark';
  $cardWidth = $width ?? '300px';
  $cardHeight = $height ?? '420px';
  $cardRadius = (int) ($radius ?? 20);
  $cardTint = $tint ?? '#ffffff';
  $cardMetalness = (float) ($metalness ?? 1.0);
  $cardRoughness = (float) ($roughness ?? 0.3);
  $cardBlurStrength = (float) ($blurStrength ?? 6.0);
  $cardGlare = (float) ($glare ?? 0.5);
  $cardShine = (float) ($shine ?? 1.0);
  $cardEnableTilt = !isset($enableTilt) || !empty($enableTilt);
  $cardTiltStrength = (float) ($tiltStrength ?? 12.0);
  $cardId = $id ?? ('rc-' . bin2hex(random_bytes(4)));
  $initial = mb_strtoupper(mb_substr(trim($cardName), 0, 1));
@endphp

<div
  id="{{ $cardId }}"
  class="reflective-card {{ $className ?? '' }}"
  data-reflective-card
  data-theme="{{ $cardTheme }}"
  data-tint="{{ $cardTint }}"
  data-metalness="{{ $cardMetalness }}"
  data-roughness="{{ $cardRoughness }}"
  data-blur-strength="{{ $cardBlurStrength }}"
  data-glare="{{ $cardGlare }}"
  data-shine="{{ $cardShine }}"
  data-enable-tilt="{{ $cardEnableTilt ? 'true' : 'false' }}"
  data-tilt-strength="{{ $cardTiltStrength }}"
  data-radius="{{ $cardRadius }}"
  style="--rc-width: {{ is_numeric($cardWidth) ? $cardWidth . 'px' : $cardWidth }}; --rc-height: {{ is_numeric($cardHeight) ? $cardHeight . 'px' : $cardHeight }}; --rc-radius: {{ $cardRadius }}px; --rc-status: {{ $cardStatusColor }}; {{ $style ?? '' }}"
>
  <div class="reflective-card__body">
    <canvas class="reflective-card__canvas" aria-hidden="true"></canvas>

    <div class="reflective-card__content">
      <!-- Header Badge & Status -->
      <div class="reflective-card__header">
        @if ($cardBadge)
          <span class="reflective-card__badge">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
              <path d="m9 12 2 2 4-4"/>
            </svg>
            <span>{{ $cardBadge }}</span>
          </span>
        @endif

        @if ($cardStatus)
          <span class="reflective-card__status">
            <span class="reflective-card__dot"></span>
            <span>{{ $cardStatus }}</span>
          </span>
        @endif
      </div>

      <!-- Avatar Visual -->
      <div class="reflective-card__avatar-preview">
        <div class="reflective-card__avatar-circle">
          <span>{{ $initial }}</span>
        </div>
      </div>

      <!-- Identity Details -->
      <div class="reflective-card__identity">
        <h3 class="reflective-card__name">{{ $cardName }}</h3>
        <p class="reflective-card__role">{{ $cardRole }}</p>
      </div>

      <!-- Footer ID & Interactive Sensor Tile -->
      <div class="reflective-card__footer">
        <div class="reflective-card__id">
          <span class="reflective-card__label">{{ $cardIdLabel }}</span>
          <span class="reflective-card__value font-mono">{{ $cardIdValue }}</span>
        </div>

        <button
          type="button"
          class="reflective-card__tile"
          title="Ketuk untuk sensor cermin kamera (webcam reflection)"
          aria-label="Cermin Kamera"
        >
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 10a2 2 0 0 0-2 2c0 1.02.69 2 2 2s2-.98 2-2a2 2 0 0 0-2-2Z"/>
            <path d="M2 12a10 10 0 0 1 18-6"/>
            <path d="M22 12a10 10 0 0 1-18 6"/>
            <path d="M12 2a10 10 0 0 1 10 10"/>
            <path d="M12 22a10 10 0 0 1-10-10"/>
          </svg>
        </button>
      </div>
    </div>

    <span class="reflective-card__rim"></span>
  </div>
</div>

