{{-- Shell for staff and account-state pages: the same glass sidebar as the student pages, with a menu that fits the role.
     Pass `user`, `currentPath` (menu key) and `slotContent`. --}}
@prepend('styles')
  <link rel="stylesheet" href="@aset('/css/identitas-v2.css')" />
  <link rel="stylesheet" href="@aset('/css/dashboard-v2.css')" />
  <link rel="stylesheet" href="@aset('/css/komponen.css')" />
@endprepend
@push('scripts')
  <script src="@aset('/js/dashboard-v2.js')" defer></script>
@endpush

<div data-identitas="v2">
  <div class="v2-dash v2-page" data-dash>
    @include('dashboard.v2.sidebar', ['aktif' => $currentPath ?? ''])

    <div class="v2-dash__main">
      <main id="main-content" class="v2-dash__content" tabindex="-1">
        {!! $slotContent ?? ($slot ?? '') !!}
      </main>
    </div>
  </div>
</div>

<!-- Modal Kartu Profil Reflektif (React Bits ReflectiveCard) untuk seluruh user di dashboard -->
<div
  id="reflective-profile-modal"
  class="reflective-profile-modal-backdrop"
  aria-hidden="true"
  onclick="if (event.target === this) window.closeReflectiveProfileModal('reflective-profile-modal')"
>
  <div class="reflective-profile-modal-dialog">
    <button
      type="button"
      class="reflective-profile-close-btn"
      onclick="window.closeReflectiveProfileModal('reflective-profile-modal')"
      aria-label="Tutup"
      title="Tutup Kartu"
    >
      &times;
    </button>
    @include('partials.reflective-card', [
      'user' => $user,
      'width' => 320,
      'height' => 480,
      'tiltStrength' => 14,
      'metalness' => 1.0,
      'roughness' => 0.28,
      'blurStrength' => 6.0,
      'glare' => 0.6,
      'shine' => 1.2,
    ])
  </div>
</div>

