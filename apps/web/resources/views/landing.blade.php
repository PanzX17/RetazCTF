@extends('layouts.base')

@section('title', config('identitas.nama').' - Laboratorium Virtual Keamanan Siber')

@if (empty($user))
  @section('intro', 'penuh')
@endif

@section('body')
@if (!empty($user))
<div data-identitas="v2">
  <div class="v2-dash v2-page" data-dash>
    @include('dashboard.v2.sidebar', ['aktif' => 'dashboard'])

    <div class="v2-dash__main">
      <main id="main-content" class="v2-dash__content" tabindex="-1">
        <header class="v2-dash__head">
          <h1 class="v2-h2" id="v2-judul-dashboard">Selamat Datang Kembali, {{ $user['fullName'] }}</h1>
          <p class="v2-dim">Tingkat Anda: {{ $user['skillLevel'] ?? 'Pemula' }}.</p>
        </header>

        @include('dashboard.v2.lanjutkan')
        @include('dashboard.v2.ringkasan')
        @include('landing.ancaman')
      </main>
    </div>
  </div>
</div>
@else
<div data-identitas="v2">
  <div class="v2-page">
    @include('landing.profil.navbar')

    <main id="main-content">
      @include('landing.profil.hero')
      @include('landing.profil.jaminan')
      @include('landing.profil.alur')
      @include('landing.profil.tantangan')
      @include('landing.profil.mitra')
      @include('landing.profil.faq')
      @include('landing.profil.ajakan')
    </main>

    @include('landing.profil.kaki')
  </div>
</div>
@endif

@include('partials.join-token-modal')
@endsection

@push('styles')
  <link rel="stylesheet" href="@aset('/css/identitas-v2.css')" />
@if (empty($user))
  <link rel="stylesheet" href="@aset('/css/landing-v2.css')" />
@else
  <link rel="stylesheet" href="@aset('/css/dashboard-v2.css')" />
@endif
@endpush

@push('scripts')
@if (!empty($user))
  @if (!empty($recommendation))
    <script src="@aset('/js/rekomendasi.js')" defer></script>
  @endif
  @include('landing.ancaman-script')
  <script src="@aset('/js/dashboard-v2.js')" defer></script>
@else
  <script src="@aset('/js/landing-v2.js')" defer></script>
@endif
@endpush
