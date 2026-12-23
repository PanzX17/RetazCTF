{{-- The shared stylesheets are prepended so a page's own CSS loads after them and wins ties.
     Shared shell of every student page: glass sidebar on the left, one content column on the right.
     A page extends this layout and fills `title`, `aktif` (menu key) and `konten`. --}}
@extends('layouts.base')

@section('body')
<div data-identitas="v2">
  <div class="v2-dash v2-page" data-dash>
    @include('dashboard.v2.sidebar', ['aktif' => trim($__env->yieldContent('aktif')) ?: 'dashboard'])

    <div class="v2-dash__main">
      <main id="main-content" class="v2-dash__content" tabindex="-1">
        @yield('konten')
      </main>
    </div>
  </div>
</div>
@include('partials.join-token-modal')
@endsection

@prepend('styles')
  <link rel="stylesheet" href="@aset('/css/identitas-v2.css')" />
  <link rel="stylesheet" href="@aset('/css/dashboard-v2.css')" />
  <link rel="stylesheet" href="@aset('/css/komponen.css')" />
@endprepend

@push('scripts')
  <script src="@aset('/js/dashboard-v2.js')" defer></script>
@endpush
