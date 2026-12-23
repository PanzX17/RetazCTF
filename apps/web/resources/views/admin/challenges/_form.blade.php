{{-- Create and edit share this form. $edit is null when creating. --}}
@php
  $edit ??= null;
  $v = $edit['values'] ?? [];
  $locked = $edit['locked'] ?? false;
  $guide = old('creator_guide', $v['creator_guide'] ?? []);
  $guide = array_pad(array_values((array) $guide), 3, ['alat' => '', 'keluaran' => '', 'hampir' => '']);
  $level = old('skill_level', $v['skill_level'] ?? 'Dasar');
  $tokenClass = (bool) ($edit['token_class'] ?? false);
  $videoLocked = $tokenClass || ! in_array($level, ['Pemula', 'Dasar'], true);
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

      <div>
        <label for="formNavTeaser" class="block text-xs font-semibold text-slate-300 mb-1">Teaser Menu Tantangan (Maks 80 Karakter) <span class="text-rose-400">*</span></label>
        <input type="text" id="formNavTeaser" name="nav_teaser" required maxlength="80"
               value="{{ old('nav_teaser', $v['nav_teaser'] ?? '') }}"
               class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none"
               placeholder="Satu kalimat pemancing rasa penasaran, tanpa menyebut teknik atau jawaban." />
        <p class="text-[11px] text-slate-500 mt-1">Ditulis dan ditinjau manusia. Tampil di menu publik, jadi jangan membocorkan teknik eksploitasi.</p>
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
            <option value="review" @selected(old('status', 'published') === 'review')>Ajukan tinjauan admin</option>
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
        <div class="text-xs font-bold text-emerald-300 uppercase tracking-wider font-mono">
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

      {{-- Panduan pembuat, kerangka kode, dan panel pengaturan: hanya terlihat oleh admin --}}
      <div class="border border-amber-900/60 rounded p-4 space-y-4" id="composerExtras">
        <div>
          <p class="text-xs font-semibold text-amber-300">Panduan pembuat tantangan (tidak pernah tampil ke mahasiswa)</p>
          <p class="text-[11px] text-slate-400">Langkah pengerjaan sebagai pembuat: alat yang dipakai, keluaran yang diharapkan, dan tanda hampir berhasil.</p>
        </div>
        <div class="space-y-2" id="creatorGuideRows">
          @foreach ($guide as $i => $g)
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
              <input type="text" name="creator_guide[{{ $i }}][alat]" maxlength="300" value="{{ $g['alat'] ?? '' }}" placeholder="Alat yang dipakai" class="bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2" />
              <input type="text" name="creator_guide[{{ $i }}][keluaran]" maxlength="300" value="{{ $g['keluaran'] ?? '' }}" placeholder="Keluaran yang diharapkan" class="bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2" />
              <input type="text" name="creator_guide[{{ $i }}][hampir]" maxlength="300" value="{{ $g['hampir'] ?? '' }}" placeholder="Tanda hampir berhasil" class="bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2" />
            </div>
          @endforeach
        </div>

        <div>
          <label for="formCodeSkeleton" class="block text-xs font-semibold text-slate-300 mb-1">Kerangka kode rentan <span class="text-amber-300">(DRAF: Tinjau sebelum publish)</span></label>
          <textarea id="formCodeSkeleton" name="code_skeleton" rows="8" maxlength="20000"
                    class="w-full bg-slate-900 border border-slate-700 text-xs font-mono text-slate-100 rounded px-3 py-2 focus:outline-none"
                    placeholder="Kerangka kode dari AI. Hanya disimpan sebagai teks; tidak pernah dijalankan atau dipasang ke bilik otomatis.">{{ old('code_skeleton', $v['code_skeleton'] ?? '') }}</textarea>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label for="formHintQuota" class="block text-xs font-semibold text-slate-300 mb-1">Kuota petunjuk (token kelas atau ujian)</label>
            <input type="number" id="formHintQuota" name="hint_quota" min="0" max="50" value="{{ old('hint_quota', $v['hint_quota'] ?? '') }}"
                   class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2" placeholder="Kosong = tanpa batas" />
          </div>
          <div>
            <label for="formHintScope" class="block text-xs font-semibold text-slate-300 mb-1">Siapa boleh mengubah petunjuk setelah terbit</label>
            <select id="formHintScope" name="hint_editor_scope" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2">
              <option value="admin" @selected(old('hint_editor_scope', $v['hint_editor_scope'] ?? 'admin') === 'admin')>Hanya admin</option>
              <option value="admin_dosen" @selected(old('hint_editor_scope', $v['hint_editor_scope'] ?? 'admin') === 'admin_dosen')>Admin dan dosen pengampu kelas itu</option>
            </select>
          </div>
          <div>
            <span class="block text-xs font-semibold text-slate-300 mb-1">Video simulasi</span>
            <label class="flex items-center gap-2 text-xs text-slate-200">
              <input type="hidden" name="video_sim_enabled" value="0" />
              <input type="checkbox" id="formVideoSim" name="video_sim_enabled" value="1" @checked(old('video_sim_enabled', $v['video_sim_enabled'] ?? 0)) @disabled($videoLocked) />
              Nyalakan video simulasi
            </label>
            <p class="text-[11px] text-slate-500 mt-1" id="videoSimNote">Hanya untuk tingkat Pemula atau Dasar dan bukan tantangan token kelas. Aturan ini juga dijaga di server.</p>
            <label class="flex items-center gap-2 text-xs text-slate-200 mt-3">
              <input type="hidden" name="require_fullscreen" value="0" />
              <input type="checkbox" id="formFullscreen" name="require_fullscreen" value="1" @checked(old('require_fullscreen', $v['require_fullscreen'] ?? 0)) />
              Catat keluar dari layar penuh (mode ujian)
            </label>
            <p class="text-[11px] text-slate-500 mt-1">Hanya mencatat untuk ditinjau dosen; tidak memaksa atau memblokir mahasiswa.</p>
          </div>
        </div>
      </div>

      {{-- Tombol Aksi Simpan --}}
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-800">
        <a href="{{ route('admin.challenges.index') }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-semibold transition-colors">
          Batal
        </a>

        <button type="submit" class="px-5 py-2.5 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-bold transition-all shadow-md">
          {{ $edit ? 'Simpan Perubahan' : 'Simpan Tantangan ke Katalog' }}
        </button>
      </div>
    </form>
    <script src="@aset('/js/task-rows.js')" defer nonce="{{ \App\Support\Csp::nonce() }}"></script>
    <script nonce="{{ \App\Support\Csp::nonce() }}">
      // Mirrors the server rule: simulation video only for Pemula or Dasar, and never for a class-token challenge.
      (function () {
        var level = document.getElementById('formSkillLevel');
        var box = document.getElementById('formVideoSim');
        if (!level || !box) { return; }
        var tokenClass = {{ $tokenClass ? 'true' : 'false' }};
        function sync() {
          var allowed = !tokenClass && (level.value === 'Pemula' || level.value === 'Dasar');
          box.disabled = !allowed;
          if (!allowed) { box.checked = false; }
        }
        level.addEventListener('change', sync);
        sync();
      })();
    </script>
