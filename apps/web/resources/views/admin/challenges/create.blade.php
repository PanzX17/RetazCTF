@extends('admin.layouts.admin-shell')

@section('title', 'Buat Tantangan Baru & Generator AI - Panel Admin '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .generator-box {
    background: linear-gradient(145deg, rgba(30, 41, 59, 0.7) 0%, rgba(15, 23, 42, 0.9) 100%);
    border: 1px solid rgba(244, 63, 94, 0.35);
    border-radius: 10px;
    padding: 24px;
    box-shadow: 0 8px 32px -8px rgba(0, 0, 0, 0.5);
  }
  .form-panel {
    background-color: #0b0f19;
    border: 1px solid #1e293b;
    border-radius: 8px;
    padding: 24px;
  }
</style>
@endpush

@section('content')
<div class="space-y-8 max-w-5xl mx-auto">

  {{-- Header Halaman --}}
  <div class="flex items-center justify-between border-b border-slate-800 pb-4">
    <div>
      <div class="flex items-center gap-2 text-xs font-mono text-slate-400 mb-1">
        <a href="{{ route('admin.challenges.index') }}" class="hover:text-rose-400">&larr; Kembali ke Katalog</a>
        <span>/</span>
        <span class="text-slate-200">Generator &amp; Form Pembuatan</span>
      </div>
      <h1 class="text-xl font-bold tracking-tight text-white flex items-center gap-2.5">
        <svg class="w-6 h-6 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
        </svg>
        Penyusun Tantangan Praktikum (AI Generator)
      </h1>
      <p class="text-xs text-slate-400 mt-1">
        Gunakan AI Peran 2 (Penyusun Tantangan) untuk merancang draf Kartu Serangan, cerita, tugas berjenjang, dan petunjuk otomatis berdasarkan parameter rintangan.
      </p>
    </div>
  </div>

  {{-- 1. KOTAK GENERATOR AI (BOX PARAMETER RINTANGAN) --}}
  <div class="generator-box space-y-5">
    <div class="flex items-center justify-between border-b border-slate-800/80 pb-3">
      <div class="flex items-center gap-2.5">
        <div class="w-7 h-7 rounded-md bg-rose-950/80 border border-rose-800 flex items-center justify-center text-rose-400">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold text-white uppercase tracking-wider font-mono">Kotak Pilihan Rintangan AI</h2>
          <p class="text-[11.5px] text-slate-400">Tentukan teknik, sistem target, dan tujuan akhir. AI akan menyusun seluruh skenario laboratorium.</p>
        </div>
      </div>

      <span class="px-2.5 py-1 rounded text-[11px] font-mono font-semibold bg-rose-950/60 text-rose-300 border border-rose-800">
        Peran: AI Penyusun
      </span>
    </div>

    <form id="aiGeneratorForm" data-submit="runAiChallengeGenerator" class="space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        {{-- Pilihan Kategori OWASP --}}
        <div>
          <label for="aiOwaspCategory" class="block text-xs font-semibold text-slate-300 mb-1.5">
            1. Kategori Kerentanan (OWASP Top 10) <span class="text-rose-400">*</span>
          </label>
          <select id="aiOwaspCategory" name="owaspCategory" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none">
            <option value="A01:2021-Broken Access Control">A01:2021 - Broken Access Control</option>
            <option value="A02:2021-Cryptographic Failures">A02:2021 - Cryptographic Failures</option>
            <option value="A03:2021-Injection" selected>A03:2021 - Injection (SQLi, Command Injection, LDAP)</option>
            <option value="A04:2021-Insecure Design">A04:2021 - Insecure Design</option>
            <option value="A05:2021-Security Misconfiguration">A05:2021 - Security Misconfiguration</option>
            <option value="A06:2021-Vulnerable and Outdated Components">A06:2021 - Vulnerable Components</option>
            <option value="A07:2021-Identification and Authentication Failures">A07:2021 - Identification &amp; Auth Failures</option>
            <option value="A08:2021-Software and Data Integrity Failures">A08:2021 - Software &amp; Data Integrity</option>
            <option value="A09:2021-Security Logging and Monitoring Failures">A09:2021 - Security Logging &amp; Monitoring</option>
            <option value="A10:2021-Server-Side Request Forgery">A10:2021 - Server-Side Request Forgery (SSRF)</option>
          </select>
        </div>

        {{-- Tingkat Kesulitan --}}
        <div>
          <label for="aiSkillLevel" class="block text-xs font-semibold text-slate-300 mb-1.5">
            2. Tingkat Kesulitan <span class="text-rose-400">*</span>
          </label>
          <select id="aiSkillLevel" name="skillLevel" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none">
            <option value="Pemula">Tingkat 0: Pemula (Observasi HTTP &amp; Header)</option>
            <option value="Dasar" selected>Tingkat 1: Dasar (Celah Masukan Langsung / Teks Biasa)</option>
            <option value="Menengah">Tingkat 2: Menengah (Blind Injeksi / IDOR Kompleks)</option>
            <option value="Mahir">Tingkat 3: Mahir (Bypass Filter / Token Manipulation)</option>
            <option value="Ahli">Tingkat 4: Ahli (Rantai Eksploitasi Ganda / Deserialisasi)</option>
          </select>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        {{-- Sistem & Lingkungan --}}
        <div>
          <label for="aiSystemTarget" class="block text-xs font-semibold text-slate-300 mb-1.5">
            3. Sistem &amp; Lingkungan Target <span class="text-rose-400">*</span>
          </label>
          <input type="text" id="aiSystemTarget" name="systemTarget" required
                 value="Linux Alpine + Node.js Express &amp; SQLite"
                 placeholder="contoh: Ubuntu PHP LAMP, FastAPI Python, Go Gin"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none" />
        </div>

        {{-- Teknik & Bentuk Rintangan --}}
        <div>
          <label for="aiTechnique" class="block text-xs font-semibold text-slate-300 mb-1.5">
            4. Teknik Eksploitasi / Rintangan <span class="text-rose-400">*</span>
          </label>
          <input type="text" id="aiTechnique" name="technique" required
                 value="SQL Injection UNION-based pada formulir login"
                 placeholder="contoh: IDOR parameter tampering, JWT None Alg, LFI"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none" />
        </div>

        {{-- Apa yang Didapat (Target Perolehan) --}}
        <div>
          <label for="aiWhatToGet" class="block text-xs font-semibold text-slate-300 mb-1.5">
            5. Target Perolehan (Dapat Apa) <span class="text-rose-400">*</span>
          </label>
          <input type="text" id="aiWhatToGet" name="whatToGet" required
                 value="Flag dinamis format KANCIL{...} di dashboard admin"
                 placeholder="contoh: Token JWT rahasia, kredensial db, data sensitif"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none" />
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        {{-- Konteks Skenario / Cerita --}}
        <div class="md:col-span-2">
          <label for="aiStoryContext" class="block text-xs font-semibold text-slate-300 mb-1.5">
            6. Latar Belakang / Konteks Kasus
          </label>
          <input type="text" id="aiStoryContext" name="storyContext"
                 value="Portal internal perpustakaan kampus yang mengalami kebocoran data anggota"
                 placeholder="Cerita singkat atau konteks skenario dunia nyata"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none" />
        </div>

        {{-- Jumlah Tugas --}}
        <div>
          <label for="aiTaskCount" class="block text-xs font-semibold text-slate-300 mb-1.5">
            7. Jumlah Tugas Berjenjang
          </label>
          <select id="aiTaskCount" name="taskCount"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-rose-500 focus:outline-none">
            <option value="1">1 Tugas (Langsung Eksploitasi)</option>
            <option value="2" selected>2 Tugas (Observasi Celah + Eksploitasi Flag)</option>
            <option value="3">3 Tugas (Observasi + Eksploitasi + Ekstraksi Lanjut)</option>
          </select>
        </div>
      </div>

      {{-- Tombol Generate --}}
      <div class="flex items-center justify-between pt-2">
        <span class="text-[11px] text-slate-400 italic">
          AI akan memvalidasi skema {{ config('identitas.nama') }} dan menyusun tangga petunjuk (10%, 25%, 40%) secara otomatis.
        </span>

        <button type="submit" id="btnRunAi"
                class="px-5 py-2.5 bg-rose-600 hover:bg-rose-500 text-white rounded text-xs font-bold transition-all flex items-center gap-2 shadow-lg shadow-rose-950/40">
          <svg id="aiIcon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
          </svg>
          <span id="aiBtnText">Hasilkan Draf dengan AI</span>
        </button>
      </div>
    </form>

    {{-- Pesan Status AI --}}
    <div id="aiStatusMessage" class="hidden p-3 rounded text-xs"></div>
  </div>

  {{-- 2. FORMULIR PENINJAUAN & PENYUNTINGAN TANTANGAN --}}
  <div class="form-panel space-y-6">
    <div class="border-b border-slate-800 pb-3 flex items-center justify-between">
      <div>
        <h2 class="text-base font-bold text-white flex items-center gap-2">
          <svg class="w-5 h-5 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
          </svg>
          Peninjauan &amp; Penyuntingan Spesifikasi Tantangan
        </h2>
        <p class="text-xs text-slate-400 mt-0.5">
          Anda dapat meninjau dan mengubah setiap teks yang dihasilkan AI sebelum menyimpannya ke katalog resmi.
        </p>
      </div>

      <span id="draftLoadedBadge" class="hidden px-2.5 py-1 rounded text-[11px] font-mono bg-emerald-950 text-emerald-400 border border-emerald-800">
        Draf AI Termuat
      </span>
    </div>

    <form method="POST" action="{{ route('admin.challenges.store') }}" id="saveChallengeForm" class="space-y-6">
      @csrf

      {{-- Identitas Utama --}}
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="formId" class="block text-xs font-semibold text-slate-300 mb-1">ID / Slug Tantangan <span class="text-rose-400">*</span></label>
          <input type="text" id="formId" name="id" required maxlength="64" placeholder="contoh: 04-masuk-tanpa-sandi-sqli"
                 class="w-full bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div class="md:col-span-2">
          <label for="formTitle" class="block text-xs font-semibold text-slate-300 mb-1">Judul Tantangan <span class="text-rose-400">*</span></label>
          <input type="text" id="formTitle" name="title" required maxlength="160" placeholder="contoh: Masuk Tanpa Sandi: SQL Injection Login Bypass"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="formSummary" class="block text-xs font-semibold text-slate-300 mb-1">Ringkasan Singkat (Maks 280 Karakter) <span class="text-rose-400">*</span></label>
        <textarea id="formSummary" name="summary" required rows="2" maxlength="280"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none"
                  placeholder="Ringkasan singkat skenario praktikum untuk kartu katalog..."></textarea>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
          <label for="formOwasp" class="block text-xs font-semibold text-slate-300 mb-1">Kategori OWASP <span class="text-rose-400">*</span></label>
          <input type="text" id="formOwasp" name="owasp_category" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div>
          <label for="formSkillLevel" class="block text-xs font-semibold text-slate-300 mb-1">Tingkat Kemahiran <span class="text-rose-400">*</span></label>
          <select id="formSkillLevel" name="skill_level" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="Pemula">Pemula</option>
            <option value="Dasar">Dasar</option>
            <option value="Menengah">Menengah</option>
            <option value="Mahir">Mahir</option>
            <option value="Ahli">Ahli</option>
          </select>
        </div>

        <div>
          <label for="formMinutes" class="block text-xs font-semibold text-slate-300 mb-1">Estimasi Waktu (Menit) <span class="text-rose-400">*</span></label>
          <input type="number" id="formMinutes" name="estimated_minutes" value="25" min="5" max="180" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div>
          <label for="formStatus" class="block text-xs font-semibold text-slate-300 mb-1">Status Publikasi <span class="text-rose-400">*</span></label>
          <select id="formStatus" name="status" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="published">Terbit (Dapat Diakses)</option>
            <option value="draft">Draf (Tinjauan Internal)</option>
            <option value="archived">Arsip</option>
          </select>
        </div>
      </div>

      {{-- Cerita Skenario --}}
      <div>
        <label for="formStory" class="block text-xs font-semibold text-slate-300 mb-1">Cerita Latar Belakang (Narasi Mahasiswa) <span class="text-rose-400">*</span></label>
        <textarea id="formStory" name="story" required rows="3"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none"
                  placeholder="Ceritakan latar belakang sistem, kecurigaan anomali, dan misi praktikan..."></textarea>
      </div>

      {{-- Kartu Serangan (5 Komponen) --}}
      <div class="bg-slate-950/70 border border-slate-800 rounded-lg p-4 space-y-3">
        <div class="text-xs font-bold text-rose-300 uppercase tracking-wider font-mono">
          Kartu Serangan (Attack Card - 5 Komponen)
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label for="formTarget" class="block text-[11px] font-medium text-slate-400 mb-1">Target Aplikasi</label>
            <input type="text" id="formTarget" name="target" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>

          <div>
            <label for="formCelah" class="block text-[11px] font-medium text-slate-400 mb-1">Celah Keamanan</label>
            <input type="text" id="formCelah" name="celah" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>
        </div>

        <div>
          <label for="formCaraKerja" class="block text-[11px] font-medium text-slate-400 mb-1">Cara Kerja Serangan</label>
          <input type="text" id="formCaraKerja" name="cara_kerja" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label for="formKeuntungan" class="block text-[11px] font-medium text-slate-400 mb-1">Keuntungan Penyerang</label>
            <input type="text" id="formKeuntungan" name="keuntungan" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>

          <div>
            <label for="formPertahanan" class="block text-[11px] font-medium text-slate-400 mb-1">Pertahanan / Mitigasi</label>
            <input type="text" id="formPertahanan" name="pertahanan" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>
        </div>
      </div>

      {{-- Tugas & Petunjuk --}}
      <div id="tasksContainer" class="space-y-4">
        <div class="flex items-center justify-between border-b border-slate-800 pb-2">
          <div class="text-xs font-bold text-sky-300 uppercase tracking-wider font-mono">
            Daftar Tugas Praktikum &amp; Petunjuk Bertingkat
          </div>
        </div>

        {{-- Tugas 1 (Default) --}}
        <div class="task-card bg-slate-950/60 border border-slate-800 rounded-lg p-4 space-y-3" id="taskRow1">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-white font-mono">Tugas 1</span>
            <div class="flex items-center gap-3">
              <label class="text-[11px] text-slate-400">Tipe:</label>
              <select name="tasks[0][type]" class="bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1">
                <option value="text">Teks / Identifikasi</option>
                <option value="flag">Flag Dinamis</option>
                <option value="angka_acak">Angka Acak</option>
              </select>

              <label class="text-[11px] text-slate-400">Poin:</label>
              <input type="number" name="tasks[0][base_points]" value="30" min="10" max="100" class="w-16 bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1" />
            </div>
          </div>

          <div>
            <label class="block text-[11px] text-slate-400 mb-1">Pertanyaan Tugas 1</label>
            <input type="text" name="tasks[0][question]" id="taskQ1" required class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
          </div>

          {{-- 3 Petunjuk --}}
          <div class="space-y-2 pt-2 border-t border-slate-800/80">
            <div class="text-[11px] font-semibold text-slate-400">Petunjuk Bertingkat (Potongan 10%, 25%, 40%):</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
              <div>
                <span class="text-[10px] text-emerald-400 font-mono">Petunjuk 1 (10% - Konsep)</span>
                <input type="hidden" name="tasks[0][hints][0][deduction_percent]" value="10" />
                <textarea name="tasks[0][hints][0][content]" id="task1H1" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
              <div>
                <span class="text-[10px] text-sky-400 font-mono">Petunjuk 2 (25% - Arah)</span>
                <input type="hidden" name="tasks[0][hints][1][deduction_percent]" value="25" />
                <textarea name="tasks[0][hints][1][content]" id="task1H2" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
              <div>
                <span class="text-[10px] text-rose-400 font-mono">Petunjuk 3 (40% - Langkah)</span>
                <input type="hidden" name="tasks[0][hints][2][deduction_percent]" value="40" />
                <textarea name="tasks[0][hints][2][content]" id="task1H3" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
            </div>
          </div>
        </div>

        {{-- Tugas 2 (Default) --}}
        <div class="task-card bg-slate-950/60 border border-slate-800 rounded-lg p-4 space-y-3" id="taskRow2">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-white font-mono">Tugas 2</span>
            <div class="flex items-center gap-3">
              <label class="text-[11px] text-slate-400">Tipe:</label>
              <select name="tasks[1][type]" class="bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1">
                <option value="flag" selected>Flag Dinamis</option>
                <option value="text">Teks / Identifikasi</option>
                <option value="angka_acak">Angka Acak</option>
              </select>

              <label class="text-[11px] text-slate-400">Poin:</label>
              <input type="number" name="tasks[1][base_points]" value="70" min="10" max="100" class="w-16 bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1" />
            </div>
          </div>

          <div>
            <label class="block text-[11px] text-slate-400 mb-1">Pertanyaan Tugas 2</label>
            <input type="text" name="tasks[1][question]" id="taskQ2" required class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
          </div>

          {{-- 3 Petunjuk --}}
          <div class="space-y-2 pt-2 border-t border-slate-800/80">
            <div class="text-[11px] font-semibold text-slate-400">Petunjuk Bertingkat (Potongan 10%, 25%, 40%):</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
              <div>
                <span class="text-[10px] text-emerald-400 font-mono">Petunjuk 1 (10% - Konsep)</span>
                <input type="hidden" name="tasks[1][hints][0][deduction_percent]" value="10" />
                <textarea name="tasks[1][hints][0][content]" id="task2H1" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
              <div>
                <span class="text-[10px] text-sky-400 font-mono">Petunjuk 2 (25% - Arah)</span>
                <input type="hidden" name="tasks[1][hints][1][deduction_percent]" value="25" />
                <textarea name="tasks[1][hints][1][content]" id="task2H2" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
              <div>
                <span class="text-[10px] text-rose-400 font-mono">Petunjuk 3 (40% - Langkah)</span>
                <input type="hidden" name="tasks[1][hints][2][deduction_percent]" value="40" />
                <textarea name="tasks[1][hints][2][content]" id="task2H3" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5"></textarea>
              </div>
            </div>
          </div>
        </div>
      </div>

      {{-- Tombol Aksi Simpan --}}
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-800">
        <a href="{{ route('admin.challenges.index') }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-semibold transition-colors">
          Batal
        </a>

        <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded text-xs font-bold transition-all shadow-md">
          Simpan Tantangan ke Katalog
        </button>
      </div>
    </form>
  </div>

</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  async function runAiChallengeGenerator() {
    var btn = document.getElementById('btnRunAi');
    var btnText = document.getElementById('aiBtnText');
    var statusBox = document.getElementById('aiStatusMessage');

    btn.disabled = true;
    btn.classList.add('opacity-75', 'cursor-not-allowed');
    btnText.textContent = 'Menyusun draf skenario...';

    statusBox.className = 'p-3 rounded text-xs bg-slate-800 text-slate-300 border border-slate-700 flex items-center gap-2';
    statusBox.innerHTML = '<span class="animate-spin inline-block w-3.5 h-3.5 border-2 border-rose-500 border-t-transparent rounded-full"></span> AI Penyusun sedang merancang Kartu Serangan dan petunjuk bertingkat...';
    statusBox.classList.remove('hidden');

    var payload = {
      owaspCategory: document.getElementById('aiOwaspCategory').value,
      skillLevel: document.getElementById('aiSkillLevel').value,
      systemTarget: document.getElementById('aiSystemTarget').value,
      technique: document.getElementById('aiTechnique').value,
      whatToGet: document.getElementById('aiWhatToGet').value,
      storyContext: document.getElementById('aiStoryContext').value,
      taskCount: parseInt(document.getElementById('aiTaskCount').value, 10),
    };

    try {
      var csrfToken = document.querySelector('input[name="_token"]')?.value || '';
      var res = await fetch('{{ route("admin.challenges.generate-ai") }}', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json'
        },
        body: JSON.stringify(payload)
      });

      var data = await res.json();

      if (!res.ok || !data.ok) {
        throw new Error(data.message || 'Gagal menghasilkan draf tantangan');
      }

      applyAiDraftToForm(data.draft);

      statusBox.className = 'p-3 rounded text-xs bg-emerald-950/80 text-emerald-300 border border-emerald-800 flex items-center gap-2';
      statusBox.innerHTML = '<strong>Berhasil!</strong> Draf tantangan berhasil disusun oleh AI dan telah mengisi formulir peninjauan di bawah.';
      document.getElementById('draftLoadedBadge').classList.remove('hidden');

      // Gulir halus ke formulir peninjauan
      document.getElementById('saveChallengeForm').scrollIntoView({ behavior: 'smooth' });
    } catch (err) {
      statusBox.className = 'p-3 rounded text-xs bg-rose-950/80 text-rose-300 border border-rose-800';
      statusBox.textContent = 'Galat: ' + err.message;
    } finally {
      btn.disabled = false;
      btn.classList.remove('opacity-75', 'cursor-not-allowed');
      btnText.textContent = 'Hasilkan Draf dengan AI';
    }
  }

  function applyAiDraftToForm(draft) {
    if (!draft) return;

    if (draft.id) document.getElementById('formId').value = draft.id;
    if (draft.title) document.getElementById('formTitle').value = draft.title;
    if (draft.summary) document.getElementById('formSummary').value = draft.summary;
    if (draft.owasp_category) document.getElementById('formOwasp').value = draft.owasp_category;
    if (draft.skill_level) document.getElementById('formSkillLevel').value = draft.skill_level;
    if (draft.estimated_minutes) document.getElementById('formMinutes').value = draft.estimated_minutes;
    if (draft.story) document.getElementById('formStory').value = draft.story;

    if (draft.attack_card) {
      if (draft.attack_card.target) document.getElementById('formTarget').value = draft.attack_card.target;
      if (draft.attack_card.celah) document.getElementById('formCelah').value = draft.attack_card.celah;
      if (draft.attack_card.cara_kerja) document.getElementById('formCaraKerja').value = draft.attack_card.cara_kerja;
      if (draft.attack_card.keuntungan) document.getElementById('formKeuntungan').value = draft.attack_card.keuntungan;
      if (draft.attack_card.pertahanan) document.getElementById('formPertahanan').value = draft.attack_card.pertahanan;
    }

    if (draft.tasks && Array.isArray(draft.tasks)) {
      if (draft.tasks[0]) {
        var t1 = draft.tasks[0];
        document.getElementById('taskQ1').value = t1.question || '';
        if (t1.hints && t1.hints[0]) document.getElementById('task1H1').value = t1.hints[0].content || '';
        if (t1.hints && t1.hints[1]) document.getElementById('task1H2').value = t1.hints[1].content || '';
        if (t1.hints && t1.hints[2]) document.getElementById('task1H3').value = t1.hints[2].content || '';
      }

      if (draft.tasks[1]) {
        var t2 = draft.tasks[1];
        document.getElementById('taskQ2').value = t2.question || '';
        if (t2.hints && t2.hints[0]) document.getElementById('task2H1').value = t2.hints[0].content || '';
        if (t2.hints && t2.hints[1]) document.getElementById('task2H2').value = t2.hints[1].content || '';
        if (t2.hints && t2.hints[2]) document.getElementById('task2H3').value = t2.hints[2].content || '';
      }
    }
  }
</script>
@endpush
@endsection

