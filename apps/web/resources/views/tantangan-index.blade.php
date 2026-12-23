@extends('layouts.peserta')

@section('title', 'Katalog Tantangan - '.config('identitas.nama'))
@section('aktif', 'tantangan')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/katalog.css')" />
@endpush

@section('konten')
<div class="k-halaman">
  <header class="k-halaman__kepala">
    <h1 class="k-halaman__judul">Katalog Tantangan</h1>
    <p class="k-halaman__ket">Daftar tantangan keamanan aplikasi web berdasarkan kategori OWASP Top 10 edisi 2021.</p>
    <div class="k-baris">
      <span class="k-lencana k-lencana--ok">Tingkat awal Anda: {{ $userLevel }}</span>
      <button type="button" class="k-btn k-btn--kecil" data-pl-tingkat-saya data-tingkat="{{ $userLevel }}">Tampilkan tingkat saya</button>
      <span class="k-redup">Tantangan di tingkat lain tetap bisa dibuka.</span>
    </div>
    <div class="k-baris" data-testid="catalog-summary-badges">
      <span class="k-lencana">Tuntas: {{ $solvedCount }} / {{ count($challenges) }}</span>
      <span class="k-lencana k-lencana--ok">Total skor: {{ $totalScore }} poin</span>
    </div>
  </header>

  <section class="k-bagian" aria-labelledby="catalog-table-heading">
    <h2 id="catalog-table-heading" class="k-bagian__judul">Daftar tantangan praktikum</h2>
    <div class="k-baris">
      <label for="filter-skill-level" class="k-redup">Saring tingkat</label>
      <select id="filter-skill-level" class="k-isian k-isian--ringkas" data-testid="filter-skill-level">
        <option value="ALL">Semua tingkat</option>
        <option value="Pemula">Pemula</option>
        <option value="Dasar">Dasar</option>
        <option value="Menengah">Menengah</option>
        <option value="Mahir">Mahir</option>
        <option value="Ahli">Ahli</option>
      </select>
      <label for="filter-status" class="k-redup">Saring status</label>
      <select id="filter-status" class="k-isian k-isian--ringkas" data-testid="filter-status">
        <option value="ALL">Semua status</option>
        <option value="belum">Belum dikerjakan</option>
        <option value="sedang">Sedang dikerjakan</option>
        <option value="selesai">Selesai</option>
      </select>
    </div>

    <div tabindex="0" role="region" aria-labelledby="catalog-table-caption" class="k-tabel-bungkus" data-testid="challenges-table-wrapper">
      <table class="k-tabel" data-testid="challenges-catalog-table">
        <caption id="catalog-table-caption" class="v2-sr">
          Katalog tantangan laboratorium beserta tingkat kesulitan, kategori OWASP 2021, poin dasar, dan status penyelesaian
        </caption>
        <thead>
          <tr>
            <th scope="col">Tantangan</th>
            <th scope="col">Kategori OWASP (2021)</th>
            <th scope="col">Tingkat</th>
            <th scope="col">Poin dasar</th>
            <th scope="col">Tahap</th>
            <th scope="col">Status dan skor</th>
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
              <span class="k-sel__judul">{{ $item['title'] }}</span>
              <span class="k-sel__ket">{{ $item['summary'] }}</span>
              <span class="k-sel__id">ID: {{ $item['id'] }} · v{{ $item['version'] }}</span>
            </th>
            <td data-label="Kategori OWASP" class="k-mono">
              {{ $item['owaspCategory'] }}
            </td>
            <td data-label="Tingkat">
              <span class="k-lencana">{{ $item['skillLevel'] }}</span>
              @if ($item['skillLevel'] === $userLevel)
                <span class="k-lencana k-lencana--ok">Tingkat Anda</span>
              @endif
            </td>
            <td data-label="Poin Dasar" class="k-mono">
              {{ $item['basePoints'] }} poin
            </td>
            <td data-label="Tahap" data-tahap="{{ $p['done'] ? 'selesai' : $p['next'] }}">
              <strong>{{ $p['label'] }}</strong>
              @if (! $p['done'] && $p['action'] !== 'mulai')
                <div class="k-redup">Tahap {{ $p['position'] }} dari {{ $p['total'] }}</div>
              @endif
            </td>
            <td data-label="Status & Skor">
              @if ($item['solved'])
                <span class="k-lencana k-lencana--ok" data-testid="status-solved-{{ $item['id'] }}">
                  Tuntas · {{ $item['finalScore'] }} poin
                </span>
              @elseif ($item['hasActiveInstance'])
                <span class="k-lencana k-lencana--ok">berjalan, sisa {{ $item['remainingMinutes'] }} menit</span>
              @else
                <span class="k-redup">Belum dikerjakan</span>
              @endif
            </td>
            <td data-label="Tindakan">
              <a
                href="/tantangan/{{ $item['id'] }}/lanjut"
                class="{{ $item['id'] === $primaryId ? 'k-btn k-btn--utama k-btn--kecil' : 'k-btn k-btn--kecil' }}"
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

    <div id="filtered-empty-state" class="k-kartu" hidden data-testid="filtered-empty-challenges">
      <p class="k-kartu__isi">Belum ada tantangan yang cocok dengan saringan ini.</p>
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/katalog.js')" defer></script>
@endpush
