{{-- Mitra dan standar rujukan. $partners dan $partnerSection disuntikkan PageController::root (dikelola admin). --}}
@if (!empty($partners))
  <section class="v2-section" id="mitra" aria-labelledby="judul-mitra">
    <div class="v2-container">
      <div class="v2-head">
        <span class="v2-eyebrow">{{ $partnerSection['badge'] ?? 'Standar dan teknologi' }}</span>
        <h2 class="v2-h2" id="judul-mitra">{{ $partnerSection['title'] ?? 'Standar dan teknologi yang dipakai' }}</h2>
        @if (!empty($partnerSection['subtitle']))
          <p>{{ $partnerSection['subtitle'] }}</p>
        @endif
      </div>
      <ul class="v2-partners">
        @foreach ($partners as $partner)
          <li class="v2-partners__item" title="{{ $partner['title_tooltip'] }}">
            @if (!empty($partner['custom_image_url']))
              <img src="{{ $partner['custom_image_url'] }}" alt="" height="22" />
            @else
              {!! $partner['safe_svg'] !!}
            @endif
            <span>{{ $partner['name'] }}@if (!empty($partner['badge_text'])) <span class="v2-partners__badge">{{ $partner['badge_text'] }}</span>@endif</span>
          </li>
        @endforeach
      </ul>
    </div>
  </section>
@endif
