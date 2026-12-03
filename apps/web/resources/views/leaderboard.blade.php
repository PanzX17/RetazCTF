@extends('layouts.base')

@section('title', 'Papan Peringkat - '.config('identitas.nama'))

@section('body')
@php
  ob_start();
@endphp
<div class="page-header">
  <h1 class="heading-xl">Papan Peringkat Kelas</h1>
  <p class="page-subtitle">
    {{ $className ?? 'Kelas Praktikum' }} · Skor dihitung secara transparan di peladen berdasarkan ketuntasan dan analisis kode.
  </p>
</div>

<div style="display: flex; flex-direction: column; gap: 24px">
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px">
    <div class="text-sm text-muted">
      Papan peringkat bersifat opsional. Nilai akademik Anda tetap diukur berdasarkan pencapaian kompetensi individual.
    </div>
    <div>
      <a href="/progres" class="btn-secondary btn-sm" data-testid="personal-progress-link">
        Lihat Progres Pribadi
      </a>
    </div>
  </div>

  @if (empty($enabled))
    <div class="panel notice-box" role="status" data-testid="leaderboard-disabled-notice">
      <div style="font-weight: 600; margin-bottom: 4px">Papan Peringkat Dinonaktifkan</div>
      <p class="text-sm" style="margin: 0">
        {{ $message ?? 'Papan peringkat untuk kelas ini dinonaktifkan oleh dosen pengampu demi kenyamanan belajar mandiri.' }}
      </p>
    </div>
  @else
    @if (empty($students))
      <div class="panel empty-state">
        <h3 class="empty-state-title">Belum ada skor yang tercatat.</h3>
        <p class="empty-state-body">Mahasiswa di kelas ini belum menyelesaikan tantangan praktikum.</p>
      </div>
    @else
      <div class="table-wrapper" tabindex="0" role="region" aria-labelledby="leaderboard-caption">
        <table class="data-table" data-testid="leaderboard-table">
          <caption id="leaderboard-caption">
            Daftar peringkat mahasiswa kelas {{ $className }}
          </caption>
          <thead>
            <tr>
              <th scope="col" style="width: 70px; text-align: center">Peringkat</th>
              <th scope="col">Nama Mahasiswa</th>
              <th scope="col" style="text-align: right">Total Skor</th>
              <th scope="col" style="text-align: center">Tantangan Tuntas</th>
              <th scope="col" style="text-align: center">Lencana</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($students as $st)
              <tr data-testid="leaderboard-row-{{ $st['rank'] }}">
                <td style="text-align: center; font-weight: 600" class="font-mono">
                  #{{ $st['rank'] }}
                </td>
                <td>
                  <span style="font-weight: 500">{{ $st['name'] }}</span>
                  @if ($st['userId'] === ($user['id'] ?? ''))
                    <span class="stamp-badge stamp-badge-success" style="margin-left: 6px">Anda</span>
                  @endif
                </td>
                <td style="text-align: right; font-weight: 600" class="font-mono">
                  {{ number_format($st['totalScore']) }}
                </td>
                <td style="text-align: center" class="font-mono">
                  {{ $st['solvedCount'] }}
                </td>
                <td style="text-align: center" class="font-mono">
                  {{ $st['badgesCount'] }}
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  @endif
</div>
@php
  $slotContent = ob_get_clean();
@endphp

@include('partials.app-shell', [
  'user' => $user,
  'currentPath' => 'leaderboard',
  'slotContent' => $slotContent,
])
@endsection

