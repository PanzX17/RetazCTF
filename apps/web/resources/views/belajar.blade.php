@extends('layouts.peserta')

@section('title', 'Alur Belajar dan Kurikulum Praktikum - '.config('identitas.nama'))
@section('aktif', 'belajar')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/belajar.css')" />
@endpush

@php
  $modul = [
    [
      'no' => 0, 'tingkat' => 'Pemula', 'judul' => 'Fondasi protokol dan observasi web',
      'tag' => ['Fondasi jaringan web'],
      'isi' => 'Melatih cara berpikir investigatif pengamat sistem web. Anda mempelajari interaksi klien dan peladen, memeriksa header HTTP, memahami kode status respons, dan mengamati cookie sesi langsung di alat inspeksi peramban.',
      'topik' => ['Anatomi permintaan dan respons HTTP/1.1', 'Metode GET dan POST serta header keamanan', 'Inspeksi elemen DOM dan tab Network'],
      'tantangan' => [['00-pengenalan-http', 'Pengenalan: membaca halaman dan mengamati respons']],
    ],
    [
      'no' => 1, 'tingkat' => 'Dasar', 'judul' => 'Celah konfigurasi dan akses objek langsung',
      'tag' => ['A01 Broken Access Control', 'A05 Security Misconfiguration'],
      'isi' => 'Mengeksplorasi kebocoran berkas cadangan (.bak) yang tertinggal di direktori web publik, serta kerentanan IDOR ketika nomor berkas pada parameter dapat diubah untuk membuka data pengguna lain.',
      'topik' => ['Kebocoran informasi dari berkas cadangan server', 'Insecure Direct Object Reference (IDOR)', 'Pemeriksaan kepemilikan data di sisi peladen'],
      'tantangan' => [['01-berkas-cadangan-terlupa', 'Berkas cadangan konfigurasi yang terlupa'], ['03-dokumen-idor', 'Dokumen milik pengguna lain (IDOR)']],
    ],
    [
      'no' => 2, 'tingkat' => 'Menengah', 'judul' => 'Injeksi dan rekayasa masukan pengguna',
      'tag' => ['A03 Injection'],
      'isi' => 'Membongkar cara kerja Reflected XSS pada formulir pencarian dan SQL Injection pada proses masuk. Anda menulis perbaikan dengan prepared statement dan escaping sesuai konteks.',
      'topik' => ['Reflected XSS dan dampaknya pada sesi', 'SQL Injection: tautologi dan manipulasi kueri', 'Pencegahan dengan prepared statement PDO'],
      'tantangan' => [['02-pencarian-pantul-xss', 'Pencarian pengumuman yang memantulkan masukan'], ['04-masuk-tanpa-sandi-sqli', 'Masuk tanpa kata sandi (SQLi)']],
    ],
    [
      'no' => 3, 'tingkat' => 'Mahir', 'judul' => 'Kriptografi terapan dan pengamanan kredensial',
      'tag' => ['A02 Cryptographic Failures'],
      'isi' => 'Membuktikan bahaya hash cepat yang usang (MD5, SHA-1) tanpa salt lewat kamus kata sandi dan rainbow table, lalu mengganti penyimpanan kata sandi ke Argon2id atau bcrypt.',
      'topik' => ['Kelemahan MD5 dan serangan rainbow table', 'Peran salt unik dan faktor biaya', 'password_hash PHP (bcrypt atau Argon2id)'],
      'tantangan' => [['07-kata-sandi-tersimpan-lemah', 'Kata sandi tersimpan dengan lemah']],
    ],
  ];
  $siklus = [
    ['Eksploitasi di bilik mandiri', 'Bilik pribadi dijalankan khusus untuk Anda, terisolasi dan tanpa akses keluar. Cari celahnya tanpa risiko merusak sistem orang lain.'],
    ['Bimbingan dari Pemandu', 'Bila buntu, minta petunjuk bertahap: konsep, arah, lalu langkah. Pemandu tidak pernah memberi flag atau solusi langsung.'],
    ['Perbaikan kode dan verifikasi', 'Jelaskan baris yang rentan atau kirim patch. Runner sandbox memeriksa bahwa celah tertutup dan aplikasi tetap berfungsi.'],
  ];
  $tanya = [
    ['Apakah perlu memasang Docker di laptop?', 'Tidak. Semua bilik berjalan di simpul laboratorium. Anda hanya membutuhkan peramban modern.'],
    ['Bagaimana bila saya meminta petunjuk?', 'Setiap petunjuk mengurangi skor secara bertingkat (10%, 25%, 40%). Pemandu tidak memberi solusi langsung.'],
    ['Apakah flag setiap mahasiswa sama?', 'Tidak. Flag dibuat per pengguna dan per bilik, jadi flag orang lain tidak berlaku di akun Anda.'],
    ['Kapan modul dianggap tuntas?', 'Saat Anda menyerahkan flag yang benar dan menyelesaikan analisis baris rentan atau patch kode.'],
  ];
@endphp

@section('konten')
<div class="k-halaman">
  {{-- Blok 1: tujuan halaman dan satu ajakan --}}
  <section class="k-bagian" aria-labelledby="belajar-judul">
    <header class="k-halaman__kepala">
      <h1 id="belajar-judul" class="k-halaman__judul">Alur belajar berjenjang</h1>
      <p class="k-halaman__ket">
        Mulai dari membaca protokol HTTP, menemukan celah dunia nyata, dibimbing Pemandu, sampai menulis perbaikan yang lolos uji otomatis.
      </p>
    </header>
    <div class="k-kartu">
      <h2 class="k-kartu__judul">Belum tahu tingkat Anda?</h2>
      <p class="k-kartu__isi">Jawab beberapa pertanyaan singkat. Hasilnya menyarankan tingkat awal dan modul yang paling sesuai. Anda tetap yang memutuskan.</p>
      <div><a href="/placement-quiz" class="k-btn k-btn--utama">Mulai tes penempatan</a></div>
    </div>
  </section>

  {{-- Blok 2: peta modul dengan saringan tingkat --}}
  <section class="k-bagian" aria-labelledby="belajar-modul">
    <h2 id="belajar-modul" class="k-bagian__judul">Silabus dan praktikum</h2>
    <div class="k-baris" role="group" aria-label="Saring menurut tingkat">
      <button type="button" class="k-btn k-btn--kecil k-pil" data-filter-tingkat="semua" aria-pressed="true">Semua modul</button>
      @foreach ($modul as $m)
        <button type="button" class="k-btn k-btn--kecil k-pil" data-filter-tingkat="{{ $m['no'] }}" aria-pressed="false">Tingkat {{ $m['no'] }}: {{ $m['tingkat'] }}</button>
      @endforeach
    </div>

    <div class="k-kisi k-kisi--lebar" id="daftar-modul">
      @foreach ($modul as $m)
        <article class="k-kartu" data-modul-tingkat="{{ $m['no'] }}">
          <div class="k-baris">
            <span class="k-lencana k-lencana--ok">Modul {{ $m['no'] }}</span>
            <span class="k-lencana">Tingkat {{ $m['no'] }}: {{ $m['tingkat'] }}</span>
            @foreach ($m['tag'] as $t)
              <span class="k-lencana">{{ $t }}</span>
            @endforeach
          </div>
          <h3 class="k-kartu__judul">{{ $m['judul'] }}</h3>
          <p class="k-kartu__isi">{{ $m['isi'] }}</p>
          <ul class="k-daftar">
            @foreach ($m['topik'] as $t)
              <li>{{ $t }}</li>
            @endforeach
          </ul>
          <div class="k-baris">
            @foreach ($m['tantangan'] as $i => [$id, $nama])
              <a href="/tantangan/{{ $id }}/lanjut" class="k-btn k-btn--kecil {{ $i === 0 ? 'k-btn--utama' : '' }}">{{ $nama }}</a>
            @endforeach
          </div>
        </article>
      @endforeach
    </div>
    <p class="k-redup" id="modul-kosong" hidden>Belum ada modul di tingkat ini.</p>
    <div><a href="/tantangan" class="k-btn">Lihat seluruh katalog tantangan</a></div>
  </section>

  {{-- Blok 3: cara belajar dan pertanyaan umum, dilipat supaya layar tidak panjang --}}
  <section class="k-bagian" aria-labelledby="belajar-cara">
    <h2 id="belajar-cara" class="k-bagian__judul">Cara belajar di setiap modul</h2>
    <div class="k-kisi">
      @foreach ($siklus as $i => [$judul, $isi])
        <div class="k-kartu">
          <span class="k-langkah__no">{{ sprintf('%02d', $i + 1) }}</span>
          <h3 class="k-kartu__judul">{{ $judul }}</h3>
          <p class="k-kartu__isi">{{ $isi }}</p>
        </div>
      @endforeach
    </div>
    <div class="k-lipat-grup">
      @foreach ($tanya as [$q, $a])
        <details class="k-lipat">
          <summary>{{ $q }}</summary>
          <p class="k-kartu__isi">{{ $a }}</p>
        </details>
      @endforeach
    </div>
  </section>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/belajar.js')" defer></script>
@endpush
