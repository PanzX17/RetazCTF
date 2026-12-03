# Temuan terpadu (38)

Gabungan laporan Antigravity (AG-xxx, 37 temuan) dan Claude Code (CC-xxx, 29 temuan), 20 November 2026. Tanda `*` berarti hanya satu alat yang melaporkannya; harus dibuktikan di P0 sebelum diperbaiki.

Ringkasan: 4 Kritis, 15 Tinggi, 17 Sedang, 2 Rendah.

| ID | Temuan | Sumber | Tingkat | Tahap |
| --- | --- | --- | --- | --- |
| T-01 | Flag asli dikirim ke peramban dan dicetak di layar tantangan | CC-001, AG-002 | Kritis | P1 |
| T-02 | Kunci jawaban analisis kode (`vulnerableLines`) ada di respons API sebelum flag terpecahkan | AG-005 | Kritis* | P1 |
| T-03 | Kode patch mahasiswa dijalankan langsung di host orchestrator dengan seluruh env | CC-002, AG-001 | Kritis | P1 |
| T-04 | Rahasia bawaan tertulis di kode, dan berkas cadangan `.sql.enc` ter-commit di git | CC-003, AG-004 | Kritis | P0, P1 |
| T-05 | Endpoint telemetri anomali orchestrator tanpa autentikasi, bisa mematikan bilik siapa pun | AG-003 | Tinggi* | P1 |
| T-06 | Platform memegang rahasia flag dan memalsukan bilik bila orchestrator tidak terjangkau | CC-004, AG-007 | Tinggi | P1 |
| T-07 | Orchestrator turun ke `runc` bila gVisor tidak terpasang | CC-010 | Tinggi | P1 |
| T-08 | Sesi pendek admin bisa dilewati: status TOTP tersimpan 8 jam | CC-005 | Tinggi | P2 |
| T-09 | CSRF dimatikan untuk `/api/*`; cookie `Secure` bawaannya false | CC-015, AG-006, AG-023 | Tinggi | P2 |
| T-10 | Login kata sandi: di produksi tidak bisa masuk, di lokal lolos dengan sandi kosong | CC-006, AG-008 | Tinggi | P2 |
| T-11 | Pendaftaran publik tanpa token kelas dan verifikasi email; email pemilik bisa didaftarkan lebih dulu | CC-019 | Tinggi | P2 |
| T-12 | Banding tanpa login dan tanpa batas laju, bisa dipakai menebak email terdaftar | AG-009 | Tinggi* | P2 |
| T-13 | Leaderboard kelas tanpa cek keanggotaan (diperdebatkan: CC menilai sesuai) | AG-010 | Tinggi* | P2 |
| T-14 | Tidak ada batas laju pada `/api/auth/mfa` dan `/admin/mode/switch` | AG-011 | Tinggi* | P2 |
| T-15 | OutputGuard tidak memindai jawaban tugas aktif dan flag base64/hex | CC-007, AG-014 | Tinggi | P3 |
| T-16 | Tabel `ai_queries` dan `learning_events` tidak ada | CC-008, AG-014 | Tinggi | P3 |
| T-17 | Alur Pahami, Briefing, Jelaskan, lab tiga zona, tugas berurutan, dan skor/progres terpisah belum ada | CC-009, AG-018 | Tinggi | P4 |
| T-18 | Tantangan buatan admin atau AI tidak bisa dibuka mahasiswa (DB vs YAML); dua skema YAML | AG-013, AG-026 | Tinggi* | P4 |
| T-19 | Peran AI Evaluator, Asisten dosen, Penyesuai belajar, dan Pengawas belum ada | CC (R-049, R-050), AG-014 | Tinggi | P5 |
| T-20 | Admin kedua bisa dibuat; endpoint API memeriksa peran admin, bukan pemilik | CC-012, AG-022 | Sedang | P2 |
| T-21 | `/soc` lama mengalihkan (bukan 404), rute `/hayo-admin` ganda, email pemilik tampil di halaman masuk | CC-013, CC-025, AG-012, AG-035 | Sedang | P2 |
| T-22 | Poin A (50% P) diberikan untuk Jalur 1 tanpa verifikasi patch; tebakan baris tak dibatasi; poin Ahli 400 vs 500 | CC-014, AG-025 | Sedang | P4 |
| T-23 | Batas kirim flag tidak atomik; pencarian flag asing memindai semua bilik; kueri N+1 | CC-017, AG-027 | Sedang | P2 |
| T-24 | Audit log: kredensial DB sama, hash tanpa kunci, GET tidak tercatat, `actor_id` selalu `system` di controller tantangan, pencatatan ganda | CC-018, AG-019, AG-020, AG-034 | Sedang | P2 |
| T-25 | Tanpa CSP dan HSTS; skrip CDN tanpa SRI di halaman admin | AG-016, AG-017 | Sedang* | P2 |
| T-26 | Kunci Gemini di query string URL; Penyusun tidak lewat OutputSanitizer; respons mock tak berlabel | AG-015, AG-037, CC-027 | Sedang | P3 |
| T-27 | Masukan API tak divalidasi skema, prompt tanpa batas panjang, DOM XSS nama berkas, pesan galat mentah | CC-020, AG-024 | Sedang | P3 |
| T-28 | Endpoint threat-intelligence tanpa login bisa memaksa pengambilan feed luar | CC-016 | Sedang | P2 |
| T-29 | `purgeDummy` menghapus semua non-admin dan memuat email pribadi tertulis di kode | AG-021 | Sedang* | P2 |
| T-30 | TOTP dan base32 ditulis sendiri; kode yang sama bisa dipakai ulang | CC-022 | Sedang | P2 |
| T-31 | Kotak Serang (T3), jawaban acak per bilik, dan First Blood belum ada | CC (R-015, R-021, R-022), AG | Sedang | Keputusan K3 |
| T-32 | Baru 6 tantangan dari target 8 sampai 12 | CC-021, AG-026 | Sedang | P4 |
| T-33 | Indeks DB hilang pada kolom yang sering difilter; `LOWER(email)` mematikan indeks | AG-028 | Sedang* | P6 |
| T-34 | `docker-compose.yml` masih PostgreSQL/Redis; skrip backup membocorkan kredensial di CLI dan diam-diam fallback | AG-030 | Sedang* | P6 |
| T-35 | Tes belum pernah dijalankan (`.env.testing` tidak ada); tidak ada tes negatif untuk kebocoran flag dan CSRF | CC-011, AG-031 | Sedang | P0 |
| T-36 | Landing masih memuat klaim `100%`, logo BSSN/CSIRT, tiga titik macOS, gradien dan blur | AG-029 | Sedang | P6 |
| T-37 | Dokumen usang dan bertentangan; `KONSEP-PEMBELAJARAN.md` dan `ADMIN.md` belum ada; `Perancangan.md` dan `perancangan.md` ganda | CC-026, AG-026 | Rendah | P0, P6 |
| T-38 | Berkas >1.000 baris, kode mati Next.js, Pint gagal 88 berkas, injeksi berkas ke semua tantangan, logout ke modal masuk, `.gitignore` ganda | CC-023, CC-024, CC-028, CC-029, AG-032, AG-033, AG-036 | Rendah | P6 |

## Lokasi kode yang dilaporkan (untuk memulai pencarian)

Semua path relatif terhadap `apps/web/` kecuali ditulis lain.

- T-01: `app/Services/ChallengeScoringService.php:242,408`; `resources/views/tantangan-show.blade.php:408,906`; `services/orchestrator/src/orchestrator.ts:245`, `server.ts:181`; `app/Services/OrchestratorClient.php:146`
- T-02: `ChallengeScoringService.php:289-296`; `OrchestratorClient.php:180-185`; `services/orchestrator/src/patch-runner.ts:86-92`
- T-03: `services/orchestrator/src/patch-runner.ts:524-538`; `scripts/verify-runner-isolation.sh`
- T-04: `app/Services/CryptoService.php:47-70,241-244`; `OrchestratorClient.php:37-40`; `services/orchestrator/src/auth.ts:3-14`, `orchestrator.ts:65-67`; `scripts/backup-db.sh`, `restore-db.sh`; `database/seeders/DatabaseSeeder.php:16`; `backups/database/*.sql.enc`
- T-05: `services/orchestrator/src/server.ts:91-118`, `telemetry.ts:24-42`
- T-06: `OrchestratorClient.php:97-148`; `CryptoService.php:232-250`
- T-07: `services/orchestrator/src/sandbox.ts:136-142`, `orchestrator.ts:167-168`
- T-08: `app/Services/AuthService.php:20,135`; `app/Http/Controllers/AdminDashboardController.php:212-215`; `app/Http/Middleware/EnsureAdminTotp.php:81-84`, `EnforceAdminShortSession.php:49`
- T-09: `bootstrap/app.php:28-30`; `AuthService.php:101-114`; `resources/views/partials/app-shell.blade.php:83`
- T-10: `app/Http/Controllers/ApiController.php:421-483`; `resources/views/partials/auth-modal.blade.php:80,280`
- T-11: `ApiController.php:137-190`; `AuthService.php:741-800`
- T-12: `ApiController.php:1191-1212`; `app/Services/AppealService.php`
- T-13: `ApiController.php:1174-1186`; `app/Services/LecturerReportingService.php:471-529`
- T-14: `ApiController.php:565-601`; `AdminDashboardController.php:433-450`
- T-15: `app/Services/Ai/Guardrails/OutputSanitizer.php:21-79`
- T-16: `app/Services/Ai/AiGatewayService.php:305-317` (hanya `ai_messages`)
- T-20: `app/Http/Controllers/AdminUserController.php:87,295`; `app/Models/User.php:34-47`
- T-21: `routes/web.php:15,28`; `routes/admin.php:16,102`; `app/Http/Controllers/PageController.php:445-460`; `resources/views/admin/masuk.blade.php:41`
- T-23: `ChallengeScoringService.php:640-712,805-818`; `LecturerReportingService.php:296-303`
- T-24: `app/Services/AdminAuditService.php:16-195`; `config/database.php:65-73`; `AdminChallengeController.php:293-296,337-340`; `app/Http/Middleware/AdminAuditMiddleware.php:20-58`
- T-25: `infra/caddy/Caddyfile`; `resources/views/admin/**` (skrip CDN)
- T-26: `app/Services/Ai/Providers/GeminiAiProvider.php:83-89`; `AiGatewayService.php:393-460`
- T-27: `ApiController.php:1005-1090`; `public/js/prompt-bar.js:700-712`
- T-28: `ApiController.php:1375-1389`; `app/Services/ThreatIntelligenceService.php:44-52`
- T-29: `AdminUserController.php:465-486`
- T-30: `CryptoService.php:103-230`
