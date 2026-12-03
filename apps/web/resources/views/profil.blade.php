@extends('layouts.base')

@section('title', 'Profil Pengguna & Progres Belajar - '.config('identitas.nama'))

@section('body')
<div style="min-height: 100vh; display: flex; flex-direction: column; width: 100%; background-color: var(--kertas);">
  <!-- Bilah Navigasi Atas Universal -->
  @include('partials.universal-navbar', ['activeNav' => 'profil'])

  <!-- Konten Utama Profil -->
  <main id="main-content" style="flex: 1; padding: 40px 16px 80px;">
    <div style="max-width: 1040px; margin: 0 auto; display: flex; flex-direction: column; gap: 24px;">

      <!-- Header Halaman Profil -->
      <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
        <div>
          <div style="display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; background: var(--aksen-dim); border: 1px solid var(--aksen); border-radius: 4px; margin-bottom: 8px;">
            <span style="font-family: var(--font-mono); font-size: 11px; font-weight: 700; color: var(--aksen); letter-spacing: 0.5px;">AKUN PRAKTIKAN TERVERIFIKASI</span>
          </div>
          <h1 class="heading-xl" style="margin: 0 0 6px;">Profil &amp; Rekam Pembelajaran</h1>
          <p class="text-sm text-muted" style="margin: 0; max-width: 680px;">
            Identitas siber, riwayat kompetensi perbaikan kode sumber, capaian lencana, serta peringkat kelas Anda dalam satu tempat.
          </p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center;">
          <a href="/tantangan" class="btn-secondary btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
            <span>&larr; Buka Tantangan</span>
          </a>
        </div>
      </div>

      <!-- Bilah Tab Navigasi Profil -->
      <div style="display: flex; border-bottom: 1px solid var(--garis); gap: 8px; overflow-x: auto; padding-bottom: 2px;">
        <button
          type="button"
          class="profile-tab-btn {{ ($activeTab ?? 'identitas') === 'identitas' ? 'active' : '' }}"
          onclick="switchProfileTab('identitas')"
          id="tab-btn-identitas"
        >
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
            <circle cx="12" cy="7" r="4"/>
          </svg>
          <span>Identitas &amp; Edit Profil</span>
        </button>

        <button
          type="button"
          class="profile-tab-btn {{ ($activeTab ?? '') === 'progres' ? 'active' : '' }}"
          onclick="switchProfileTab('progres')"
          id="tab-btn-progres"
        >
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>
          </svg>
          <span>Progres Belajar Pribadi</span>
          <span class="font-mono text-xs" style="padding: 1px 6px; border-radius: 10px; background: var(--aksen-dim); color: var(--aksen);">
            {{ number_format($totalScore) }} pts
          </span>
        </button>

        <button
          type="button"
          class="profile-tab-btn {{ ($activeTab ?? '') === 'leaderboard' ? 'active' : '' }}"
          onclick="switchProfileTab('leaderboard')"
          id="tab-btn-leaderboard"
        >
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/>
            <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/>
            <path d="M4 22h16"/>
            <path d="M10 14.66V17c0 .55-.45 1-1 1H7c-.55 0-1-.45-1-1v-2.34"/>
            <path d="M18 14.66V17c0 .55-.45 1-1 1h-2c-.55 0-1-.45-1-1v-2.34"/>
            <path d="M14 9V5a2 2 0 0 0-2-2v0a2 2 0 0 0-2 2v4"/>
          </svg>
          <span>Papan Peringkat Kelas</span>
          @if ($membership)
            <span class="font-mono text-xs" style="padding: 1px 6px; border-radius: 10px; background: rgba(52, 211, 153, 0.15); color: var(--lumut);">
              {{ $membership->class_name }}
            </span>
          @endif
        </button>
      </div>

      <!-- TAB 1: IDENTITAS & EDIT PROFIL -->
      <div id="tab-pane-identitas" class="profile-tab-pane" style="{{ ($activeTab ?? 'identitas') === 'identitas' ? 'display: block;' : 'display: none;' }}">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px; align-items: start;">

          <!-- Kartu Reflektif Siber 3D -->
          <div class="panel" style="display: flex; flex-direction: column; align-items: center; padding: 28px 20px; background: var(--kertas-2); border: 1px solid var(--garis); text-align: center;">
            <div style="font-size: 13px; font-weight: 700; color: var(--tinta-2); text-transform: uppercase; font-family: var(--font-mono); margin-bottom: 16px; letter-spacing: 0.5px;">
              Kartu Identitas Siber Reflektif
            </div>

            <div style="display: flex; justify-content: center; width: 100%;">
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

            <div class="text-xs text-muted" style="margin-top: 14px; line-height: 1.5; max-width: 280px;">
              Kartu identitas siber berorientasi privasi. Gerakkan kursor atau sentuh kartu untuk melihat pantulan cahaya interaktif.
            </div>
          </div>

          <!-- Formulir Edit Data Diri -->
          <div class="panel" style="padding: 24px 28px; background: var(--kertas-2); border: 1px solid var(--garis);">
            <h2 class="heading-md" style="margin: 0 0 16px; font-size: 18px;">Informasi Akun &amp; Preferensi</h2>

            <div id="profile-feedback-box" style="display: none; padding: 12px 14px; border-radius: 6px; font-size: 13.5px; margin-bottom: 16px;"></div>

            <form id="profile-update-form" style="display: flex; flex-direction: column; gap: 16px;">
              <div>
                <label for="prof-fullname" class="form-label" style="font-size: 13px; font-weight: 600; color: var(--tinta); margin-bottom: 6px; display: block;">
                  Nama Lengkap
                </label>
                <input
                  type="text"
                  id="prof-fullname"
                  name="fullName"
                  class="form-input"
                  value="{{ $userRow->full_name ?? $user['fullName'] }}"
                  required
                  minlength="2"
                  maxlength="100"
                  style="width: 100%; padding: 10px 14px; background: var(--latar); border: 1px solid var(--garis); border-radius: 6px; color: var(--tinta); font-size: 14px;"
                />
              </div>

              <div>
                <label for="prof-email" class="form-label" style="font-size: 13px; font-weight: 600; color: var(--tinta); margin-bottom: 6px; display: block;">
                  Alamat Email (Identitas Akun)
                </label>
                <input
                  type="email"
                  id="prof-email"
                  class="form-input"
                  value="{{ $user['email'] }}"
                  disabled
                  readonly
                  style="width: 100%; padding: 10px 14px; background: var(--kertas-3); border: 1px solid var(--garis); border-radius: 6px; color: var(--tinta-2); font-size: 14px; cursor: not-allowed;"
                />
                <span class="text-xs text-muted" style="display: block; margin-top: 4px;">
                  Alamat email terikat pada otentikasi login dan tidak dapat diubah sembarangan demi keamanan audit.
                </span>
              </div>

              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div>
                  <label for="prof-profession" class="form-label" style="font-size: 13px; font-weight: 600; color: var(--tinta); margin-bottom: 6px; display: block;">
                    Peran Pengguna
                  </label>
                  <select
                    id="prof-profession"
                    name="profession"
                    class="form-input"
                    style="width: 100%; padding: 10px 14px; background: var(--latar); border: 1px solid var(--garis); border-radius: 6px; color: var(--tinta); font-size: 14px; appearance: auto;"
                  >
                    <option value="Mahasiswa" {{ ($userRow->profession ?? '') === 'Mahasiswa' ? 'selected' : '' }}>Mahasiswa Perguruan Tinggi</option>
                    <option value="Siswa" {{ ($userRow->profession ?? '') === 'Siswa' ? 'selected' : '' }}>Siswa Sekolah Menengah / Kejuruan</option>
                    <option value="Umum" {{ ($userRow->profession ?? '') === 'Umum' ? 'selected' : '' }}>Praktisi / Umum</option>
                  </select>
                </div>

                <div>
                  <label class="form-label" style="font-size: 13px; font-weight: 600; color: var(--tinta); margin-bottom: 6px; display: block;">
                    Tingkat Kemahiran
                  </label>
                  <div style="padding: 10px 14px; background: var(--kertas-3); border: 1px solid var(--garis); border-radius: 6px; color: var(--aksen); font-weight: 700; font-family: var(--font-mono); font-size: 13.5px;">
                    {{ $user['skillLevel'] ?? 'Pemula' }}
                  </div>
                </div>
              </div>

              <!-- Status Kelas Praktikum -->
              <div style="padding: 14px; border: 1px solid var(--garis); border-radius: 6px; background: var(--kertas-3);">
                <div style="font-size: 12px; font-weight: 700; color: var(--tinta-2); text-transform: uppercase; font-family: var(--font-mono); margin-bottom: 4px;">
                  Ruang Kelas Praktikum
                </div>
                @if ($membership)
                  <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <div>
                      <span style="font-weight: 600; color: var(--tinta); font-size: 15px;">{{ $membership->class_name }}</span>
                      <span class="text-xs text-muted" style="display: block; margin-top: 2px;">Terdaftar sejak {{ \Carbon\CarbonImmutable::parse($membership->joined_at)->isoFormat('D MMMM Y') }}</span>
                    </div>
                    <span class="stamp-badge stamp-badge-success">Aktif</span>
                  </div>
                @else
                  <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <span class="text-sm text-muted">Belum terdaftar di kelas praktikum dosen mana pun.</span>
                    <button type="button" class="btn-secondary btn-sm" onclick="window.openJoinTokenModal()">
                      + Gabung Kelas
                    </button>
                  </div>
                @endif
              </div>

              <!-- Checkbox UU PDP / Consent Riset -->
              <div style="padding: 12px 14px; border: 1px solid var(--garis); border-radius: 6px; background: rgba(59, 130, 246, 0.04);">
                <label style="display: flex; gap: 10px; align-items: flex-start; cursor: pointer; user-select: none;">
                  <input
                    type="checkbox"
                    id="prof-consent"
                    name="researchConsent"
                    value="1"
                    {{ !empty($userRow->research_consent) ? 'checked' : '' }}
                    style="margin-top: 3px;"
                  />
                  <span class="text-sm" style="color: var(--tinta-2); line-height: 1.45;">
                    <strong style="color: var(--tinta); display: block; margin-bottom: 2px;">Kontribusi Data Riset Akademik (UU PDP No. 27/2022)</strong>
                    Saya mengizinkan data log pembelajaran disamarkan (ter-pseudonim) untuk keperluan evaluasi bimbingan AI dalam skripsi.
                  </span>
                </label>
              </div>

              <div style="display: flex; justify-content: flex-end; margin-top: 8px;">
                <button
                  type="submit"
                  id="profile-save-btn"
                  class="launch-btn-primary"
                  style="min-height: 40px; padding: 8px 24px; font-size: 14px;"
                >
                  <span>Simpan Perubahan</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- TAB 2: PROGRES BELAJAR PRIBADI -->
      <div id="tab-pane-progres" class="profile-tab-pane" style="{{ ($activeTab ?? '') === 'progres' ? 'display: block;' : 'display: none;' }}">
        <div style="display: flex; flex-direction: column; gap: 20px;">

          <!-- 3 Kartu Ringkas Metrik -->
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 18px 20px;">
              <div class="text-xs text-muted" style="font-weight: 600; text-transform: uppercase; font-family: var(--font-mono);">Total Skor Terkumpul</div>
              <div class="heading-lg font-mono" style="margin-top: 6px; color: var(--aksen); font-size: 28px;">
                {{ number_format($totalScore) }}
              </div>
            </div>

            <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 18px 20px;">
              <div class="text-xs text-muted" style="font-weight: 600; text-transform: uppercase; font-family: var(--font-mono);">Tantangan Diselesaikan</div>
              <div class="heading-lg font-mono" style="margin-top: 6px; color: var(--tinta); font-size: 28px;">
                {{ count($scores) }}
              </div>
            </div>

            <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 18px 20px;">
              <div class="text-xs text-muted" style="font-weight: 600; text-transform: uppercase; font-family: var(--font-mono);">Lencana Kompetensi</div>
              <div class="heading-lg font-mono" style="margin-top: 6px; color: var(--lumut); font-size: 28px;">
                {{ count($badges) }}
              </div>
            </div>
          </div>

          <!-- Lencana Penguasaan -->
          @if (count($badges) > 0)
            <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 20px 24px;">
              <h3 class="heading-md" style="margin: 0 0 12px; font-size: 16px;">Lencana Penguasaan Diperoleh</h3>
              <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                @foreach ($badges as $bg)
                  <div class="stamp-badge stamp-badge-success" style="padding: 6px 12px; font-size: 13px;">
                    {{ $bg->badge_name }}
                  </div>
                @endforeach
              </div>
            </div>
          @endif

          <!-- Tabel Rincian Skor Per Tantangan -->
          <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 24px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
              <div>
                <h3 class="heading-md" style="margin: 0; font-size: 17px;">Rincian Skor Tiap Tantangan</h3>
                <span class="text-xs text-muted">Rumus Skor: S = P × (1 - d_hint) + A</span>
              </div>
              <a href="/tantangan" class="btn-secondary btn-sm">Buka Katalog Tantangan</a>
            </div>

            @if ($scores->isEmpty())
              <div style="text-align: center; padding: 36px 16px; border: 1px dashed var(--garis); border-radius: 8px;">
                <div style="font-size: 15px; font-weight: 600; color: var(--tinta); margin-bottom: 6px;">Belum Ada Tantangan yang Diselesaikan</div>
                <p class="text-sm text-muted" style="max-width: 440px; margin: 0 auto 16px;">
                  Pilih tantangan pada katalog praktikum untuk mulai menganalisis celah dan membuktikan perbaikan kode sumber.
                </p>
                <a href="/tantangan" class="launch-btn-primary" style="display: inline-flex; min-height: 38px; padding: 6px 18px; font-size: 13.5px;">
                  Mulai Tantangan Praktikum &rarr;
                </a>
              </div>
            @else
              <div class="table-wrapper" tabindex="0" role="region">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th scope="col">Tantangan</th>
                      <th scope="col">Kategori OWASP</th>
                      <th scope="col" style="text-align: right;">Poin Dasar</th>
                      <th scope="col" style="text-align: center;">Hint Terpakai</th>
                      <th scope="col" style="text-align: right;">Potongan Hint</th>
                      <th scope="col" style="text-align: right;">Poin Patch</th>
                      <th scope="col" style="text-align: right;">Skor Akhir</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($scores as $sc)
                      <tr>
                        <td style="font-weight: 600;">
                          <a href="/tantangan/{{ $sc->challenge_id }}/lanjut" style="color: var(--tinta); text-decoration: none;">
                            {{ $sc->title }}
                          </a>
                        </td>
                        <td>
                          <span class="stamp-badge font-mono" style="font-size: 11px;">{{ $sc->owasp_category }}</span>
                        </td>
                        <td style="text-align: right;" class="font-mono">{{ $sc->base_points }}</td>
                        <td style="text-align: center;" class="font-mono">
                          @if ($sc->highest_hint_level > 0)
                            Tingkat {{ $sc->highest_hint_level }}
                          @else
                            <span class="text-muted">-</span>
                          @endif
                        </td>
                        <td style="text-align: right;" class="font-mono text-muted">
                          {{ round((float) $sc->hint_deduction_ratio * 100) }}%
                        </td>
                        <td style="text-align: right;" class="font-mono text-success">
                          +{{ $sc->code_analysis_points }}
                        </td>
                        <td style="text-align: right; font-weight: 700; color: var(--aksen);" class="font-mono">
                          {{ $sc->final_score }}
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif
          </div>
        </div>
      </div>

      <!-- TAB 3: PAPAN PERINGKAT KELAS -->
      <div id="tab-pane-leaderboard" class="profile-tab-pane" style="{{ ($activeTab ?? '') === 'leaderboard' ? 'display: block;' : 'display: none;' }}">
        <div class="panel" style="background: var(--kertas-2); border: 1px solid var(--garis); padding: 24px;">
          @if ($membership && $leaderboardData)
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
              <div>
                <h3 class="heading-md" style="margin: 0; font-size: 18px;">Papan Peringkat: {{ $membership->class_name }}</h3>
                <span class="text-xs text-muted">Peringkat dihitung secara objektif berdasarkan skor tuntas dan analisis kode aman.</span>
              </div>
              <span class="stamp-badge stamp-badge-success">Peringkat Kelas Aktif</span>
            </div>

            @if (empty($leaderboardData['students']))
              <div style="text-align: center; padding: 32px 16px; border: 1px dashed var(--garis); border-radius: 8px;">
                <div style="font-size: 14px; font-weight: 600; color: var(--tinta);">Belum Ada Nilai Mahasiswa di Kelas Ini</div>
                <p class="text-xs text-muted" style="margin-top: 4px;">Jadilah yang pertama menyelesaikan tantangan untuk memimpin papan peringkat!</p>
              </div>
            @else
              <div class="table-wrapper" tabindex="0">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th scope="col" style="width: 70px; text-align: center;">Peringkat</th>
                      <th scope="col">Nama Mahasiswa</th>
                      <th scope="col" style="text-align: right;">Total Skor</th>
                      <th scope="col" style="text-align: center;">Tantangan Tuntas</th>
                      <th scope="col" style="text-align: center;">Lencana</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($leaderboardData['students'] as $st)
                      <tr style="{{ ($st['userId'] ?? '') === (string) $user['id'] ? 'background: rgba(59, 130, 246, 0.08);' : '' }}">
                        <td style="text-align: center; font-weight: 700;" class="font-mono">
                          #{{ $st['rank'] }}
                        </td>
                        <td>
                          <span style="font-weight: 600;">{{ $st['name'] }}</span>
                          @if (($st['userId'] ?? '') === (string) $user['id'])
                            <span class="stamp-badge stamp-badge-success" style="margin-left: 6px; font-size: 10px;">Anda</span>
                          @endif
                        </td>
                        <td style="text-align: right; font-weight: 700; color: var(--aksen);" class="font-mono">
                          {{ number_format($st['totalScore']) }}
                        </td>
                        <td style="text-align: center;" class="font-mono">
                          {{ $st['solvedCount'] }}
                        </td>
                        <td style="text-align: center;" class="font-mono">
                          {{ $st['badgesCount'] }}
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif
          @else
            <!-- Keadaan Belum Bergabung Kelas -->
            <div style="text-align: center; padding: 40px 20px;">
              <div style="width: 48px; height: 48px; border-radius: 12px; background: var(--kertas-3); border: 1px solid var(--garis); display: inline-flex; align-items: center; justify-content: center; color: var(--aksen); margin-bottom: 14px;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
                  <circle cx="9" cy="7" r="4"/>
                  <path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
                  <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
              </div>
              <h3 class="heading-md" style="margin: 0 0 8px; font-size: 18px;">Belum Terdaftar di Kelas Praktikum</h3>
              <p class="text-sm text-muted" style="max-width: 480px; margin: 0 auto 20px; line-height: 1.5;">
                Papan peringkat di {{ config('identitas.nama') }} bersifat privat per kelas demi kenyamanan belajar. Masukkan kode token kelas dari dosen atau guru Anda untuk membuka papan peringkat kelas.
              </p>
              <button
                type="button"
                class="launch-btn-primary"
                style="display: inline-flex; min-height: 38px; padding: 7px 20px; font-size: 13.5px;"
                onclick="window.openJoinTokenModal()"
              >
                + Masukkan Token Kelas Sekarang
              </button>
            </div>
          @endif
        </div>
      </div>

      <!-- Sesi Akun & Tindakan Keluar (Logout) -->
      <div class="panel" style="padding: 18px 24px; background: var(--kertas-2); border: 1px solid var(--garis); display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
        <div>
          <div style="font-weight: 600; font-size: 14px; color: var(--tinta);">Sesi Masuk Aktif</div>
          <div class="text-xs text-muted" style="margin-top: 2px;">
            Terhubung sebagai <span class="font-mono text-muted">{{ $user['email'] }}</span>. Sesi terlindungi cookie HttpOnly dan SameSite.
          </div>
        </div>

        <form action="/api/auth/logout" method="POST">
          @csrf
          <button
            type="submit"
            class="btn-secondary btn-sm"
            style="color: var(--bata); border-color: rgba(248, 113, 113, 0.3);"
          >
            Keluar dari Sesi
          </button>
        </form>
      </div>

    </div>
  </main>
</div>

@include('partials.join-token-modal')

<style>
.profile-tab-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  color: var(--tinta-2);
  font-family: var(--font-sans);
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  transition: all 0.15s ease;
}
.profile-tab-btn:hover {
  color: var(--tinta);
}
.profile-tab-btn.active {
  color: var(--aksen);
  border-bottom-color: var(--aksen);
}
.profile-tab-pane {
  animation: fadeIn 0.2s ease-in-out;
}
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(4px); }
  to { opacity: 1; transform: translateY(0); }
}
</style>

<script>
function switchProfileTab(tabId) {
  document.querySelectorAll('.profile-tab-btn').forEach(function(btn) {
    btn.classList.remove('active');
  });
  document.querySelectorAll('.profile-tab-pane').forEach(function(pane) {
    pane.style.display = 'none';
  });

  var targetBtn = document.getElementById('tab-btn-' + tabId);
  var targetPane = document.getElementById('tab-pane-' + tabId);
  if (targetBtn) targetBtn.classList.add('active');
  if (targetPane) targetPane.style.display = 'block';

  // Perbarui query param tanpa reload
  if (window.history && window.history.replaceState) {
    var newUrl = window.location.pathname + '?tab=' + tabId;
    window.history.replaceState({ path: newUrl }, '', newUrl);
  }
}

document.addEventListener('DOMContentLoaded', function() {
  // 1. Submit Edit Profil
  var profForm = document.getElementById('profile-update-form');
  if (profForm) {
    profForm.addEventListener('submit', async function(e) {
      e.preventDefault();
      var btn = document.getElementById('profile-save-btn');
      var fb = document.getElementById('profile-feedback-box');
      var fullName = document.getElementById('prof-fullname').value;
      var profession = document.getElementById('prof-profession').value;
      var consent = document.getElementById('prof-consent').checked;

      btn.disabled = true;
      btn.style.opacity = '0.7';

      try {
        var res = await fetch('/api/profile/update', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
          },
          body: JSON.stringify({
            fullName: fullName,
            profession: profession,
            researchConsent: consent,
          })
        });

        var data = await res.json();
        fb.style.display = 'block';

        if (res.ok && data.ok) {
          fb.style.background = 'rgba(52, 211, 153, 0.12)';
          fb.style.border = '1px solid var(--lumut)';
          fb.style.color = 'var(--lumut)';
          fb.textContent = data.message || 'Perubahan profil berhasil disimpan.';
          setTimeout(function() { fb.style.display = 'none'; }, 4000);
        } else {
          fb.style.background = 'rgba(248, 113, 113, 0.12)';
          fb.style.border = '1px solid var(--bata)';
          fb.style.color = 'var(--bata)';
          fb.textContent = data.message || 'Gagal menyimpan profil.';
        }
      } catch (err) {
        fb.style.display = 'block';
        fb.style.background = 'rgba(248, 113, 113, 0.12)';
        fb.style.border = '1px solid var(--bata)';
        fb.style.color = 'var(--bata)';
        fb.textContent = 'Terjadi kesalahan jaringan saat menyimpan profil.';
      } finally {
        btn.disabled = false;
        btn.style.opacity = '1';
      }
    });
  }
});
</script>
@endsection
