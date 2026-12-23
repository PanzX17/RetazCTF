@extends('layouts.peserta')

@section('title', 'Ruang Tanya - Pemandu '.config('identitas.nama'))
@section('aktif', 'ruang-tanya')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/ruang-tanya.css')" />
@endpush

@section('konten')
<div class="k-halaman">
  <header class="k-halaman__kepala">
    <h1 class="k-halaman__judul">Ruang Tanya</h1>
    <p class="k-halaman__ket">
      Konsultasi konsep keamanan siber, pemrograman aman, dan rekayasa jaringan bersama Pemandu {{ config('identitas.nama') }}.
    </p>
  </header>

  <div class="k-kartu rt-etika">
    <div class="rt-etika__teks">
      <h2 class="k-kartu__judul">Pemberitahuan etika dan kebijakan belajar</h2>
      <p class="k-kartu__isi">
        Jawaban AI dapat keliru. Verifikasi konsep dan ujilah sendiri di bilik praktikum. Pemandu hanya membahas konsep pertahanan dan pembelajaran, bukan instruksi untuk menyerang sistem nyata.
      </p>
    </div>
    <span class="k-lencana" id="quota-badge" data-testid="quota-badge">Sisa kuota: {{ $quotaStatus['remainingMessages'] }} pesan</span>
  </div>

  <section class="rt-percakapan" aria-label="Percakapan dengan Pemandu">
    <div class="rt-percakapan__kepala">
      <h2 class="k-bagian__judul">Riwayat percakapan</h2>
      <span class="k-redup k-mono" id="messages-count-label">{{ count($initialMessages) }} pesan</span>
    </div>

    <div id="ruang-tanya-messages" class="rt-pesan" data-testid="ruang-tanya-messages" data-nama="{{ config('identitas.nama') }}" aria-live="polite">
      @if (count($initialMessages) === 0)
        <div id="empty-state-notice" class="rt-kosong">
          Belum ada percakapan. Ajukan pertanyaan pertama Anda seputar keamanan siber atau pemrograman aman di bawah ini.
        </div>
      @endif

      @foreach ($initialMessages as $msg)
        <div class="rt-gelembung {{ $msg['role'] === 'user' ? 'rt-gelembung--user' : 'rt-gelembung--asisten' }}">
          <div class="rt-gelembung__kepala">
            <strong class="rt-gelembung__nama">{{ $msg['role'] === 'user' ? 'Mahasiswa' : 'Pemandu' }}</strong>
            <span class="rt-gelembung__waktu">{{ \Carbon\CarbonImmutable::parse($msg['created_at'])->format('H:i') }}</span>
          </div>
          <div class="rt-gelembung__isi">{{ $msg['content'] }}</div>
        </div>
      @endforeach
    </div>

    <div id="ruang-tanya-error" class="rt-galat" data-testid="ruang-tanya-error" role="alert" hidden></div>

    <div class="rt-input">
      @include('partials.prompt-bar', [
        'id' => 'ruang-tanya-prompt-bar',
        'placeholder' => 'Tanyakan konsep celah keamanan, mitigasi, arsitektur, atau analisis kode. Ketik @ untuk modul atau sumber, / untuk perintah.',
        'textareaId' => 'ruang-tanya-input',
        'sendBtnId' => 'ruang-tanya-send-btn',
        'showModels' => true,
        'showEffort' => true,
        'showAttach' => true,
        'showDictate' => false
      ])
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/ruang-tanya.js')" defer></script>
@endpush
