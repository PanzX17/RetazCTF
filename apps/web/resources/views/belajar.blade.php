@extends('layouts.base')

@section('title', 'Alur Belajar & Kurikulum Praktikum - '.config('identitas.nama'))

@section('body')
<div style="min-height: 100vh; display: flex; flex-direction: column; width: 100%; background-color: var(--kertas);">
  <!-- Bilah Navigasi Atas Universal -->
  @include('partials.universal-navbar', ['activeNav' => 'belajar'])

  <!-- Modal Masuk Token Kelas -->
  @include('partials.join-token-modal')

  <main id="main-content" style="flex: 1; display: flex; flex-direction: column; width: 100%;">
    <!-- 1. Hero Halaman Belajar (Curriculum Header & Placement Quiz Callout) -->
    <section style="width: 100%; border-bottom: 1px solid var(--garis); background-color: var(--kertas-2); padding: 80px 0 64px;">
      <div class="kancil-curriculum-container" style="display: flex; flex-direction: column; gap: 32px;">
        <div class="kancil-curriculum-hero-grid">
          <div style="display: flex; flex-direction: column; gap: 14px; justify-content: center;">
            <div style="display: inline-flex; align-items: center; gap: 8px; width: fit-content; padding: 4px 12px; border: 1px solid var(--aksen); background: var(--aksen-dim); color: var(--aksen); border-radius: 4px; font-size: 12px; font-family: var(--font-mono); font-weight: 600; text-transform: uppercase;">
              <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: var(--aksen); box-shadow: 0 0 6px var(--aksen);"></span>
              Kurikulum Praktikum Keamanan Siber
            </div>

            <h1 style="font-family: var(--font-sans); font-size: clamp(30px, 3.8vw, 44px); font-weight: 800; letter-spacing: -0.025em; line-height: 1.2; margin: 0; color: var(--tinta);">
              Alur Pembelajaran Berjenjang {{ config('identitas.nama') }}
            </h1>

            <p style="font-size: 17px; line-height: 1.7; color: var(--tinta-2); margin: 0; max-width: 68ch;">
              Kurikulum modular yang membimbing mahasiswa dan siswa secara bertahap: mulai dari pemahaman observasi protokol HTTP, penemuan celah keamanan dunia nyata, bimbingan analitis Pemandu AI, hingga penulisan kode perbaikan yang lolos pengujian otomatis.
            </p>
          </div>

          <!-- Banner Placement Quiz Card -->
          <div class="panel" style="width: 100%; background: var(--kertas); border-top: 3px solid var(--aksen); display: flex; flex-direction: column; justify-content: space-between; gap: 14px; padding: 28px 24px; border-radius: 8px; box-sizing: border-box;">
            <div>
              <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                <span class="stamp-badge font-mono" style="font-size: 11.5px; color: var(--aksen); border-color: var(--aksen);">
                  UJI PENEMPATAN
                </span>
                <span class="text-xs text-muted font-mono" style="font-size: 12px;">10 Soal Objektif</span>
              </div>
              <h2 class="heading-md" style="margin: 0 0 8px; font-size: 20px; font-weight: 700;">
                Belum Tahu Tingkat Kemampuan Anda?
              </h2>
              <p class="text-sm text-muted" style="margin: 0; font-size: 14.5px; line-height: 1.6;">
                Ikuti tes penempatan singkat untuk mengidentifikasi tingkat kemampuan awal Anda (Tingkat 0 hingga 4) dan menerima rekomendasi modul yang paling sesuai.
              </p>
            </div>
            <div>
              <a href="/placement-quiz" class="btn-primary" style="width: 100%; text-decoration: none; padding: 11px 18px; font-size: 14.5px; justify-content: center; text-align: center; box-sizing: border-box;">
                Mulai Placement Quiz Sekarang &rarr;
              </a>
            </div>
          </div>
        </div>

        <!-- Filter Tingkat Kesulitan -->
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding-top: 20px; border-top: 1px solid var(--garis);">
          <span class="text-xs font-mono text-muted" style="margin-right: 8px; font-weight: 600; text-transform: uppercase; font-size: 12px;">
            Jenjang Tingkat:
          </span>
          <span style="padding: 6px 16px; border-radius: 9999px; font-size: 13.5px; font-weight: 600; background: var(--aksen); color: #ffffff;">
            Semua Modul
          </span>
          <span style="padding: 6px 16px; border-radius: 9999px; font-size: 13.5px; font-weight: 500; background: var(--kertas); color: var(--tinta-2); border: 1px solid var(--garis);">
            Tingkat 0: Pemula
          </span>
          <span style="padding: 6px 16px; border-radius: 9999px; font-size: 13.5px; font-weight: 500; background: var(--kertas); color: var(--tinta-2); border: 1px solid var(--garis);">
            Tingkat 1: Dasar
          </span>
          <span style="padding: 6px 16px; border-radius: 9999px; font-size: 13.5px; font-weight: 500; background: var(--kertas); color: var(--tinta-2); border: 1px solid var(--garis);">
            Tingkat 2: Menengah
          </span>
          <span style="padding: 6px 16px; border-radius: 9999px; font-size: 13.5px; font-weight: 500; background: var(--kertas); color: var(--tinta-2); border: 1px solid var(--garis);">
            Tingkat 3: Mahir
          </span>
        </div>
      </div>
    </section>

    <!-- 2. Peta Kurikulum Modul Berjenjang (Curriculum Modules) -->
    <section style="width: 100%; border-bottom: 1px solid var(--garis); background-color: var(--kertas); padding: 88px 0;">
      <div class="kancil-curriculum-container" style="display: flex; flex-direction: column; gap: 36px;">
        <div class="kancil-syllabus-header">
          <div>
            <div style="display: inline-block; padding: 4px 12px; background: var(--aksen-dim); border: 1px solid var(--aksen); border-radius: 4px; font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--aksen); margin-bottom: 10px; font-family: var(--font-mono);">
              Peta Pembelajaran Modular
            </div>
            <h2 class="heading-lg" style="margin: 0; font-size: clamp(26px, 3.2vw, 36px); font-weight: 800; letter-spacing: -0.02em;">
              Silabus &amp; Praktikum Laboratorium
            </h2>
            <p class="text-sm text-muted" style="margin: 8px 0 0; font-size: 16px; line-height: 1.6; max-width: 680px;">
              Setiap modul dilengkapi bilik kontainer mandiri, skenario tantangan nyata, pemandu AI sokratik, dan verifikasi perbaikan kode.
            </p>
          </div>
          <a href="/tantangan" class="btn-secondary" style="text-decoration: none; padding: 10px 20px; font-size: 14px; white-space: nowrap; height: fit-content; text-align: center;">
            Lihat Seluruh Katalog Tantangan &rarr;
          </a>
        </div>

        <div class="kancil-curriculum-grid">
          <!-- Modul 0 -->
          <article class="kancil-module-card" style="border-left: 4px solid var(--aksen); padding: 36px 32px; border-radius: 8px;">
            <div class="kancil-module-header">
              <div style="display: flex; flex-direction: column; gap: 8px;">
                <div class="kancil-module-meta">
                  <span class="stamp-badge font-mono" style="font-size: 12px; font-weight: 700; color: var(--aksen); border-color: var(--aksen);">
                    MODUL 0
                  </span>
                  <span class="stamp-badge" style="font-size: 12px;">Tingkat 0: Pemula</span>
                  <span class="kancil-module-tag">Fondasi Jaringan Web</span>
                </div>
                <h3 class="heading-md" style="margin: 0; font-size: 24px; font-weight: 700;">
                  Fondasi Protokol &amp; Observasi Web
                </h3>
              </div>
              <a href="/tantangan/00-pengenalan-http/lanjut" class="btn-primary btn-sm" style="text-decoration: none; padding: 10px 18px; font-size: 14px;">
                Buka Praktikum Modul 0 &rarr;
              </a>
            </div>

            <p class="text-sm" style="margin: 0; color: var(--tinta-2); font-size: 16px; line-height: 1.7;">
              Melatih cara berpikir investigatif pengamat sistem web. Mahasiswa mempelajari interaksi klien-peladen, cara memeriksa header HTTP, memahami kode status respons, dan mengamati penyimpanan cookies sesi secara langsung di alat inspeksi peramban.
            </p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; background: var(--kertas-3); padding: 18px 22px; border-radius: 6px; border: 1px solid var(--garis);">
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Topik Pembahasan:</strong>
                <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13.5px; color: var(--tinta-2); line-height: 1.65;">
                  <li>Anatomi Permintaan &amp; Respons HTTP/1.1</li>
                  <li>Metode GET vs POST dan Header Keamanan</li>
                  <li>Inspeksi Elemen DOM dan DevTools Network</li>
                </ul>
              </div>
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Tantangan Praktik Terkait:</strong>
                <div style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px; font-size: 13.5px; font-family: var(--font-mono);">
                  <span style="color: var(--aksen);">00-pengenalan-http: Membaca Halaman dan Mengamati Respons</span>
                </div>
              </div>
            </div>
          </article>

          <!-- Modul 1 -->
          <article class="kancil-module-card" style="border-left: 4px solid var(--kunyit); padding: 36px 32px; border-radius: 8px;">
            <div class="kancil-module-header">
              <div style="display: flex; flex-direction: column; gap: 8px;">
                <div class="kancil-module-meta">
                  <span class="stamp-badge font-mono" style="font-size: 12px; font-weight: 700; color: var(--kunyit); border-color: var(--kunyit);">
                    MODUL 1
                  </span>
                  <span class="stamp-badge" style="font-size: 12px;">Tingkat 1: Dasar</span>
                  <span class="kancil-module-tag">A01: Broken Access Control</span>
                  <span class="kancil-module-tag">A05: Security Misconfiguration</span>
                </div>
                <h3 class="heading-md" style="margin: 0; font-size: 24px; font-weight: 700;">
                  Celah Konfigurasi &amp; Insecure Direct Object References
                </h3>
              </div>
              <a href="/tantangan/03-dokumen-idor/lanjut" class="btn-primary btn-sm" style="text-decoration: none; padding: 10px 18px; font-size: 14px;">
                Buka Praktikum Modul 1 &rarr;
              </a>
            </div>

            <p class="text-sm" style="margin: 0; color: var(--tinta-2); font-size: 16px; line-height: 1.7;">
              Mengeksplorasi risiko kebocoran berkas sisa cadangan (.bak) yang ditinggalkan administrator pada direktori web publik, serta menginvestigasi kerentanan IDOR di mana parameter nomor berkas dapat dimanipulasi untuk mengakses data rahasia mahasiswa lain.
            </p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; background: var(--kertas-3); padding: 18px 22px; border-radius: 6px; border: 1px solid var(--garis);">
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Topik Pembahasan:</strong>
                <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13.5px; color: var(--tinta-2); line-height: 1.65;">
                  <li>Information Disclosure dari file cadangan server</li>
                  <li>Insecure Direct Object References (IDOR / BOLA)</li>
                  <li>Validasi Otorisasi Kepemilikan Data di Sisi Peladen</li>
                </ul>
              </div>
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Tantangan Praktik Terkait:</strong>
                <div style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px; font-size: 13.5px; font-family: var(--font-mono);">
                  <span style="color: var(--tinta);">01-berkas-cadangan-terlupa</span>
                  <span style="color: var(--aksen);">03-dokumen-transkrip-milik-pengguna-lain</span>
                </div>
              </div>
            </div>
          </article>

          <!-- Modul 2 -->
          <article class="kancil-module-card" style="border-left: 4px solid var(--aksen); padding: 36px 32px; border-radius: 8px;">
            <div class="kancil-module-header">
              <div style="display: flex; flex-direction: column; gap: 8px;">
                <div class="kancil-module-meta">
                  <span class="stamp-badge font-mono" style="font-size: 12px; font-weight: 700; color: var(--aksen); border-color: var(--aksen);">
                    MODUL 2
                  </span>
                  <span class="stamp-badge" style="font-size: 12px;">Tingkat 2: Menengah</span>
                  <span class="kancil-module-tag">A03: Injection</span>
                </div>
                <h3 class="heading-md" style="margin: 0; font-size: 24px; font-weight: 700;">
                  Kerentanan Injeksi &amp; Rekayasa Masukan Pengguna
                </h3>
              </div>
              <a href="/tantangan/04-masuk-tanpa-sandi-sqli/lanjut" class="btn-primary btn-sm" style="text-decoration: none; padding: 10px 18px; font-size: 14px;">
                Buka Praktikum Modul 2 &rarr;
              </a>
            </div>

            <p class="text-sm" style="margin: 0; color: var(--tinta-2); font-size: 16px; line-height: 1.7;">
              Membongkar cara kerja serangan Reflected Cross-Site Scripting (XSS) pada formulir pencarian dan SQL Injection authentication bypass pada mekanisme autentikasi akun. Mahasiswa belajar menulis kode remedi menggunakan parameterized prepared statements dan context-aware escaping.
            </p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; background: var(--kertas-3); padding: 18px 22px; border-radius: 6px; border: 1px solid var(--garis);">
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Topik Pembahasan:</strong>
                <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13.5px; color: var(--tinta-2); line-height: 1.65;">
                  <li>Reflected XSS dan Dampak Pencurian Sesi Cookie</li>
                  <li>SQL Injection: Tautologi dan Manipulasi Kueri</li>
                  <li>Pencegahan SQLi dengan Prepared Statements PDO</li>
                </ul>
              </div>
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Tantangan Praktik Terkait:</strong>
                <div style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px; font-size: 13.5px; font-family: var(--font-mono);">
                  <span style="color: var(--tinta);">02-pencarian-pantul-xss</span>
                  <span style="color: var(--aksen);">04-masuk-tanpa-sandi-sqli</span>
                </div>
              </div>
            </div>
          </article>

          <!-- Modul 3 -->
          <article class="kancil-module-card" style="border-left: 4px solid var(--lumut); padding: 36px 32px; border-radius: 8px;">
            <div class="kancil-module-header">
              <div style="display: flex; flex-direction: column; gap: 8px;">
                <div class="kancil-module-meta">
                  <span class="stamp-badge font-mono" style="font-size: 12px; font-weight: 700; color: var(--lumut); border-color: var(--lumut);">
                    MODUL 3
                  </span>
                  <span class="stamp-badge" style="font-size: 12px;">Tingkat 3: Mahir</span>
                  <span class="kancil-module-tag">A02: Cryptographic Failures</span>
                </div>
                <h3 class="heading-md" style="margin: 0; font-size: 24px; font-weight: 700;">
                  Kriptografi Terapan &amp; Pengamanan Kredensial
                </h3>
              </div>
              <a href="/tantangan/07-kata-sandi-tersimpan-lemah/lanjut" class="btn-primary btn-sm" style="text-decoration: none; padding: 10px 18px; font-size: 14px;">
                Buka Praktikum Modul 3 &rarr;
              </a>
            </div>

            <p class="text-sm" style="margin: 0; color: var(--tinta-2); font-size: 16px; line-height: 1.7;">
              Membuktikan bahaya penggunaan fungsi hash cepat satu arah yang telah usang (MD5/SHA-1) tanpa salt melalui teknik kamus kata sandi dan rainbow table. Mahasiswa mengganti mekanisme penyimpanan kata sandi ke algoritma derivasi modern seperti Argon2id atau bcrypt.
            </p>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; background: var(--kertas-3); padding: 18px 22px; border-radius: 6px; border: 1px solid var(--garis);">
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Topik Pembahasan:</strong>
                <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13.5px; color: var(--tinta-2); line-height: 1.65;">
                  <li>Kelemahan MD5 dan Serangan Rainbow Table</li>
                  <li>Peran Kritis Garam (Salt) Unik dan Faktor Biaya (Cost Factor)</li>
                  <li>Implementasi Standar password_hash PHP (bcrypt/Argon2id)</li>
                </ul>
              </div>
              <div>
                <strong style="font-size: 13.5px; color: var(--tinta);">Tantangan Praktik Terkait:</strong>
                <div style="margin-top: 8px; display: flex; flex-direction: column; gap: 6px; font-size: 13.5px; font-family: var(--font-mono);">
                  <span style="color: var(--aksen);">07-kata-sandi-tersimpan-lemah</span>
                </div>
              </div>
            </div>
          </article>
        </div>
      </div>
    </section>

    <!-- 3. Metodologi Pembelajaran di Setiap Modul (3 Tahap Belajar) -->
    <section style="width: 100%; border-bottom: 1px solid var(--garis); background-color: var(--kertas-2); padding: 88px 0;">
      <div class="kancil-curriculum-container">
        <div style="margin-bottom: 48px; max-width: 820px;">
          <div style="display: inline-block; padding: 4px 12px; background: var(--aksen-dim); border: 1px solid var(--aksen); border-radius: 4px; font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--aksen); margin-bottom: 12px; font-family: var(--font-mono);">
            Siklus Praktikum Mahasiswa
          </div>
          <h2 style="font-family: var(--font-sans); font-size: clamp(28px, 3.6vw, 42px); font-weight: 800; letter-spacing: -0.025em; margin: 0 0 14px; color: var(--tinta);">
            Tiga Siklus Wajib di Setiap Modul
          </h2>
          <p class="text-sm text-muted" style="margin: 0; font-size: 17px; line-height: 1.7;">
            {{ config('identitas.nama') }} tidak hanya menilai apakah Anda berhasil mendapatkan flag, melainkan bagaimana proses analitis Anda dan keberhasilan Anda dalam menutup celah tersebut.
          </p>
        </div>

        <div class="kancil-pillars-grid">
          <div class="kancil-pillar-card">
            <span style="font-family: var(--font-mono); font-size: 32px; font-weight: 700; color: var(--aksen);">01</span>
            <h3 style="font-family: var(--font-sans); font-size: 22px; font-weight: 700; margin: 0;">
              Eksploitasi di Bilik Mandiri
            </h3>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15.5px; line-height: 1.7;">
              Bilik kontainer pribadi diluncurkan khusus untuk Anda di bawah isolasi gVisor runsc non-egress. Temukan vektor serangan tanpa khawatir merusak sistem orang lain.
            </p>
          </div>

          <div class="kancil-pillar-card">
            <span style="font-family: var(--font-mono); font-size: 32px; font-weight: 700; color: var(--aksen);">02</span>
            <h3 style="font-family: var(--font-sans); font-size: 22px; font-weight: 700; margin: 0;">
              Bimbingan dari Pemandu AI
            </h3>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15.5px; line-height: 1.7;">
              Jika mengalami kebuntuan, mintalah petunjuk bertahap (Konsep, Arah, Langkah). Pemandu AI sokratik melatih pola pikir Anda tanpa pernah membocorkan flag.
            </p>
          </div>

          <div class="kancil-pillar-card">
            <span style="font-family: var(--font-mono); font-size: 32px; font-weight: 700; color: var(--lumut);">03</span>
            <h3 style="font-family: var(--font-sans); font-size: 22px; font-weight: 700; margin: 0;">
              Remediasi Kode &amp; Verifikasi
            </h3>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15.5px; line-height: 1.7;">
              Tulis penjelasan baris rentan atau kirimkan patch kode perbaikan. Runner sandbox otomatis memverifikasi bahwa celah tertutup dan fungsi aplikasi tetap berjalan utuh.
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- 4. Tanya Jawab Kurikulum Belajar (FAQ) -->
    <section style="width: 100%; border-bottom: 1px solid var(--garis); background-color: var(--kertas); padding: 88px 0;">
      <div class="kancil-curriculum-container">
        <div style="margin-bottom: 40px;">
          <h2 class="heading-lg" style="margin: 0; font-size: clamp(28px, 3.4vw, 38px); font-weight: 800; letter-spacing: -0.02em;">
            Pertanyaan Umum Seputar Alur Belajar
          </h2>
          <p class="text-sm text-muted" style="margin: 8px 0 0; font-size: 16.5px; line-height: 1.65; max-width: 760px;">
            Informasi penting bagi mahasiswa sebelum memulai praktikum di laboratorium {{ config('identitas.nama') }}.
          </p>
        </div>

        <div class="kancil-faq-grid">
          <div class="kancil-faq-card">
            <strong style="color: var(--tinta); font-size: 16.5px;">Apakah perlu menginstal Docker di laptop?</strong>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15px; line-height: 1.65;">
              Tidak perlu. Seluruh kontainer bilik dijalankan di simpul laboratorium server {{ config('identitas.nama') }}. Mahasiswa hanya membutuhkan peramban web modern.
            </p>
          </div>

          <div class="kancil-faq-card">
            <strong style="color: var(--tinta); font-size: 16.5px;">Bagaimana jika saya meminta petunjuk Pemandu AI?</strong>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15px; line-height: 1.65;">
              Petunjuk dihitung dengan penalti bertingkat (10%, 25%, 40%) sesuai formula skor baku. Pemandu AI tidak pernah memberikan solusi langsung demi menjaga integritas belajar.
            </p>
          </div>

          <div class="kancil-faq-card">
            <strong style="color: var(--tinta); font-size: 16.5px;">Apakah flag antar mahasiswa sama?</strong>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15px; line-height: 1.65;">
              Tidak. Flag digenerasi secara dinamis menggunakan HMAC unik berbasis ID pengguna dan instans bilik. Flag mahasiswa lain tidak akan valid di akun Anda.
            </p>
          </div>

          <div class="kancil-faq-card">
            <strong style="color: var(--tinta); font-size: 16.5px;">Kapan modul dianggap tuntas?</strong>
            <p class="text-sm text-muted" style="margin: 0; font-size: 15px; line-height: 1.65;">
              Modul tuntas saat mahasiswa berhasil menyerahkan flag yang valid serta menyelesaikan verifikasi analisis baris rentan atau patch kode otomatis.
            </p>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- Kaki Halaman Lengkap -->
  <footer style="border-top: 1px solid var(--garis); background-color: var(--kertas-2); padding: 56px 0 36px; width: 100%;">
    <div class="kancil-curriculum-container" style="display: flex; flex-direction: column; gap: 36px;">
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 36px;">
        <div style="display: flex; flex-direction: column; gap: 10px;">
          <div style="font-family: var(--font-sans); font-size: 24px; font-weight: 800;">{{ config('identitas.nama') }}</div>
          <p class="text-xs text-muted" style="margin: 0; font-size: 13.5px; line-height: 1.65;">
            Laboratorium virtual keamanan siber berbahasa Indonesia untuk mahasiswa (proyek tugas akhir skripsi). Menggabungkan penyerangan bilik mandiri, bimbingan AI etis, dan verifikasi patch otomatis.
          </p>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px;" class="text-xs">
          <div style="font-weight: 700; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px;" class="font-mono text-muted">Navigasi Utama</div>
          <a href="/" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Profil Platform</a>
          <a href="/belajar" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Alur Belajar &amp; Kurikulum</a>
          <a href="/tantangan" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Katalog Tantangan</a>
          <a href="/placement-quiz" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Placement Quiz</a>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px;" class="text-xs">
          <div style="font-weight: 700; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px;" class="font-mono text-muted">Panduan &amp; Kebijakan</div>
          <span style="color: var(--tinta-2); font-size: 14px;">Standar Integritas &amp; Etika Praktikum</span>
          <span style="color: var(--tinta-2); font-size: 14px;">Kerahasiaan Data &amp; Riset Akademik</span>
          <a href="/banding" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Prosedur Banding Akun</a>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px;" class="text-xs">
          <div style="font-weight: 700; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px;" class="font-mono text-muted">Akses Platform</div>
          <a href="/masuk" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Masuk Akun Kampus</a>
          <a href="/daftar" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Daftar dengan Token Kelas</a>
          <a href="/admin" style="color: var(--tinta-2); text-decoration: none; font-size: 14px;">Portal SOC Administrator</a>
          <span class="text-muted font-mono" style="margin-top: 4px; font-size: 12px;">Node Lab: gVisor / Non-Egress</span>
        </div>
      </div>

      <div style="border-top: 1px solid var(--garis); padding-top: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;" class="text-xs text-muted">
        <div style="font-size: 13.5px;">
          &copy; {{ date('Y') }} Laboratorium Keamanan Siber Kampus. Seluruh hak cipta dilindungi.
        </div>
        <div style="display: flex; gap: 16px; align-items: center; font-size: 13px;">
          <span>LAMPP / Laravel 11 / Node.js Orchestrator</span>
          <span>&middot;</span>
          <span>Dual-Node Architecture</span>
        </div>
      </div>
    </div>
  </footer>
</div>
@endsection

