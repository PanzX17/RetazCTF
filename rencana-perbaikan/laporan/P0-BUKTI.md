# P0-BUKTI: verifikasi dan garis dasar

Tanggal: 20 November 2026. Branch: `fix/p0-verifikasi`. Tidak ada kode yang diubah dan tidak ada commit. Nilai rahasia ditulis `[DISENSOR]`.

## 1. Ringkasan tes

| Suite | Lulus | Gagal | Dilewati | Catatan |
| --- | --- | --- | --- | --- |
| `php artisan test` (`apps/web`) | 115 | 0 | 0 | 697 assertion, 8,53 detik. Dijalankan ulang setelah MySQL dinyalakan pemilik. |
| `npx vitest run` (`services/orchestrator`) | 40 | 0 | 0 | 7 berkas lulus semua. |

Catatan: percobaan pertama gagal 115 dari 115 (`SQLSTATE[HY000] [2002] Connection refused`) karena MySQL belum berjalan. Setelah pemilik menyalakannya, percobaan kedua lulus semua dan sama dengan snapshot commit `3241d58`. `.env.testing` memakai `DB_DATABASE=kancil_test` (diperiksa tanpa mencetak isi berkas). Garis dasar ini yang dipakai tahap berikutnya.

## 2. Tabel verifikasi temuan

Ringkasan status: T-02, T-04, T-05, T-08, T-12, T-13, T-14, T-18 semuanya TERBUKTI, kecuali bagian T-04 tentang `.sql.enc` ter-commit (TIDAK TERBUKTI) dan T-05 (SEBAGIAN, lihat bawah).

| ID | Status | Bukti |
| --- | --- | --- |
| T-02 | TERBUKTI | `ChallengeScoringService.php:290-296`, `OrchestratorClient.php:177-185`, `patch-runner.ts:86-92`, `ApiController.php:767` |
| T-04 | SEBAGIAN | Rahasia bawaan di kode: TERBUKTI. `.sql.enc` ter-commit: TIDAK TERBUKTI |
| T-05 | SEBAGIAN | Tanpa tanda tangan: TERBUKTI. Keterjangkauan jaringan: dibatasi, tidak bisa dibuktikan penuh |
| T-08 | TERBUKTI | `EnsureAdminTotp.php:19-21`, `EnforceAdminShortSession.php:37-60`, `AuthService.php:20,135`, `routes/admin.php:25-32` |
| T-12 | TERBUKTI | `ApiController.php:1197-1212`, `AppealService.php:35-60` |
| T-13 | TERBUKTI (aman dibantah) | `ApiController.php:1174-1186`, `LecturerReportingService.php:471-501` |
| T-14 | TERBUKTI | `ApiController.php:565-601`, `AuthService.php:983-1016`, `AdminDashboardController.php:433-460` |
| T-18 | TERBUKTI | `AdminChallengeController.php:169-250`, `ChallengeDescriptorService.php:311-327`, `orchestrator.ts:28-35` |

### T-02: TERBUKTI

`getChallengeDetailForUser` mengambil berkas analisis kode dari orchestrator bila deskriptor punya `codeAnalysis`. Satu-satunya syarat adalah `$hasCodeAnalysis`; tidak ada pengecekan status flag, status tugas, atau kepemilikan. Hasilnya masuk ke `analysisFiles` di respons.

```php
// ChallengeScoringService.php:290-296
$hasCodeAnalysis = !empty($descriptor['codeAnalysis']);
$analysisFiles = [];
if ($hasCodeAnalysis) {
    $filesRes = $this->orchestratorClient->getAnalysisFiles($challengeId, null);
    if (!empty($filesRes['files']) && is_array($filesRes['files'])) {
        $analysisFiles = $filesRes['files'];
    }
}
// ChallengeScoringService.php:319
'analysisFiles' => $analysisFiles,
```

Sumber datanya berkas `challenge.yaml` dan berkas kode di `challenges/{id}/`:

```php
// OrchestratorClient.php:177-185
$p = $f['path'] ?? '';
$content = file_exists($fullPath) ? (string) file_get_contents($fullPath) : '';
$files[] = [
    'path' => $p, 'language' => $f['language'] ?? 'php',
    'content' => $content,
    'vulnerableLines' => $f['vulnerableLines'] ?? [],
];
```

Jalur yang sama dipakai orchestrator `patch-runner.ts:86-92`, yang memeriksa tebakan baris dengan `fileConfig.vulnerableLines.includes(submittedLine)` (`patch-runner.ts:165`). Jadi kunci jawaban yang dipakai untuk menilai ikut dikirim ke peramban. Respons dipakai dua jalur: `GET /api/challenges/{id}` (`ApiController.php:767`, `routes/web.php:55`) dan halaman `tantangan-show.blade.php:1408` (`@json($challenge['analysisFiles'])`).

Cara mereproduksi: sebagai mahasiswa yang belum menyelesaikan tantangan berkode analisis, buka `GET /api/challenges/{id}` dan lihat `challenge.analysisFiles[].vulnerableLines`.
Usulan tes otomatis: Feature test yang memanggil endpoint sebagai mahasiswa baru dan menegaskan bahwa tidak ada kunci `vulnerableLines` di mana pun pada JSON respons.

### T-04: SEBAGIAN

Cadangan `.sql.enc`: TIDAK TERBUKTI ter-commit. `git ls-files backups/` kosong, `git log --all --oneline -- backups/` kosong, dan `.gitignore:45` memuat `backups/`. Berkas memang ada di disk (`backups/database/kancil_20261101_092848Z.sql.enc` dan `.sha256`) tetapi tidak dilacak git. Catatan: kunci enkripsinya bernilai bawaan di `backup-db.sh:22`, sehingga berkas itu dapat didekripsi siapa pun yang membacanya dari disk atau dari salinan lain.

Rahasia bawaan di kode: TERBUKTI. Daftar lokasi (nilai disensor `[DISENSOR]`):

| Lokasi | Rahasia bawaan |
| --- | --- |
| `apps/web/app/Services/CryptoService.php:47-50` | `IP_HASH_SECRET` = `[DISENSOR]` |
| `CryptoService.php:57-60` | `RESEARCH_PSEUDONYM_SECRET` = `[DISENSOR]` |
| `CryptoService.php:68-71` | `MFA_ENCRYPTION_KEY` = `[DISENSOR]` |
| `CryptoService.php:241-244` | `FLAG_HMAC_SECRET` = `[DISENSOR]` |
| `apps/web/app/Services/OrchestratorClient.php:37-40` | `ORCHESTRATOR_API_SECRET` = `[DISENSOR]` |
| `services/orchestrator/src/auth.ts:3-8` | `ORCHESTRATOR_API_SECRET` = `[DISENSOR]` (nilai sama dengan di platform) |
| `auth.ts:10-15` | `LAB_PROXY_HMAC_SECRET` = `[DISENSOR]` |
| `services/orchestrator/src/orchestrator.ts:65-67` | `FLAG_HMAC_SECRET` = `[DISENSOR]` (nilai sama dengan di platform) |
| `scripts/backup-db.sh:22` | `BACKUP_ENCRYPTION_KEY` = `[DISENSOR]` |
| `scripts/restore-db.sh:18` | `BACKUP_ENCRYPTION_KEY` = `[DISENSOR]` |
| `scripts/backup-db.sh:20` dan `restore-db.sh:85` | `DB_PASSWORD` bawaan (kosong atau `[DISENSOR]`) |
| `apps/web/database/seeders/DatabaseSeeder.php:15` | `SEED_JOIN_TOKEN` = `[DISENSOR]` |
| `DatabaseSeeder.php:16` | `SEED_ADMIN_TOTP_SECRET` = `[DISENSOR]` |

Dampak tambahan: `FLAG_HMAC_SECRET` ada di dua tempat dengan nilai bawaan identik (`CryptoService.php:241`, `orchestrator.ts:65`), jadi siapa pun yang membaca repositori dapat menghitung flag semua pengguna bila env tidak diisi. Skrip cadangan juga menaruh sandi DB di argumen CLI (`backup-db.sh:42,45`) dan diam-diam jatuh ke fallback `cat apps/web/migrations/*.sql` (`backup-db.sh:48-50`); itu cakupan T-34, hanya dicatat.

Cara mereproduksi: jalankan `grep` pada berkas di atas dan perhatikan nilai literal di samping nama env.
Usulan tes otomatis: tes (PHPUnit dan Vitest) yang menjalankan layanan tanpa env rahasia dan menegaskan ia menolak start atau melempar galat; ditambah pemindaian CI untuk literal heksadesimal 64 karakter di `app/` dan `src/`.

### T-05: SEBAGIAN

Tanpa tanda tangan: TERBUKTI. Rute telemetri diproses sebelum blok verifikasi tanda tangan, hanya divalidasi bentuk payload dengan zod:

```ts
// server.ts:91-107
if (req.method === "POST" && pathname === "/api/v1/telemetry/anomalies") {
  const rawBody = await readBodyString(req);
  ...
  const validated = RuntimeAnomalyEventSchema.safeParse(parsed);
  ...
  const result = await telemetry.handleAnomalyEvent(validated.data);
// server.ts:114: "// 3. Verifikasi Tanda Tangan Antar-Layanan" baru di sini
```

Severity `critical`, atau nama aturan yang memuat `outbound`, `seccomp`, atau `escape`, langsung memanggil `orchestrator.kill` pada `instanceId` yang dikirim pemanggil (`telemetry.ts:24-42`). Siapa pun yang bisa menjangkau port dan menebak atau mengetahui `instanceId` dapat mematikan bilik orang lain.

Keterjangkauan: server mendengar hanya di `127.0.0.1` (`server.ts:357`), jadi tidak terbuka ke jaringan luar secara bawaan. `docker-compose.yml` tidak memuat layanan orchestrator (hanya postgres, redis, caddy; usang, cakupan T-34), dan `infra/firewall/setup-firewall.sh` hanya mengatur egress bilik (DOCKER-USER), bukan akses ke port orchestrator. Yang tidak bisa dibuktikan secara statis: apakah Caddy atau proses lokal lain meneruskan `/api/v1/telemetry/*`, dan apakah bilik bisa menjangkau `127.0.0.1` host. Pada Linux, aturan `setup-firewall.sh:44` menjatuhkan `127.0.0.0/8` dari bilik, tetapi itu tergantung skrip itu benar-benar dijalankan di node lab.

Cara mereproduksi: dari mesin yang bisa menjangkau port orchestrator, POST payload telemetri valid dengan `severity: critical` dan `instanceId` bilik milik orang lain, tanpa header tanda tangan.
Usulan tes otomatis: Vitest di `tests/api.test.ts` yang mengirim POST ke `/api/v1/telemetry/anomalies` tanpa `x-kancil-signature` dan menegaskan 401, serta tes bahwa `kill` tidak dipanggil.

### T-08: TERBUKTI

Urutan middleware rute admin: `admin.owner`, `admin.totp`, `admin.short_session`, `admin.mode`, `admin.audit` (`routes/admin.php:25-32`).

Langkah demi langkah setelah admin lolos TOTP, lalu diam lebih dari TTL (15 menit) tapi kurang dari 8 jam:

1. Saat TOTP lolos, `sessions.mfa_verified` diset 1 (`AdminDashboardController.php:208-212`) dan sesi hidup 8 jam (`AuthService.php:20,135`).
2. Permintaan pertama setelah TTL: `admin.totp` lolos karena `mfaVerified` dari DB bernilai true. `admin.short_session` menghitung `elapsed > ttl`, lalu menjalankan `forget(['admin_totp_verified','admin_last_activity','admin_operational_mode'])` dan mengalihkan ke `/admin/masuk` (`EnforceAdminShortSession.php:37-60`). Kolom DB `mfa_verified` tidak disentuh.
3. Permintaan kedua (tanpa masuk ulang, cookie `kancil_session` masih sah): `admin.owner` lolos. `admin.totp` lolos lagi lewat `$isVerifiedInDb` (`EnsureAdminTotp.php:19-21`), padahal flag sesi sudah dihapus.
4. `admin.short_session`: `admin_last_activity` sudah dihapus, jadi `$lastActivity === null`, blok pengecekan dilewati, dan baris `put('admin_last_activity', $now)` memulihkan aktivitas (`EnforceAdminShortSession.php:37,70`). Permintaan lolos ke dashboard.

```php
// EnsureAdminTotp.php:19-21
$isVerifiedInDb = ! empty($ctx['mfaVerified']);
$isVerifiedInSession = (bool) $request->session()->get('admin_totp_verified', false);
if (! $isVerifiedInDb && ! $isVerifiedInSession) {
```

Akibatnya sesi pendek 15 menit hanya memaksa satu pengalihan; batas efektifnya tetap 8 jam. Jawaban atas pertanyaan tahap: ya, permintaan kedua tetap lolos karena `sessions.mfa_verified` masih 1.

Cara mereproduksi: setelah masuk admin, majukan waktu atau tunggu lewat TTL, kirim dua GET beruntun ke `/admin`, dan lihat bahwa yang kedua mengembalikan 200.
Usulan tes otomatis: Feature test dengan `Carbon::setTestNow` yang memajukan 16 menit dan menegaskan bahwa permintaan kedua tetap diarahkan ke `/admin/masuk` atau `/admin/mfa`.

### T-12: TERBUKTI

Tanpa sesi, `email` dari input dicari langsung di `users`:

```php
// ApiController.php:1197-1205
$ctx = $this->auth->getSessionFromRequest($request);
$userId = null;
if ($ctx !== null) { $userId = (string) $ctx['user']['id']; } else {
    $email = trim((string) $request->input('email', ''));
    if ($email !== '') {
        $u = DB::table('users')->where('email', $email)->first();
        if ($u !== null) { $userId = (string) $u->id; }
```

Perbedaan respons membuka enumerasi email:

| Kondisi | Respons | Bukti |
| --- | --- | --- |
| Email tidak terdaftar | 401 `UNAUTHENTICATED` | `ApiController.php:1209-1211` |
| Terdaftar, status aktif | 400 `ACCOUNT_NOT_SUSPENDED` | `AppealService.php:40-46` |
| Terdaftar, suspended/banned, belum ada banding | 201 | `ApiController.php:1217-1222` |
| Terdaftar, suspended/banned, banding pending | 409 `APPEAL_ALREADY_PENDING` | `AppealService.php:49-58` |

Batas laju: tidak ada. Penelusuran `RateLimitService`, `RateLimiter`, dan `throttle` tidak menemukan pemakaian di `submitAppeal` maupun di `AppealService`, dan `routes/web.php:80` tidak memasang middleware.

Cara mereproduksi: kirim POST `/api/appeals` tanpa cookie dengan dua email berbeda dan bandingkan kode status.
Usulan tes otomatis: Feature test yang menegaskan respons untuk email terdaftar dan tidak terdaftar identik, dan bahwa permintaan tanpa sesi ditolak atau dibatasi lajunya.

### T-13: TERBUKTI (pihak yang bilang "terbuka" benar)

Pemanggil tanpa sesi menerima `actorRole = 'mahasiswa'` (`ApiController.php:1178-1179`); fungsi layanan tidak punya cek keanggotaan kelas sama sekali:

```php
// LecturerReportingService.php:477-489, 495-500
$class = DB::table('classes')->where('id', $classId)->first();
...
$isPrivileged = in_array($actorRole, ['dosen', 'admin'], true);
if (! $class->leaderboard_enabled && ! $isPrivileged) { return [... 'enabled' => false ...]; }
...
$students = DB::table('class_memberships as cm')->join('users as u', ...)
    ->where('cm.class_id', $classId)->where('cm.role_in_class', 'mahasiswa')
    ->select(['u.id','u.full_name','u.email','u.research_pseudonym'])->get();
```

Satu-satunya gerbang adalah flag `leaderboard_enabled` milik kelas. Bila kelas mengaktifkannya, pemanggil tanpa login atau bukan anggota kelas menerima `userId`, nama lengkap, skor, jumlah soal, dan lencana semua mahasiswa kelas itu (`LecturerReportingService.php:511-517`). Rute `GET /api/classes/{classId}/leaderboard` (`routes/web.php:77`) tidak memakai `requireRole`. Auditor yang menilai "sesuai" kemungkinan melihat flag `leaderboard_enabled` sebagai kontrol akses; itu menyembunyikan data bila nonaktif, tetapi bukan pengecekan keanggotaan.

Cara mereproduksi: aktifkan papan peringkat sebuah kelas, lalu GET `/api/classes/{id}/leaderboard` tanpa cookie.
Usulan tes otomatis: Feature test tanpa sesi dan dengan sesi mahasiswa kelas lain, menegaskan 401/403 (atau 404).

### T-14: TERBUKTI

- `POST /api/auth/mfa` (`routes/web.php:45`) memanggil `verifyMfa` lalu `AuthService::verifyAdminMfaForSession`. Kode gagal hanya dicatat sebagai peristiwa keamanan `mfa_failed` (`AuthService.php:1003-1013`) dan mengembalikan 403 (`ApiController.php:577-584`). Tidak ada batas percobaan. Pembatas laju admin yang ada (`RateLimiter` dengan kunci `admin-mfa:` di `AdminDashboardController.php:191-206`) hanya melindungi rute `/admin/mfa`, bukan jalur API ini.
- `POST /admin/mode/switch` (`routes/admin.php:60`, `AdminDashboardController.php:433-460`) memverifikasi kode TOTP untuk Mode Darurat tanpa pembatas laju dan tanpa pencatatan kegagalan; kode salah hanya mengembalikan pesan galat.

Penelusuran seluruh `app`, `routes`, `bootstrap` untuk `RateLimitService`, `RateLimiter::`, dan `throttle` tidak menemukan pemakaian di kedua jalur. Ruang kode 6 angka (10^6) dengan jendela TOTP membuat tebakan beruntun layak, dibatasi hanya oleh sesi admin yang sah.

Cara mereproduksi: kirim banyak POST dengan kode berbeda ke kedua endpoint dari sesi yang sah dan amati bahwa tidak pernah ada 429.
Usulan tes otomatis: Feature test yang mengirim 10 kode salah dan menegaskan 429 setelah ambang.

### T-18: TERBUKTI

`AdminChallengeController::store` hanya menulis baris basis data (`challenges`, `tasks`, `hints`) dan mengisi `descriptor_path` dengan `database/challenges/{id}.yaml` (`AdminChallengeController.php:227-228`, `:237` dst). Tidak ada berkas YAML yang ditulis (tidak ada `file_put_contents` di `store`).

Pembukaan tantangan membaca YAML dari disk, bukan dari DB:

```php
// ChallengeDescriptorService.php:317-327
$yamlPath = $rootDir . '/' . $cleanId . '/challenge.yaml';   // challenges/{id}/challenge.yaml
if (! is_file($yamlPath)) {
    throw new AppErrorException(404, 'CHALLENGE_NOT_FOUND', ...);
}
```

`getChallengeDetailForUser` memanggil `getDescriptorById` (`ChallengeScoringService.php:170`), jadi `/tantangan/{id}` dan `GET /api/challenges/{id}` menghasilkan 404 untuk tantangan buatan admin. Di sisi orchestrator, daftar tantangan dimuat hanya dari folder `challenges/` (`orchestrator.ts:28-35`, `descriptorMap`), sehingga spawn untuk id itu juga ditolak (tidak ada di allowlist). Dua skema terlihat: skema DB (`container_template`, `tasks`) versus skema YAML (`codeAnalysis`, `flag`, dst).

Cara mereproduksi: buat tantangan lewat `/admin/tantangan/buat` berstatus `published`, lalu buka `/tantangan/{id}` sebagai mahasiswa.
Usulan tes otomatis: Feature test yang memanggil `store` lalu `GET /api/challenges/{id}` sebagai mahasiswa dan menegaskan 200. Tes ini akan merah sampai P4 memutuskan satu skema.

## 3. Yang tidak bisa dibuktikan

- T-05 keterjangkauan jaringan: apakah Caddy atau proses lain menerusi rute telemetri, dan apakah bilik menjangkau `127.0.0.1` host, tidak bisa dibuktikan tanpa menjalankan infrastruktur.
- T-04: apakah `.sql.enc` di disk pernah dibagikan di luar git (mis. lewat arsip atau cloud sinkron) tidak bisa dibuktikan dari repositori.
- Seluruh klaim di atas berbasis pembacaan kode. Belum ada tes dinamis yang membuktikan perilaku saat berjalan; tes yang diusulkan ditulis di P1 dan P2.

## 4. Temuan baru (tidak diperbaiki)

- `backups/database/*.sql.enc` ada di disk dengan kunci bawaan yang diketahui; walau tidak di-commit, isi dumpnya dapat dibuka siapa pun yang punya berkas itu (terkait T-04).
- `submitAppeal` menerima email lewat input dan mencari dengan `where('email', $email)` tanpa normalisasi huruf besar-kecil; di tempat lain dipakai `LOWER(email)` (terkait T-33). Hanya dicatat.
- `EnsureAdminOwner.php:34-46` menerima `$request->user()` sebagai identitas admin bila sesi kosong (cabang untuk tes). Jalur ini perlu dipastikan tidak aktif di produksi pada P2.
