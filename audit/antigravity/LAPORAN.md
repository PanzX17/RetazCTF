# Laporan Audit Independen Perangkat Lunak dan Keamanan — Kancil

## 1. Ringkasan Eksekutif

Audit statis independen (hanya-baca) terhadap monorepo **Kancil** (`apps/web`, `services/orchestrator`, `packages/shared`, `challenges`, `infra`, `scripts`) mengidentifikasi **37 temuan** dibandingkan dokumen rujukan (`docs/Perancangan.md`, `docs/KEPUTUSAN.md`, `docs/alur-sistem-kancil.md`, `docs/05-peran-ai.md`, `docs/catatan-keamanan.md`, `docs/review-alur-pengguna.md`, `docs/revisi-ui-ux.md`, `AGENTS.md`, `.agents/rules/ai.md`).
- **Jumlah temuan per keparahan**: **Kritis: 6** | **Tinggi: 12** | **Sedang: 13** | **Rendah: 6** (Total: 37).
- Secara struktural, pondasi otentikasi, panel admin pemilik tunggal, log audit berantai-hash, deskriptor YAML, dan gerbang AI dasar sudah terbentuk, namun terdapat celah keamanan kritis yang dapat dieksploitasi langsung serta kesenjangan besar terhadap konsep pembelajaran 5 tahap dan arsitektur AI 6 peran.
- **3 hal paling mendesak**:
  1. **Isolasi eksekusi patch & proteksi rahasia/flag (`AG-001`, `AG-002`, `AG-004`, `AG-005`)**: runner patch mengeksekusi kode PHP mahasiswa langsung di host orchestrator dengan seluruh `process.env`; flag dinamis asli dan `vulnerableLines` dikirim polos ke peramban; kunci kriptografi fallback tertulis langsung di kode.
  2. **Otentikasi webhook, CSRF, dan kontrol akses API (`AG-003`, `AG-006`, `AG-008`, `AG-009`, `AG-010`, `AG-011`)**: webhook telemetri orchestrator tanpa autentikasi bisa mematikan bilik siapa saja; CSRF dimatikan global di `api/*`; `devCallback` melewati cek sandi saat input kosong; `/api/appeals` dan `/api/classes/{classId}/leaderboard` terbuka tanpa otorisasi.
  3. **Penyatuan arsitektur tantangan, AI, dan alur belajar (`AG-013`, `AG-014`, `AG-018`)**: tantangan buatan Admin/AI tidak bisa dibuka mahasiswa (DB vs YAML disk), 4 dari 6 peran AI serta tabel `learning_events`/`ai_queries` belum ada, dan alur 5 tahap serta lab 3 zona belum terimplementasi.

---

## 2. Peta Proyek (Cakupan A)

### 2.1 Daftar Route dan Middleware

#### A. Route Web & Halaman Blade (`apps/web/routes/web.php`)
Seluruh route di `routes/web.php` berjalan di bawah grup middleware default `web` (`apps/web/bootstrap/app.php:10-30`). **Catatan**: otorisasi peran/sesi pada route ini dilakukan manual di dalam controller, bukan melalui route middleware Laravel.

| Metode | Path | Controller@Method | Middleware | Otorisasi di Controller |
|---|---|---|---|---|
| GET | `/` | `PageController@root` | `web` | Publik / Mahasiswa (redirect jika `pending_onboarding`) |
| GET | `/belajar` | `PageController@belajar` | `web` | Publik / Terotentikasi |
| GET | `/masuk` | `PageController@masuk` | `web` | Publik (redirect ke `/?masuk=1` atau dashboard) |
| GET | `/masuk/mfa` | `PageController@mfa` | `web` | Sesi aktif + role `admin` |
| GET | `/dosen/masuk` | `PageController@dosenMasuk` | `web` | Publik (redirect jika sudah masuk) |
| GET | `/hayo-admin` | `AdminDashboardController@masuk` | `web` | Duplikat dengan `routes/admin.php:16` |
| GET | `/portal-admin/masuk` | Closure redirect ke `/hayo-admin` | `web` | Publik |
| GET | `/daftar` | `PageController@daftar` | `web` | Publik (redirect `/?daftar=1`) |
| GET | `/aturan-main` | `PageController@aturanMain` | `web` | Wajib login; user aktif di-redirect ke `/` |
| GET | `/placement-quiz` | `PageController@placementQuiz` | `web` | Sesi aktif |
| GET | `/beranda` | `PageController@beranda` | `web` | Redirect ke `/` |
| GET | `/dosen` | `PageController@dosen` | `web` | Sesi aktif + role `dosen`/`asisten`/`admin` |
| GET | `/bilik` | `PageController@bilik` | `web` | Sesi aktif + aktif |
| GET | `/tantangan` | `PageController@tantanganIndex` | `web` | Sesi aktif + aktif |
| GET | `/tantangan/{challengeId}` | `PageController@tantanganShow` | `web` | Sesi aktif + aktif |
| GET | `/ruang-tanya` | `PageController@ruangTanya` | `web` | Sesi aktif + aktif |
| GET | `/soc` | `PageController@soc` | `web` | Role `admin` + MFA + `isIpAllowlisted` (tanpa 404 cloaking) |
| GET | `/banding` | `PageController@banding` | `web` | Publik / akun ditangguhkan |
| GET | `/leaderboard` | `PageController@leaderboard` | `web` | Redirect ke `/profil?tab=leaderboard` |
| GET | `/kelas/{classId}/leaderboard` | `PageController@classLeaderboard` | `web` | Redirect ke `/profil?tab=leaderboard` |
| GET | `/progres` | `PageController@progres` | `web` | Redirect ke `/profil?tab=progres` |
| GET | `/profil` | `PageController@profil` | `web` | Sesi aktif + aktif |
| GET | `/up` | Laravel health endpoint | Default | Publik (`bootstrap/app.php:14`) |

#### B. Route Panel Admin (`apps/web/routes/admin.php`)
Middleware grup 1: `web` (termasuk CSRF). Middleware grup 2: `web`, `admin.owner`, `admin.totp`, `admin.short_session`, `admin.mode`, `admin.audit`. **Catatan**: middleware `admin.subdomain` terdaftar alias di `bootstrap/app.php:33` tetapi **tidak dipasang** dan isinya kosong.

| Metode | Path | Controller@Method | Middleware |
|---|---|---|---|
| GET | `/hayo-admin`, `/admin/masuk` | `AdminDashboardController@masuk` | `web` |
| POST | `/admin/dev-login` | `AdminDashboardController@devLogin` | `web` (cek `local`/`testing` + loopback di controller) |
| GET / POST | `/admin/mfa` | `AdminDashboardController@mfa` / `verifyMfa` | `web` (cek pemilik tunggal + rate limiter 5/menit) |
| GET | `/admin` | `AdminDashboardController@index` | Grup 2 (5 middleware admin) |
| GET | `/admin/soc`, `/admin/soc/kasus`, `/admin/soc/kasus/{id}` | `SocCaseController@dashboard` / `index` / `show` | Grup 2 |
| POST | `/admin/soc/kasus/{id}/status` | `SocCaseController@updateStatus` | Grup 2 |
| GET / POST | `/admin/pengguna`, `import-csv`, `{id}/update`, `{id}/status`, `{id}/reset-password`, `purge-dummy` | `AdminUserController@*` | Grup 2 |
| GET / POST | `/admin/tantangan`, `/buat`, `/generate-ai`, `/{id}/delete`, `/{id}/export-yaml` | `AdminChallengeController@*` | Grup 2 |
| GET / POST | `/admin/tampilan/mitra`, `/section`, `/{id}/update`, `/{id}/toggle`, `/{id}/delete` | `PartnerManagementController@*` | Grup 2 |
| GET / POST | `/admin/audit`, `/admin/audit/verify` | `AdminDashboardController@auditIndex` / `auditVerifyApi` | Grup 2 |
| POST | `/admin/mode/switch`, `/admin/ai/circuit-breaker`, `/admin/system/prune-sessions`, `/admin/logout` | `AdminDashboardController@*` | Grup 2 |

#### C. Route API Web (`apps/web/routes/web.php:36-82`)
Seluruh route `/api/*` di bawah ini masuk grup `web` (memakai cookie `kancil_session`), **tetapi dikecualikan dari verifikasi CSRF** oleh `bootstrap/app.php:28-30` (`except: ['api/*']`).

| Metode | Path | Controller@Method | Autentikasi & Otorisasi di Controller |
|---|---|---|---|
| POST | `/api/auth/register-public`, `/api/auth/register-token` | `ApiController@publicRegister` / `registerToken` | Publik + rate limit |
| GET | `/api/auth/google/start`, `/callback` (dan `/auth/google/*`) | `ApiController@googleStart` / `googleCallback` | Publik (OAuth2 PKCE + state) |
| POST | `/api/auth/dev-callback` | `ApiController@devCallback` | Hanya `local`/`testing` (cek di `AuthService`) |
| POST | `/api/auth/logout`, `/api/auth/mfa`, `/api/onboarding/consent`, `/api/placement-quiz/submit`, `/api/profile/update` | `ApiController@*` | Sesi aktif (`mfa` khusus `admin`, tanpa rate limit) |
| GET / POST | `/api/classes`, `/api/classes/join-by-token` | `ApiController@listClasses` / `createClass` / `joinClassByToken` | Sesi aktif (role dosen/admin untuk create) |
| POST / DELETE | `/api/classes/{classId}/tokens` | `ApiController@createToken` / `revokeToken` | Sesi aktif + pemilik kelas |
| GET | `/api/students/{userId}/overview` | `ApiController@studentOverview` | Sesi aktif + self / dosen kelas / admin |
| GET / POST | `/api/challenges`, `/{id}`, `/instance`, `/instance/extend`, `/instance/reset`, `/instance/status` | `ApiController@*` | Sesi aktif + status `active` |
| POST / GET | `/api/challenges/{id}/hints/unlock`, `/hints/guidance`, `/chat`, `/submit-flag`, `/analysis/files`, `/analysis/submit` | `ApiController@*` | Sesi aktif + status `active` |
| GET / POST | `/api/ruang-tanya/chat` | `ApiController@getRuangTanyaChatMessages` / `sendRuangTanyaChatMessage` | Sesi aktif + status `active` |
| GET | `/api/threat-intelligence` | `ApiController@threatIntelligence` | Publik (cache + fallback lokal) |
| GET / POST | `/api/classes/{classId}/progress`, `/integrity-signals`, `/leaderboard-toggle`, `/export-research` | `ApiController@*` | Sesi aktif + dosen pemilik kelas / asisten (tanpa PII) / admin |
| GET | `/api/classes/{classId}/leaderboard` | `ApiController@classLeaderboardData` | **TIDAK mewajibkan login / keanggotaan kelas** |
| GET / POST | `/api/appeals`, `/api/appeals/{appealId}/review` | `ApiController@listAppeals` / `submitAppeal` / `reviewAppeal` | `POST /api/appeals` **tanpa login**; `list`/`review` cek dosen/admin |
| GET | `/api/soc/summary` | `ApiController@socSummary` | Sesi aktif + `admin` + MFA + IP allowlist |

#### D. Route Internal Orchestrator (`services/orchestrator/src/server.ts`)
| Metode | Path | Autentikasi |
|---|---|---|
| GET | `/health` | Publik |
| POST | `/api/v1/telemetry/anomalies` | **TIDAK ADA (ditempatkan sebelum verifikasi HMAC)** |
| POST | `/api/v1/instances/spawn`, `/extend`, `/kill`, `/patch/verify` | Header `x-kancil-signature` + `x-kancil-timestamp` (HMAC-SHA256) |
| GET | `/api/v1/instances/{id}/status`, `/api/v1/challenges/{id}/analysis-files` | Header `x-kancil-signature` + `x-kancil-timestamp` (HMAC-SHA256) |

### 2.2 Ringkasan Komponen Proyek
- **Controllers (7)**: `PageController`, `ApiController`, `AdminDashboardController`, `AdminUserController`, `AdminChallengeController`, `SocCaseController`, `PartnerManagementController`.
- **Models (4)**: `User`, `AdminAudit`, `SocCase`, `TechnologyPartner`. (Mayoritas tabel diakses lewat `DB::table()` / `DB::select()`.)
- **Services (25+)**: `AuthService`, `ChallengeScoringService`, `ChallengeDescriptorService`, `OrchestratorClient`, `CryptoService`, `ClassService`, `LecturerReportingService`, `AppealService`, `AutoBanService`, `RateLimitService`, `TrustProxyService`, `SecurityLogService`, `SocMetricsService`, `AdminAuditService`, `AdminMfaService`, `LandingPartnerService`, `ThreatIntelligenceService`, `Learning/ChallengeYamlValidator`, serta modul `Ai/` (`AiGatewayService`, `ContextBuilder`, `AiQuotaService`, `Guardrails/{DualUsePolicyFilter,TopicClassifier,OutputSanitizer}`, `Providers/{GeminiAiProvider,MockAiProvider,FallbackAiProvider}`).
- **Migrations (10 SQL manual di `apps/web/migrations/0001`–`0010`)**: `0001` skema awal, `0002` tantangan & bilik, `0003` AI, `0004` analisis kode & patch, `0005` SOC/banding/leaderboard, `0006` keamanan & audit, `0007` fondasi admin (`admin_audit`, `admin_mfa_devices`, `soc_cases`), `0008` mitra teknologi (`technology_partners`, `site_settings`), `0009` registrasi publik & profil, `0010` `tasks`, `hints`, `task_progress`, `hint_openings` + kolom kurikulum di `challenges`.
- **Views**: 28 berkas Blade (`landing`, `belajar`, `tantangan-index`, `tantangan-show`, `ruang-tanya`, `profil`, `dosen`, `soc`, `aturan-main`, `banding`, `bilik`, `placement-quiz`, `masuk`, `daftar`, `mfa`, `dosen-masuk`, `admin/*`, `partials/*`, `layouts/base`).
- **Job / Queue**: Tidak ada kelas `App\Jobs\*` maupun worker queue aktif (`config/queue.php` default `database`, tetapi tidak digunakan oleh fitur apa pun; seluruh panggilan AI dan orchestrator sinkron).
- **Konfigurasi Penting**: `config/admin.php`, `config/session.php`, `config/database.php`, `config/logging.php`, `infra/caddy/Caddyfile`, `infra/firewall/setup-firewall.sh`, `docker-compose.yml`, `scripts/backup-db.sh`, `scripts/restore-db.sh`.

### 2.3 Kesenjangan Dokumen vs Kode

#### Ada di Dokumen, TIDAK Ada di Kode
| Item di Dokumen | Rujukan Dokumen | Status di Kode |
|---|---|---|
| Dokumen rujukan `docs/KONSEP-PEMBELAJARAN.md` dan `docs/ADMIN.md` | Prompt audit & rujukan rancangan | Tidak ada di folder `docs/`. |
| Alur 5 tahap (*Pahami/Kartu Serangan → Briefing → Lab → Perbaiki → Jelaskan*) & layar Lab 3 zona (Misi/Bilik/Bantuan) | `docs/KEPUTUSAN.md` #4, #7; `docs/revisi-ui-ux.md` | Tidak ada; hanya `tantangan-show.blade.php` tata letak 2 panel lama dengan >6 blok bertumpuk. |
| Kotak Serang (T3) sebagai kontainer terpisah untuk eksploitasi | `docs/KEPUTUSAN.md` #11, #12 | Tidak ada di orchestrator maupun UI (`has_attack_box` hanya kolom DB yang selalu diset `0`). |
| AI Peran 3 (Evaluator), Peran 4 (Asisten Dosen), Peran 5 (Penyesuai Belajar Elo/BKT), Peran 6 (Pengawas Keamanan) | `docs/05-peran-ai.md` bag. 3–6 | Belum diimplementasikan; hanya Peran 1 (Mentor) dan Peran 2 (Penyusun) yang ada. |
| Tabel `learning_events` dan `ai_queries` untuk telemetri riset & audit panggilan AI | `AGENTS.md`; `docs/05-peran-ai.md` bag. 7; `.agents/rules/ai.md:14` | Tidak ada di 10 migrasi SQL maupun di kode PHP. |
| Subdomain terpisah `admin.kancil.local` dengan penegakan host & IP allowlist penuh | `docs/Perancangan.md` bag. 11; `docs/alur-sistem-kancil.md` | `EnsureAdminSubdomain` menjadi stub kosong (`return $next($request)`), domain tunggal digunakan tanpa cek IP di `/admin/*`. |
| Pemisahan node/otoritas flag (platform tidak memegang `FLAG_HMAC_SECRET`) | `docs/Perancangan.md` bag. 4; `AGENTS.md` #4 | Platform memegang `FLAG_HMAC_SECRET` di `CryptoService.php:242` dan mencetak flag langsung. |
| Sandbox berisolasi (tanpa jaringan, container/gVisor) untuk runner verifikasi patch | `AGENTS.md` #9; `docs/Perancangan.md` bag. 4 | `patch-runner.ts` menjalankan `php` langsung di host orchestrator. |
| Header `Content-Security-Policy` & `Strict-Transport-Security` | `docs/catatan-keamanan.md:77` | Tidak ada di `infra/caddy/Caddyfile` maupun middleware Laravel. |
| 8–12 tantangan MVP | `docs/Perancangan.md:75` | Baru ada 6 folder tantangan (`00, 01, 02, 03, 04, 07`) + 1 berkas YAML terpisah di `database/challenges/`. |

#### Ada di Kode, TIDAK Ada di Dokumen
| Item di Kode | Lokasi | Keterangan |
|---|---|---|
| Registrasi publik tanpa token kelas (termasuk pilihan profesi Siswa/Umum & kata sandi) | `ApiController::publicRegister`, `migrations/0009`, `auth-modal.blade.php` | Dokumen (`Perancangan.md` & `alur-sistem-kancil.md`) menetapkan masuk lewat Google OAuth kampus + token kelas. |
| CMS Mitra Teknologi (`technology_partners`, `/admin/tampilan/mitra`) & widget Live Threat Intelligence | `PartnerManagementController`, `LandingPartnerService`, `ThreatIntelligenceService` | Tidak tercantum di dokumen perancangan; bahkan `revisi-ui-ux.md` melarang logo instansi eksternal (BSSN/CSIRT). |
| Fitur hapus massal pengguna (`POST /admin/pengguna/purge-dummy`) dengan email pribadi hardcoded | `AdminUserController.php:465-486` | Tidak tercantum di spesifikasi manajemen pengguna admin. |
| Kartu Identitas Siber Reflektif 3D (`reflective-card.blade.php`) | `partials/reflective-card.blade.php`, `public/css/reflective-card.css` | Tidak ada di dokumen UX dan melanggar aturan anti-slop (`backdrop-filter`/efek visual berat). |
| Kode peninggalan Next.js/React (`apps/web/src/`, `components/ui/`, `resources/js/components/`) | Root & `apps/web/` | Tidak dipakai oleh runtime Laravel Blade. |

---

## 3. Tabel Temuan Audit

| ID | Keparahan | Area (A-I) | Judul | Lokasi (file:baris) | Bukti | Dampak | Saran singkat |
|---|---|---|---|---|---|---|---|
| AG-001 | Kritis | C | Eksekusi patch mahasiswa langsung di host orchestrator tanpa sandbox (Host RCE) | `services/orchestrator/src/patch-runner.ts:524-536` | `execFileAsync(this.phpBinary, [..., harnessPath], { env: { ...process.env } })` mengeksekusi kode PHP hasil patch mahasiswa langsung di host orchestrator dengan seluruh variabel lingkungan host. | Penyerang (mahasiswa) dapat mengirim patch PHP berisi `system()`/`getenv()` untuk membaca `FLAG_HMAC_SECRET`, `ORCHESTRATOR_API_SECRET`, DB, dan mengambil alih host/Docker socket. | Jalankan harness patch di kontainer sementara terisolasi (`--network=none`, `--runtime=runsc`, `--read-only`, `--cap-drop=ALL`) tanpa meneruskan `process.env`. |
| AG-002 | Kritis | C | Flag dinamis asli dikirim ke respons API dan dicetak polos di peramban peserta | `apps/web/app/Services/ChallengeScoringService.php:241-243`, `apps/web/resources/views/tantangan-show.blade.php:403-416` | `getChallengeDetailForUser` menyertakan `'stubSimulatedFlag' => $this->crypto->generateDynamicFlag(...)` dan view mencetaknya pada `<code id="instance-stub-flag">` beserta tombol "Salin ke Kolom Flag". | Setiap peserta dapat menyalin flag tanpa menyentuh bilik atau melakukan eksploitasi; seluruh evaluasi CTF gugur total. | Hapus `stubSimulatedFlag` dari API, view, dan JS; flag hanya boleh ada di dalam kontainer bilik terisolasi. |
| AG-003 | Kritis | C | Endpoint telemetri anomali orchestrator tanpa autentikasi | `services/orchestrator/src/server.ts:91-118`, `services/orchestrator/src/telemetry.ts:24-42` | Handler `POST /api/v1/telemetry/anomalies` dieksekusi sebelum pemeriksaan tanda tangan HMAC `x-kancil-signature` di baris 116; severity `critical` langsung memanggil `killInstance`. | Siapa pun di jaringan yang bisa mencapai port orchestrator dapat memalsukan sinyal Falco dan mematikan bilik milik seluruh mahasiswa (DoS). | Wajibkan autentikasi tanda tangan HMAC khusus agen telemetri atau mTLS, dan batasi jaringan hanya dari daemon Falco/Tetragon. |
| AG-004 | Kritis | B | Rahasia kriptografi & kunci cadangan tertulis langsung (hardcoded) serta berkas backup ikut terkomit ke Git | `apps/web/app/Services/CryptoService.php:47-67,241-244`, `services/orchestrator/src/auth.ts:3-12`, `services/orchestrator/src/orchestrator.ts:65-67`, `apps/web/app/Services/OrchestratorClient.php:37-40`, `scripts/backup-db.sh:21`, `scripts/restore-db.sh:18`, `apps/web/database/seeders/DatabaseSeeder.php:16`, `backups/database/kancil_20261101_092848Z.sql.enc` | Nilai fallback seperti `[DISENSOR]` tertulis langsung untuk `IP_HASH_SECRET`, `RESEARCH_PSEUDONYM_SECRET`, `MFA_ENCRYPTION_KEY`, `FLAG_HMAC_SECRET`, `ORCHESTRATOR_API_SECRET`, `LAB_PROXY_HMAC_SECRET`, `BACKUP_ENCRYPTION_KEY`, dan rahasia TOTP seeder; berkas `.sql.enc` tercatat di `git ls-files`. | Jika variabel env terlewat saat deploy, seluruh tanda tangan HMAC, enkripsi MFA, dan flag dapat dipalsukan; berkas backup di repo dapat didekripsi memakai kunci fallback `[DISENSOR]`. | Hapus seluruh fallback rahasia (fail-closed jika env kosong), hapus berkas backup dari repo/riwayat Git, tambahkan `backups/` ke `.gitignore`, dan rotasi semua kunci. |
| AG-005 | Kritis | C | Kunci jawaban analisis kode (`vulnerableLines`) dibocorkan lewat API sebelum flag terpecahkan | `apps/web/app/Services/ChallengeScoringService.php:289-296`, `apps/web/app/Services/OrchestratorClient.php:180-185`, `services/orchestrator/src/patch-runner.ts:86-92` | `getAnalysisFiles()` mengembalikan array `vulnerableLines` pada objek berkas, dan `getChallengeDetailForUser()` memanggilnya tanpa memeriksa `$hasFlagSolved`. | Mahasiswa cukup membuka respons JSON `/api/challenges/{id}` di DevTools untuk melihat baris rentan pasti serta seluruh kode sumber target sebelum mengeksploitasi bilik. | Hapus `vulnerableLines` dari respons API publik/peserta dan blokir akses berkas sumber sebelum flag terpecahkan. |
| AG-006 | Kritis | B | Pengecualian CSRF global pada seluruh rute mutasi `api/*` yang memakai autentikasi cookie | `apps/web/bootstrap/app.php:28-30`, `apps/web/routes/web.php:36-81`, `apps/web/resources/views/partials/app-shell.blade.php:83` | `validateCsrfTokens(except: ['api/*'])` mematikan proteksi CSRF pada ~25 endpoint mutasi berbasis cookie (`profile/update`, `classes`, `appeals/{id}/review`, `submit-flag`, `logout`, dll.). | Situs jahat (terutama pada subdomain atau konteks lintas-asal tertentu) dapat memicu pengiriman form/fetch untuk mengubah profil, menyetujui banding, atau memanipulasi kelas korban. | Hapus pengecualian `api/*`, kirim header `X-CSRF-TOKEN` pada seluruh `fetch()`, dan tambahkan `@csrf` pada form `logout`. |
| AG-007 | Tinggi | C | Platform memegang `FLAG_HMAC_SECRET` dan fallback lokal orchestrator aktif tanpa cek `APP_ENV` | `apps/web/app/Services/CryptoService.php:232-249`, `apps/web/app/Services/OrchestratorClient.php:97-133` | `CryptoService::generateDynamicFlag()` ada di platform Laravel; `OrchestratorClient` menangkap `ConnectionException` lalu memanggil `handleLocalDevFallback()` tanpa mengecek `app()->environment('local', 'testing')`. | Melanggar pemisahan node platform-lab (`AGENTS.md` #4); jika orchestrator down di produksi, platform diam-diam memalsukan bilik dan meloloskan verifikasi patch secara tiruan. | Pindahkan pembuatan flag sepenuhnya ke orchestrator (platform hanya menerima hash) dan larang fallback tiruan di luar lingkungan `local`/`testing`. |
| AG-008 | Tinggi | B | Bypass verifikasi kata sandi saat input kosong di `devCallback` dan login modal rusak di produksi | `apps/web/app/Http/Controllers/ApiController.php:468-483`, `apps/web/resources/views/partials/auth-modal.blade.php:80,280` | Kondisi `if ($userRow !== null && ! empty($userRow->password_hash) && $password !== '')` melewati `password_verify` jika `password` dikosongkan; selain itu form login modal mengirim ke `/api/auth/dev-callback` yang diblokir di produksi. | Di lingkungan lokal/staging, siapa pun bisa login ke akun mana saja cukup dengan mengirim `password=""`; di produksi, pengguna terdaftar publik tidak bisa login sama sekali. | Buat endpoint login kata sandi produksi terpisah yang wajib memeriksa `password_verify` + rate limit, dan batasi `devCallback` ketat untuk fixture pengujian. |
| AG-009 | Tinggi | B | Pengajuan banding (`/api/appeals`) tanpa autentikasi dan tanpa rate limit | `apps/web/app/Http/Controllers/ApiController.php:1191-1212`, `apps/web/app/Services/AppealService.php` | Saat sesi kosong, `submitAppeal` menerima parameter `email` mentah dari body, mencari user di DB, dan mengembalikan kode status berbeda (`401` vs `400`). Tidak ada `RateLimitService` pada endpoint ini. | Penyerang anonim dapat melakukan enumerasi alamat email terdaftar/ditangguhkan dan membanjiri antrean banding SOC/dosen atas nama mahasiswa lain. | Wajibkan sesi atau token banding bertanda-tangan sekali pakai yang dikirim ke akun ditangguhkan, terapkan rate limit, dan samakan pesan galat. |
| AG-010 | Tinggi | B | Kebocoran PII papan peringkat kelas tanpa autentikasi atau cek keanggotaan | `apps/web/app/Http/Controllers/ApiController.php:1174-1186`, `apps/web/app/Services/LecturerReportingService.php:471-529` | `classLeaderboardData()` mengizinkan `$ctx === null` (`actorRole = 'mahasiswa'`) dan `getClassLeaderboard()` tidak memverifikasi apakah pemanggil anggota kelas `$classId`. | Tamu tanpa login atau mahasiswa kelas lain dapat menebak/mengambil UUID kelas dan memanen daftar nama lengkap, `userId`, skor, dan lencana mahasiswa. | Wajibkan sesi terotentikasi dan verifikasi bahwa pemanggil adalah anggota kelas tersebut, dosen pemilik kelas, atau admin. |
| AG-011 | Tinggi | B | Tidak ada batas laju (rate limit) pada verifikasi MFA lama dan TOTP alih mode darurat | `apps/web/app/Http/Controllers/ApiController.php:565-601`, `apps/web/app/Http/Controllers/AdminDashboardController.php:433-450` | `POST /api/auth/mfa` dan `POST /admin/mode/switch` tidak memanggil `RateLimiter` atau `RateLimitService` (berbeda dengan `/admin/mfa`); `modeSwitch` juga hanya membaca kolom `users.mfa_secret_encrypted` dan mengabaikan `AdminMfaService`. | Kode TOTP 6 digit rentan brute-force paralel dalam jendela 30–90 detik; selain itu mode darurat gagal memverifikasi jika perangkat MFA admin memakai tabel `admin_mfa_devices`. | Pasang rate limit ketat (mis. 5 percobaan/menit per sesi+IP) pada kedua endpoint, hapus endpoint MFA lama `/api/auth/mfa`, dan gunakan `AdminMfaService` di `modeSwitch`. |
| AG-012 | Tinggi | B | Rute ganda `/soc` tanpa 404 cloaking, `EnsureAdminSubdomain` kosong, dan IP allowlist tidak dipasang di `/admin/*` | `apps/web/routes/web.php:28`, `apps/web/app/Http/Controllers/PageController.php:445-460`, `apps/web/app/Http/Middleware/EnsureAdminSubdomain.php:17-20`, `apps/web/app/Services/TrustProxyService.php:85` | `/soc` mengalihkan non-admin dengan HTTP 302 (mengungkap eksistensi rute) dan melewati 5 middleware admin; `EnsureAdminSubdomain` hanya berisi `return $next($request)`; default `ADMIN_IP_ALLOWLIST` mengizinkan seluruh RFC1918 (`10.0.0.0/8,172.16.0.0/12,192.168.0.0/16`) dan tidak dicek di `/admin/*`. | Melanggar spesifikasi gerbang admin tunggal dengan 404 cloaking dan pembatasan host/IP; memperluas permukaan serangan admin. | Hapus `/soc` lama (atau konsolidasikan penuh ke `/admin/soc`), tegakkan host/IP allowlist berbasis env ketat tanpa default RFC1918 luas. |
| AG-013 | Tinggi | A | Tantangan buatan Admin/AI tidak bisa dibuka mahasiswa (perpecahan DB vs YAML disk) | `apps/web/app/Http/Controllers/AdminChallengeController.php:230-264`, `apps/web/app/Services/ChallengeScoringService.php:171`, `apps/web/app/Services/Ai/ContextBuilder.php` | `AdminChallengeController::store()` menyimpan tantangan ke tabel MySQL `challenges`/`tasks`/`hints` tanpa membuat berkas `challenges/{id}/challenge.yaml`, sedangkan `ChallengeScoringService::getChallengeDetailForUser()` membaca mutlak dari disk via `ChallengeDescriptorService`. | Setiap tantangan baru yang dibuat melalui Generator AI Admin menghasilkan galat 404 saat diakses mahasiswa di `/tantangan/{id}` dan gagal saat spawn bilik. | Satukan sumber kebenaran tantangan (tulis deskriptor tervalidasi ke disk + sinkron DB, atau buat pembacaan tantangan mendukung sumber DB secara utuh). |
| AG-014 | Tinggi | E | Kesenjangan besar arsitektur AI: 4 peran belum ada, tabel `learning_events`/`ai_queries` hilang, dan sanitizer tidak deteksi flag ter-encode | `apps/web/app/Services/Ai/AiGatewayService.php:166-450`, `apps/web/app/Services/Ai/Guardrails/OutputSanitizer.php:21-41`, `apps/web/migrations/` | Hanya Peran 1 (Mentor) dan Peran 2 (Penyusun) yang ada; tidak ditemukan Peran 3 (Evaluator), 4 (Asisten Dosen), 5 (Penyesuai Belajar), 6 (Pengawas); tidak ada tabel `learning_events` maupun `ai_queries`; `OutputSanitizer` hanya memeriksa regex polos `/KANCIL\{...}/i` tanpa cek base64/hex atau jawaban tugas aktif. | Melanggar aturan inti `AGENTS.md`, `.agents/rules/ai.md`, dan `docs/05-peran-ai.md`; model AI bisa membocorkan flag/jawaban dalam format base64/hex tanpa terdeteksi dan data penelitian tidak terekam. | Tambahkan tabel `learning_events` dan `ai_queries`, perluas `OutputSanitizer` untuk varian base64/hex serta jawaban tugas aktif, dan implementasikan sisa peran AI sesuai fase. |
| AG-015 | Tinggi | E | Kunci API Gemini dikirim melalui query string URL (`?key=...`) | `apps/web/app/Services/Ai/Providers/GeminiAiProvider.php:83-89` | `$url = "https://generativelanguage.googleapis.com/...:generateContent?key={$this->apiKey}";` menaruh kredensial rahasia langsung pada URL permintaan HTTP. | Kunci API berisiko tercatat di log proxy keluar, log galat HTTP client, atau telemetri jaringan. | Kirim kunci API melalui header `x-goog-api-key` dan pastikan pesan pengecualian tidak memuat URL penuh. |
| AG-016 | Tinggi | B | Header keamanan HTTP hilang di Laravel dan Caddyfile tidak mengatur CSP maupun HSTS | `infra/caddy/Caddyfile:1-15`, `apps/web/bootstrap/app.php:15-40` | Tidak ada middleware security headers di Laravel; `Caddyfile` hanya menyetel `nosniff`, `DENY`, `Referrer-Policy`, tanpa `Content-Security-Policy` dan `Strict-Transport-Security`, serta `auto_https off` dan reverse proxy mengarah ke port 3000 (`host.docker.internal:3000`). | Kontradiksi dengan klaim `docs/catatan-keamanan.md:77`; saat dijalankan di balik server PHP/Nginx tanpa Caddy atau dengan Caddy saat ini, aplikasi tidak memiliki perlindungan CSP terhadap XSS maupun HSTS terhadap downgrade. | Tambahkan middleware Laravel untuk CSP (berbasis nonce), `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, dan HSTS di produksi, serta perbarui `Caddyfile`. |
| AG-017 | Tinggi | B | Panel admin memuat skrip eksternal dari CDN publik tanpa Subresource Integrity (SRI) | `apps/web/resources/views/admin/challenges/create.blade.php:4`, `apps/web/resources/views/admin/soc/index.blade.php:6-7`, `apps/web/resources/views/admin/users/index.blade.php:6` (serta `admin/challenges/index`, `admin/partners/index`, `admin/soc/cases`, `admin/soc/case-show`) | 7 halaman admin menyertakan `<script src="https://cdn.tailwindcss.com"></script>` dan/atau `https://cdn.jsdelivr.net/npm/chart.js` tanpa atribut `integrity` dan `crossorigin`. | Kompromi CDN pihak ketiga berakibat eksekusi JS arbitrer di dalam sesi admin berhak tinggi; melanggar kebijakan self-host/offline `.agents/rules/desain.md:30`. | Bundel CSS/JS secara lokal (self-hosted via Vite/public) dan hapus seluruh tag `<script>` CDN eksternal. |
| AG-018 | Tinggi | H | Alur belajar 5 tahap dan tata letak lab 3 zona belum diimplementasikan | `apps/web/resources/views/tantangan-show.blade.php:1-1200`, `apps/web/routes/web.php:25-26` | Hanya tersedia satu halaman raksasa `tantangan-show.blade.php` (1.200+ baris) bertata letak 2 panel yang menumpuk narasi, status bilik, flag, 3 petunjuk, analisis kode, dan chat sekaligus. Tidak ada layar Kartu Serangan, Briefing, Lab 3 zona (Misi/Bilik/Bantuan), maupun Jelaskan. | Menyimpang jauh dari keputusan arsitektur UX inti (`docs/KEPUTUSAN.md` #4, #7, `docs/revisi-ui-ux.md`) yang mensyaratkan prinsip "satu layar, satu tugas, maks 3 blok konten". | Pecah pengalaman tantangan menjadi 5 layar terpisah sesuai `KEPUTUSAN.md` #4 dengan antarmuka lab 3 zona (Misi/Bilik/Bantuan). |
| AG-019 | Sedang | F | Bug akses properti objek pada array menyebabkan `actor_id` audit tantangan selalu tercatat `'system'` | `apps/web/app/Http/Controllers/AdminChallengeController.php:293-296,337-340` | `$adminUser = $request->attributes->get('admin_user')` bertipe array (diset oleh `EnsureAdminOwner`), tetapi diakses sebagai `$adminUser->id` dan `$adminUser->email`, sehingga selalu fallback ke `'system'`. | Jejak audit untuk pembuatan dan penghapusan tantangan kehilangan identitas aktor asli yang sah. | Ubah akses menjadi `$adminUser['id']` dan `$adminUser['email']` konsisten dengan controller admin lainnya. |
| AG-020 | Sedang | F | Pencatatan audit ganda (middleware + controller) dan duplikasi dua tabel audit berbeda | `apps/web/app/Http/Middleware/AdminAuditMiddleware.php:20-58`, `apps/web/app/Services/SecurityLogService.php:105-145`, `apps/web/migrations/0001_initial_schema.sql`, `0007_phase8_admin_foundation.sql` | Setiap mutasi POST di `/admin/*` dicatat oleh `AdminAuditMiddleware` DAN juga dicatat manual di controller ke `admin_audit`; sementara aksi MFA lama dan banding dicatat ke `admin_audit_logs` (tanpa rantai hash). | Inflasi entri log ganda menyulitkan investigasi forensik, sedangkan aksi sensitif di `admin_audit_logs` tidak terlindungi rantai hash SHA-256. | Konsolidasikan seluruh audit ke `admin_audit` berantai-hash dan hindari pencatatan ganda dengan menandai aksi yang sudah diaudit secara rinci di controller. |
| AG-021 | Sedang | B | Fitur `purgeDummy` menyertakan email pribadi hardcoded dan menghapus semua pengguna non-admin | `apps/web/app/Http/Controllers/AdminUserController.php:465-486` | Query `whereNotIn('email', [$ownerEmail, 'irfaniswandibks17@gmail.com'])->where('role', '!=', 'admin')` tidak memfilter pola email dummy sama sekali. | Mengklik tombol "Bersihkan Akun Dummy" di lingkungan produksi/kelas akan menghapus seluruh akun mahasiswa dan dosen sungguhan secara permanen. | Hapus email pribadi hardcoded dan batasi penghapusan hanya pada akun bertanda eksplisit `is_dummy` atau domain contoh (`@example.test`), dengan konfirmasi TOTP. |
| AG-022 | Sedang | B | Admin dapat membuat/mempromosikan pengguna lain menjadi `role=admin` + atribut sensitif di `$fillable` | `apps/web/app/Http/Controllers/AdminUserController.php:87,295`, `apps/web/app/Models/User.php:34-47` | Validasi `in:mahasiswa,dosen,asisten,admin` mengizinkan pembuatan admin kedua meskipun sistem berprinsip Single Owner Admin; model `User` memasukkan `id`, `role`, `status`, `password_hash` ke `$fillable`. | Melanggar kebijakan pemilik tunggal (`KEPUTUSAN.md` #18) dan meningkatkan risiko privilege escalation apabila `User::create($request->all())` dipakai di masa depan. | Hapus `admin` dari opsi peran CRUD user, dan pindahkan `role`, `status`, `password_hash` ke `$guarded`. |
| AG-023 | Sedang | B | Default cookie `Secure=false` dan unggahan gambar mitra memakai ekstensi dari klien langsung ke `public/` | `apps/web/app/Services/AuthService.php:103`, `services/orchestrator/src/proxy.ts:107`, `apps/web/app/Http/Controllers/PartnerManagementController.php:99-101` | `COOKIE_SECURE` default `false`, `proxy.ts` tidak memberi flag `Secure`, dan `PartnerManagementController` menyimpan berkas langsung ke `public_path('images/partners')` memakai `$file->getClientOriginalExtension()`. | Cookie sesi dapat terkirim lewat HTTP tidak terenkripsi jika env lupa diset; nama ekstensi dari klien pada folder webroot berisiko jika validasi MIME berubah. | Set `COOKIE_SECURE` default `true` di luar `local`, gunakan `$file->extension()` berbasis deteksi MIME, dan simpan via Laravel Storage disk. |
| AG-024 | Sedang | B | DOM XSS lewat nama berkas lampiran di `prompt-bar.js` dan paparan pesan galat mentah `$e->getMessage()` | `apps/web/public/js/prompt-bar.js:700-712`, `apps/web/app/Http/Controllers/AdminChallengeController.php:161`, `apps/web/app/Http/Controllers/ApiController.php:417` | `renderChips()` menyisipkan `${file}` mentah ke `chip.innerHTML`; dua controller mengembalikan `$e->getMessage()` langsung ke klien pada blok `catch (\Throwable)`. | Nama berkas yang mengandung tag HTML/JS memicu eksekusi skrip di DOM; pesan galat mentah dapat membocorkan path berkas, query SQL, atau endpoint internal. | Gunakan `textContent` / DOM builder di `prompt-bar.js` dan ganti pesan galat mentah dengan pesan generik Bahasa Indonesia + `correlationId`. |
| AG-025 | Sedang | D | Pemisahan progres vs skor per tugas belum terhubung, Jalur 1 memberi poin penuh `A` tanpa verifikasi patch, dan poin `Ahli` tidak konsisten | `apps/web/app/Services/ChallengeScoringService.php:58-75,900-1038`, `apps/web/Services/ChallengeDescriptorService.php:54`, `services/orchestrator/src/patch-runner.ts:638` | Rumus `S = P * (1 - d_hint) + A` sudah ada dan pengurangan `L1..L3` dapat dikonfigurasi lewat env, tetapi tabel `task_progress`/`hint_openings` (migrasi 0010) belum dipakai; Jalur 1 otomatis memberi `A = 50% * P` untuk teks >=20 karakter; poin `Ahli` 400 di Laravel vs 500 di `patch-runner.ts`. | Skor analisis kode dapat diperoleh dengan teks asal-asalan tanpa verifikasi patch (menyimpang dari `Perancangan.md:216` & `revisi-ui-ux.md:442`), dan ketidaksinkronan poin dasar `Ahli`. | Hubungkan penilaian ke `task_progress`/`hint_openings` per tugas, bedakan bobot Jalur 1 vs Jalur 2, dan samakan tabel poin dasar dari satu sumber konfigurasi. |
| AG-026 | Sedang | A | Dua skema YAML tantangan tidak seragam, katalog MVP baru 6 tantangan, dan 2 dokumen rujukan hilang | `challenges/*/challenge.yaml`, `apps/web/database/challenges/01-sqli-auth-bypass.yaml`, `docs/` | `challenges/*/challenge.yaml` memakai kunci Inggris (3 hint tingkat tantangan) sementara `database/challenges/01-sqli-auth-bypass.yaml` memakai kunci Indonesia (per tugas); hanya 6 tantangan di `challenges/` (target 8–12); `docs/KONSEP-PEMBELAJARAN.md` dan `docs/ADMIN.md` tidak ada. | Menyebabkan kebingungan pemeliharaan skema validator (`ChallengeDescriptorService` vs `ChallengeYamlValidator`) dan kekurangan materi kurikulum MVP. | Tetapkan satu skema YAML kanonik, selesaikan minimal 8 tantangan MVP, dan lengkapi dokumen rujukan yang hilang. |
| AG-027 | Sedang | G | Kueri N+1 pada laporan integritas dosen dan pemindaian seluruh `lab_instances` saat cek plagiarisme flag | `apps/web/app/Services/LecturerReportingService.php:296-303`, `apps/web/app/Services/ChallengeScoringService.php:810-818` | `getIntegrityReviewSignals()` mengeksekusi query `lab_instances` di dalam loop `foreach ($scores)`; `submitFlag()` menarik seluruh baris `lab_instances` pengguna lain lalu melakukan loop `hash_equals` di PHP meski indeks `idx_lab_instances_flag_hash` tersedia. | Penurunan kinerja drastis (O(N) query/baris) saat kelas besar atau banyak pengiriman flag berlangsung serentak. | Gunakan eager/batch query (`whereIn`) di `LecturerReportingService` dan filter langsung `->where('flag_hash', $submittedHash)` di SQL pada `submitFlag()`. |
| AG-028 | Sedang | G | Indeks basis data tidak ada pada kolom yang sering difilter dan `LOWER(email)` mematikan indeks | `apps/web/migrations/0001_initial_schema.sql`, `0002_phase2_challenges_and_lab.sql`, `0003_phase4_ai_pemandu.sql`, `apps/web/app/Services/AuthService.php:329` | Kolom `sessions.expires_at`, `lab_instances.expires_at`, `lab_instances.state`, `users.status`, `security_events.created_at`, `security_events.severity`, `ai_messages.created_at` tidak memiliki indeks; `AuthService.php:329` memakai `WHERE LOWER(email) = ?`. | Memicu *full table scan* pada setiap validasi sesi, pembersihan sesi, dashboard SOC, dan autentikasi pengguna. | Tambahkan migrasi indeks untuk kolom-kolom tersebut dan simpan/kueri email dalam huruf kecil tanpa membungkus kolom dengan `LOWER()`. |
| AG-029 | Sedang | H | Pelanggaran panduan visual & anti-slop: klaim `100%`, logo BSSN/CSIRT, bingkai 3 titik macOS, gradien & `backdrop-filter`, serta palet CSS berbeda | `apps/web/resources/views/landing.blade.php:140-142,321,376-405`, `apps/web/app/Services/LandingPartnerService.php:194-205`, `apps/web/public/css/globals.css:1-250`, `apps/web/public/css/reflective-card.css` | Landing masih menampilkan klaim `100%` (baris 382), `CSIRT & BSSN RI` (baris 405), `10 Kategori OWASP` (baris 321 & 376), 3 titik warna ala macOS (baris 140–142), serta `backdrop-filter`/`linear-gradient`/`radial-gradient` dan warna latar `#020021` (bukan `#0B1020`). | Melanggar aturan tegas `.agents/rules/desain.md` dan `docs/revisi-ui-ux.md` yang melarang klaim tak terverifikasi, logo instansi, dan efek kaca/gradien generik. | Bersihkan klaim/logo instansi eksternal, hapus 3 titik macOS dan efek blur/gradien, serta selaraskan token warna dengan `#0B1020` dan `#0046D9`. |
| AG-030 | Sedang | I | `docker-compose.yml` tidak sinkron dengan arsitektur MySQL/LAMPP dan skrip backup mengekspos kredensial di CLI serta fallback diam-diam | `docker-compose.yml:1-50`, `scripts/backup-db.sh:34-53` | `docker-compose.yml` menyiapkan PostgreSQL + Redis, sedangkan aplikasi memakai MySQL/MariaDB dan rate-limit tabel SQL; `backup-db.sh` mengirim `-p${DB_PASS}` dan `-pass pass:${ENCRYPTION_KEY}` di baris perintah serta diam-diam menggabungkan file migrasi jika `mysqldump` gagal. | Operator bisa keliru menganggap backup berhasil padahal hanya berisi skema kosong; kredensial terlihat lewat `ps aux` saat backup berjalan. | Sinkronkan `docker-compose.yml` ke MariaDB/MySQL, kirim kredensial via `MYSQL_PWD` / `OPENSSL_PASS` env (`-pass env:...`), dan gagalkan skrip (exit 1) bila `mysqldump` gagal. |
| AG-031 | Sedang | I | Cakupan pengujian tidak menyentuh Playwright E2E, header keamanan/CSRF API, maupun isolasi Docker/gVisor nyata | `apps/web/tests/Feature/`, `services/orchestrator/tests/` | Terdapat 16 berkas PHPUnit (100+ metode uji) dan 7 berkas Vitest orchestrator, tetapi tidak ada suite Playwright aktif, tidak ada uji CSP/HSTS, uji orchestrator & AI memakai mock/fallback, dan tidak ada uji `php artisan` keamanan header/CSRF pada endpoint `/api/*`. | Celah kritis seperti RCE patch-runner, kebocoran `stubSimulatedFlag`, dan pengecualian CSRF `api/*` justru lolos tes karena tes menguji perilaku stub. | Tambahkan uji regresi negatif untuk kebocoran flag/`vulnerableLines`, CSRF API, isolasi kontainer patch-runner, dan skenario E2E Playwright. |
| AG-032 | Rendah | G | Controller/service terlalu gemuk dan pemanggilan service di dalam template Blade | `apps/web/app/Http/Controllers/ApiController.php` (1.395 baris), `ChallengeScoringService.php` (1.086 baris), `AuthService.php` (1.036 baris), `apps/web/resources/views/landing.blade.php:202-205` | Tiga berkas melebihi 1.000 baris dengan banyak tanggung jawab; `landing.blade.php` memanggil `app(LandingPartnerService::class)` langsung di blok `@php`. | Menurunkan keterbacaan, mempersulit pengujian unit terisolasi, dan mencampur lapisan presentasi dengan logika bisnis. | Pecah `ApiController` berdasarkan domain (`AuthApiController`, `ChallengeApiController`, `ClassApiController`, `AiApiController`) dan suntikkan data mitra dari `PageController`. |
| AG-033 | Rendah | G | Kode mati peninggalan Next.js/React, dependensi tidak terpakai, dan duplikasi rute `/hayo-admin` | `apps/web/src/`, `components/ui/`, `apps/web/resources/js/components/`, `apps/web/package.json`, `apps/web/routes/web.php:15` vs `routes/admin.php:16` | >2.600 baris berkas TS/TSX/JSX lama tidak dipakai runtime Blade; paket `arctic`, `mysql2`, `otpauth`, `@hugeicons/react`, `zod` di `apps/web/package.json` tidak terpakai; rute `admin.secret-login` didefinisikan dua kali. | Menambah ukuran repositori, beban audit dependensi, dan kebingungan saat pemeliharaan. | Arsipkan/hapus berkas Next.js/React yang tidak terpakai, bersihkan `apps/web/package.json`, dan sisakan satu definisi rute `/hayo-admin` di `routes/admin.php`. |
| AG-034 | Rendah | F | Verifikasi rantai audit memuat seluruh tabel ke memori sekaligus | `apps/web/app/Services/AdminAuditService.php:127` | `DB::table('admin_audit')->orderBy('id', 'asc')->get()` memuat semua baris audit sekaligus ke RAM PHP. | Berisiko kehabisan memori (`OutOfMemory`) seiring pertumbuhan catatan audit jangka panjang. | Gunakan `chunkById(500, ...)` atau `cursor()` agar penggunaan memori konstan O(1). |
| AG-035 | Rendah | H | Tautan sidebar admin mengarah ke `/soc` lama dan kontrol tab profil kurang semantik ARIA | `apps/web/resources/views/partials/app-shell.blade.php:2-8,29`, `apps/web/resources/views/profil.blade.php:34-84` | Sidebar untuk peran `admin` masih menautkan ke `/soc` alih-alih `/admin`; kontainer tab di `profil.blade.php` belum memiliki `role="tablist"`, `role="tab"`, `aria-selected`, maupun navigasi panah keyboard. | Pengalaman navigasi admin terbelah antara panel lama dan baru; pengguna pembaca layar kesulitan menavigasi tab profil. | Arahkan tautan admin ke `/admin` dan lengkapi atribut ARIA tablist/tabpanel + dukungan tombol panah pada `profil.blade.php`. |
| AG-036 | Rendah | G | Duplikasi entri di `.gitignore` dan ketidakrapian berkas konfigurasi | `.gitignore:40-44` | `.env.testing` dan `Format Rancangan Penelitian KSI*.docx` tertulis dua kali berturut-turut di bagian akhir `.gitignore`. | Kerapian konfigurasi repositori berkurang. | Hapus baris duplikat pada `.gitignore` dan tambahkan `backups/` ke dalamnya. |
| AG-037 | Rendah | E | `composeChallenge()` tidak menyaring keluaran lewat `OutputSanitizer` dan tidak mencatat pemakaian token | `apps/web/app/Services/Ai/AiGatewayService.php:393-460` | Peran 2 (Penyusun Tantangan) langsung mem-parsing JSON dari penyedia AI tanpa melewati `OutputSanitizer` dan tanpa memperbarui `ai_usage_daily`. | Biaya token pembuat tantangan tidak terpantau kuota/anggaran dan tidak ada lapisan saringan sekunder jika model mengembalikan pola sensitif. | Lewatkan keluaran Peran 2 pada `OutputSanitizer` (mode penyusun) dan catat pemakaian tokennya ke tabel log AI/kuota. |

---

## 4. Kutipan Kode Asli untuk Temuan Kritis dan Tinggi

#### AG-001 (`services/orchestrator/src/patch-runner.ts:523-536`)
```ts
      // Eksekusi PHP dengan timeout ketat 10 detik dan memori terbatas
      const { stdout } = await execFileAsync(
        this.phpBinary,
        ["-d", "memory_limit=128M", "-d", "max_execution_time=10", harnessPath],
        {
          cwd: params.sandboxDir,
          timeout: 10000,
          maxBuffer: 2 * 1024 * 1024,
          env: {
            ...process.env,
            KANCIL_CORRELATION_ID: params.correlationId,
          },
        },
      );
```

#### AG-002 (`apps/web/app/Services/ChallengeScoringService.php:235-244` & `tantangan-show.blade.php:403-416`)
```php
            $activeInstance = [
                'id' => $instanceId,
                'state' => (string) $activeInstanceRow->state,
                'fakeAddress' => (string) $activeInstanceRow->fake_address,
                'expiresAt' => $exp->toIso8601String(),
                'remainingMinutes' => $remainingMinutes,
                // Khusus stub orchestrator Fase 2: mengembalikan flag simulasi untuk pengujian kiriman flag
                'stubSimulatedFlag' => $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, $prefix),
            ];
```
```html
                  <code id="instance-stub-flag" class="font-mono text-sm" data-testid="instance-stub-flag">
                    {{ $challenge['activeInstance']['stubSimulatedFlag'] ?? '' }}
                  </code>
                  <button id="use-stub-flag-btn" type="button" class="btn-secondary btn-sm">
                    Salin ke Kolom Flag
                  </button>
```

#### AG-003 (`services/orchestrator/src/server.ts:91-120`)
```ts
    if (req.method === "POST" && pathname === "/api/v1/telemetry/anomalies") {
      const rawBody = await readBodyString(req);
      try {
        const parsed = JSON.parse(rawBody || "{}");
        const validated = RuntimeAnomalyEventSchema.safeParse(parsed);
        // ... validasi skema saja, TANPA cek autentikasi / signature ...
        const result = await telemetry.handleAnomalyEvent(validated.data);
        res.writeHead(200);
        res.end(JSON.stringify(result));
        return;
      } catch (err) { /* ... */ }
    }

    // 3. Verifikasi Tanda Tangan Antar-Layanan (Platform -> Orchestrator)
    const rawBody = await readBodyString(req);
```

#### AG-004 (`apps/web/app/Services/CryptoService.php:47-67`, `services/orchestrator/src/auth.ts:2-13`, `scripts/backup-db.sh:21`)
```php
        $secret = (string) env('IP_HASH_SECRET', '[DISENSOR]');
        // ... baris 55-58:
        $secret = (string) env('RESEARCH_PSEUDONYM_SECRET', '[DISENSOR]');
        // ... baris 64-67:
        $rawKey = (string) env('MFA_ENCRYPTION_KEY', '[DISENSOR]');
        // ... baris 241-244:
        $secret = (string) env('FLAG_HMAC_SECRET', '[DISENSOR]');
```
```ts
export function getOrchestratorApiSecret(): string {
  return process.env.ORCHESTRATOR_API_SECRET ?? "[DISENSOR]";
}
export function getLabProxySecret(): string {
  return process.env.LAB_PROXY_HMAC_SECRET ?? "[DISENSOR]";
}
```
```bash
ENCRYPTION_KEY="${BACKUP_ENCRYPTION_KEY:-[DISENSOR]}"
```

#### AG-005 (`apps/web/app/Services/ChallengeScoringService.php:289-296` & `OrchestratorClient.php:180-186`)
```php
        $hasCodeAnalysis = !empty($descriptor['codeAnalysis']);
        $analysisFiles = [];
        if ($hasCodeAnalysis) {
            $filesRes = $this->orchestratorClient->getAnalysisFiles($challengeId, null);
            if (!empty($filesRes['files']) && is_array($filesRes['files'])) {
                $analysisFiles = $filesRes['files'];
            }
        }
```
```php
                    $files[] = [
                        'path' => $p,
                        'language' => $f['language'] ?? 'php',
                        'content' => $content,
                        'vulnerableLines' => $f['vulnerableLines'] ?? [],
                    ];
```

#### AG-006 (`apps/web/bootstrap/app.php:20-31`)
```php
        $middleware->encryptCookies(except: [
            AuthService::SESSION_COOKIE_NAME,
            AuthService::PENDING_JOIN_COOKIE_NAME,
            AuthService::OAUTH_STATE_COOKIE_NAME,
            AuthService::OAUTH_VERIFIER_COOKIE_NAME,
        ]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);
```

#### AG-007 (`apps/web/app/Services/OrchestratorClient.php:97-105` & `120-128`)
```php
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // Jika orchestrator belum berjalan di latar belakang (misal saat migrasi/pengujian lokal tanpa daemon),
            // lakukan fallback terkontrol agar fungsionalitas platform tidak terputus total
            return $this->handleLocalDevFallback($method, $path, $body, $corrId);
        }
```
```php
        if (strtoupper($method) === 'POST' && $path === '/api/v1/instances/spawn') {
            $instanceId = (string) Str::uuid();
            // ...
            $rawFlag = $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, 'KANCIL');
```

#### AG-008 (`apps/web/app/Http/Controllers/ApiController.php:468-483`)
```php
        $password = (string) $request->input('password', '');
        $userRow = DB::table('users')->where('email', strtolower($email))->first();
        if ($userRow !== null && ! empty($userRow->password_hash) && $password !== '') {
            if (! password_verify($password, (string) $userRow->password_hash)) {
                $msg = 'Kata sandi salah. Silakan coba kembali.';
                if ($isFormSubmit) {
                    return redirect('/?masuk=1&error=' . rawurlencode($msg));
                }

                return response()->json([
                    'ok' => false,
                    'code' => 'INVALID_PASSWORD',
                    'message' => $msg,
                ], 401, ['x-correlation-id' => $correlationId]);
            }
        }
```

#### AG-009 (`apps/web/app/Http/Controllers/ApiController.php:1195-1212`)
```php
            $ctx = $this->auth->getSessionFromRequest($request);
            $userId = null;
            if ($ctx !== null) {
                $userId = (string) $ctx['user']['id'];
            } else {
                $email = trim((string) $request->input('email', ''));
                if ($email !== '') {
                    $u = \Illuminate\Support\Facades\DB::table('users')->where('email', $email)->first();
                    if ($u !== null) {
                        $userId = (string) $u->id;
                    }
                }
            }
            if ($userId === null) {
                throw new AppErrorException(401, 'UNAUTHENTICATED', 'Identitas pengguna untuk permohonan banding tidak ditemukan.');
            }
```

#### AG-010 (`apps/web/app/Http/Controllers/ApiController.php:1174-1186`)
```php
    public function classLeaderboardData(Request $request, string $classId): JsonResponse
    {
        $correlationId = $this->getCorrelationId($request);
        try {
            $ctx = $this->auth->getSessionFromRequest($request);
            $actorId = $ctx !== null ? (string) $ctx['user']['id'] : null;
            $actorRole = $ctx !== null ? (string) $ctx['user']['role'] : 'mahasiswa';
            $data = $this->reporting->getClassLeaderboard($classId, $actorId, $actorRole);

            return response()->json([
                'ok' => true,
                ...$data,
                'correlationId' => $correlationId,
            ], 200, ['x-correlation-id' => $correlationId]);
```

#### AG-011 (`apps/web/app/Http/Controllers/ApiController.php:577-590` & `AdminDashboardController.php:439-450`)
```php
            $verified = $this->auth->verifyAdminMfaForSession(
                $ctx,
                $request->all(),
                $correlationId,
                $ipHash
            );
            if (! $verified) {
                return response()->json(['ok' => false, 'code' => 'INVALID_TOTP'], 403);
            }
```
```php
            if (preg_match('/^\d{6}$/', $totpCode) !== 1) {
                return back()->with('error', 'Kode TOTP autentikasi ulang (6 angka) wajib dimasukkan.');
            }
            $rows = DB::select('SELECT mfa_secret_encrypted FROM users WHERE id = ?', [(string) $user['id']]);
            $base32Secret = $this->crypto->decryptMfaSecret($rows[0]->mfa_secret_encrypted ?? '');
            if (! $this->crypto->verifyTotpCode($base32Secret, $totpCode)) {
                return back()->with('error', 'Kode TOTP autentikasi ulang salah atau telah kedaluwarsa.');
            }
```

#### AG-012 (`apps/web/app/Http/Controllers/PageController.php:445-459` & `EnsureAdminSubdomain.php:17-20`)
```php
    public function soc(Request $request): View|RedirectResponse
    {
        $ctx = $this->auth->getSessionFromRequest($request);
        if ($ctx === null) {
            return redirect('/portal-admin/masuk');
        }
        if ($ctx['user']['role'] !== 'admin') {
            return redirect('/');
        }
```
```php
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
```

#### AG-013 (`apps/web/app/Http/Controllers/AdminChallengeController.php:230-245`)
```php
        DB::table('challenges')->insert([
            'id' => $challengeId,
            'version' => '1',
            'title' => $validated['title'],
            'summary' => $validated['summary'],
            'owasp_category' => $validated['owasp_category'],
            'skill_level' => $validated['skill_level'],
            'descriptor_path' => $descriptorPath,
            'descriptor_hash' => $descriptorHash,
            'status' => $validated['status'],
            'base_points' => $totalPoints > 0 ? $totalPoints : 100,
            'estimated_minutes' => (int) $validated['estimated_minutes'],
            // Tidak menulis berkas challenge.yaml ke folder challenges/, sedangkan ChallengeScoringService hanya baca dari disk
        ]);
```

#### AG-014 (`apps/web/app/Services/Ai/Guardrails/OutputSanitizer.php:21-35`)
```php
    public function sanitize(string $text, ?string $userId = null, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);

        // 1. Deteksi pola flag Kancil (tidak memeriksa base64/hex maupun jawaban tugas aktif)
        if (preg_match('/KANCIL\{[a-zA-Z0-9_\-]{8,64}\}/i', $text)) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'ai_output_leak_detected',
                'userId' => $userId,
                'source' => 'ai_gateway',
                'severity' => 'high',
                'metadata' => ['leak_type' => 'flag_pattern'],
            ]);
```

#### AG-015 (`apps/web/app/Services/Ai/Providers/GeminiAiProvider.php:83-90`)
```php
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->modelName}:generateContent?key={$this->apiKey}";

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->withHeaders([
                    'content-type' => 'application/json',
                ])
                ->post($url, $body);
```

#### AG-016 (`infra/caddy/Caddyfile:1-15`)
```caddyfile
{
	auto_https off
	admin off
}

:8080 {
	header {
		X-Content-Type-Options "nosniff"
		X-Frame-Options "DENY"
		Referrer-Policy "strict-origin-when-cross-origin"
		-Server
	}

	reverse_proxy host.docker.internal:3000
}
```

#### AG-017 (`apps/web/resources/views/admin/challenges/create.blade.php:1-12`)
```blade
@extends('admin.layouts.admin-shell')

@section('title', 'Buat Tantangan Baru & Generator AI - Panel Admin Kancil')

@push('styles')
<script src="https://cdn.tailwindcss.com"></script>
<style>
  .generator-box {
    background: linear-gradient(145deg, rgba(30, 41, 59, 0.7) 0%, rgba(15, 23, 42, 0.9) 100%);
    border: 1px solid rgba(244, 63, 94, 0.35);
    border-radius: 10px;
```

#### AG-018 (`apps/web/resources/views/tantangan-show.blade.php:20-39` — arsitektur satu layar lama tanpa 5 tahap/3 zona)
```blade
      <div id="topbar-instance-pill" class="instance-pill">
        <span id="topbar-status-dot" class="status-dot {{ $challenge['activeInstance'] ? 'status-dot-active' : '' }}"></span>
        <span id="topbar-status-text">
          @if ($challenge['activeInstance'])
            berjalan, sisa {{ $challenge['activeInstance']['remainingMinutes'] }} menit
          @else
            belum ada bilik aktif
          @endif
        </span>
      </div>
      @include('partials.theme-toggle')
      <a href="/tantangan" class="btn-secondary btn-sm">Kembali ke Katalog</a>
    </div>
  </header>
  {{-- Seluruh narasi, bilik, flag, petunjuk, analisis kode, dan chat ditumpuk pada satu berkas 1.200+ baris --}}
```

---

## 5. Hal yang Tidak Bisa Diperiksa dan Alasannya

1. **Nilai konfigurasi lingkungan aktual (`.env`, `.env.testing`, kredensial produksi/staging)** — *Tidak terverifikasi*: dilarang keras membaca `.env` atau berkas rahasia lain sesuai aturan audit. Hanya `.env.example`, `.gitignore`, dan kode sumber yang diperiksa.
2. **Hasil eksekusi pengujian otomatis (`php artisan test`, `vitest`, `playwright`)** — *Tidak terverifikasi*: aturan audit melarang menjalankan `php artisan test/migrate/db:seed/tinker`, `composer`, dan `npm`. Cakupan tes hanya dievaluasi secara statis dari berkas uji yang ada.
3. **Pengujian visual & perilaku aplikasi hidup (halaman publik, responsivitas nyata, kontras warna terukur di peramban, tangkapan layar langsung)** — *Tidak terverifikasi*: tidak ada URL aplikasi hidup yang diberikan oleh pengguna dan dilarang melakukan pemindaian port, login, atau pengiriman form. Evaluasi UI/aksesibilitas dilakukan secara statis terhadap Blade dan CSS.
4. **Isolasi runtime kontainer Docker/gVisor (`runsc`), aturan firewall host, dan proxy Caddy secara aktual** — *Tidak terverifikasi*: dilarang menjalankan perintah Docker/jaringan maupun mengubah sistem; evaluasi dilakukan secara statis pada `services/orchestrator/src/*`, `infra/firewall/setup-firewall.sh`, dan `infra/caddy/Caddyfile`.
5. **Isi skema dan data basis data MySQL/MariaDB yang sedang berjalan** — *Tidak terverifikasi*: dilarang menjalankan perintah DB/migrasi; skema diverifikasi dari 10 berkas SQL di `apps/web/migrations/` serta kueri di kode.
6. **Isi berkas cadangan terenkripsi `backups/database/kancil_20261101_092848Z.sql.enc`** — *Tidak terverifikasi*: tidak didekripsi karena aturan larangan membaca/membuka berkas rahasia atau data sensitif, tetapi keberadaannya dalam pelacakan Git bersama kunci fallback hardcoded tetap dilaporkan sebagai temuan kritis (`AG-004`).

---

## 6. Skor Kesesuaian per Area (A–I)

| Area | Skor Perkiraan | Alasan Singkat |
|---|---|---|
| **A. Peta Proyek & Kelengkapan Arsitektur** | **62%** | Struktur monorepo Laravel + Orchestrator + Shared sudah terbentuk, tetapi tantangan DB buatan admin tidak tersambung ke runtime YAML, dua dokumen rujukan hilang, dan beberapa fitur kode menyimpang dari rancangan. |
| **B. Keamanan Aplikasi** | **42%** | Gerbang admin baru (`/admin`) sudah menerapkan 404 cloaking, TOTP, sesi pendek, dan kueri berparameter, namun pengecualian CSRF global di `api/*`, rahasia fallback hardcoded, bypass kata sandi di `devCallback`, celah `/api/appeals` dan leaderboard, serta CDN eksternal di panel admin menurunkan skor secara drastis. |
| **C. Mesin Lab & Flag** | **30%** | Orchestrator sudah memisahkan panggilan Docker dan memakai HMAC pada flag, tetapi RCE host di `patch-runner.ts`, bocornya `stubSimulatedFlag` dan `vulnerableLines` ke peramban, serta webhook telemetri tanpa autentikasi melanggar prinsip isolasi inti. |
| **D. Penilaian** | **68%** | Rumus `S = P * (1 - d_hint) + A` dan tangga 3 petunjuk terkonfigurasi sudah ada di `ChallengeScoringService`, namun pemisahan progres/skor per tugas belum terhubung, Jalur 1 memberi poin penuh tanpa verifikasi patch, dan poin tingkat `Ahli` tidak konsisten. |
| **E. Peran AI** | **45%** | Satu `AiGatewayService` dengan klasifier topik, filter dual-use, dan pembatas konteks sudah berfungsi untuk Peran 1 dan 2, tetapi 4 peran lainnya, tabel `learning_events`/`ai_queries`, serta deteksi flag ter-encode (base64/hex) belum diimplementasikan. |
| **F. Audit Log** | **75%** | Tabel `admin_audit` berantai-hash SHA-256 dengan trigger imutabilitas DB sudah berjalan baik, meski masih ada bug `actor_id` `'system'` di `AdminChallengeController`, entri ganda (middleware + controller), dan tabel audit lama tanpa rantai. |
| **G. Kualitas Kode** | **58%** | Pemakaian `declare(strict_types=1)` dan pemisahan service cukup rapi, namun terdapat 3 berkas >1.000 baris, kueri N+1 dan tabel tanpa indeks penting, serta >2.600 baris kode mati peninggalan Next.js/React. |
| **H. Antarmuka & Pengalaman Pengguna** | **48%** | Tampilan telah mendukung mode terang/gelap, skip-link, `:focus-visible`, dan media query layar sempit, tetapi alur 5 tahap dan lab 3 zona belum ada serta landing/admin masih melanggar aturan visual anti-slop (`100%`, BSSN/CSIRT, 3 titik macOS, gradien/blur). |
| **I. Pengujian & Operasional** | **55%** | Terdapat 16 berkas PHPUnit dan 7 berkas Vitest orchestrator yang cukup luas untuk jalur normal, namun belum ada E2E Playwright, `docker-compose.yml` tidak sinkron dengan MySQL, dan skrip backup mengekspos kredensial di CLI serta fallback diam-diam. |

