{{-- Create and edit share this form. $edit is null when creating. --}}
@php
  $edit ??= null;
  $v = $edit['values'] ?? [];
  $locked = $edit['locked'] ?? false;
  $blank = ['type' => 'text', 'question' => '', 'hints' => [], 'has_key' => false];
  $tasks = $edit['tasks'] ?? [$blank + ['base_points' => 30], $blank + ['base_points' => 70]];
  if (is_array(old('tasks'))) {
      // Show as many rows as were sent, so added tasks survive a failed save.
      $tasks = array_map(static fn (int $i): array => $tasks[$i] ?? $blank + ['base_points' => 30], range(0, count(old('tasks')) - 1));
  }
@endphp
    <form method="POST" action="{{ $edit ? route('admin.challenges.update', $edit['id']) : route('admin.challenges.store') }}" id="saveChallengeForm" class="space-y-6">
      @csrf

      @if ($errors->any())
        <div role="alert" class="p-3 rounded text-xs bg-rose-950/60 text-rose-200 border border-rose-800">
          <strong>Belum tersimpan:</strong>
          <ul class="list-disc pl-4 mt-1">
            @foreach ($errors->all() as $message)
              <li>{{ $message }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      {{-- Identitas Utama --}}
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="formId" class="block text-xs font-semibold text-slate-300 mb-1">ID / Slug Tantangan <span class="text-rose-400">*</span></label>
          <input type="text" id="formId" @if ($edit) value="{{ $edit['id'] }}" readonly @else name="id" value="{{ old('id') }}" required @endif maxlength="64" placeholder="contoh: 04-masuk-tanpa-sandi-sqli"
                 class="w-full bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div class="md:col-span-2">
          <label for="formTitle" class="block text-xs font-semibold text-slate-300 mb-1">Judul Tantangan <span class="text-rose-400">*</span></label>
          <input type="text" id="formTitle" name="title" value="{{ old('title', $v['title'] ?? '') }}" required maxlength="160" placeholder="contoh: Masuk Tanpa Sandi: SQL Injection Login Bypass"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="formSummary" class="block text-xs font-semibold text-slate-300 mb-1">Ringkasan Singkat (Maks 280 Karakter) <span class="text-rose-400">*</span></label>
        <textarea id="formSummary" name="summary" required rows="2" maxlength="280"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none"
                  placeholder="Ringkasan singkat skenario praktikum untuk kartu katalog...">{{ old('summary', $v['summary'] ?? '') }}</textarea>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
          <label for="formOwasp" class="block text-xs font-semibold text-slate-300 mb-1">Kategori OWASP <span class="text-rose-400">*</span></label>
          <input type="text" id="formOwasp" name="owasp_category" value="{{ old('owasp_category', $v['owasp_category'] ?? '') }}" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div>
          <label for="formSkillLevel" class="block text-xs font-semibold text-slate-300 mb-1">Tingkat Kemahiran <span class="text-rose-400">*</span></label>
          <select id="formSkillLevel" name="skill_level" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="Pemula" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === 'Pemula')>Pemula</option>
            <option value="Dasar" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === 'Dasar')>Dasar</option>
            <option value="Menengah" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === 'Menengah')>Menengah</option>
            <option value="Mahir" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === 'Mahir')>Mahir</option>
            <option value="Ahli" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === 'Ahli')>Ahli</option>
          </select>
        </div>

        <div>
          <label for="formMinutes" class="block text-xs font-semibold text-slate-300 mb-1">Estimasi Waktu (Menit) <span class="text-rose-400">*</span></label>
          <input type="number" id="formMinutes" name="estimated_minutes" value="{{ old('estimated_minutes', $v['estimated_minutes'] ?? 25) }}" min="5" max="180" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        @unless ($edit)
        <div>
          <label for="formStatus" class="block text-xs font-semibold text-slate-300 mb-1">Status Publikasi <span class="text-rose-400">*</span></label>
          <select id="formStatus" name="status" required
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="published" @selected(old('status', 'published') === 'published')>Terbit (Dapat Diakses)</option>
            <option value="draft" @selected(old('status', 'published') === 'draft')>Draf (Tinjauan Internal)</option>
            <option value="archived" @selected(old('status', 'published') === 'archived')>Arsip</option>
          </select>
        </div>
        @endunless
      </div>

      {{-- Cerita Skenario --}}
      <div>
        <label for="formStory" class="block text-xs font-semibold text-slate-300 mb-1">Cerita Latar Belakang (Narasi Mahasiswa) <span class="text-rose-400">*</span></label>
        <textarea id="formStory" name="story" required rows="3"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none"
                  placeholder="Ceritakan latar belakang sistem, kecurigaan anomali, dan misi praktikan...">{{ old('story', $v['story'] ?? '') }}</textarea>
      </div>

      {{-- Kartu Serangan (5 Komponen) --}}
      <div class="bg-slate-950/70 border border-slate-800 rounded-lg p-4 space-y-3">
        <div class="text-xs font-bold text-rose-300 uppercase tracking-wider font-mono">
          Kartu Serangan (Attack Card - 5 Komponen)
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label for="formTarget" class="block text-[11px] font-medium text-slate-400 mb-1">Target Aplikasi</label>
            <input type="text" id="formTarget" name="target" value="{{ old('target', $v['target'] ?? '') }}" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>

          <div>
            <label for="formCelah" class="block text-[11px] font-medium text-slate-400 mb-1">Celah Keamanan</label>
            <input type="text" id="formCelah" name="celah" value="{{ old('celah', $v['celah'] ?? '') }}" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>
        </div>

        <div>
          <label for="formCaraKerja" class="block text-[11px] font-medium text-slate-400 mb-1">Cara Kerja Serangan</label>
          <input type="text" id="formCaraKerja" name="cara_kerja" value="{{ old('cara_kerja', $v['cara_kerja'] ?? '') }}" required
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label for="formKeuntungan" class="block text-[11px] font-medium text-slate-400 mb-1">Keuntungan Penyerang</label>
            <input type="text" id="formKeuntungan" name="keuntungan" value="{{ old('keuntungan', $v['keuntungan'] ?? '') }}" required
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5 focus:outline-none" />
          </div>

          <div>
            <label for="formPertahanan" class="block text-[11px] font-medium text-slate-400 mb-1">Pertahanan / Mitigasi</label>
            <input type="text" id="formPertahanan" name="pertahanan" value="{{ old('pertahanan', $v['pertahanan'] ?? '') }}" required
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

        @if ($locked)
          <p class="text-[11px] text-amber-300">Soal ini sudah dikerjakan mahasiswa. Jumlah tugas, tipe, dan poin dikunci supaya nilai yang ada tidak berubah. Kunci jawaban baru hanya berlaku untuk jawaban berikutnya.</p>
        @endif

        <div class="space-y-4" data-task-list data-max="{{ \App\Services\ChallengeContentService::MAX_TASKS }}">
          @foreach ($tasks as $i => $task)
            @include('admin.challenges._task', ['i' => $i, 'n' => $i + 1, 'task' => $task])
          @endforeach
        </div>
        @unless ($locked)
          <template data-task-template>
            @include('admin.challenges._task', ['i' => '__i__', 'n' => '__n__', 'task' => $blank + ['base_points' => 30]])
          </template>
          <button type="button" data-task-add class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded text-xs font-semibold disabled:opacity-40">Tambah tugas</button>
        @endunless
      </div>

      {{-- Tombol Aksi Simpan --}}
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-800">
        <a href="{{ route('admin.challenges.index') }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-semibold transition-colors">
          Batal
        </a>

        <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded text-xs font-bold transition-all shadow-md">
          {{ $edit ? 'Simpan Perubahan' : 'Simpan Tantangan ke Katalog' }}
        </button>
      </div>
    </form>
    <script src="/js/task-rows.js" defer nonce="{{ \App\Support\Csp::nonce() }}"></script>
