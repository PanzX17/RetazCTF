@php
  $lineId = $id ?? ('thought-line-' . uniqid());
  $workingLabel = $label ?? 'Pemandu menganalisis...';
  $settledLabel = $doneLabel ?? 'Menalar selama';
  $hasTimer = $showTimer ?? true;
  $isCollapsible = $collapsible ?? true;
  $glyphType = $glyph ?? 'sparkle';
  $defaultSteps = [
    'Membaca pertanyaan & konteks sasaran',
    'Memeriksa kepatuhan etika & batas dual-use',
    'Menyusun bimbingan sokratik bertingkat'
  ];
  $stepItems = $steps ?? $defaultSteps;
@endphp

<div
  id="{{ $lineId }}"
  class="thought-line"
  data-kancil-thought-line
  data-working
  data-open="true"
  role="region"
  aria-label="Proses penalaran bimbingan AI"
>
  <button
    type="button"
    class="thought-line__head"
    {{ $isCollapsible ? 'data-toggle="true"' : '' }}
    aria-expanded="true"
  >
    <!-- Glyph: Sparkle or Dot -->
    <span class="thought-line__glyph" aria-hidden="true">
      @if ($glyphType === 'sparkle')
        <svg width="100%" height="100%" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>
        </svg>
      @elseif ($glyphType === 'dot')
        <span class="thought-line__dot"></span>
      @endif
    </span>

    <!-- Text Stack (Crossfade on settle) -->
    <span class="thought-line__label" aria-hidden="true">
      <span class="thought-line__text" data-active="true">
        <span class="thought-line__breath" data-shimmer="true">{{ $workingLabel }}</span>
      </span>
      <span class="thought-line__text thought-line__text--done">
        {{ $settledLabel }}
      </span>
    </span>

    <!-- Stopwatch Timer -->
    @if ($hasTimer)
      <span class="thought-line__timer" aria-hidden="true">0.0s</span>
    @endif

    <!-- Chevron toggle for steps trace -->
    @if ($isCollapsible && count($stepItems) > 0)
      <span class="thought-line__chevron" data-on="true" aria-hidden="true">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <polyline points="6 9 12 15 18 9"></polyline>
        </svg>
      </span>
    @endif

    <span class="thought-line__sr" role="status">{{ $workingLabel }}</span>
  </button>

  <!-- Collapsible Chain-of-Thought Trace Steps -->
  @if (count($stepItems) > 0)
    <div class="thought-line__trace" data-open="true" aria-hidden="false">
      <div class="thought-line__fold">
        <div class="thought-line__steps">
          @foreach ($stepItems as $idx => $step)
            @php $isDone = $idx < (count($stepItems) - 1); @endphp
            <div class="thought-line__step" {{ $isDone ? 'data-done="true"' : '' }}>
              <span class="thought-line__mark" aria-hidden="true">
                @if ($isDone)
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12"></polyline>
                  </svg>
                @else
                  <i class="thought-line__pulse"></i>
                @endif
              </span>
              <span class="thought-line__step-text">{{ $step }}</span>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  @endif
</div>

