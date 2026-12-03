@php
  $grid = (int) ($grid ?? 3);
  $n = $grid === 4 ? 4 : 3;
  $status = $status ?? 'working';
  $label = $label ?? 'Memproses';
  $doneLabel = $doneLabel ?? 'Selesai dalam';
  $errorLabel = $errorLabel ?? 'Gagal setelah';
  $pattern = $pattern ?? ($n === 4 ? 'sweep' : 'orbit');
  $shape = $shape ?? 'round';
  $color = $color ?? 'currentColor';
  $doneColor = $doneColor ?? 'var(--lumut, #22c55e)';
  $errorColor = $errorColor ?? 'var(--aksen, #ef4444)';
  $cellSize = (int) ($cellSize ?? 6);
  $gap = (int) ($gap ?? 2);
  $fontSize = (int) ($fontSize ?? 14);
  $step = (int) ($step ?? 90);
  $idleOpacity = (float) ($idleOpacity ?? 0.15);
  $glow = !empty($glow);
  $glowColor = $glowColor ?? '';
  $showTimer = !isset($showTimer) || !empty($showTimer);
  $className = $className ?? '';
  $extraStyle = $style ?? '';
  $loaderId = $id ?? ('ll-' . bin2hex(random_bytes(4)));

  $patterns = [
    'arrow' => [3 => ['cells' => [1, 2, 3, 0, 1, 2, 1, 2, 3], 'loop' => 7.2, 'scale' => 1]],
    'dots' => [3 => ['cells' => [0, 1, 2, 0, 1, 2, 0, 1, 2], 'loop' => 3, 'scale' => 2.4]],
    'ripple' => [3 => ['cells' => [2, 1, 2, 1, 0, 1, 2, 1, 2], 'loop' => 4.8, 'scale' => 1.5]],
    'spiral' => [3 => ['cells' => [0, 1, 2, 7, 8, 3, 6, 5, 4], 'loop' => 9, 'scale' => 1.2, 'lit' => 0.35]],
    'orbit' => [
      3 => ['cells' => [0, 1, 2, 7, null, 3, 6, 5, 4], 'loop' => 8, 'scale' => 1.2],
      4 => ['cells' => [0, 1, 2, 3, 11, null, null, 4, 10, null, null, 5, 9, 8, 7, 6], 'loop' => 6, 'scale' => 1.2, 'lit' => 0.45]
    ],
    'snake' => [
      3 => ['cells' => [0, 1, 2, 5, 4, 3, 6, 7, 8], 'loop' => 9, 'scale' => 1, 'lit' => 0.35],
      4 => ['cells' => [0, 1, 2, 3, 7, 6, 5, 4, 8, 9, 10, 11, 15, 14, 13, 12], 'loop' => 16, 'scale' => 1, 'lit' => 0.25]
    ],
    'sweep' => [4 => ['cells' => [0, 1, 2, 3, 1, 2, 3, 4, 2, 3, 4, 5, 3, 4, 5, 6], 'loop' => 5, 'scale' => 1, 'lit' => 0.45]],
    'spin' => [4 => ['cells' => [0, 0, 1, 1, 0, 0, 1, 1, 3, 3, 2, 2, 3, 3, 2, 2], 'loop' => 4, 'scale' => 1.6, 'lit' => 0.35]],
    'rain' => [4 => ['cells' => [0, 2, 1, 3, 1, 3, 2, 4, 2, 4, 3, 5, 3, 5, 4, 6], 'loop' => 4, 'scale' => 1.2, 'lit' => 0.35]],
    'pulse' => [4 => ['cells' => [2, 1, 1, 2, 1, 0, 0, 1, 1, 0, 0, 1, 2, 1, 1, 2], 'loop' => 2.4, 'scale' => 2.5, 'lit' => 0.45]]
  ];

  $marks = [
    3 => ['done' => [2, 3, 5, 7], 'error' => [0, 2, 4, 6, 8]],
    4 => ['done' => [7, 8, 10, 13], 'error' => [0, 3, 5, 6, 9, 10, 12, 15]]
  ];

  $pat = $patterns[$pattern][$n] ?? ($patterns[$n === 4 ? 'sweep' : 'orbit'][$n]);
  $d = $step * ($pat['scale'] ?? 1);
  $cycle = (int) round(($pat['loop'] ?? 8) * $d);
  $markType = $status === 'error' ? 'error' : 'done';
  $activeMarks = $marks[$n][$markType] ?? [];
@endphp

<span
  id="{{ $loaderId }}"
  role="status"
  class="lattice-loader {{ $className }}"
  data-lattice-loader
  data-status="{{ $status }}"
  data-shape="{{ $shape }}"
  data-pattern="{{ $pattern }}"
  data-grid="{{ $n }}"
  data-label="{{ $label }}"
  data-done-label="{{ $doneLabel }}"
  data-error-label="{{ $errorLabel }}"
  data-color="{{ $color }}"
  data-done-color="{{ $doneColor }}"
  data-error-color="{{ $errorColor }}"
  data-cell-size="{{ $cellSize }}"
  data-gap="{{ $gap }}"
  data-font-size="{{ $fontSize }}"
  data-step="{{ $step }}"
  data-idle-opacity="{{ $idleOpacity }}"
  data-show-timer="{{ $showTimer ? 'true' : 'false' }}"
  @if($glow) data-glow data-glow-color="{{ $glowColor }}" @endif
  style="
    --ll-n: {{ $n }};
    --ll-cell: {{ $cellSize }}px;
    --ll-gap: {{ $gap }}px;
    --ll-font: {{ $fontSize }}px;
    --ll-color: {{ $color }};
    --ll-mark: {{ $status === 'error' ? $errorColor : $doneColor }};
    --ll-idle: {{ $idleOpacity }};
    --ll-glow: {{ $glowColor ?: $color }};
    --ll-mark-glow: {{ $glowColor ?: ($status === 'error' ? $errorColor : $doneColor) }};
    --ll-cycle: {{ $cycle }}ms;
    {{ $extraStyle }}
  "
>
  <span class="lattice-loader__grid" aria-hidden="true">
    <span class="lattice-loader__layer lattice-loader__run">
      @foreach ($pat['cells'] as $unit)
        @php
          $isHole = $unit === null;
          $lit = $pat['lit'] ?? null;
          $litAttr = $lit && $lit !== 0.62 ? 'data-lit="' . round($lit * 100) . '"' : '';
          $delayStyle = !$isHole ? 'style="animation-delay: ' . round($unit * $d) . 'ms;"' : '';
        @endphp
        <span
          class="lattice-loader__cell"
          @if($isHole) data-hole @endif
          {!! $litAttr !!}
          {!! $delayStyle !!}
        ></span>
      @endforeach
    </span>
    <span class="lattice-loader__layer lattice-loader__mark">
      @foreach ($pat['cells'] as $idx => $dummy)
        <span
          class="lattice-loader__cell"
          data-idx="{{ $idx }}"
          @if(in_array($idx, $activeMarks, true)) data-on @endif
        ></span>
      @endforeach
    </span>
  </span>

  <span class="lattice-loader__label" aria-hidden="true">
    <span class="lattice-loader__text lattice-loader__text--working" @if($status === 'working') data-active @endif>
      {{ $label }}
    </span>
    <span class="lattice-loader__text lattice-loader__text--done" @if($status === 'done') data-active @endif>
      {{ $doneLabel }}
    </span>
    <span class="lattice-loader__text lattice-loader__text--error" @if($status === 'error') data-active @endif>
      {{ $errorLabel }}
    </span>
  </span>

  @if($showTimer)
    <span class="lattice-loader__timer" aria-hidden="true">0.0s</span>
  @endif

  <span class="lattice-loader__sr">
    @if($status === 'working')
      {{ $label }}, sedang berlangsung
    @elseif($status === 'done')
      {{ $doneLabel }}
    @else
      {{ $errorLabel }}
    @endif
  </span>
</span>

