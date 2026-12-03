@extends('layouts.base')

@section('title', 'Progres Pribadi - '.config('identitas.nama'))

@section('body')
@php
  ob_start();
@endphp
<div class="page-header">
  <h1 class="heading-xl">Progres Belajar Pribadi</h1>
  <p class="page-subtitle">
    Catatan pencapaian, rincian skor per tantangan, dan lencana penguasaan kode aman Anda.
  </p>
</div>

<div style="display: flex; flex-direction: column; gap: 24px">
  <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px">
    <div class="panel">
      <div class="text-xs text-muted">Total Skor Pribadi</div>
      <div class="heading-lg font-mono" style="margin-top: 4px; color: var(--aksen)" data-testid="personal-total-score">
        {{ number_format($totalScore) }}
      </div>
    </div>
    <div class="panel">
      <div class="text-xs text-muted">Tantangan Diselesaikan</div>
      <div class="heading-lg font-mono" style="margin-top: 4px">
        {{ count($scores) }}
      </div>
    </div>
    <div class="panel">
      <div class="text-xs text-muted">Lencana Penguasaan</div>
      <div class="heading-lg font-mono" style="margin-top: 4px">
        {{ count($badges) }}
      </div>
    </div>
  </div>

  @if (count($badges) > 0)
    <section class="panel" aria-labelledby="badges-heading">
      <h2 id="badges-heading" class="heading-md" style="margin-bottom: 12px">
        Lencana Penguasaan Diperoleh
      </h2>
      <div style="display: flex; gap: 10px; flex-wrap: wrap">
        @foreach ($badges as $bg)
          <div class="stamp-badge stamp-badge-success" style="padding: 6px 12px; font-size: 13px">
            {{ $bg->badge_name }}
          </div>
        @endforeach
      </div>
    </section>
  @endif

  <section class="section-block" aria-labelledby="challenges-progress-heading">
    <h2 id="challenges-progress-heading" class="heading-md" style="margin-bottom: 12px">
      Rincian Skor Tiap Tantangan
    </h2>

    @if ($scores->isEmpty())
      <div class="panel empty-state">
        <h3 class="empty-state-title">Belum ada tantangan yang diselesaikan.</h3>
        <p class="empty-state-body">Buka menu Tantangan untuk mulai mengeksplorasi aplikasi rentan di bilik praktikum.</p>
        <div style="margin-top: 12px">
          <a href="/tantangan" class="btn-primary btn-sm">Buka Katalog Tantangan</a>
        </div>
      </div>
    @else
      <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="challenges-progress-heading">
        <table class="data-table">
          <caption>Rincian penilaian dan potongan petunjuk tiap tantangan</caption>
          <thead>
            <tr>
              <th scope="col">Tantangan</th>
              <th scope="col">Kategori OWASP</th>
              <th scope="col" style="text-align: right">Poin Dasar</th>
              <th scope="col" style="text-align: center">Hint Terpakai</th>
              <th scope="col" style="text-align: right">Potongan Hint</th>
              <th scope="col" style="text-align: right">Poin Patch</th>
              <th scope="col" style="text-align: right">Skor Akhir</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($scores as $sc)
              <tr>
                <td>
                  <a href="/tantangan/{{ $sc->challenge_id }}/lanjut" style="font-weight: 500; text-decoration: underline">
                    {{ $sc->title }}
                  </a>
                </td>
                <td>
                  <span class="stamp-badge">{{ $sc->owasp_category }}</span>
                </td>
                <td style="text-align: right" class="font-mono">
                  {{ $sc->base_points }}
                </td>
                <td style="text-align: center" class="font-mono">
                  {{ $sc->highest_hint_level > 0 ? 'Tingkat ' . $sc->highest_hint_level : 'Tanpa Hint' }}
                </td>
                <td style="text-align: right" class="font-mono">
                  {{ (float) $sc->hint_deduction_ratio * 100 }}%
                </td>
                <td style="text-align: right" class="font-mono">
                  +{{ $sc->code_analysis_points }}
                </td>
                <td style="text-align: right; font-weight: 600" class="font-mono">
                  {{ $sc->final_score }}
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</div>
@php
  $slotContent = ob_get_clean();
@endphp

@include('partials.app-shell', [
  'user' => $user,
  'currentPath' => 'progres',
  'slotContent' => $slotContent,
])
@endsection

