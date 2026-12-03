@extends('layouts.base')

@section('title', 'Katalog Tantangan - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="/css/katalog.css" />
@endpush

@section('body')
<div style="min-height: 100vh; display: flex; flex-direction: column; width: 100%; background-color: var(--kertas);">
  <!-- Bilah Navigasi Atas Universal -->
  @include('partials.universal-navbar', ['activeNav' => 'tantangan'])

  <!-- Modal Masuk Token Kelas -->
  @include('partials.join-token-modal')

  <!-- Konten Utama Katalog Tantangan -->
  <main id="main-content" style="flex: 1; width: 100%; max-width: 1080px; margin: 0 auto; padding: 36px 24px 64px; display: flex; flex-direction: column; gap: 24px;">
<div class="page-header">
  <div style="display: flex; align-items: baseline; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
    <div>
      <h1 class="heading-xl">Katalog Tantangan</h1>
      <p class="page-subtitle">
        Daftar tantangan keamanan aplikasi web berdasarkan kategori OWASP Top 10 edisi 2021.
      </p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;" data-testid="catalog-summary-badges">
      <span class="stamp-badge">Tuntas: {{ $solvedCount }} / {{ count($challenges) }}</span>
      <span class="stamp-badge stamp-badge-success">Total Skor: {{ $totalScore }} poin</span>
    </div>
  </div>
</div>

<section class="section-block" aria-labelledby="catalog-table-heading">
  <div class="section-header">
    <h2 id="catalog-table-heading" class="heading-lg">
      Daftar Tantangan Praktikum
    </h2>
    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
      <label for="filter-skill-level" class="text-sm text-muted">Saring Tingkat:</label>
      <select
        id="filter-skill-level"
        class="form-select"
        style="min-height: 40px; padding: 4px 12px; font-size: 14px;"
        data-testid="filter-skill-level"
      >
        <option value="ALL">Semua Tingkat</option>
        <option value="Pemula">Pemula</option>
        <option value="Dasar">Dasar</option>
        <option value="Menengah">Menengah</option>
        <option value="Mahir">Mahir</option>
        <option value="Ahli">Ahli</option>
      </select>
      <label for="filter-status" class="text-sm text-muted">Saring Status:</label>
      <select
        id="filter-status"
        class="form-select"
        style="min-height: 40px; padding: 4px 12px; font-size: 14px;"
        data-testid="filter-status"
      >
        <option value="ALL">Semua Status</option>
        <option value="belum">Belum dikerjakan</option>
        <option value="sedang">Sedang dikerjakan</option>
        <option value="selesai">Selesai</option>
      </select>
    </div>
  </div>

  <div
    tabindex="0"
    role="region"
    aria-labelledby="catalog-table-caption"
    class="table-wrapper"
    data-testid="challenges-table-wrapper"
  >
    <table class="data-table" data-testid="challenges-catalog-table">
      <caption id="catalog-table-caption">
        Katalog tantangan laboratorium beserta tingkat kesulitan, kategori OWASP 2021, poin dasar, dan status penyelesaian mahasiswa
      </caption>
      <thead>
        <tr>
          <th scope="col">Tantangan</th>
          <th scope="col">Kategori OWASP (2021)</th>
          <th scope="col">Tingkat</th>
          <th scope="col">Poin Dasar (P)</th>
          <th scope="col">Tahap</th>
          <th scope="col">Status &amp; Skor (S)</th>
          <th scope="col">Tindakan</th>
        </tr>
      </thead>
      <tbody id="challenges-table-body">
        @foreach ($challenges as $index => $item)
          @php
            $p = $progress[$item['id']];
            $statusKey = $p['done'] ? 'selesai' : ($p['action'] === 'mulai' ? 'belum' : 'sedang');
            $actionLabel = ['mulai' => 'Mulai', 'lanjutkan' => 'Lanjutkan', 'tinjau' => 'Tinjau'][$p['action']];
          @endphp
          <tr
            data-challenge-row
            data-skill-level="{{ $item['skillLevel'] }}"
            data-status="{{ $statusKey }}"
            data-testid="challenge-row-{{ $item['id'] }}"
          >
            <th scope="row">
              <div style="font-weight: 600; color: var(--tinta);">
                {{ $item['title'] }}
              </div>
              <div class="text-sm text-muted" style="font-weight: 400; margin-top: 2px;">
                {{ $item['summary'] }}
              </div>
              <div class="font-mono text-sm text-muted" style="font-weight: 400; margin-top: 4px;">
                ID: {{ $item['id'] }} · v{{ $item['version'] }}
              </div>
            </th>
            <td data-label="Kategori OWASP" class="font-mono">
              {{ $item['owaspCategory'] }}
            </td>
            <td data-label="Tingkat">
              <span class="stamp-badge">{{ $item['skillLevel'] }}</span>
            </td>
            <td data-label="Poin Dasar" class="font-mono">
              {{ $item['basePoints'] }} poin
            </td>
            <td data-label="Tahap" data-tahap="{{ $p['done'] ? 'selesai' : $p['next'] }}">
              <strong>{{ $p['label'] }}</strong>
              @if (! $p['done'] && $p['action'] !== 'mulai')
                <div class="text-sm text-muted">Tahap {{ $p['position'] }} dari {{ $p['total'] }}</div>
              @endif
            </td>
            <td data-label="Status & Skor">
              @if ($item['solved'])
                <span class="stamp-badge stamp-badge-success" data-testid="status-solved-{{ $item['id'] }}">
                  Tuntas · {{ $item['finalScore'] }} poin
                </span>
              @elseif ($item['hasActiveInstance'])
                <div class="status-indicator">
                  <span class="status-dot status-dot-active" aria-hidden="true"></span>
                  <span>berjalan, sisa {{ $item['remainingMinutes'] }} menit</span>
                </div>
              @else
                <span class="text-sm text-muted">Belum dikerjakan</span>
              @endif
            </td>
            <td data-label="Tindakan">
              <a
                href="/tantangan/{{ $item['id'] }}/lanjut"
                class="{{ $item['id'] === $primaryId ? 'btn-primary btn-sm' : 'btn-secondary btn-sm' }}"
                data-testid="open-challenge-{{ $item['id'] }}"
              >
                {{ $actionLabel }}
              </a>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <div
    id="filtered-empty-state"
    class="panel"
    style="display: none; margin-top: 16px;"
    data-testid="filtered-empty-challenges"
  >
    <p class="text-body" style="margin: 0;">
      Belum ada tantangan yang cocok dengan saringan ini.
    </p>
  </div>
</section>
  </main>
</div>
@endsection

@push('scripts')
<script src="/js/katalog.js" defer></script>
@endpush
