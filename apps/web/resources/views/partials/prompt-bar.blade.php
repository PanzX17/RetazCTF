@php
  $barId = $id ?? ('prompt-bar-' . uniqid());
  $placeholderText = $placeholder ?? 'Ajukan pertanyaan ke Pemandu AI... (Ketik @ untuk modul/sumber, / untuk perintah)';
  $inputName = $name ?? 'prompt';
  $inputElId = $textareaId ?? ($barId . '-input');
  $sendElId = $sendBtnId ?? ($barId . '-send-btn');
  $hasModels = $showModels ?? true;
  $hasEffort = $showEffort ?? true;
  $hasAttach = $showAttach ?? true;
  $hasDictate = $showDictate ?? false;

  $defaultModels = [
    ['key' => 'kancil-sokratik', 'name' => 'Pemandu Sokratik', 'tag' => 'Standar'],
    ['key' => 'kancil-analis', 'name' => 'Analis Kode', 'tag' => 'Mendalam']
  ];
  $activeModels = $models ?? $defaultModels;
  $activeModel = $activeModels[0]['name'] ?? 'Pemandu Sokratik';

  $defaultEfforts = ['Rendah', 'Sedang', 'Tinggi', 'Maksimal'];
  $activeEfforts = $efforts ?? $defaultEfforts;
  $defaultEffortLevel = $defaultEffort ?? 'Sedang';
@endphp

<div id="{{ $barId }}" class="prompt-bar" data-kancil-prompt-bar role="region" aria-label="Bilah masukan bimbingan AI">
  <!-- Popover Menu 1: @ Sources & / Commands (Token Trigger) -->
  <div class="prompt-bar__menu" data-kind="token" role="menu" aria-label="Menu Sumber &amp; Perintah">
    <div class="prompt-bar__glow" aria-hidden="true"></div>
    <div class="prompt-bar__menu-list"></div>
  </div>

  <!-- Popover Menu 2: Model Picker -->
  @if ($hasModels)
    <div class="prompt-bar__menu" data-kind="model" role="menu" aria-label="Pilih Model AI">
      @foreach ($activeModels as $m)
        <button
          type="button"
          class="prompt-bar__row"
          data-key="{{ $m['key'] }}"
          data-active="{{ $loop->first ? 'true' : 'false' }}"
          onclick="var b=document.getElementById('{{ $barId }}')._kancilPromptBar; if(b){b.setModel('{{ $m['key'] }}'); b.closeAllMenus();}"
        >
          <span class="prompt-bar__row-name">{{ $m['name'] }}</span>
          @if (!empty($m['tag']))
            <span class="prompt-bar__row-tag">{{ $m['tag'] }}</span>
          @endif
          <span class="prompt-bar__row-check" aria-hidden="true">&check;</span>
        </button>
      @endforeach
    </div>
  @endif

  <!-- Popover Menu 3: Effort Level Slider -->
  @if ($hasEffort)
    <div class="prompt-bar__menu" data-kind="effort" role="menu" aria-label="Tingkat Penalaran AI">
      <div class="prompt-bar__effort-head">
        <span class="prompt-bar__effort-title">Penalaran:</span>
        <span class="prompt-bar__effort-level">{{ $defaultEffortLevel }}</span>
        <span class="prompt-bar__effort-help" title="Maksimal mengaktifkan semburan sparks dan penalaran berlapis">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 16v-4M12 8h.01"></path>
          </svg>
        </span>
      </div>

      <div class="prompt-bar__effort-track" role="slider" aria-label="Slider Tingkat Penalaran" aria-valuemin="0" aria-valuemax="{{ count($activeEfforts) - 1 }}" tabindex="0">
        <div class="prompt-bar__effort-fill"></div>
        @foreach ($activeEfforts as $i => $eff)
          <span class="prompt-bar__effort-dot" style="left: {{ count($activeEfforts) > 1 ? ($i / (count($activeEfforts) - 1)) * 100 : 0 }}%;"></span>
        @endforeach
        <div class="prompt-bar__effort-thumb"></div>
      </div>

      <div class="prompt-bar__effort-ends">
        <span>Rendah</span>
        <span style="color: var(--pb-spark);">Maksimal &lowast;</span>
      </div>
    </div>
  @endif

  <!-- Main Input Field Box with Optional Sparks Canvas -->
  <div class="prompt-bar__field">
    <canvas class="prompt-bar__sparks" aria-hidden="true"></canvas>

    <!-- Attachment Chips -->
    <div class="prompt-bar__chips" aria-live="polite"></div>

    <!-- Textarea Input (Maintained ID & data-testid for Playwright compatibility) -->
    <textarea
      id="{{ $inputElId }}"
      data-testid="{{ $inputElId }}"
      name="{{ $inputName }}"
      class="prompt-bar__input"
      placeholder="{{ $placeholderText }}"
      rows="1"
      aria-label="Teks pertanyaan AI"
      {{ $attributes ?? '' }}
    ></textarea>

    <!-- Bottom Controls & Action Bar -->
    <div class="prompt-bar__bar">
      <!-- Tool '+' Button (Opens Sources/Commands Menu) -->
      <button type="button" class="prompt-bar__tool" data-action="tool" aria-label="Sisipkan Sumber atau Perintah" title="Ketik @ atau /">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <line x1="12" y1="5" x2="12" y2="19"></line>
          <line x1="5" y1="12" x2="19" y2="12"></line>
        </svg>
      </button>

      <!-- Model Picker Dropdown Trigger -->
      @if ($hasModels)
        <button type="button" class="prompt-bar__pick" data-action="pick-model" aria-label="Ganti Model AI">
          <span class="prompt-bar__pick-name">{{ $activeModel }}</span>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="6 9 12 15 18 9"></polyline>
          </svg>
        </button>
      @endif

      <!-- Effort Slider Trigger -->
      @if ($hasEffort)
        <button type="button" class="prompt-bar__pick" data-kind="effort" data-action="pick-effort" aria-label="Atur Penalaran AI">
          <span class="prompt-bar__pick-name">{{ $defaultEffortLevel }}</span>
          <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="6 9 12 15 18 9"></polyline>
          </svg>
        </button>
      @endif

      <div class="prompt-bar__spacer"></div>

      <!-- Optional Mic / Dictate Button -->
      @if ($hasDictate)
        <button type="button" class="prompt-bar__tool" data-action="dictate" aria-label="Dikte Suara">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/>
            <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
            <line x1="12" y1="19" x2="12" y2="22"/>
          </svg>
        </button>
      @endif

      <!-- Morphing Send / Stop Button (Maintained ID & data-testid for Playwright compatibility) -->
      <button
        id="{{ $sendElId }}"
        data-testid="{{ $sendElId }}"
        type="button"
        class="prompt-bar__send"
        aria-label="Kirim Pesan"
        disabled
      >
        <svg
          class="prompt-bar__glyph"
          viewBox="0 0 24 24"
          fill="currentColor"
          stroke="currentColor"
          stroke-width="2"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <path d="M12.00 4.50 L18.50 11.00 L14.25 11.00 L14.25 19.50 L9.75 19.50 L9.75 11.00 L5.50 11.00 Z" />
        </svg>
      </button>
    </div>
  </div>
</div>
