@extends('admin.layouts.admin-shell')

@section('title', 'Manajemen Pengguna & Dosen - Panel Admin '.config('identitas.nama'))

@push('styles')
<style nonce="{{ \App\Support\Csp::nonce() }}">
  .user-panel {
    background-color: var(--kertas-2);
    color: var(--tinta);
    border-radius: 8px;
    padding: 24px;
    border: 1px solid var(--garis);
  }
  .user-card {
    background-color: rgb(var(--kertas-3-rgb) / 0.85);
    border: 1px solid var(--garis);
    border-radius: 8px;
  }
  .user-card:hover {
    border-color: var(--primario-hover);
  }
</style>
@endpush

@section('content')
<div class="user-panel space-y-6">

  {{-- Header Halaman --}}
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-800 pb-5">
    <div>
      <div class="flex items-center gap-3">
        <svg class="w-6 h-6 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
        </svg>
        <h1 class="text-xl font-bold tracking-tight text-white">
          Manajemen Pengguna &amp; Dosen
        </h1>
      </div>
      <p class="text-xs text-slate-400 mt-1">
        Kelola siklus hidup akun pengguna, penetapan peran dosen/mahasiswa, pembekuan status, dan pendaftaran massal.
      </p>
    </div>

    <div class="flex items-center gap-3">
      <button type="button" data-click="openPurgeDummyModal" 
              class="px-3 py-2 bg-rose-950/50 hover:bg-rose-900/60 text-rose-300 border border-rose-800/80 rounded text-xs font-semibold transition-colors flex items-center gap-2"
              title="Bersihkan seluruh data akun pengguna dummy/pengujian dari basis data">
        <svg class="w-4 h-4 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
        </svg>
        Bersihkan Akun Dummy
      </button>

      <button type="button" data-click="openImportModal" 
              class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 rounded text-xs font-semibold transition-colors flex items-center gap-2">
        <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
        </svg>
        Impor Massal CSV
      </button>

      <button type="button" data-click="openAddUserModal" 
              class="px-3.5 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-semibold transition-colors flex items-center gap-2 shadow-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Tambah Pengguna Baru
      </button>
    </div>
  </div>

  {{-- Baris Kartu Statistik Pengguna --}}
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="user-card p-4">
      <span class="text-[11px] text-slate-400 font-mono">TOTAL PENGGUNA</span>
      <div class="text-2xl font-bold text-white mt-1 font-mono">
        {{ number_format($stats['total_users']) }}
      </div>
      <span class="text-[11px] text-slate-500 mt-1 block">Akun terdaftar di sistem</span>
    </div>

    <div class="user-card p-4">
      <span class="text-[11px] text-sky-400 font-mono">MAHASISWA AKTIF</span>
      <div class="text-2xl font-bold text-sky-300 mt-1 font-mono">
        {{ number_format($stats['active_students']) }}
      </div>
      <span class="text-[11px] text-slate-500 mt-1 block">Siap mengakses bilik lab</span>
    </div>

    <div class="user-card p-4">
      <span class="text-[11px] text-emerald-400 font-mono">DOSEN TERDAFTAR</span>
      <div class="text-2xl font-bold text-emerald-300 mt-1 font-mono">
        {{ number_format($stats['active_lecturers']) }}
      </div>
      <span class="text-[11px] text-slate-500 mt-1 block">Pengampu kelas praktikum</span>
    </div>

    <div class="user-card p-4">
      <span class="text-[11px] text-rose-400 font-mono">DITANGGUHKAN / BANNED</span>
      <div class="text-2xl font-bold text-rose-400 mt-1 font-mono">
        {{ number_format($stats['suspended_users']) }}
      </div>
      <span class="text-[11px] text-slate-500 mt-1 block">Sanksi keamanan SOC</span>
    </div>
  </div>

  {{-- Formulir Filter & Pencarian --}}
  <div class="user-card p-4">
    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-col md:flex-row items-center gap-3">
      <div class="flex-1 w-full relative">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama lengkap atau email pengguna..." 
               class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 pl-9 focus:border-slate-500 focus:outline-none" />
        <svg class="w-4 h-4 text-slate-500 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
      </div>

      <div class="w-full md:w-44">
        <select name="role" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-3 py-2 focus:outline-none">
          <option value="">Semua Peran</option>
          <option value="mahasiswa" {{ $roleFilter === 'mahasiswa' ? 'selected' : '' }}>Mahasiswa</option>
          <option value="dosen" {{ $roleFilter === 'dosen' ? 'selected' : '' }}>Dosen</option>
          <option value="asisten" {{ $roleFilter === 'asisten' ? 'selected' : '' }}>Asisten</option>
          <option value="admin" {{ $roleFilter === 'admin' ? 'selected' : '' }}>Admin</option>
        </select>
      </div>

      <div class="w-full md:w-44">
        <select name="status" class="w-full bg-slate-900 border border-slate-700 text-xs text-slate-200 rounded px-3 py-2 focus:outline-none">
          <option value="">Semua Status</option>
          <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Aktif</option>
          <option value="pending_onboarding" {{ $statusFilter === 'pending_onboarding' ? 'selected' : '' }}>Pending Onboarding</option>
          <option value="suspended" {{ $statusFilter === 'suspended' ? 'selected' : '' }}>Ditangguhkan</option>
          <option value="banned" {{ $statusFilter === 'banned' ? 'selected' : '' }}>Diblokir (Banned)</option>
        </select>
      </div>

      <div class="flex items-center gap-2 w-full md:w-auto">
        <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded text-xs font-medium transition-colors">
          Saring
        </button>
        @if($search !== '' || $roleFilter !== '' || $statusFilter !== '')
          <a href="{{ route('admin.users.index') }}" class="px-3 py-2 bg-slate-900 hover:bg-slate-800 text-slate-400 hover:text-slate-200 rounded text-xs transition-colors border border-slate-700">
            Reset
          </a>
        @endif
      </div>
    </form>
  </div>

  {{-- Tabel Data Pengguna --}}
  <div class="user-card overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs text-slate-300">
        <thead class="bg-slate-900/90 text-slate-400 uppercase tracking-wider text-[11px] border-b border-slate-800 font-mono">
          <tr>
            <th class="py-3.5 px-4">Pengguna</th>
            <th class="py-3.5 px-4">Peran</th>
            <th class="py-3.5 px-4">Profesi</th>
            <th class="py-3.5 px-4">Kemahiran</th>
            <th class="py-3.5 px-4 text-center">Status</th>
            <th class="py-3.5 px-4">Terdaftar</th>
            <th class="py-3.5 px-4 text-right">Tindakan</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800/80">
          @forelse($users as $user)
            @php
              $isOwner = strtolower($user->email) === strtolower($ownerEmail);
            @endphp
            <tr class="hover:bg-slate-900/50 transition-colors {{ in_array($user->status, ['suspended', 'banned']) ? 'bg-red-950/20' : '' }}">
              
              {{-- Pengguna (Nama & Email) --}}
              <td class="py-3.5 px-4">
                <div class="flex flex-col">
                  <div class="flex items-center gap-2">
                    <span class="font-bold text-slate-100 text-[13px]">{{ $user->full_name }}</span>
                    @if($isOwner)
                      <span class="px-1.5 py-0.5 rounded text-[10px] bg-amber-950 text-amber-300 border border-amber-700 font-mono font-bold">PEMILIK UTAMA</span>
                    @endif
                  </div>
                  <span class="font-mono text-xs text-slate-400">{{ $user->email }}</span>
                </div>
              </td>

              {{-- Peran --}}
              <td class="py-3.5 px-4">
                @if($user->role === 'admin')
                  <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-red-950 text-red-300 border border-red-800">
                    Admin
                  </span>
                @elseif($user->role === 'dosen')
                  <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-emerald-950 text-emerald-300 border border-emerald-800">
                    Dosen
                  </span>
                @elseif($user->role === 'asisten')
                  <span class="px-2 py-0.5 rounded text-[11px] font-mono font-medium bg-amber-950 text-amber-300 border border-amber-800">
                    Asisten
                  </span>
                @else
                  <span class="px-2 py-0.5 rounded text-[11px] font-mono font-medium bg-slate-800 text-slate-300 border border-slate-700">
                    Mahasiswa
                  </span>
                @endif
              </td>

              {{-- Profesi --}}
              <td class="py-3.5 px-4 text-slate-300">
                {{ $user->profession ?? '-' }}
              </td>

              {{-- Kemahiran --}}
              <td class="py-3.5 px-4">
                <span class="font-mono text-[11.5px] text-slate-400">
                  {{ $user->skill_level ?? 'Pemula' }}
                </span>
              </td>

              {{-- Status Akun --}}
              <td class="py-3.5 px-4 text-center">
                @if($user->status === 'active')
                  <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-mono bg-emerald-950 text-emerald-300 border border-emerald-800">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                    Aktif
                  </span>
                @elseif($user->status === 'suspended')
                  <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-mono bg-amber-950 text-amber-300 border border-amber-800">
                    Ditangguhkan
                  </span>
                @elseif($user->status === 'banned')
                  <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-mono bg-red-950 text-red-300 border border-red-800">
                    Diblokir
                  </span>
                @else
                  <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-mono bg-slate-800 text-slate-400 border border-slate-700">
                    Onboarding
                  </span>
                @endif
              </td>

              {{-- Tanggal Registrasi --}}
              <td class="py-3.5 px-4 font-mono text-[11.5px] text-slate-400 whitespace-nowrap">
                {{ $user->created_at ? $user->created_at->format('d M Y, H:i') : '-' }}
              </td>

              {{-- Tindakan --}}
              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                <div class="flex items-center justify-end gap-1.5">
                  <button type="button" 
                          data-click="openEditUserModal" data-args="{{ json_encode([(string) $user->id, (string) $user->full_name, (string) $user->role, (string) ($user->profession ?? ''), (string) $user->skill_level, (bool) $isOwner]) }}"
                          class="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white rounded border border-slate-700 text-xs transition-colors">
                    Edit
                  </button>

                  @if(! $isOwner)
                    <button type="button"
                            data-click="openStatusModal" data-args="{{ json_encode([(string) $user->id, (string) $user->full_name, (string) $user->status]) }}"
                            class="px-2.5 py-1 {{ in_array($user->status, ['suspended', 'banned']) ? 'bg-emerald-950 text-emerald-300 border-emerald-800' : 'bg-rose-950/70 text-rose-300 border-rose-800' }} hover:opacity-90 rounded border text-xs transition-colors">
                      Status
                    </button>

                    <button type="button"
                            data-click="openResetPasswordModal" data-args="{{ json_encode([(string) $user->id, (string) $user->full_name]) }}"
                            class="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-amber-300 rounded border border-slate-700 text-xs transition-colors"
                            title="Reset Kata Sandi Pengguna">
                      Reset
                    </button>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="7" class="py-12 text-center text-slate-500 font-mono">
                Tidak ada pengguna yang sesuai dengan kriteria penyaringan.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($users->hasPages())
      <div class="p-4 border-t border-slate-800 flex items-center justify-between text-xs text-slate-400">
        <div>
          Menampilkan {{ $users->firstItem() }} - {{ $users->lastItem() }} dari {{ $users->total() }} pengguna
        </div>
        <div>
          {{ $users->links() }}
        </div>
      </div>
    @endif
  </div>

</div>

{{-- 0. Modal Konfirmasi Bersihkan Akun Dummy --}}
<div id="purgeDummyModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-rose-800/80 rounded-lg max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center gap-3 text-rose-400">
      <div class="p-2 bg-rose-950/60 border border-rose-800 rounded-lg">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
      </div>
      <div>
        <h3 class="text-base font-bold text-white">Bersihkan Akun Dummy</h3>
        <p class="text-xs text-rose-300/80">Tindakan pemeliharaan basis data</p>
      </div>
    </div>

    <p class="text-xs text-slate-300 leading-relaxed">
      Tindakan ini hanya menghapus akun dummy, yaitu akun dengan alamat <span class="font-mono">@example.test</span>, beserta data terkaitnya
      (sesi, log pesan, submission flag). Akun mahasiswa, dosen, dan pemilik tidak pernah tersentuh.
    </p>

    <form action="{{ route('admin.users.purge-dummy') }}" method="POST" class="pt-2">
      @csrf
      <label for="purge-totp" class="block text-xs text-slate-300 mb-1">Kode TOTP (6 angka)</label>
      <input id="purge-totp" name="totp_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"
             class="w-full mb-4 px-3 py-2 bg-slate-800 border border-slate-700 rounded text-sm text-white font-mono" />
      <div class="flex items-center justify-end gap-3">
        <button type="button" data-click="closePurgeDummyModal" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-semibold">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-rose-400 hover:bg-rose-300 text-slate-950 rounded text-xs font-semibold flex items-center gap-2">
          <span>Ya, Bersihkan Sekarang</span>
        </button>
      </div>
    </form>
  </div>
</div>

{{-- 1. Modal Tambah Pengguna Baru --}}
<div id="addUserModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
        </svg>
        Tambah Pengguna Baru
      </h3>
      <button type="button" data-click="closeAddUserModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-4">
      @csrf

      <div>
        <label for="addFullName" class="block text-xs font-medium text-slate-300 mb-1">Nama Lengkap <span class="text-red-400">*</span></label>
        <input type="text" id="addFullName" name="full_name" required maxlength="100" placeholder="contoh: Dr. Rian Pratama, M.Kom"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="addEmail" class="block text-xs font-medium text-slate-300 mb-1">Email Kampus / Resmi <span class="text-red-400">*</span></label>
          <input type="email" id="addEmail" name="email" required maxlength="255" placeholder="rian@kampus.ac.id"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>

        <div>
          <label for="addPassword" class="block text-xs font-medium text-slate-300 mb-1">Kata Sandi Awal <span class="text-red-400">*</span></label>
          <input type="password" id="addPassword" name="password" required minlength="8" placeholder="Minimal 8 karakter"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:border-slate-500 focus:outline-none" />
        </div>
      </div>

      <div class="grid grid-cols-3 gap-4">
        <div>
          <label for="addRole" class="block text-xs font-medium text-slate-300 mb-1">Peran Akun <span class="text-red-400">*</span></label>
          <select id="addRole" name="role" required class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="mahasiswa">Mahasiswa</option>
            <option value="dosen">Dosen</option>
            <option value="asisten">Asisten</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div>
          <label for="addProfession" class="block text-xs font-medium text-slate-300 mb-1">Profesi</label>
          <input type="text" id="addProfession" name="profession" maxlength="60" placeholder="contoh: Dosen / Mahasiswa"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>

        <div>
          <label for="addSkill" class="block text-xs font-medium text-slate-300 mb-1">Kemahiran <span class="text-red-400">*</span></label>
          <select id="addSkill" name="skill_level" required class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="Pemula">Pemula</option>
            <option value="Dasar">Dasar</option>
            <option value="Menengah">Menengah</option>
            <option value="Mahir">Mahir</option>
            <option value="Ahli">Ahli</option>
          </select>
        </div>
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeAddUserModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Simpan Akun
        </button>
      </div>
    </form>
  </div>
</div>

{{-- 2. Modal Impor Massal CSV --}}
<div id="importCsvModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
        </svg>
        Impor Massal Pengguna via CSV
      </h3>
      <button type="button" data-click="closeImportModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form method="POST" action="{{ route('admin.users.import') }}" enctype="multipart/form-data" class="space-y-4">
      @csrf

      <div class="p-3.5 bg-slate-950/70 border border-slate-800 rounded space-y-2 text-xs text-slate-400">
        <div class="font-semibold text-slate-300 flex items-center gap-1.5">
          <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          Petunjuk Format Berkas CSV:
        </div>
        <p class="text-[11px] leading-relaxed">
          Baris pertama berkas CSV harus memuat header: <code class="font-mono text-sky-300">nama,email,peran,kata_sandi</code> (kolom peran &amp; kata_sandi opsional; default peran adalah mahasiswa).
        </p>
        <pre class="bg-slate-900 p-2 rounded text-[10.5px] font-mono text-slate-300 overflow-x-auto border border-slate-800">nama,email,peran,kata_sandi
Budi Santoso,budi@mhs.kampus.ac.id,mahasiswa,Rahasia@123
Dr. Siti Aminah,siti@dosen.kampus.ac.id,dosen,DosenKancil@2026</pre>
      </div>

      <div>
        <label for="csvFile" class="block text-xs font-medium text-slate-300 mb-1">Pilih Berkas CSV <span class="text-red-400">*</span></label>
        <input type="file" id="csvFile" name="csv_file" required accept=".csv,text/csv,text/plain"
               class="w-full text-xs text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded file:border-0 file:text-xs file:bg-slate-800 file:text-slate-200 hover:file:bg-slate-700 cursor-pointer" />
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeImportModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-sky-400 hover:bg-sky-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Mulai Impor Akun
        </button>
      </div>
    </form>
  </div>
</div>

{{-- 3. Modal Edit Profil & Peran --}}
<div id="editUserModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
        </svg>
        Edit Profil Pengguna
      </h3>
      <button type="button" data-click="closeEditUserModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form id="editUserForm" method="POST" action="" class="space-y-4">
      @csrf

      <div>
        <label for="editFullName" class="block text-xs font-medium text-slate-300 mb-1">Nama Lengkap *</label>
        <input type="text" id="editFullName" name="full_name" required maxlength="100"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="editRole" class="block text-xs font-medium text-slate-300 mb-1">Peran *</label>
          <select id="editRole" name="role" required class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
            <option value="mahasiswa">Mahasiswa</option>
            <option value="dosen">Dosen</option>
            <option value="asisten">Asisten</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div>
          <label for="editProfession" class="block text-xs font-medium text-slate-300 mb-1">Profesi</label>
          <input type="text" id="editProfession" name="profession" maxlength="60"
                 class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
        </div>
      </div>

      <div>
        <label for="editSkill" class="block text-xs font-medium text-slate-300 mb-1">Tingkat Kemahiran *</label>
        <select id="editSkill" name="skill_level" required class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
          <option value="Pemula">Pemula</option>
          <option value="Dasar">Dasar</option>
          <option value="Menengah">Menengah</option>
          <option value="Mahir">Mahir</option>
          <option value="Ahli">Ahli</option>
        </select>
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeEditUserModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-amber-400 hover:bg-amber-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Simpan Perubahan
        </button>
      </div>
    </form>
  </div>
</div>

{{-- 4. Modal Ubah Status Akun --}}
<div id="statusUserModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        Ubah Status Akun: <span id="statusModalUserName" class="text-rose-300 font-mono"></span>
      </h3>
      <button type="button" data-click="closeStatusModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form id="statusUserForm" method="POST" action="" class="space-y-4">
      @csrf

      <div class="p-3 bg-red-950/40 border border-red-900/60 rounded text-xs text-red-300">
        Perhatian: Jika status diubah menjadi <strong>Ditangguhkan</strong> atau <strong>Diblokir (Banned)</strong>, seluruh sesi aktif pengguna akan otomatis dicabut seketika dari basis data.
      </div>

      <div>
        <label for="statusSelect" class="block text-xs font-medium text-slate-300 mb-1">Status Baru *</label>
        <select id="statusSelect" name="status" required class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none">
          <option value="active">Aktif (Dapat masuk &amp; berlab)</option>
          <option value="suspended">Ditangguhkan (Akses disetop sementara)</option>
          <option value="banned">Diblokir Permanen (Sanksi Pelanggaran)</option>
          <option value="pending_onboarding">Pending Onboarding</option>
        </select>
      </div>

      <div>
        <label for="statusReason" class="block text-xs font-medium text-slate-300 mb-1">Alasan Penindakan (Opsional)</label>
        <input type="text" id="statusReason" name="reason" maxlength="255" placeholder="contoh: Tindakan anomali brute-force berulang"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeStatusModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-rose-400 hover:bg-rose-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Terapkan Status
        </button>
      </div>
    </form>
  </div>
</div>

{{-- 5. Modal Reset Kata Sandi --}}
<div id="resetPasswordModal" class="fixed inset-0 z-50 hidden bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-slate-900 border border-slate-700 rounded-lg max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-800 pb-3">
      <h3 class="text-base font-bold text-white flex items-center gap-2">
        <svg class="w-5 h-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
        </svg>
        Reset Kata Sandi Pengguna
      </h3>
      <button type="button" data-click="closeResetPasswordModal" class="text-slate-400 hover:text-slate-200 text-lg leading-none">&times;</button>
    </div>

    <form id="resetPasswordForm" method="POST" action="" class="space-y-4">
      @csrf

      <p class="text-xs text-slate-400">
        Menetapkan kata sandi sementara untuk <span id="resetModalUserName" class="text-amber-300 font-bold"></span>. Seluruh sesi aktif pengguna akan dicabut sehingga pengguna wajib masuk dengan kata sandi baru.
      </p>

      <div>
        <label for="newPassword" class="block text-xs font-medium text-slate-300 mb-1">Kata Sandi Baru *</label>
        <input type="password" id="newPassword" name="new_password" required minlength="8" placeholder="Minimal 8 karakter"
               class="w-full bg-slate-800 border border-slate-700 text-xs text-slate-100 rounded px-3 py-2 focus:outline-none" />
      </div>

      <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
        <button type="button" data-click="closeResetPasswordModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="px-4 py-2 bg-amber-400 hover:bg-amber-300 text-slate-950 rounded text-xs font-bold transition-colors">
          Reset Kata Sandi
        </button>
      </div>
    </form>
  </div>
</div>

@push('scripts')
<script nonce="{{ \App\Support\Csp::nonce() }}">
  function openAddUserModal() {
    document.getElementById('addUserModal').classList.remove('hidden');
  }
  function closeAddUserModal() {
    document.getElementById('addUserModal').classList.add('hidden');
  }

  function openImportModal() {
    document.getElementById('importCsvModal').classList.remove('hidden');
  }
  function closeImportModal() {
    document.getElementById('importCsvModal').classList.add('hidden');
  }

  function openEditUserModal(id, fullName, role, profession, skill, isOwner) {
    var form = document.getElementById('editUserForm');
    form.action = '{{ \App\Support\AdminLoginPath::base() }}/pengguna/' + id + '/update';

    document.getElementById('editFullName').value = fullName;
    document.getElementById('editRole').value = role;
    document.getElementById('editProfession').value = profession;
    document.getElementById('editSkill').value = skill;

    var roleSelect = document.getElementById('editRole');
    if (isOwner) {
      roleSelect.setAttribute('disabled', 'disabled');
    } else {
      roleSelect.removeAttribute('disabled');
    }

    document.getElementById('editUserModal').classList.remove('hidden');
  }
  function closeEditUserModal() {
    document.getElementById('editUserModal').classList.add('hidden');
  }

  function openStatusModal(id, fullName, status) {
    var form = document.getElementById('statusUserForm');
    form.action = '{{ \App\Support\AdminLoginPath::base() }}/pengguna/' + id + '/status';

    document.getElementById('statusModalUserName').textContent = fullName;
    document.getElementById('statusSelect').value = status;
    document.getElementById('statusReason').value = '';

    document.getElementById('statusUserModal').classList.remove('hidden');
  }
  function closeStatusModal() {
    document.getElementById('statusUserModal').classList.add('hidden');
  }

  function openResetPasswordModal(id, fullName) {
    var form = document.getElementById('resetPasswordForm');
    form.action = '{{ \App\Support\AdminLoginPath::base() }}/pengguna/' + id + '/reset-password';

    document.getElementById('resetModalUserName').textContent = fullName;
    document.getElementById('newPassword').value = '';

    document.getElementById('resetPasswordModal').classList.remove('hidden');
  }
  function closeResetPasswordModal() {
    document.getElementById('resetPasswordModal').classList.add('hidden');
  }

  function openPurgeDummyModal() {
    document.getElementById('purgeDummyModal').classList.remove('hidden');
  }
  function closePurgeDummyModal() {
    document.getElementById('purgeDummyModal').classList.add('hidden');
  }
</script>
@endpush
@endsection

