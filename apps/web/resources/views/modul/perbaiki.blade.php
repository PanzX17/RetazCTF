@extends('layouts.base')

@section('title', 'Perbaiki: ' . $pb['title'] . ' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="@aset('/css/modul.css')" />
  <link rel="stylesheet" href="@aset('/css/lab.css')" />
  <link rel="stylesheet" href="@aset('/css/perbaiki.css')" />
@endpush

@php
  $last = $pb['last'];
  $label = [
    'eksploit' => ['lulus' => 'Lulus: serangan berhasil dicegah', 'gagal' => 'Gagal: serangan masih tembus'],
    'fungsi' => ['lulus' => 'Lulus: fungsi normal terjaga', 'gagal' => 'Gagal: fungsi aplikasi terganggu'],
  ];
  $state = static fn (?array $last, string $key): string => $last === null ? 'belum' : ($last[$key] ? 'lulus' : 'gagal');
  $aksi = $pb['passed'] ? ['lanjut', 'Lanjut ke Jelaskan'] : ['verifikasi', 'Verifikasi perbaikan'];
@endphp

@section('body')
<div class="lab-halaman pb-halaman" data-perbaiki
     data-challenge-id="{{ $pb['id'] }}"
     data-next="{{ $pb['next'] }}">

  <header class="lab-kepala">
    <div class="lab-kepala-kiri">
      @include('partials.wordmark', ['href' => '/tantangan'])
      <span class="lab-tingkat">Tingkat {{ $pb['skillLevel'] }}</span>
    </div>
    <div class="lab-kepala-kanan">
      <a class="btn-secondary btn-sm" href="/tantangan/{{ rawurlencode($pb['id']) }}/lab">Kembali ke Lab</a>
    </div>
  </header>

  @include('partials.modul-langkah', ['aktif' => 'perbaiki'])

  <main id="main-content" class="pb-utama">
    <h1 class="lab-judul">{{ $pb['title'] }}</h1>

    <section class="lab-zona pb-kode" data-blok="kode" aria-labelledby="judul-kode">
      <div class="pb-kepala-zona">
        <h2 id="judul-kode" class="modul-sub">Kode</h2>
        <button type="button" class="btn-secondary btn-sm" data-kembalikan>Kembalikan kode awal</button>
      </div>
      <p class="lab-catatan">Perbaiki celah di kode ini. Anda tidak perlu menulis diff: {{ config('identitas.nama') }} membuatnya dari perubahan Anda. Tombol Tab memindahkan fokus, jadi pakai spasi untuk indentasi.</p>

      @if (count($pb['files']) > 1)
        <form method="get" class="pb-berkas">
          <label for="pb-berkas">Berkas</label>
          <select id="pb-berkas" name="berkas" onchange="this.form.submit()">
            @foreach ($pb['files'] as $path)
              <option value="{{ $path }}" @selected($path === $pb['file']['path'])>{{ $path }}</option>
            @endforeach
          </select>
          <p class="lab-catatan">Perubahan yang belum dikirim hilang saat berganti berkas.</p>
        </form>
      @else
        <p class="pb-nama-berkas">{{ $pb['file']['path'] }}</p>
      @endif

      <div class="pb-editor" data-editor>
        <pre class="pb-nomor" aria-hidden="true" data-nomor>@for ($i = 1; $i <= $pb['lineCount']; $i++){{ $i }}{{ $i < $pb['lineCount'] ? "\n" : '' }}@endfor</pre>
        <textarea class="pb-teks" data-kode data-path="{{ $pb['file']['path'] }}" wrap="off" spellcheck="false" autocomplete="off" autocapitalize="off"
                  aria-label="Kode sumber {{ $pb['file']['path'] }}, dapat diedit">
{{ $pb['file']['content'] }}</textarea>
      </div>
    </section>

    <section class="lab-zona pb-perubahan" data-blok="perubahan" aria-labelledby="judul-perubahan">
      <h2 id="judul-perubahan" class="modul-sub">Perubahan</h2>
      <p class="lab-catatan" data-statistik>Belum ada perubahan.</p>
      <pre class="pb-diff" data-diff tabindex="0" aria-label="Perubahan yang akan dikirim untuk verifikasi"></pre>
    </section>

    <section class="lab-zona pb-hasil" data-blok="hasil" aria-labelledby="judul-hasil">
      <h2 id="judul-hasil" class="modul-sub">Hasil verifikasi</h2>
      <p class="lab-umpan" role="status" aria-live="polite" data-umpan>
        @if ($pb['passed']) Perbaikan lulus verifikasi. @elseif ($last !== null) Perbaikan terakhir belum lulus. @endif
      </p>
      <ol class="pb-uji">
        @foreach (['eksploit' => 'Uji eksploit', 'fungsi' => 'Uji fungsi'] as $key => $nama)
          @php $hasil = $state($last, $key === 'eksploit' ? 'exploit' : 'functional'); @endphp
          <li data-uji="{{ $key }}" data-hasil="{{ $hasil }}">
            <strong>{{ $nama }}</strong>
            <span data-hasil-teks>{{ $hasil === 'belum' ? 'Belum diuji' : $label[$key][$hasil] }}</span>
          </li>
        @endforeach
      </ol>
      <p class="modul-teks" data-umpan-hasil>{{ $last['feedback'] ?? '' }}</p>
      <button type="button" class="btn-secondary btn-sm" data-bantuan-gagal @if ($pb['passed'] || $last === null || $last['status'] === 'passed') hidden @endif>Jelaskan mengapa belum lulus</button>
      <p class="modul-teks" data-bantuan-teks role="status" aria-live="polite" hidden></p>
      <p class="pb-poin" data-poin @if (! $pb['passed']) hidden @endif>Poin Analisis Kode: <span data-poin-angka>{{ $pb['analysisPoints'] }}</span> &middot; Lencana Penguasaan diterima</p>
    </section>

    <div class="lab-aksi pb-aksi">
      <button type="button" class="btn-primary" data-aksi-utama data-aksi="{{ $aksi[0] }}">{{ $aksi[1] }}</button>
      <a class="btn-secondary" data-lewati href="/tantangan/{{ rawurlencode($pb['id']) }}/jelaskan" @if ($pb['passed']) hidden @endif>Lewati perbaikan, lanjut ke Jelaskan</a>
      <span class="lab-catatan" data-lewati-catatan @if ($pb['passed']) hidden @endif>Melewati perbaikan berarti tanpa poin Analisis Kode.</span>
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="@aset('/js/diff.js')" defer></script>
  <script src="@aset('/js/perbaiki.js')" defer></script>
@endpush
