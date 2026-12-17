@extends('admin.layouts.admin-shell')

@section('title', 'Kelola Mitra & Standar Teknologi - '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .partner-panel {
    background-color: var(--kertas-2);
    color: var(--tinta);
    border-radius: 8px;
    padding: 24px;
    border: 1px solid var(--garis);
  }
  .partner-card {
    background-color: rgb(var(--kertas-3-rgb) / 0.85);
    border: 1px solid var(--garis);
    border-radius: 8px;
  }
  .partner-card:hover {
    border-color: var(--primario-hover);
  }
</style>
@endpush

@section('content')
<div class="partner-panel space-y-6">

  {{-- Header Halaman --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5">
    <div>
      <div class="flex items-center gap-3">
        <svg class="w-6 h-6 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
        </svg>
        <h1 class="text-xl font-bold tracking-tight text-white">
          Kelola Mitra &amp; Standar Teknologi Landing Page
        </h1>
      </div>
      <p class="text-xs text-slate-400 mt-1">
        Kustomisasi teks pengantar dan daftar logo teknologi/mitra yang ditampilkan pada pita berjalan (*marquee*) di halaman depan.
      </p>
    </div>

    <div>
      <button type="button" data-click="openAddModal" 
              class="px-3.5 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-semibold transition-colors flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Tambah Mitra Baru
      </button>
    </div>
  </div>

  {{-- Bagian 1: Pengaturan Teks Header Landing Page --}}
  <div class="partner-card p-5 space-y-4">
    <div class="border-b border-slate-800 pb-3 flex items-center justify-between">
      <div>
        <h2 class="text-sm font-bold text-white flex items-center gap-2">
          <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
          </svg>
          Teks Pengantar Bagian (Heading &amp; Deskripsi)
        </h2>
        <p class="text-[11.5px] text-slate-400">
          Teks ini muncul tepat di atas pita logo marquee pada halaman beranda utama.
        </p>
      </div>
      <span class="text-xs font-mono text-slate-500">site_settings: landing_partners_section</span>
    </div>

    <form method="POST" action="{{ route('admin.partners.section') }}" class="space-y-4">
      @csrf

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="sectionBadge" class="block text-xs font-medium text-slate-300 mb-1">
            Label Badge (Kecil) <span class="text-red-400">*</span>
          </label>
          <input type="text" id="sectionBadge" name="badge" required maxlength="60"
                 value="{{ $sectionSettings['badge'] ?? 'Standar & Fondasi Teknologi' }}"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>

        <div class="md:col-span-2">
          <label for="sectionTitle" class="block text-xs font-medium text-slate-300 mb-1">
            Judul Utama <span class="text-red-400">*</span>
          </label>
          <input type="text" id="sectionTitle" name="title" required maxlength="150"
                 value="{{ $sectionSettings['title'] ?? 'Diadopsi Berdasarkan Standar Keamanan & Teknologi Dunia' }}"
                 class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="sectionSubtitle" class="block text-xs font-medium text-slate-300 mb-1">
          Deskripsi Penjelas <span class="text-red-400">*</span>
        </label>
        <textarea id="sectionSubtitle" name="subtitle" rows="2" required maxlength="400"
                  class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded p-3 focus:border-slate-500 focus:outline-none">{{ $sectionSettings['subtitle'] ?? 'Mengintegrasikan taksonomi celah internasional OWASP & NIST, panduan regulasi siber nasional, serta teknologi isolasi bilik Google gVisor dan Docker.' }}</textarea>
      </div>

      <div class="flex justify-end pt-1">
        <button type="submit" class="px-4 py-2 bg-slate-700 hover:bg-slate-600 text-white rounded text-xs font-semibold transition-colors">
          Simpan Perubahan Teks Header
        </button>
      </div>
    </form>
  </div>

  {{-- Bagian 2: Daftar Logo Mitra & Standar Teknologi --}}
  <div class="partner-card p-5 space-y-4">
    <div class="border-b border-slate-800 pb-3 flex items-center justify-between">
      <div>
        <h2 class="text-sm font-bold text-white flex items-center gap-2">
          <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
          </svg>
          Daftar Logo Mitra &amp; Standar Teknologi ({{ $partners->count() }} Terdaftar)
        </h2>
        <p class="text-[11.5px] text-slate-400">
          Logo dengan status 'Aktif' akan otomatis berputar di pita marquee beranda secara mulus.
        </p>
      </div>
    </div>

    <div class="overflow-x-auto border border-slate-800 rounded-lg">
      <table class="w-full text-left text-xs text-slate-300">
        <thead class="bg-slate-900 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800">
          <tr>
            <th class="py-3 px-4 w-12 text-center">Urutan</th>
            <th class="py-3 px-4">Ikon &amp; Tampilan Marquee</th>
            <th class="py-3 px-4">Nama Utama</th>
            <th class="py-3 px-4">Teks Badge / Sub</th>
            <th class="py-3 px-4">Tooltip Deskripsi</th>
            <th class="py-3 px-4 text-center">Status</th>
            <th class="py-3 px-4 text-right">Tindakan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800/80">
          @forelse($partners as $partner)
            <tr class="hover:bg-slate-900/50 transition-colors {{ ! $partner->is_active ? 'opacity-60 bg-slate-950/40' : '' }}">
              {{-- Urutan --}}
              <td class="py-3 px-4 font-mono font-bold text-slate-400 text-center">
                {{ $partner->sort_order }}
              </td>

              {{-- Pratinjau Ikon & Logo --}}
              <td class="py-3 px-4">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded bg-slate-950 border border-slate-800 text-slate-100">
                  @if($partner->custom_image_path)
                    <img src="{{ asset($partner->custom_image_path) }}" alt="{{ $partner->name }}" class="h-5 w-auto object-contain" />
                  @else
                    <div class="text-slate-300 flex items-center">
                      {!! $partner->safe_svg !!}
                    </div>
                  @endif
                  <span class="font-bold tracking-tight text-[12.5px]">{{ $partner->name }}</span>
                  @if($partner->badge_text)
                    <span class="text-[10px] font-semibold text-amber-400 ml-0.5">{{ $partner->badge_text }}</span>
                  @endif
                </div>
              </td>

              {{-- Nama Utama --}}
              <td class="py-3 px-4 font-medium text-slate-200">
                {{ $partner->name }}
              </td>

              {{-- Badge Text --}}
              <td class="py-3 px-4 font-mono text-[11px] text-slate-400">
                {{ $partner->badge_text ?? '-' }}
              </td>

              {{-- Tooltip --}}
              <td class="py-3 px-4 text-slate-400 max-w-xs truncate" title="{{ $partner->title_tooltip }}">
                {{ $partner->title_tooltip }}
              </td>

              {{-- Status --}}
              <td class="py-3 px-4 text-center">
                <form method="POST" action="{{ route('admin.partners.toggle', $partner->id) }}" class="inline">
                  @csrf
                  <button type="submit" 
                          class="px-2 py-0.5 rounded text-[11px] font-mono font-medium transition-colors {{ $partner->is_active ? 'bg-emerald-950 text-emerald-300 border border-emerald-800 hover:bg-emerald-900' : 'bg-slate-800 text-slate-400 border border-slate-700 hover:bg-slate-700' }}">
                    {{ $partner->is_active ? 'Aktif' : 'Nonaktif' }}
                  </button>
                </form>
              </td>

              {{-- Tindakan --}}
              <td class="py-3 px-4 text-right whitespace-nowrap">
                <div class="flex items-center justify-end gap-2">
                  <button type="button" 
                          data-click="openEditModal" data-args="{{ json_encode([(string) $partner->id, (string) $partner->name, (string) ($partner->badge_text ?? ''), (string) $partner->title_tooltip, (string) $partner->icon_key, (string) $partner->sort_order, (bool) $partner->is_active]) }}"
                          class="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white rounded border border-slate-700 text-xs transition-colors">
                    Edit
                  </button>

                  <form method="POST" action="{{ route('admin.partners.delete', $partner->id) }}" 
                        data-confirm="{{ 'Apakah Anda yakin ingin menghapus logo ' . $partner->name . '?' }}" class="inline">
                    @csrf
                    <button type="submit" class="px-2 py-1 bg-red-950/60 hover:bg-red-900 text-red-300 rounded border border-red-800/80 text-xs transition-colors">
                      Hapus
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="py-8 text-center text-slate-500 font-mono">
                Belum ada data mitra khusus. Menggunakan 10 logo default {{ config('identitas.nama') }}.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

</div>

{{-- Modal Tambah Mitra --}}
<div id="addPartnerModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Tambah Mitra &amp; Standar Teknologi Baru
      </h3>
      <button type="button" data-click="closeAddModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form method="POST" action="{{ route('admin.partners.store') }}" enctype="multipart/form-data" class="space-y-4">
      @csrf

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="addName" class="block text-xs font-medium text-slate-300 mb-1">
            Nama Utama <span class="text-red-400">*</span>
          </label>
          <input type="text" id="addName" name="name" required maxlength="100" placeholder="contoh: Google Cloud"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>

        <div>
          <label for="addBadge" class="block text-xs font-medium text-slate-300 mb-1">
            Teks Badge / Sub (Opsional)
          </label>
          <input type="text" id="addBadge" name="badge_text" maxlength="50" placeholder="contoh: Security"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="addTooltip" class="block text-xs font-medium text-slate-300 mb-1">
          Deskripsi Lengkap / Tooltip <span class="text-red-400">*</span>
        </label>
        <input type="text" id="addTooltip" name="title_tooltip" required maxlength="255" placeholder="contoh: Standar Keamanan Infrastruktur Komputasi Awan"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="addIconKey" class="block text-xs font-medium text-slate-300 mb-1">
            Pilihan Ikon Preset Aman <span class="text-red-400">*</span>
          </label>
          <select id="addIconKey" name="icon_key" required 
                  class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none">
            @foreach($presetLibrary as $key => $preset)
              <option value="{{ $key }}">{{ $preset['name'] }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label for="addSort" class="block text-xs font-medium text-slate-300 mb-1">
            Nomor Urutan Tampil <span class="text-red-400">*</span>
          </label>
          <input type="number" id="addSort" name="sort_order" required min="0" max="999" value="{{ $partners->count() + 1 }}"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>
      </div>

      <div class="p-3 bg-slate-950/60 border border-slate-800 rounded space-y-1.5">
        <label for="addImage" class="block text-xs font-medium text-slate-300">
          Atau Unggah Gambar Kustom (Opsional, Format Raster)
        </label>
        <input type="file" id="addImage" name="image" accept="image/png,image/jpeg,image/webp"
               class="w-full text-xs text-slate-400 file:mr-3 file:py-1 file:px-2 file:rounded file:border-0 file:text-xs file:bg-slate-700 file:text-slate-200 hover:file:bg-slate-600" />
        <p class="text-[11px] text-slate-500">
          Format diizinkan: PNG, JPG, WebP (maks 1MB). Berkas SVG mentah dinonaktifkan demi keamanan XSS.
        </p>
      </div>

      <div class="flex items-center gap-2">
        <input type="checkbox" id="addActive" name="is_active" value="1" checked class="rounded border-slate-700 bg-slate-800 text-emerald-500" />
        <label for="addActive" class="text-xs text-slate-300">Aktifkan langsung pada pita marquee</label>
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeAddModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Simpan Mitra
        </button>
      </div>
    </form>
  </div>
</div>

{{-- Modal Edit Mitra --}}
<div id="editPartnerModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
        </svg>
        Edit Mitra: <span id="editModalHeaderName" class="font-mono text-amber-300"></span>
      </h3>
      <button type="button" data-click="closeEditModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form id="editPartnerForm" method="POST" action="" class="space-y-4">
      @csrf

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="editName" class="block text-xs font-medium text-slate-300 mb-1">Nama Utama *</label>
          <input type="text" id="editName" name="name" required maxlength="100"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div>
          <label for="editBadge" class="block text-xs font-medium text-slate-300 mb-1">Teks Badge / Sub</label>
          <input type="text" id="editBadge" name="badge_text" maxlength="50"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="editTooltip" class="block text-xs font-medium text-slate-300 mb-1">Tooltip Deskripsi *</label>
        <input type="text" id="editTooltip" name="title_tooltip" required maxlength="255"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="editIconKey" class="block text-xs font-medium text-slate-300 mb-1">Pilihan Ikon Preset *</label>
          <select id="editIconKey" name="icon_key" required
                  class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            @foreach($presetLibrary as $key => $preset)
              <option value="{{ $key }}">{{ $preset['name'] }}</option>
            @endforeach
          </select>
        </div>

        <div>
          <label for="editSort" class="block text-xs font-medium text-slate-300 mb-1">Nomor Urutan *</label>
          <input type="number" id="editSort" name="sort_order" required min="0" max="999"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>
      </div>

      <div class="flex items-center gap-2">
        <input type="checkbox" id="editActive" name="is_active" value="1" class="rounded border-slate-700 bg-slate-800 text-emerald-500" />
        <label for="editActive" class="text-xs text-slate-300">Aktifkan pada pita marquee</label>
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeEditModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-amber-400 hover:bg-amber-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Perbarui Mitra
        </button>
      </div>
    </form>
  </div>
</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  function openAddModal() {
    document.getElementById('addPartnerModal').classList.remove('hidden');
  }

  function closeAddModal() {
    document.getElementById('addPartnerModal').classList.add('hidden');
  }

  function openEditModal(id, name, badge, tooltip, iconKey, sortOrder, isActive) {
    var form = document.getElementById('editPartnerForm');
    form.action = '{{ \App\Support\AdminLoginPath::base() }}/tampilan/mitra/' + id + '/update';

    document.getElementById('editModalHeaderName').textContent = name;
    document.getElementById('editName').value = name;
    document.getElementById('editBadge').value = badge;
    document.getElementById('editTooltip').value = tooltip;
    document.getElementById('editIconKey').value = iconKey;
    document.getElementById('editSort').value = sortOrder;
    document.getElementById('editActive').checked = isActive;

    document.getElementById('editPartnerModal').classList.remove('hidden');
  }

  function closeEditModal() {
    document.getElementById('editPartnerModal').classList.add('hidden');
  }
</script>
@endpush
@endsection
