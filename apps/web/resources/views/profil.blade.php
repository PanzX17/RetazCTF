@extends('layouts.peserta')

@section('title', 'Profil Pengguna & Progres Belajar - '.config('identitas.nama'))
@section('aktif', 'profil')

@push('styles')
  <link rel="stylesheet" href="@aset('/css/profil.css')" />
@endpush

@section('konten')
@php
  $tab = $activeTab ?? 'identitas';
  $tabIni = static fn (string $k): bool => $tab === $k;
@endphp
<div class="k-halaman">
  <header class="k-halaman__kepala">
    <h1 class="k-halaman__judul">Profil &amp; Rekam Pembelajaran</h1>
    <p class="k-halaman__ket">Identitas siber, riwayat perbaikan kode, lencana, dan peringkat kelas Anda dalam satu tempat.</p>
    <div class="k-baris">
      <span class="k-lencana k-lencana--ok">Tingkat: {{ $user['skillLevel'] ?? 'Pemula' }}</span>
      <a href="/tantangan" class="k-btn k-btn--kecil">Buka Tantangan</a>
    </div>
  </header>

  <div class="pf-tab" role="tablist" aria-label="Bagian profil">
    <button type="button" role="tab" class="pf-tab__btn {{ $tabIni('identitas') ? 'active' : '' }}" data-tab="identitas" id="tab-btn-identitas" aria-selected="{{ $tabIni('identitas') ? 'true' : 'false' }}" aria-controls="tab-pane-identitas">
      Identitas &amp; Edit Profil
    </button>
    <button type="button" role="tab" class="pf-tab__btn {{ $tabIni('progres') ? 'active' : '' }}" data-tab="progres" id="tab-btn-progres" aria-selected="{{ $tabIni('progres') ? 'true' : 'false' }}" aria-controls="tab-pane-progres">
      Progres Belajar Pribadi
      <span class="k-lencana">{{ number_format($totalScore) }} poin</span>
    </button>
    <button type="button" role="tab" class="pf-tab__btn {{ $tabIni('leaderboard') ? 'active' : '' }}" data-tab="leaderboard" id="tab-btn-leaderboard" aria-selected="{{ $tabIni('leaderboard') ? 'true' : 'false' }}" aria-controls="tab-pane-leaderboard">
      Papan Peringkat Kelas
      @if ($membership)
        <span class="k-lencana k-lencana--ok">{{ $membership->class_name }}</span>
      @endif
    </button>
  </div>

  {{-- Tab 1: identitas --}}
  <div id="tab-pane-identitas" class="pf-pane" role="tabpanel" @if (! $tabIni('identitas')) hidden @endif>
    <div class="k-kisi pf-dua">
      <div class="k-kartu pf-kartu-id">
        <h2 class="k-kartu__judul">Kartu identitas siber</h2>
        <div class="pf-kartu-id__kartu">
          @include('partials.reflective-card', [
            'user' => $user,
            'width' => 290,
            'height' => 440,
            'tiltStrength' => 14,
            'metalness' => 1.0,
            'roughness' => 0.28,
            'blurStrength' => 6.0,
            'glare' => 0.6,
            'shine' => 1.2,
          ])
        </div>
        <p class="k-redup">Kartu ini berorientasi privasi. Gerakkan kursor atau sentuh kartu untuk melihat pantulan cahaya.</p>
      </div>

      <div class="k-kartu">
        <h2 class="k-kartu__judul">Informasi akun &amp; preferensi</h2>
        <div id="profile-feedback-box" class="pf-umpan" role="status" hidden></div>

        <form id="profile-update-form" class="pf-form">
          <div class="pf-medan">
            <label for="prof-fullname" class="pf-label">Nama lengkap</label>
            <input type="text" id="prof-fullname" name="fullName" class="k-isian" value="{{ $userRow->full_name ?? $user['fullName'] }}" required minlength="2" maxlength="100" />
          </div>

          <div class="pf-medan">
            <label for="prof-email" class="pf-label">Alamat email (identitas akun)</label>
            <input type="email" id="prof-email" class="k-isian" value="{{ $user['email'] }}" disabled readonly />
            <span class="k-redup">Email terikat pada proses masuk dan tidak dapat diubah demi keamanan audit.</span>
          </div>

          <div class="k-kisi pf-dua-kecil">
            <div class="pf-medan">
              <label for="prof-profession" class="pf-label">Peran pengguna</label>
              @php $currentProfession = (string) ($userRow->profession ?? ''); @endphp
              <select id="prof-profession" name="profession" class="k-isian">
                @unless (in_array($currentProfession, \App\Models\User::PROFESSIONS, true))
                  <option value="" selected>Belum diatur</option>
                @endunless
                @foreach (\App\Models\User::PROFESSIONS as $option)
                  <option value="{{ $option }}" {{ $currentProfession === $option ? 'selected' : '' }}>{{ $option }}</option>
                @endforeach
              </select>
            </div>
            <div class="pf-medan">
              <span class="pf-label">Tingkat kemahiran</span>
              <div class="pf-nilai">{{ $user['skillLevel'] ?? 'Pemula' }}</div>
            </div>
          </div>

          <div class="pf-kotak">
            <span class="pf-label">Ruang kelas praktikum</span>
            @if ($membership)
              <div class="k-baris pf-sebaris">
                <div>
                  <strong class="pf-kelas">{{ $membership->class_name }}</strong>
                  <span class="k-redup pf-blok">Terdaftar sejak {{ \Carbon\CarbonImmutable::parse($membership->joined_at)->isoFormat('D MMMM YYYY') }}</span>
                </div>
                <span class="k-lencana k-lencana--ok">Aktif</span>
              </div>
            @else
              <div class="k-baris pf-sebaris">
                <span class="k-redup">Belum terdaftar di kelas praktikum mana pun.</span>
                <button type="button" class="k-btn k-btn--kecil" onclick="window.openJoinTokenModal()">Gabung kelas</button>
              </div>
            @endif
          </div>

          <div class="pf-kotak">
            <label class="pf-centang">
              <input type="checkbox" id="prof-consent" name="researchConsent" value="1" {{ ! empty($userRow->research_consent) ? 'checked' : '' }} />
              <span>
                <strong class="pf-kelas pf-blok">Kontribusi data riset akademik (UU PDP No. 27/2022)</strong>
                Saya mengizinkan data log pembelajaran disamarkan (ter-pseudonim) untuk evaluasi bimbingan AI dalam skripsi.
              </span>
            </label>
          </div>

          <div class="pf-aksi">
            <button type="submit" id="profile-save-btn" class="k-btn k-btn--utama">Simpan perubahan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- Tab 2: progres --}}
  <div id="tab-pane-progres" class="pf-pane" role="tabpanel" @if (! $tabIni('progres')) hidden @endif>
    <div class="k-halaman">
      <div class="k-kisi">
        <div class="k-kartu"><span class="k-redup">Total skor terkumpul</span><span class="pf-angka pf-angka--aksen">{{ number_format($totalScore) }}</span></div>
        <div class="k-kartu"><span class="k-redup">Tantangan diselesaikan</span><span class="pf-angka">{{ count($scores) }}</span></div>
        <div class="k-kartu"><span class="k-redup">Lencana kompetensi</span><span class="pf-angka">{{ count($badges) }}</span></div>
      </div>

      @if (count($badges) > 0)
        <div class="k-kartu">
          <h3 class="k-kartu__judul">Lencana penguasaan diperoleh</h3>
          <div class="k-baris">
            @foreach ($badges as $bg)
              <span class="k-lencana k-lencana--ok">{{ $bg->badge_name }}</span>
            @endforeach
          </div>
        </div>
      @endif

      <div class="k-kartu">
        <div class="k-baris pf-sebaris">
          <div>
            <h3 class="k-kartu__judul">Rincian skor tiap tantangan</h3>
            <span class="k-redup">Rumus skor: S = P × (1 - d_hint) + A</span>
          </div>
          <a href="/tantangan" class="k-btn k-btn--kecil">Buka katalog tantangan</a>
        </div>

        @if ($scores->isEmpty())
          <div class="pf-kosong">
            <strong class="pf-kelas">Belum ada tantangan yang diselesaikan</strong>
            <p class="k-redup">Pilih tantangan pada katalog untuk mulai menganalisis celah dan membuktikan perbaikan kode.</p>
            <a href="/tantangan" class="k-btn k-btn--utama">Mulai tantangan praktikum</a>
          </div>
        @else
          <div class="k-tabel-bungkus" tabindex="0" role="region" aria-label="Rincian skor">
            <table class="k-tabel">
              <thead>
                <tr>
                  <th scope="col">Tantangan</th>
                  <th scope="col">Kategori OWASP</th>
                  <th scope="col" class="pf-kanan">Poin dasar</th>
                  <th scope="col" class="pf-tengah">Hint terpakai</th>
                  <th scope="col" class="pf-kanan">Potongan hint</th>
                  <th scope="col" class="pf-kanan">Poin patch</th>
                  <th scope="col" class="pf-kanan">Skor akhir</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($scores as $sc)
                  <tr>
                    <td><a class="pf-tautan" href="/tantangan/{{ $sc->challenge_id }}/lanjut">{{ $sc->title }}</a></td>
                    <td><span class="k-lencana">{{ $sc->owasp_category }}</span></td>
                    <td class="k-mono pf-kanan">{{ $sc->base_points }}</td>
                    <td class="k-mono pf-tengah">
                      @if ($sc->highest_hint_level > 0)
                        Tingkat {{ $sc->highest_hint_level }}
                      @else
                        <span class="k-redup">-</span>
                      @endif
                    </td>
                    <td class="k-mono k-redup pf-kanan">{{ round((float) $sc->hint_deduction_ratio * 100) }}%</td>
                    <td class="k-mono pf-kanan">+{{ $sc->code_analysis_points }}</td>
                    <td class="k-mono pf-kanan pf-tebal">{{ $sc->final_score }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    </div>
  </div>

  {{-- Tab 3: papan peringkat --}}
  <div id="tab-pane-leaderboard" class="pf-pane" role="tabpanel" @if (! $tabIni('leaderboard')) hidden @endif>
    <div class="k-kartu">
      @if ($membership && $leaderboardData)
        <div class="k-baris pf-sebaris">
          <div>
            <h3 class="k-kartu__judul">Papan peringkat: {{ $membership->class_name }}</h3>
            <span class="k-redup">Peringkat dihitung dari skor tuntas dan analisis kode aman.</span>
          </div>
          <span class="k-lencana k-lencana--ok">Peringkat kelas aktif</span>
        </div>

        @if (empty($leaderboardData['students']))
          <div class="pf-kosong">
            <strong class="pf-kelas">Belum ada nilai mahasiswa di kelas ini</strong>
            <p class="k-redup">Selesaikan tantangan pertama untuk membuka papan peringkat.</p>
          </div>
        @else
          <div class="k-tabel-bungkus" tabindex="0" role="region" aria-label="Papan peringkat">
            <table class="k-tabel">
              <thead>
                <tr>
                  <th scope="col" class="pf-tengah">Peringkat</th>
                  <th scope="col">Nama mahasiswa</th>
                  <th scope="col" class="pf-kanan">Total skor</th>
                  <th scope="col" class="pf-tengah">Tantangan tuntas</th>
                  <th scope="col" class="pf-tengah">Lencana</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($leaderboardData['students'] as $st)
                  @php $saya = ($st['userId'] ?? '') === (string) $user['id']; @endphp
                  <tr class="{{ $saya ? 'pf-baris-saya' : '' }}">
                    <td class="k-mono pf-tengah pf-tebal">#{{ $st['rank'] }}</td>
                    <td>
                      {{ $st['name'] }}
                      @if ($saya)
                        <span class="k-lencana k-lencana--ok">Anda</span>
                      @endif
                    </td>
                    <td class="k-mono pf-kanan pf-tebal">{{ number_format($st['totalScore']) }}</td>
                    <td class="k-mono pf-tengah">{{ $st['solvedCount'] }}</td>
                    <td class="k-mono pf-tengah">{{ $st['badgesCount'] }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      @else
        <div class="pf-kosong">
          <h3 class="k-kartu__judul">Belum terdaftar di kelas praktikum</h3>
          <p class="k-redup">Papan peringkat di {{ config('identitas.nama') }} bersifat privat per kelas. Masukkan token kelas dari dosen atau guru Anda untuk membukanya.</p>
          <button type="button" class="k-btn k-btn--utama" onclick="window.openJoinTokenModal()">Masukkan token kelas</button>
        </div>
      @endif
    </div>
  </div>

  {{-- Sesi akun --}}
  <div class="k-kartu pf-sesi">
    <div>
      <strong class="pf-kelas">Sesi masuk aktif</strong>
      <span class="k-redup pf-blok">Terhubung sebagai <span class="k-mono">{{ $user['email'] }}</span>. Sesi dilindungi cookie HttpOnly dan SameSite.</span>
    </div>
    <form action="/api/auth/logout" method="POST">
      @csrf
      <button type="submit" class="k-btn k-btn--kecil k-btn--bahaya">Keluar dari sesi</button>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script src="@aset('/js/profil.js')" defer></script>
@endpush
