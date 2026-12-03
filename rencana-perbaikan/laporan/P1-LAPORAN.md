# P1-LAPORAN: kunci mesin lab dan flag

Branch: `fix/p1-lab-flag`. Dasar: `laporan/P0-BUKTI.md`. Nilai rahasia ditulis `[DISENSOR]`.

## 1. Ringkasan

- Selesai (7 dari 7, satu commit per temuan): T-01, T-02, T-03, T-04, T-05, T-06, T-07.
- Tidak terbukti: tidak ada. Tertunda: tidak ada temuan, tetapi ada hal yang belum teruji (bagian 5), terutama tes Docker nyata untuk T-03 (opsi (c) yang Anda pilih).
- `php artisan test`: 115 lulus (garis dasar) menjadi 144 lulus, 0 gagal. `vitest`: 40 lulus menjadi 66 lulus, 2 dilewati, 0 gagal.
- Kontrak antar-layanan berubah di dua tempat (disetujui di rencana): `dynamicFlagForTesting` dihapus dari respons spawn, dan endpoint telemetri kini butuh tanda tangan. Status orchestrator menambah `sandboxRuntime` dan `sandboxWarning`.
- Tidak ada dependensi baru dan tidak ada migrasi skema. Tidak ada `git push`.
- Tindakan pemilik yang dibutuhkan agar sistem berjalan lagi di lokal: lihat bagian 5.

## 2. Tabel per temuan

| ID | Status | Commit | Tes yang ditambahkan | Hasil sebelum dan sesudah |
| --- | --- | --- | --- | --- |
| T-01 | SELESAI | `d85776a` | `FlagLeakTest` (3 tes), satu asersi di `tests/api.test.ts`; `tests/Support/FlagHelper.php`; `ChallengeAndScoringTest` diperbarui | Sebelum: 3 gagal (flag `KANCIL{...}` ada di respons spawn, JSON detail, dan HTML) dan 1 Vitest gagal. Sesudah: lulus semua. |
| T-02 | SELESAI | `2c670ab` | `AnalysisAnswerLeakTest` (8 tes: 6 tantangan, nomor baris stabil, HTML) | Sebelum: 7 gagal, 1 lulus (tes nomor baris, lulus karena belum ada redaksi). Sesudah: 8 lulus. |
| T-03 | SELESAI (kode), isolasi Docker BELUM DIUJI | `82fcb2a` | `patch-container.test.ts` (9 tes unit + 2 tes integrasi opt-in); `tests/support/host-php-executor.ts` | Sebelum: berkas gagal dimuat, lalu 1 tes penjaga merah. Sesudah: 9 lulus, 2 dilewati. Lihat catatan jujur di bawah. |
| T-04 | SELESAI | `4e15a80` | `RequiredSecretsTest` (7), `BackupScriptsTest` (6), `required-env.test.ts` (5), `vitest.config.ts` + `tests/setup-env.ts` | Sebelum: 9 dari 10 tes PHP merah (1 lulus: `backups/` memang tidak dilacak git). Sesudah: semua lulus. |
| T-05 | SELESAI | `76df22e` | `telemetry-auth.test.ts` (6 tes) | Sebelum: 4 gagal (endpoint menjawab 200 tanpa tanda tangan dan dari sumber tak dikenal), 1 error API tes, 1 lulus. Sesudah: 6 lulus. |
| T-06 | SELESAI | `143ed6b` | `OrchestratorFallbackTest` (5), `tests/Support/FakeOrchestrator.php` | Sebelum: 5 gagal. Sesudah: 5 lulus; 2 tes lama dipindah ke `FakeOrchestrator`. |
| T-07 | SELESAI | `1c8cfaa` | `gvisor.test.ts` (6 tes) | Sebelum: 6 gagal. Sesudah: 6 lulus. |

Catatan jujur tentang proses uji:

- T-03: tes `PatchInfrastructureError` (galat Docker bukan putusan atas patch) saya tulis bersamaan dengan implementasinya, jadi tidak pernah terlihat merah terpisah. Tes penjaga sumber (`patch-runner.ts` tidak lagi memakai `execFile`, `child_process`, `...process.env`) terlihat merah lebih dulu.
- T-03: dua tes integrasi (patch tidak bisa membaca `getenv` rahasia, patch tidak bisa membuka koneksi keluar) tertulis tetapi belum pernah dijalankan. Tes itu hanya aktif bila `KANCIL_DOCKER_TESTS=1` dan `PATCH_RUNNER_IMAGE` terisi, dan Docker memang tidak saya jalankan (opsi (c)). Sampai tes itu dijalankan, klaim "patch terisolasi" hanya terbukti pada tingkat argumen `docker run`, bukan pada perilaku kontainer.
- T-04: dua tes pertama saya sempat lulus palsu (`$this->fail()` PHPUnit melempar `RuntimeException`, tertangkap `catch` saya). Sudah diperbaiki dan terlihat merah sebelum implementasi.
- Tes boot T-04 awalnya salah karena `proc_open` membuang variabel kosong sehingga `.env` pengembangan terbaca. Diperbaiki dengan `/usr/bin/env`.
- Tes lama yang berubah: `ChallengeAndScoringTest` (memakai `FlagHelper` dan `FakeOrchestrator` menggantikan `stubSimulatedFlag`), `patch-runner.test.ts` (menyuntik `HostPhpTestExecutor` karena kode produksi tak lagi menjalankan PHP di host), `api.test.ts` (tambah asersi), `required-env`/setup env. Tidak ada tes yang dihapus, dilewati, atau dilemahkan.

## 3. Hasil akhir tes dibanding garis dasar P0

| Suite | Garis dasar P0 | Akhir P1 |
| --- | --- | --- |
| `php artisan test` | 115 lulus, 0 gagal, 0 dilewati | 144 lulus (832 assertion), 0 gagal, 0 dilewati |
| `npx vitest run` | 40 lulus, 0 gagal, 0 dilewati | 66 lulus, 0 gagal, 2 dilewati (integrasi Docker) |

Syarat "selesai bila": tes negatif baru lulus untuk semua temuan (ya); tidak lebih buruk dari garis dasar (ya); `git ls-files backups/` kosong (ya, 0 berkas); aplikasi gagal boot dengan pesan jelas bila env wajib kosong (ya, diuji di PHP dan Vitest).

## 4. Kutipan sebelum dan sesudah (Kritis dan Tinggi)

**T-01 (Kritis)**

```php
// SEBELUM ChallengeScoringService.php:242
'stubSimulatedFlag' => $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, $prefix),
// SEBELUM orchestrator.ts:245
dynamicFlagForTesting: rawFlag,
// SESUDAH: kunci dan panel "Salin ke Kolom Flag" dihapus dari respons dan view.
// Tes menghitung flag lewat tests/Support/FlagHelper.php (tidak ada di app/).
```

**T-02 (Kritis)**

```php
// SEBELUM ChallengeScoringService.php:294-296
if (!empty($filesRes['files']) && is_array($filesRes['files'])) {
    $analysisFiles = $filesRes['files'];   // memuat vulnerableLines dan komentar "Baris N:"
}
// SESUDAH
$analysisFiles = $this->sanitizeAnalysisFiles($filesRes['files']);
// sanitizeAnalysisFiles hanya meneruskan path, language, content; baris yang cocok
// /\bBaris\s+\d+(\s*-\s*\d+)?\s*:/i dikosongkan (nomor baris tetap sama).
```

**T-03 (Kritis)**

```ts
// SEBELUM patch-runner.ts:526-538
await execFileAsync(this.phpBinary, [...], { cwd: params.sandboxDir, timeout: 10000,
  env: { ...process.env, KANCIL_CORRELATION_ID: params.correlationId } });
// SESUDAH
const { stdout } = await this.executor.run({ sandboxDir: params.sandboxDir, correlationId: params.correlationId });
// ContainerPatchExecutor: docker run --rm --network=none --runtime=runsc --read-only --cap-drop=ALL
//   --security-opt=no-new-privileges --pids-limit=64 --memory=256m --cpus=0.5 --user 65534:65534
//   -v <dir>:/work:ro -e KANCIL_CORRELATION_ID=... $PATCH_RUNNER_IMAGE php ... /work/__kancil_harness.php
```

**T-04 (Kritis)**

```php
// SEBELUM CryptoService.php:47
$secret = (string) env('IP_HASH_SECRET', '[DISENSOR]');
// SESUDAH
$secret = $this->requireSecret('IP_HASH_SECRET');  // RuntimeException: "Variabel lingkungan wajib belum diisi: IP_HASH_SECRET"
```

```ts
// SEBELUM auth.ts:3-8
return process.env.ORCHESTRATOR_API_SECRET ?? "[DISENSOR]";
// SESUDAH
return requireEnv("ORCHESTRATOR_API_SECRET");
```

**T-05 (Tinggi)**

```ts
// SEBELUM server.ts:96-107: langsung validasi payload lalu telemetry.handleAnomalyEvent(...)
// SESUDAH
if (!isTelemetrySourceAllowed(req.socket.remoteAddress)) { res.writeHead(403); ... return; }
const telemetryAuth = verifyServiceSignature({ ..., secret: getTelemetrySecret() });
if (!telemetryAuth.ok) { res.writeHead(401); ... return; }
```

**T-06 (Tinggi)**

```php
// SEBELUM OrchestratorClient.php:104 dan :129
return $this->handleLocalDevFallback($method, $path, $body, $corrId);
$rawFlag = $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, 'KANCIL');
// SESUDAH
if (! $this->isLocalFallbackAllowed()) { throw new AppErrorException(503, 'ORCHESTRATOR_UNAVAILABLE', '...'); }
// isLocalFallbackAllowed(): app()->environment(['local','testing']) && ORCHESTRATOR_FALLBACK === '1'
$flagHash = bin2hex(random_bytes(32));  // tidak bisa dipecahkan; platform tak pernah mengenal flag
```

**T-07 (Tinggi)**

```ts
// SEBELUM docker-client.ts:166-167
const runtime = hasGvisor && spec.sandbox.useGvisor ? "runsc" : undefined;   // diam-diam runc
// SESUDAH orchestrator.ts:160-163 (sebelum ada rekaman atau sumber daya)
const hasGvisor = await this.docker.hasGvisorRuntime();
if (!hasGvisor && !isRuncOptInAllowed()) { throw new SandboxUnavailableError(); }   // HTTP 503
```

## 5. Yang tertunda, belum teruji, dan butuh tindakan pemilik

Belum teruji:

1. **Isolasi kontainer T-03 secara nyata.** Jalankan `scripts/verify-runner-isolation.sh` setelah mengisi `PATCH_RUNNER_IMAGE` (image PHP CLI, disarankan dipin digest) dan memasang `runsc` (atau `ORCHESTRATOR_ALLOW_RUNC=1` dengan `NODE_ENV=development` hanya untuk lokal). Skrip lama yang mencetak "LULUS" tanpa menguji apa pun sudah diganti dengan skrip yang menjalankan tes integrasi nyata dan gagal bila tidak dijalankan. Batas memori dan pids kontainer belum diuji dengan beban nyata.
2. Skrip `backup-db.sh` dan `restore-db.sh`: jalur gagal dan jalur sukses cadangan teruji dengan `mysqldump` tiruan. Pemulihan nyata ke `kancil_restore_test` belum dijalankan.
3. Tidak ada uji Playwright atau uji manual di peramban untuk halaman tantangan setelah panel flag dihapus.

Variabel `.env` yang perlu Anda isi atau ubah (pemeriksaan hanya nama; nilai tidak dibaca):

| Variabel | Keadaan di `.env` Anda | Dampak bila dibiarkan |
| --- | --- | --- |
| `TELEMETRY_HMAC_SECRET` | tidak ada (di `.env` akar dan `apps/web/.env`) | Orchestrator menolak start di luar `NODE_ENV=test`. Wajib. |
| `BACKUP_ENCRYPTION_KEY` | tidak ada | `backup-db.sh` dan `restore-db.sh` berhenti dengan `exit 1`. |
| `PATCH_RUNNER_IMAGE` | tidak ada | Verifikasi patch ditolak (galat infrastruktur). |
| `ORCHESTRATOR_FALLBACK=1` | tidak ada | Bila orchestrator mati di lokal, platform menjawab 503, bukan bilik tiruan. |
| `ORCHESTRATOR_ALLOW_RUNC=1` | tidak ada | Tanpa `runsc` terpasang, spawn ditolak (503). `runsc` tidak terpasang di mesin ini. |
| `FLAG_HMAC_SECRET` | masih ada di `apps/web/.env` dan `.env` akar | Platform tidak lagi membacanya. Hapus dari env platform; simpan hanya di env orchestrator. |
| `TELEMETRY_ALLOWED_IPS` | opsional | Kosong berarti hanya loopback. |

Variabel wajib lain (`IP_HASH_SECRET`, `RESEARCH_PSEUDONYM_SECRET`, `MFA_ENCRYPTION_KEY`, `ORCHESTRATOR_API_SECRET`, `LAB_PROXY_HMAC_SECRET`, `FLAG_HMAC_SECRET`) sudah terisi.

Hal lain yang perlu Anda ketahui:

- Berkas cadangan lama `backups/database/kancil_20261101_092848Z.sql.enc` memakai kunci bawaan yang sudah dikenal publik di riwayat kode. Berkas itu tidak dilacak git, tetapi isinya sebaiknya dianggap terbuka: ganti rahasia di dalamnya bila ada, dan buat cadangan baru dengan kunci baru.
- Rahasia bawaan yang pernah ada di kode (flag, TOTP, API, proxy, IP hash, pseudonim, MFA) tetap tertinggal di riwayat git. Putar semua nilainya bila pernah dipakai di lingkungan nyata.
- Kontrak antar-layanan berubah (lihat ringkasan). Platform baru tidak lagi memakai `dynamicFlagForTesting`, dan platform serta orchestrator harus dipasang bersamaan karena telemetri kini wajib bertanda tangan.

Pengungkapan satu kali: saat menyelidiki seeder saya menjalankan `php artisan tinker` tanpa `APP_ENV=testing`. Perintah pertama membaca database pengembangan (satu `SELECT count` baca-saja pada tabel `users`, hasilnya 1). Percobaan kedua hanya mencetak nama konfigurasi database. Tidak ada tulis, migrasi, atau perubahan data di database pengembangan. Setelah itu saya tidak memakai `tinker` lagi.

## 6. Temuan baru (tidak diperbaiki)

1. **Orchestrator diam-diam memakai bilik tiruan bila soket Docker tidak ada.** `createDockerDriver()` mengembalikan `MockDockerClient` bila `/var/run/docker.sock` tidak ada (`services/orchestrator/src/docker/docker-client.ts:488-489`) atau `MOCK_DOCKER=true` (`:484`). Di produksi tanpa Docker, bilik palsu tanpa isolasi akan tampak berjalan. Mirip dengan T-06 dan T-07; layak ditangani di P2 atau P6.
2. **Token bergabung kelas tertanam di seeder:** `DatabaseSeeder.php:15` (`KCL-IF4021WEB`) dan `DemoSeeder.php:15` (`KCL-CYBER2026`), plus seeder membuat pengguna berperan `admin` (`admin.soc@kampus.ac.id`), yang bertentangan dengan admin pemilik tunggal (terkait T-11 dan T-20, P2).
3. **Kode mati Next.js memuat TOTP bawaan yang sama:** `apps/web/src/lib/auth.ts:257`, `apps/web/src/db/seed.ts:8`, dan `apps/web/tests/*.test.ts` (T-38, P6).
4. **Anotasi jawaban juga ada di berkas aplikasi bilik.** Contoh `challenges/02-pencarian-pantul-xss/src/cari.php:19` memuat komentar HTML `Baris 19: ...` yang ikut tampil di halaman bilik. T-02 hanya menutup jalur `analysisFiles`; sumber tantangan perlu dibersihkan (P4).
5. **Handler telemetri mengembalikan `String(err)` mentah** (`server.ts:146`), membocorkan pesan galat internal (terkait T-27, P3).
6. **Patch yang crash atau timeout (exit 255) dihitung "eksploit termitigasi"** untuk spesifikasi yang hanya punya `disallowedPatterns` (mis. tantangan 02). Tes fungsional tetap gagal, jadi patch tidak lulus, tetapi semantiknya perlu ditinjau (P4).
7. **Label `runc` hanya ada di API status orchestrator.** Platform tidak memakai endpoint itu (tidak ada `containerHealthy` di `apps/web/app`), jadi mahasiswa dan admin belum melihat peringatannya di UI.
8. **Dokumen bukti lama `docs/bukti/fase-5/runner-isolation-proof.txt`** dihasilkan skrip lama dan memuat klaim "LULUS" yang tidak diuji. Belum diubah.
9. **Penjaga keluaran AI tidak lagi memindai `FLAG_HMAC_SECRET`** (dibuang dari `OutputSanitizer.php` karena platform tidak lagi memegangnya). Perluasan penjaga adalah cakupan T-15 (P3).
