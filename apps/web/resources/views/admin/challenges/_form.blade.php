{{-- Create and edit share this form. $edit is null when creating. --}}
@php
  $edit ??= null;
  $v = $edit['values'] ?? [];
  $locked = $edit['locked'] ?? false;
  $blank = ['type' => 'text', 'question' => '', 'hints' => [], 'has_key' => false];
  $tasks = $edit['tasks'] ?? [$blank + ['base_points' => 30], $blank + ['base_points' => 70]];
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

        @foreach ($tasks as $i => $task)
          @php
            $n = $i + 1;
            $type = old("tasks.$i.type", $task['type']);
          @endphp
          <div class="task-card bg-slate-950/60 border border-slate-800 rounded-lg p-4 space-y-3" id="taskRow{{ $n }}">
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-white font-mono">Tugas {{ $n }}</span>
              <div class="flex items-center gap-3">
                <label for="taskType{{ $n }}" class="text-[11px] text-slate-400">Tipe:</label>
                @if ($locked)
                  <input type="hidden" name="tasks[{{ $i }}][type]" value="{{ $task['type'] }}" />
                @endif
                <select id="taskType{{ $n }}" name="tasks[{{ $i }}][type]" @disabled($locked) class="bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1">
                  <option value="text" @selected(in_array($type, ['text', 'teks'], true))>Teks / Identifikasi</option>
                  <option value="flag" @selected($type === 'flag')>Flag Dinamis</option>
                  <option value="angka_acak" @selected($type === 'angka_acak')>Angka Acak</option>
                </select>

                <label for="taskPoints{{ $n }}" class="text-[11px] text-slate-400">Poin:</label>
                <input type="number" id="taskPoints{{ $n }}" name="tasks[{{ $i }}][base_points]" value="{{ old("tasks.$i.base_points", $task['base_points']) }}" min="10" max="100" @readonly($locked) class="w-16 bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-2 py-1" />
              </div>
            </div>

            <div>
              <label for="taskQ{{ $n }}" class="block text-[11px] text-slate-400 mb-1">Pertanyaan Tugas {{ $n }}</label>
              <input type="text" name="tasks[{{ $i }}][question]" id="taskQ{{ $n }}" required value="{{ old("tasks.$i.question", $task['question']) }}" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
            </div>

            <div>
              <label for="taskKey{{ $n }}" class="block text-[11px] text-slate-400 mb-1">Kunci Jawaban (wajib untuk menerbitkan; huruf besar dan kecil dianggap sama)</label>
              <input type="text" name="tasks[{{ $i }}][expected_answer]" id="taskKey{{ $n }}" maxlength="255" autocomplete="off" value="{{ old("tasks.$i.expected_answer") }}"
                     placeholder="{{ $task['has_key'] ? 'Sudah tersimpan. Kosongkan bila tidak diganti.' : '' }}" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-1.5" />
            </div>

            <div class="space-y-2 pt-2 border-t border-slate-800/80">
              <div class="text-[11px] font-semibold text-slate-400">Petunjuk Bertingkat (Potongan 10%, 25%, 40%):</div>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                @foreach ([[10, 'Konsep', 'text-emerald-400'], [25, 'Arah', 'text-sky-400'], [40, 'Langkah', 'text-rose-400']] as $h => [$cut, $label, $color])
                  <div>
                    <label for="task{{ $n }}H{{ $h + 1 }}" class="text-[10px] {{ $color }} font-mono">Petunjuk {{ $h + 1 }} ({{ $cut }}% - {{ $label }})</label>
                    <input type="hidden" name="tasks[{{ $i }}][hints][{{ $h }}][deduction_percent]" value="{{ $cut }}" />
                    <textarea name="tasks[{{ $i }}][hints][{{ $h }}][content]" id="task{{ $n }}H{{ $h + 1 }}" rows="2" required class="w-full bg-slate-900 border border-slate-700 text-[11px] text-slate-200 rounded p-1.5 mt-0.5">{{ old("tasks.$i.hints.$h.content", $task['hints'][$h] ?? '') }}</textarea>
                  </div>
                @endforeach
              </div>
            </div>
          </div>
        @endforeach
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
