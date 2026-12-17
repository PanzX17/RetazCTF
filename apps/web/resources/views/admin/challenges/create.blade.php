@extends('admin.layouts.admin-shell')

@section('title', 'Buat Tantangan Baru & Generator AI - Panel Admin '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .generator-box {
    background: linear-gradient(145deg, rgb(var(--kertas-3-rgb) / 0.7) 0%, rgb(var(--kertas-2-rgb) / 0.9) 100%);
    border: 1px solid rgb(var(--ok-rgb) / 0.35);
    border-radius: 10px;
    padding: 24px;
    box-shadow: 0 8px 32px -8px rgba(0, 0, 0, 0.5);
  }
  .form-panel {
    background-color: var(--kertas-2);
    border: 1px solid var(--garis);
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
        <a href="{{ route('admin.challenges.index') }}" class="hover:text-emerald-400">&larr; Kembali ke Katalog</a>
        <span>/</span>
        <span class="text-slate-200">Generator &amp; Form Pembuatan</span>
      </div>
      <h1 class="text-xl font-bold tracking-tight text-white flex items-center gap-2.5">
        <svg class="w-6 h-6 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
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
        <div class="w-7 h-7 rounded-md bg-emerald-950/80 border border-emerald-800 flex items-center justify-center text-emerald-400">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
          </svg>
        </div>
        <div>
          <h2 class="text-sm font-bold text-white uppercase tracking-wider font-mono">Kotak Pilihan Rintangan AI</h2>
          <p class="text-[11.5px] text-slate-400">Tentukan teknik, sistem target, dan tujuan akhir. AI akan menyusun seluruh skenario laboratorium.</p>
        </div>
      </div>

      <span class="px-2.5 py-1 rounded text-[11px] font-mono font-semibold bg-emerald-950/60 text-emerald-300 border border-emerald-800">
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
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none">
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
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none">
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
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none" />
        </div>

        {{-- Teknik & Bentuk Rintangan --}}
        <div>
          <label for="aiTechnique" class="block text-xs font-semibold text-slate-300 mb-1.5">
            4. Teknik Eksploitasi / Rintangan <span class="text-rose-400">*</span>
          </label>
          <input type="text" id="aiTechnique" name="technique" required
                 value="SQL Injection UNION-based pada formulir login"
                 placeholder="contoh: IDOR parameter tampering, JWT None Alg, LFI"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none" />
        </div>

        {{-- Apa yang Didapat (Target Perolehan) --}}
        <div>
          <label for="aiWhatToGet" class="block text-xs font-semibold text-slate-300 mb-1.5">
            5. Target Perolehan (Dapat Apa) <span class="text-rose-400">*</span>
          </label>
          <input type="text" id="aiWhatToGet" name="whatToGet" required
                 value="Flag dinamis format KANCIL{...} di dashboard admin"
                 placeholder="contoh: Token JWT rahasia, kredensial db, data sensitif"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none" />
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
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none" />
        </div>

        {{-- Jumlah Tugas --}}
        <div>
          <label for="aiTaskCount" class="block text-xs font-semibold text-slate-300 mb-1.5">
            7. Jumlah Tugas Berjenjang
          </label>
          <select id="aiTaskCount" name="taskCount"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2.5 focus:border-emerald-400 focus:outline-none">
            <option value="1">1 Tugas (Langsung Eksploitasi)</option>
            <option value="2" selected>2 Tugas (Observasi Celah + Eksploitasi Flag)</option>
            <option value="3">3 Tugas (Observasi + Eksploitasi + Ekstraksi Lanjut)</option>
          </select>
        </div>
      </div>

      {{-- Langkah 2-3: tiga usulan skenario --}}
      <div class="border border-slate-800 rounded p-4 space-y-3" id="scenarioPanel">
        <div class="flex items-center justify-between gap-3">
          <div>
            <p class="text-xs font-semibold text-slate-200">Usulan skenario (opsional)</p>
            <p class="text-[11px] text-slate-400">AI mengusulkan tiga skenario untuk kategori dan tingkat di atas. Anda bebas memilih salah satu; tanda rekomendasi hanya saran dari data, bukan keputusan.</p>
          </div>
          <div class="flex gap-2">
            <button type="button" id="btnScenarios" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-100 rounded text-xs font-semibold">Usulkan 3 skenario</button>
            <button type="button" id="btnScenariosRetry" class="hidden px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-100 rounded text-xs font-semibold">Coba lagi</button>
          </div>
        </div>
        <div id="scenarioStatus" class="hidden text-[11px]"></div>
        <div id="scenarioList" class="grid grid-cols-1 md:grid-cols-3 gap-3"></div>
      </div>

      {{-- Tombol Generate --}}
      <div class="flex items-center justify-between pt-2">
        <span class="text-[11px] text-slate-400 italic">
          AI akan memvalidasi skema {{ config('identitas.nama') }} dan menyusun tangga petunjuk (10%, 25%, 40%) secara otomatis.
        </span>

        <button type="submit" id="btnRunAi"
                class="px-5 py-2.5 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-bold transition-all flex items-center gap-2">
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

    @include('admin.challenges._form')
  </div>

</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  var scenarioTitles = [];

  function renderScenarios(options) {
    var list = document.getElementById('scenarioList');
    list.textContent = '';
    options.forEach(function (o, i) {
      var card = document.createElement('label');
      card.className = 'block border border-slate-700 rounded p-3 cursor-pointer hover:border-sky-600 text-xs space-y-1';
      var radio = document.createElement('input');
      radio.type = 'radio';
      radio.name = 'scenarioChoice';
      radio.className = 'mr-2';
      radio.addEventListener('change', function () {
        document.getElementById('aiTechnique').value = o.judul;
      });
      var title = document.createElement('span');
      title.className = 'font-semibold text-slate-100';
      title.textContent = o.judul;
      var meta = document.createElement('p');
      meta.className = 'text-[11px] text-slate-400';
      meta.textContent = 'Kesulitan ' + o.kesulitan + ' - ' + o.langkahRantai + ' langkah rantai';
      var pola = document.createElement('p');
      pola.className = 'text-slate-300';
      pola.textContent = o.pola;
      card.append(radio, title, meta, pola);
      if (o.direkomendasikan) {
        var rec = document.createElement('p');
        rec.className = 'text-[11px] text-emerald-300 border-t border-slate-800 pt-1 mt-1';
        rec.textContent = 'Direkomendasikan: ' + o.alasanRekomendasi;
        card.append(rec);
      }
      list.append(card);
    });
  }

  async function proposeScenarios() {
    var status = document.getElementById('scenarioStatus');
    var btn = document.getElementById('btnScenarios');
    var retry = document.getElementById('btnScenariosRetry');
    btn.disabled = true;
    retry.disabled = true;
    status.className = 'text-[11px] text-slate-400';
    status.textContent = 'Menyusun usulan skenario...';
    try {
      var csrfToken = document.querySelector('input[name="_token"]')?.value || '';
      var res = await fetch('{{ route("admin.challenges.scenarios") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
        body: JSON.stringify({
          owaspCategory: document.getElementById('aiOwaspCategory').value,
          skillLevel: document.getElementById('aiSkillLevel').value,
          storyContext: document.getElementById('aiStoryContext').value,
          sebelumnya: scenarioTitles.slice(-3)
        })
      });
      var data = await res.json();
      if (!res.ok || !data.ok) {
        throw new Error(data.message || 'Gagal menyusun usulan skenario.');
      }
      scenarioTitles = scenarioTitles.concat(data.options.map(function (o) { return o.judul; }));
      renderScenarios(data.options);
      status.textContent = data.message;
      retry.classList.remove('hidden');
    } catch (err) {
      status.className = 'text-[11px] text-rose-300';
      status.textContent = err.message;
    } finally {
      btn.disabled = false;
      retry.disabled = false;
    }
  }

  document.getElementById('btnScenarios').addEventListener('click', proposeScenarios);
  document.getElementById('btnScenariosRetry').addEventListener('click', proposeScenarios);

  async function runAiChallengeGenerator() {
    var btn = document.getElementById('btnRunAi');
    var btnText = document.getElementById('aiBtnText');
    var statusBox = document.getElementById('aiStatusMessage');

    btn.disabled = true;
    btn.classList.add('opacity-75', 'cursor-not-allowed');
    btnText.textContent = 'Menyusun draf skenario...';

    statusBox.className = 'p-3 rounded text-xs bg-slate-800 text-slate-300 border border-slate-700 flex items-center gap-2';
    statusBox.innerHTML = '<span class="animate-spin inline-block w-3.5 h-3.5 border-2 border-emerald-400 border-t-transparent rounded-full"></span> AI Penyusun sedang merancang Kartu Serangan dan petunjuk bertingkat...';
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

    if (draft.code_skeleton) document.getElementById('formCodeSkeleton').value = draft.code_skeleton;
    if (draft.creator_guide && Array.isArray(draft.creator_guide.langkah)) {
      draft.creator_guide.langkah.slice(0, 8).forEach(function (g, i) {
        ['alat', 'keluaran', 'hampir'].forEach(function (k) {
          var el = document.querySelector('[name="creator_guide[' + i + '][' + k + ']"]');
          if (el && g && typeof g[k] === 'string') { el.value = g[k]; }
        });
      });
    }

    if (draft.attack_card) {
      if (draft.attack_card.target) document.getElementById('formTarget').value = draft.attack_card.target;
      if (draft.attack_card.celah) document.getElementById('formCelah').value = draft.attack_card.celah;
      if (draft.attack_card.cara_kerja) document.getElementById('formCaraKerja').value = draft.attack_card.cara_kerja;
      if (draft.attack_card.keuntungan) document.getElementById('formKeuntungan').value = draft.attack_card.keuntungan;
      if (draft.attack_card.pertahanan) document.getElementById('formPertahanan').value = draft.attack_card.pertahanan;
    }

    if (draft.tasks && Array.isArray(draft.tasks) && draft.tasks.length) {
      window.taskRows.setCount(draft.tasks.length);
      draft.tasks.forEach(function (task, index) {
        var n = index + 1;
        var question = document.getElementById('taskQ' + n);
        if (!question) return;
        question.value = task.question || '';
        (task.hints || []).slice(0, 3).forEach(function (hint, level) {
          document.getElementById('task' + n + 'H' + (level + 1)).value = hint.content || '';
        });
      });
    }
  }
</script>
@endpush
@endsection

