@extends('layouts.base')

@section('title', ($quiz ? 'Ubah Kuis' : 'Kuis Baru').' - '.config('identitas.nama'))

@push('styles')
  <link rel="stylesheet" href="/css/modul.css" />
@endpush

@php
  $v = $quiz['values'] ?? [];
  $locked = $quiz['locked'] ?? false;
  $chosen = (array) old('classes', $quiz['classes'] ?? []);
  $tasks = array_values((array) old('tasks', $quiz['tasks'] ?? [[]]));
  $stored = $quiz['tasks'] ?? [];
@endphp

@section('body')
<div class="modul-halaman">
  @include('partials.universal-navbar', ['activeNav' => 'dosen'])

  <main id="main-content" class="modul-utama">
    <div class="modul-wadah">
      <header class="modul-kepala">
        <p class="modul-label"><a href="/dosen/kuis">Kembali ke daftar kuis</a></p>
        <h1 class="modul-judul">{{ $quiz ? 'Ubah kuis' : 'Kuis baru' }}</h1>
        @if ($quiz)
          <p class="modul-keterangan">Status: {{ $quiz['statusLabel'] }}.@if ($quiz['status'] === 'published') {{ $reviewRequired ? 'Setelah disimpan, mahasiswa tidak melihat kuis ini sampai admin menyetujuinya lagi.' : 'Menyimpan sebagai draf akan menyembunyikan kuis ini dari mahasiswa.' }}@endif</p>
          @if ($quiz['reviewNote'])
            <p class="modul-keterangan">Catatan admin: {{ $quiz['reviewNote'] }}</p>
          @endif
        @endif
      </header>

      @if ($errors->any())
        <div class="notice-box notice-error" role="alert">
          <strong>Belum tersimpan:</strong>
          <ul>
            @foreach ($errors->all() as $message)
              <li>{{ $message }}</li>
            @endforeach
          </ul>
        </div>
      @endif

      @if ($classes->isEmpty())
        <section class="modul-blok">
          <p class="modul-teks">Buat kelas terlebih dahulu di <a href="/dosen">Dasbor Dosen</a>.</p>
        </section>
      @else
        <form method="POST" action="{{ $quiz ? '/dosen/kuis/'.$quiz['id'] : '/dosen/kuis' }}" class="form-stack">
          @csrf

          <section class="modul-blok form-stack" aria-labelledby="judul-identitas">
            <h2 id="judul-identitas" class="modul-sub">Kuis dan kelas</h2>
            <fieldset class="form-field">
              <legend class="form-label">Kelas yang boleh melihat</legend>
              @foreach ($classes as $class)
                <label><input type="checkbox" name="classes[]" value="{{ $class->id }}" @checked(in_array($class->id, $chosen, true)) /> {{ $class->name }} ({{ $class->period }})</label>
              @endforeach
            </fieldset>
            <div class="form-field">
              <label class="form-label" for="title">Judul</label>
              <input class="form-input" type="text" id="title" name="title" minlength="5" maxlength="140" required value="{{ old('title', $v['title'] ?? '') }}" />
            </div>
            <div class="form-field">
              <label class="form-label" for="summary">Ringkasan untuk kartu katalog</label>
              <textarea class="form-input" id="summary" name="summary" rows="2" minlength="15" maxlength="240" required>{{ old('summary', $v['summary'] ?? '') }}</textarea>
            </div>
            <div class="form-field">
              <label class="form-label" for="owasp_category">Kategori OWASP</label>
              <select class="form-select" id="owasp_category" name="owasp_category" required>
                @foreach ($owaspCategories as $category)
                  <option value="{{ $category }}" @selected(old('owasp_category', $v['owasp_category'] ?? '') === $category)>{{ $category }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-field">
              <label class="form-label" for="skill_level">Tingkat</label>
              <select class="form-select" id="skill_level" name="skill_level" required>
                @foreach (['Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli'] as $level)
                  <option value="{{ $level }}" @selected(old('skill_level', $v['skill_level'] ?? 'Pemula') === $level)>{{ $level }}</option>
                @endforeach
              </select>
            </div>
            <div class="form-field">
              <label class="form-label" for="estimated_minutes">Perkiraan menit</label>
              <input class="form-input" type="number" id="estimated_minutes" name="estimated_minutes" min="5" max="180" required value="{{ old('estimated_minutes', $v['estimated_minutes'] ?? 20) }}" />
            </div>
          </section>

          <section class="modul-blok form-stack" aria-labelledby="judul-cerita">
            <h2 id="judul-cerita" class="modul-sub">Cerita dan kartu serangan</h2>
            <div class="form-field">
              <label class="form-label" for="story">Cerita untuk mahasiswa</label>
              <textarea class="form-input" id="story" name="story" rows="4" minlength="30" maxlength="5000" required>{{ old('story', $v['story'] ?? '') }}</textarea>
            </div>
            @foreach (['target' => ['Target', 200], 'celah' => ['Celah', 500], 'cara_kerja' => ['Cara kerja serangan', 500], 'keuntungan' => ['Keuntungan penyerang', 500], 'pertahanan' => ['Pertahanan', 500]] as $field => [$label, $max])
              <div class="form-field">
                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                <input class="form-input" type="text" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $max }}" required value="{{ old($field, $v[$field] ?? '') }}" />
              </div>
            @endforeach
          </section>

          <section class="modul-blok form-stack" aria-labelledby="judul-tugas">
            <h2 id="judul-tugas" class="modul-sub">Tugas</h2>
            @if ($locked)
              <p class="modul-teks">Kuis ini sudah dikerjakan mahasiswa. Jumlah tugas dan poin dikunci supaya nilai yang ada tidak berubah.</p>
            @endif
            <div class="form-stack" data-task-list data-max="{{ $maxTasks }}">
              @foreach ($tasks as $i => $task)
                @include('dosen-kuis._task', ['i' => $i, 'n' => $i + 1, 'task' => ($stored[$i] ?? []) + ['question' => '']])
              @endforeach
            </div>
            @unless ($locked)
              <template data-task-template>
                @include('dosen-kuis._task', ['i' => '__i__', 'n' => '__n__', 'task' => []])
              </template>
              <div><button type="button" class="btn-secondary btn-sm" data-task-add>Tambah tugas</button></div>
            @endunless

            <div style="display: flex; gap: 8px; flex-wrap: wrap">
              <button type="submit" name="aksi" value="draf" class="btn-secondary">Simpan draf</button>
              <button type="submit" name="aksi" value="ajukan" class="btn-primary">{{ $reviewRequired ? 'Simpan dan ajukan tinjauan' : 'Simpan dan terbitkan' }}</button>
            </div>
          </section>
        </form>
      @endif
    </div>
  </main>
</div>
@endsection

@push('scripts')
  <script src="/js/task-rows.js" defer></script>
@endpush
