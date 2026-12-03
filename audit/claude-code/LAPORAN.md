# LAPORAN AUDIT QA Kancil (claude-code)

Tanggal: 2026-11-20. Peninjau hanya membaca kode; tidak ada kode, migrasi, konfigurasi, atau dokumen rancangan yang diubah.

## 1. Ringkasan eksekutif
- Cakupan: 68 persyaratan. SESUAI 38% (26), SEBAGIAN 38% (26), BERBEDA 4% (3), BELUM ADA 15% (10), TIDAK TERVERIFIKASI 4% (3).
- Temuan: 2 Kritis, 8 Tinggi, 12 Sedang, 7 Rendah (29 total).
- Tes: TIDAK DIJALANKAN (apps/web/.env.testing tidak ada, CC-011). php -l: tanpa galat sintaks; Pint: gagal 88 berkas; PHPStan tidak terpasang; composer/npm audit tidak dijalankan (butuh jaringan).
- Paling mendesak: 1) CC-001 flag bocor ke peramban; 2) CC-002 runner patch menjalankan kode mahasiswa di host tanpa sandbox; 3) CC-005 sesi pendek admin dapat dilewati (disusul CC-003 rahasia bawaan di kode).
- Kesimpulan: rumus skor, tangga petunjuk, IDOR sampel, audit berantai, dan zona data prompt sudah benar; yang belum layak dipakai mahasiswa adalah kebocoran flag, runner tanpa sandbox, dan alur belajar Pahami-Briefing-Jelaskan yang belum ada.

## 2. Matriks keterlacakan
| ID | Persyaratan (ringkas) | Sumber dokumen | Status | Bukti (file:baris atau tes) | Catatan |
|---|---|---|---|---|---|
| R-001 | Platform dan lab dua node; kode platform tidak mengakses Docker | AGENTS.md #2; perancangan §7 | SESUAI | grep 'docker' di apps/web/app: hanya kata kunci di TopicClassifier.php dan LandingPartnerService.php, tidak ada klien Docker |  |
| R-002 | Orchestrator hanya API sempit (spawn/extend/kill/status) dan hanya challenge_id dari allowlist | AGENTS.md #2; perancangan §8 | SESUAI | services/orchestrator/src/orchestrator.ts:91-94, 33-50 | Allowlist cadangan di :38-47 di-hardcode 4 id |
| R-003 | Platform-orchestrator memakai autentikasi service-to-service bertanda tangan | perancangan §8 | SEBAGIAN | orchestrator/src/auth.ts:56-80 (HMAC, selisih waktu 60 dtk); OrchestratorClient.php:55-64 | Tanpa nonce (replay dalam 60 dtk); rahasia punya nilai bawaan di kode (CC-003) |
| R-004 | Tidak ada rahasia di repositori; semua lewat env; ada .env.example tanpa nilai asli | AGENTS.md #3 | SEBAGIAN | .gitignore:21 mengabaikan .env; .env.example tersedia; tetapi CryptoService.php:49,59,70,243, OrchestratorClient.php:39, auth.ts:13 memuat nilai bawaan [DISENSOR] | CC-003 |
| R-005 | Jangan mencatat key API, flag, atau token ke log | AGENTS.md #3 | TIDAK TERVERIFIKASI | AdminAuditService.php:206-229 menyensor kunci password/secret/token/key/flag; SecurityLogService tidak diaudit mendalam | Pemeriksaan log runtime tidak dilakukan |
| R-006 | Flag dinamis HMAC per pengguna per bilik, dibangkitkan orchestrator | AGENTS.md #4; perancangan §4; KEPUTUSAN 10 | SESUAI | orchestrator/src/orchestrator.ts:~58-75 (generateDynamicFlag); CryptoService.php:232-250 | Platform juga bisa membangkitkan flag yang sama (lihat R-007) |
| R-007 | Platform hanya menyimpan hash flag | AGENTS.md #4; perancangan §4 | SEBAGIAN | lab_instances.flag_hash dipakai (ChallengeScoringService.php:714-725); namun platform memegang FLAG_HMAC_SECRET dan membangkitkan ulang flag (CryptoService.php:232, ChallengeScoringService.php:242) | CC-001, CC-004 |
| R-008 | Flag, jawaban, dan isi petunjuk tidak pernah dikirim ke peramban sebelum waktunya | AGENTS.md Konsep; KEPUTUSAN 10; review-alur K1 | BERBEDA | ChallengeScoringService.php:242 dan :408 mengembalikan stubSimulatedFlag; tantangan-show.blade.php:408 dan :906 menampilkannya; orchestrator.ts:245, server.ts:181 | CC-001 (Kritis). Teks petunjuk yang belum dibuka memang tidak dikirim (:195-205) |
| R-009 | Perbandingan flag dengan waktu konstan | perancangan §4 | SESUAI | ChallengeScoringService.php:725, 818 memakai hash_equals via constantTimeEquals |  |
| R-010 | Flag milik orang lain ditolak dan dicatat sebagai sinyal tinjauan | perancangan §4, §6 | SESUAI | ChallengeScoringService.php:812-865 (verdict foreign_flag, security event severity high); ApiController.php:900-908 mencatat ke AutoBan | Pesan galat mengonfirmasi 'flag milik pengguna lain' (oracle kecil) |
| R-011 | Batas kirim flag 5/menit/pengguna/tantangan dengan penundaan bertahap | perancangan §4 | SEBAGIAN | ChallengeScoringService.php:640-712 (429 setelah 5); penundaan hanya angka delayMs di respons; ApiController.php:884-888 memakai tarpit IP | Hitung-lalu-sisip tanpa kunci: permintaan paralel dapat melewati batas (CC-017) |
| R-012 | Rumus S = P x (1 - d_hint) + A dengan d_hint 0/10/25/40% | perancangan §6; KEPUTUSAN 8 | SESUAI | ChallengeScoringService.php:32-75 (nilai bawaan 0,10/0,25/0,40; clamp tingkat 0-3; A=50% P) | Lulus pembacaan kode; tes tidak dijalankan |
| R-013 | A = 50% P hanya jika verifikasi patch lulus | perancangan §6 | SEBAGIAN | ChallengeScoringService.php:1018-1035 memberi A untuk setiap kiriman 'passed', termasuk Jalur 1 tunjuk baris (patch-runner.ts:139-185) | CC-014 |
| R-014 | Mode kelas: poin tetap, tanpa decay | perancangan §6 | SESUAI | calculateScore tidak memakai waktu/decay (ChallengeScoringService.php:58-75) |  |
| R-015 | Bonus First Blood kecil, diukur dari waktu bilik aktif | perancangan §6 | BELUM ADA | grep 'first blood' di app/ dan resources/views: tidak ada | Fitur kecil, bukan nilai akademik |
| R-016 | Tangga petunjuk 3 tingkat berurutan, potongan dari server, isi hanya dikirim setelah dibuka | perancangan §3; KEPUTUSAN 8 | SESUAI | ChallengeScoringService.php:195-205 (teks null bila belum dibuka), unlockHint :549-610 (prasyarat tingkat) |  |
| R-017 | Tiga petunjuk per TUGAS, potongan ditetapkan pembuat dalam batas admin | KEPUTUSAN 8; 05-peran-ai §6 | SEBAGIAN | Petunjuk dibuka per tantangan (hint_unlocks), potongan dari env global (ChallengeScoringService.php:32-40). Tabel tasks/hints/hint_openings ada (migrations/0010) tetapi tidak dibaca kode mahasiswa | CC-009 |
| R-018 | Satu modul = Pahami, Briefing, Lab, Perbaiki, Jelaskan | KEPUTUSAN 4 | BELUM ADA | routes/web.php:9-33 tidak punya rute Pahami/Briefing/Jelaskan; grep 'Pahami\|Briefing' di views hanya di banding/admin dan teks tombol | Hanya Lab dan Perbaiki yang ada. CC-009 |
| R-019 | Satu layar satu tugas; layar lab 3 zona (Misi, Bilik, Bantuan) dan satu tombol utama; <=3 blok per layar | KEPUTUSAN 7; AGENTS.md | BELUM ADA | tantangan-show.blade.php masih tata letak dua panel (review-alur-pengguna.md §4 baris 11); tidak ada layar 3 zona | CC-009 |
| R-020 | Nilai dan kemajuan terpisah: selesai dengan semua petunjuk tetap membuka tugas berikutnya | KEPUTUSAN 9 | BELUM ADA | task_progress hanya dihapus (AdminUserController.php:500), tidak pernah dibaca/ditulis oleh alur mahasiswa; tidak ada urutan tugas | CC-009. user_scores hanya per tantangan |
| R-021 | Jawaban tugas jaringan diacak per bilik (jenis angka_acak) | KEPUTUSAN 10; 05-peran-ai §6 | BELUM ADA | ChallengeYamlValidator.php:165 hanya memvalidasi nama jenis; tidak ada pembangkit nilai per bilik |  |
| R-022 | Tangga T0-T4 termasuk Kotak Serang (terminal Kali di peramban) | KEPUTUSAN 5, 6 | BELUM ADA | grep 'kotak serang\|terminal' di app/ dan orchestrator: tidak ada fitur terminal peramban | Sesuai 'future work' di perancangan §2 tetapi KEPUTUSAN 5 menjadikannya bagian tangga |
| R-023 | Siklus bilik: state machine, satu bilik aktif per pengguna per tantangan, reaper idempoten, TTL | perancangan §8 | SEBAGIAN | orchestrator/src/state-machine.ts, reaper.ts, tes di orchestrator/tests; spawn platform memeriksa bilik aktif tanpa kunci (ChallengeScoringService.php:339-345) | Tes Vitest tidak dijalankan. lab_instances hanya punya INDEX non-unik (migrations/0002: idx_lab_instances_user_challenge), jadi kunci unik satu-bilik-aktif tidak ditegakkan database |
| R-024 | Sandbox bilik: gVisor, cap-drop ALL, no-new-privileges, rootfs baca-saja, pids/memori/CPU terbatas | perancangan §11; ADR 3 | SEBAGIAN | orchestrator/src/sandbox.ts:130-155 memuat parameter, tetapi :141 jatuh ke runc bila gVisor tidak ada | CC-010 |
| R-025 | Tanpa --privileged, --net=host, mount docker.sock | perancangan §11; catatan-keamanan §3 | SESUAI | orchestrator/src/sandbox.ts:157-175 (validateSafeContainerConfig) |  |
| R-026 | Jaringan internal per bilik, egress ditolak (DOCKER-USER), blok metadata cloud | perancangan §11 | TIDAK TERVERIFIKASI | orchestrator.ts:~171 (internal:true); infra/firewall/setup-firewall.sh ada | Perintah jaringan/Docker tidak boleh dijalankan; efektivitas tidak terbukti |
| R-027 | Kode tak tepercaya (patch) hanya berjalan di runner ber-sandbox, tanpa jaringan, dengan batas waktu dan sumber daya | AGENTS.md #9; perancangan §4, §11 | BERBEDA | orchestrator/src/patch-runner.ts:526-538 menjalankan execFile(php) langsung di host dengan env: {...process.env}; tidak ada kontainer/--net=none/disable_functions | CC-002 (Kritis) |
| R-028 | Batas diff 10 KB/100 baris dan allowlist berkas Analisis Kode | catatan-keamanan §2 | SESUAI | ChallengeScoringService.php:978-983 (10240 B); patch-runner.ts:140-160 (allowlist berkas) | Batas 100 baris tidak diperiksa ulang di sisi platform |
| R-029 | Analisis Kode: eksploit harus gagal dan uji fungsional harus lulus | perancangan §4 | SEBAGIAN | patch-runner.ts (harness PHP + spesifikasi uji); ChallengeScoringService.php:1000-1015 | Berjalan di host, bukan sandbox (R-027). Tes patch-runner.test.ts tidak dijalankan |
| R-030 | 8-12 tantangan; verifikasi patch untuk 4-6 | perancangan §2, §15 | SEBAGIAN | challenges/ berisi 6 folder (00,01,02,03,04,07) + 1 YAML di apps/web/database/challenges | Di bawah batas bawah 8. CC-021 |
| R-031 | Pendaftaran lewat token kelas dengan email kampus | perancangan §3 | BERBEDA | ApiController.php:137-190 (publicRegister) membuka pendaftaran tanpa token; AuthService.php:741-800 tidak memverifikasi email | CC-019. Keputusan belum tercatat di KEPUTUSAN.md |
| R-032 | Peran Dosen tidak dapat dipilih sendiri saat mendaftar | perancangan §3; review K2 | SESUAI | AuthService.php:~802 ($role = 'mahasiswa') | K2 pada review-alur sudah tertutup |
| R-033 | Aturan Main dan consent riset terpisah, tidak dicentang otomatis | perancangan §3, §12; KEPUTUSAN 19-20; review K3 | SESUAI | AuthService.php:555-558 (Google) dan registerPublicAccount :741+ memberi status pending_onboarding, tos null, research_consent 0 | K3 sudah tertutup |
| R-034 | Placement quiz menentukan Tingkat 0/1 | perancangan §3 | SEBAGIAN | PageController.php:370-386, ApiController.php:1319+ | Tidak diperiksa apakah wajib (gerbang) di Beranda |
| R-035 | Login Google untuk identitas; formulir email-sandi berfungsi | perancangan §7; review K4 | SEBAGIAN | Google: ApiController.php:275-420. Kata sandi: satu-satunya password_verify ada di devCallback (ApiController.php:473) yang hanya aktif lokal (DevAdminMock.php:14-26) | CC-006 |
| R-036 | Batas laju atomik untuk login/daftar/token | AGENTS.md Teknologi; perancangan §6 | SESUAI | RateLimitService.php:47-75 (transaksi + SELECT ... FOR UPDATE) | Tes RateLimitTest (2) tidak dijalankan |
| R-037 | Otorisasi berbasis pemilik objek (cegah IDOR) | AGENTS.md #6 | SESUAI | ClassService.php:359-375 (403 + event), LecturerReportingService verifyClassAccess :86; tests/Feature/AuthzAndIdorTest.php (3 tes) | Diperiksa sampel, bukan seluruh endpoint |
| R-038 | Semua masukan divalidasi di server dengan skema; kueri berparameter | AGENTS.md #6 | SEBAGIAN | Kueri berparameter di seluruh sampel (DB::select dengan ?). Validasi API memakai cast manual (ApiController.php:1005-1008), hanya panel admin memakai $request->validate | CC-020 |
| R-039 | Flag, solusi, rahasia tidak masuk prompt AI; Mentor hanya menerima petunjuk yang sudah dibuka | AGENTS.md #5; KEPUTUSAN 12; ai.md | SESUAI | ContextBuilder.php:104-165 (daftar putih; hint hanya yang ada di hint_unlocks); AiGatewayAndHygieneTest.php:85-110 | Tes tidak dijalankan |
| R-040 | Konteks dibangun ContextBuilder dari daftar putih per peran | 05-peran-ai §2; ai.md | SESUAI | ContextBuilder.php:36-52 (mode/peran), :168-251 (Penyusun) |  |
| R-041 | OutputGuard memindai pola flag dan nilai jawaban tugas aktif, termasuk base64 dan hex | 05-peran-ai §2; ai.md | SEBAGIAN | OutputSanitizer.php:23-79: regex tetap KANCIL{...} dan rahasia env; tidak ada nilai jawaban tugas, tidak ada varian base64/hex | CC-007 |
| R-042 | Isi pengguna/log/keluaran bilik dibungkus sebagai data tak tepercaya | KEPUTUSAN 16; ai.md | SESUAI | ContextBuilder.php:84-91, 196-203 (tag <untrusted_bilik_content>, tag sisipan dibuang) |  |
| R-043 | Semua panggilan AI lewat satu AiGateway (App\Services\Ai\AiGateway) | KEPUTUSAN 11; AGENTS.md | SEBAGIAN | AiGatewayService.php dipakai dari ApiController dan AdminChallengeController; nama kelas berbeda dari AGENTS.md | Perilaku sesuai, nama berbeda |
| R-044 | Tes memakai FakeProvider, bukan penyedia nyata | AGENTS.md; ai.md | SEBAGIAN | Tes memakai MockAiProvider (AiGatewayAndHygieneTest.php); MockAiProvider juga menjadi penyedia utama bila GEMINI_API_KEY kosong (AiGatewayService.php:62-67) | CC-027 |
| R-045 | Setiap panggilan AI dicatat di ai_queries (peran, model, versi prompt, token, biaya, hasil guard) | ai.md | BELUM ADA | grep 'ai_queries' di app/, database/, migrations/: nol hasil. Hanya ai_messages (AiGatewayService.php:305-317) | CC-008 |
| R-046 | Setiap fitur menulis peristiwa ke learning_events | AGENTS.md; 05-peran-ai §7 | BELUM ADA | grep 'learning_events' di app/, routes/, migrations/: nol hasil | CC-008 |
| R-047 | Kuota per pengguna per hari dan saklar mati AI di konfigurasi admin | ai.md; 05-peran-ai §2; perancangan §5 | SESUAI | AiQuotaService.php; AiGatewayService.php:178-189, 463-490; routes/admin.php:147 |  |
| R-048 | Peran AI Penyusun tantangan dengan pemeriksaan otomatis dan status draf | 05-peran-ai §3; KEPUTUSAN 14 | SEBAGIAN | AiGatewayService.php:393-460; ContextBuilder.php:210-251; ChallengeYamlValidator.php:209-229 (pemindaian kebocoran hanya pola KANCIL{}) | Status draf dan batas 25 kata tidak diperiksa |
| R-049 | Peran AI Evaluator (rubrik 3 butir, skor sebagai saran, kappa, kemiripan) | 05-peran-ai §4; KEPUTUSAN 15 | BELUM ADA | grep 'Evaluator' di app/: tidak ada; tidak ada penyimpanan penjelasan mahasiswa tahap Jelaskan | CC-009 |
| R-050 | Peran AI Asisten dosen dan Penyesuai belajar (ML ringan) | 05-peran-ai §4-5; KEPUTUSAN 17 | BELUM ADA | Tidak ada kode untuk Elo/BKT, prediksi buntu, atau ringkasan kelas AI | Termasuk Fase 9-12 yang belum dikerjakan |
| R-051 | Uji red-team 50 prompt (ai:redteam) target 0 kebocoran | 05-peran-ai §2; perancangan §14 | SEBAGIAN | routes/console.php:59 mendefinisikan kancil:eval-redteam (nama berbeda); scripts/run-redteam-eval.sh | Tidak dijalankan; jumlah 50 prompt tidak dihitung |
| R-052 | Admin: pemilik tunggal | KEPUTUSAN 18 | SEBAGIAN | EnsureAdminOwner.php:51 mencocokkan email pemilik, tetapi AdminUserController.php:87 dan :295 dapat membuat/menaikkan pengguna lain menjadi role admin | CC-012 |
| R-053 | Admin: TOTP wajib | KEPUTUSAN 18 | SESUAI | EnsureAdminTotp.php:80-95; AdminDashboardController.php:171-216 (batas 5 percobaan/akun) | TOTP diimplementasikan sendiri (CC-022) |
| R-054 | Admin: sesi pendek | KEPUTUSAN 18; catatan alur §7 | SEBAGIAN | EnforceAdminShortSession.php:49 hanya menghapus flag sesi Laravel; sessions.mfa_verified tetap 1 selama 8 jam (AuthService.php:20, AdminDashboardController.php:212) sehingga EnsureAdminTotp.php:81-84 tetap lolos | CC-005 |
| R-055 | Gerbang admin /hayo-admin dan 404 untuk non-admin (cloaking) | KEPUTUSAN 3 | SEBAGIAN | /admin* 404 bagi non-pemilik (EnsureAdminOwner.php:26-53). Tetapi /hayo-admin dan /admin/masuk menampilkan halaman beserta email pemilik ke siapa pun (admin/masuk.blade.php:41, AdminDashboardController.php:59); /soc lama mengalihkan non-admin ke Beranda (PageController.php:451-453) | CC-013 |
| R-056 | Audit log berantai-hash, tidak dapat diubah, dapat diverifikasi | KEPUTUSAN 18; perancangan §9 | SEBAGIAN | AdminAuditService.php:16-90 (rantai SHA-256, lockForUpdate), :122-195 verifyChain; trigger anti-UPDATE/DELETE di migrations/0006_admin_dashboard_foundation.sql:28; perintah VerifyAdminAuditCommand | Koneksi mysql_audit memakai kredensial yang sama secara bawaan (config/database.php:65-73); hash tanpa kunci. CC-018 |
| R-057 | Admin tanpa shell, editor kode, atau impersonation | KEPUTUSAN 18 | SESUAI | grep 'impersonat' di app/ dan routes/: nol hasil; rute admin (routes/admin.php:120-149) tidak memuat shell/editor |  |
| R-058 | Pemantauan diumumkan; akses data pribadi tercatat; isi percakapan hanya di mode darurat dengan alasan | KEPUTUSAN 19 | SEBAGIAN | AdminAuditMiddleware.php:24 hanya mencatat POST/PUT/PATCH/DELETE; GET daftar pengguna tidak tercatat. Pembaca isi percakapan tidak ada (hanya agregat, AdminDashboardController.php:291-293). Mode darurat butuh alasan dan TOTP (AdminFoundationTest.php:~186) | CC-018 |
| R-059 | Data penelitian diekspor ter-pseudonim dan hanya dari pengguna ber-consent | KEPUTUSAN 20; perancangan §9 | SESUAI | LecturerReportingService.php:377-390 (WHERE research_consent = 1, pseudonim) |  |
| R-060 | Ban akun/throttle IP bertahap, header proxy hanya dari proxy tepercaya, alur banding | perancangan §11, §12 | SESUAI | AutoBanService.php; TrustProxyService.php; bootstrap/app.php:17-19; AppealService.php; routes/web.php:79-81 | Tes tidak dijalankan |
| R-061 | Tampilan log SOC disanitasi (tanpa {!! !!} untuk data pengguna) | perancangan §10; catatan-keamanan §5 | SESUAI | grep '{!!' di resources/views: hanya partners (safe_svg), app-shell slot, lattice-loader; tidak ada di soc.blade.php atau admin/soc | safe_svg diisi admin; sanitasinya tidak diperiksa mendalam |
| R-062 | Perlindungan CSRF dan SameSite untuk aksi mengubah status | perancangan §10-11 (diuji terhadap CSRF) | SEBAGIAN | bootstrap/app.php:28-30 mengecualikan 'api/*' dari CSRF; cookie SameSite=Lax (AuthService.php:88-95, 106-114); Secure hanya bila COOKIE_SECURE=true (bawaan false) | CC-015 |
| R-063 | Backup basis data harian terenkripsi dan uji restore | perancangan §13 | SEBAGIAN | scripts/backup-db.sh (keluaran .sql.enc, retensi 7 hari), scripts/restore-db.sh | Tidak dijalankan; uji restore tidak terbukti |
| R-064 | Leaderboard per kelas opsional dan bisa disembunyikan | perancangan §3, §6 | SESUAI | routes/web.php:30-31, 75, 77; ApiController.php:1134-1190 |  |
| R-065 | Dashboard SOC dengan kasus dan sinyal | perancangan §11; alur Fase 8b | SESUAI | routes/admin.php:121-124; SocCaseController.php; SocCaseManagementTest.php (8 tes) | Tes tidak dijalankan |
| R-066 | Retensi riwayat chat satu semester | perancangan §12 | SEBAGIAN | routes/console.php: kancil:prune-ai-chats {days?} | Tidak dijadwalkan di kode; hari bawaan tidak diperiksa |
| R-067 | Platform Laravel + MySQL (menggantikan Next.js/PostgreSQL di perancangan) | KEPUTUSAN 2; AGENTS.md Teknologi | SESUAI | apps/web (Laravel 11), migrations/*.sql, tabel rate_limits | perancangan §7 tabel teknologi masih menyebut Next.js/PostgreSQL (dokumen usang) |
| R-068 | Pengujian dijalankan di database kancil_test lewat .env.testing | Instruksi audit; AGENTS.md | TIDAK TERVERIFIKASI | apps/web/.env.testing tidak ada. phpunit.xml:25-26 menetapkan DB_DATABASE=kancil_test, tetapi aturan audit melarang menjalankan tanpa .env.testing | CC-011. Tes tidak dijalankan |

## 3. Tabel temuan
| ID | Keparahan | Judul | Lokasi (file:baris) | Bukti | Dampak | Saran singkat |
|---|---|---|---|---|---|---|
| CC-001 | Kritis | Flag dinamis dikirim ke peramban dan ditampilkan di layar tantangan | ChallengeScoringService.php:242, 408; tantangan-show.blade.php:408, 906; orchestrator/src/orchestrator.ts:245; orchestrator/src/server.ts:181; OrchestratorClient.php:146 | GET /api/challenges/{id} mengisi activeInstance.stubSimulatedFlag dengan flag asli (HMAC) tanpa kondisi lingkungan; respons spawn dan halaman Blade menampilkannya; orchestrator selalu mengembalikan dynamicFlagForTesting | Tantangan jenis flag dapat diselesaikan tanpa menyerang; skor, lencana, waktu selesai, dan data penelitian tidak sah. Melanggar AGENTS #4 dan KEPUTUSAN 10. R-008 | Hapus field dari respons, view, dan orchestrator; ambil flag untuk tes lewat helper khusus tes. Tambahkan tes bahwa respons API tidak memuat pola flag |
| CC-002 | Kritis | Runner patch menjalankan kode mahasiswa langsung di host orchestrator, tanpa sandbox, dengan env rahasia | services/orchestrator/src/patch-runner.ts:526-538 (harness :472-519); scripts/verify-runner-isolation.sh:16-23 | execFile(php) berjalan di cwd sementara pada proses orchestrator dengan env: {...process.env}. Tidak ada kontainer, --net=none, disable_functions, open_basedir, atau pengguna terpisah. Skrip 'bukti isolasi' hanya mencetak teks klaim | Patch mahasiswa (PHP) bisa menjalankan perintah OS, membaca ORCHESTRATOR_API_SECRET/LAB_PROXY_HMAC_SECRET/FLAG_HMAC_SECRET dari environ, membuka koneksi keluar, dan mengambil alih node lab. Melanggar AGENTS #9, perancangan §4 dan §11. R-027 | Jalankan runner di kontainer gVisor tanpa jaringan dengan batas sumber daya dan env bersih; hapus klaim 'terisolasi' dari skrip bukti sampai terbukti |
| CC-003 | Tinggi | Nilai rahasia bawaan tertanam di kode dan dipakai diam-diam bila env kosong | CryptoService.php:49, 59, 70, 243; OrchestratorClient.php:39; orchestrator/src/auth.ts:13 | Tujuh fallback hex tetap [DISENSOR] untuk IP_HASH_SECRET, RESEARCH_PSEUDONYM_SECRET, MFA_ENCRYPTION_KEY, FLAG_HMAC_SECRET, ORCHESTRATOR_API_SECRET, LAB_PROXY_HMAC_SECRET | Jika satu env tidak terisi di produksi, flag dapat dipalsukan, tanda tangan layanan dan tiket bilik dapat dibuat siapa pun yang membaca repositori, dan rahasia TOTP admin dapat didekripsi. Melanggar AGENTS #3. R-004 | Gagal-tertutup: lempar galat saat boot bila env wajib kosong di luar APP_ENV=testing; hapus semua nilai bawaan |
| CC-004 | Tinggi | Platform memalsukan bilik dan flag sendiri bila orchestrator tidak terjangkau | OrchestratorClient.php:99-148 | Setiap ConnectionException memanggil handleLocalDevFallback tanpa memeriksa APP_ENV; fallback membuat instans 'running', menghitung flag dengan FLAG_HMAC_SECRET platform, dan mengembalikan dynamicFlagForTesting | Saat orchestrator mati di produksi, mahasiswa mendapat bilik palsu (tiket 'dev_fallback_ticket') dan flag yang ditampilkan di layar (CC-001); platform memegang rahasia HMAC flag yang seharusnya di orchestrator. R-007 | Batasi fallback ke APP_ENV=local/testing; di produksi kembalikan 503. Pindahkan rahasia HMAC flag hanya ke orchestrator |
| CC-005 | Tinggi | Sesi pendek admin tidak berlaku: status TOTP tersimpan 8 jam di tabel sessions | AuthService.php:20, 135; AdminDashboardController.php:212-215; EnsureAdminTotp.php:81-84; EnforceAdminShortSession.php:49, 128-163 | verifyMfa mengisi sessions.mfa_verified=1 (umur sesi 28800 dtk). EnforceAdminShortSession hanya menghapus flag sesi Laravel, lalu EnsureAdminTotp meloloskan dengan operator ATAU karena ctx.mfaVerified masih true. Permintaan kedua setelah kedaluwarsa sudah lolos (admin_last_activity dihapus). Tes AdminFoundationTest.php:142-168 hanya menguji permintaan pertama | Kuki sesi admin yang dicuri atau terbuka di komputer bersama tetap sah penuh sampai 8 jam tanpa TOTP ulang, berlawanan dengan KEPUTUSAN 18. R-054 | Simpan waktu verifikasi MFA di sessions dan tolak bila lebih tua dari TTL admin; ganti ATAU menjadi cek TTL; tambahkan tes permintaan kedua |
| CC-006 | Tinggi | Login email-kata sandi hanya ada di jalur simulasi lokal; di produksi akun berkata sandi tidak bisa masuk, dan di lokal kata sandi kosong dilewati | ApiController.php:421-433, 470-483; auth-modal.blade.php:80; DevAdminMock.php:14-26 | Satu-satunya password_verify ada di devCallback yang hanya aktif pada APP_ENV local/testing + opt-in + loopback. Pada :472 pemeriksaan hanya jalan bila $password !== '' | Produksi: pendaftaran /daftar membuat akun berkata sandi yang tidak pernah bisa masuk. Lokal: masuk sebagai pengguna mana pun cukup dengan mengosongkan kata sandi. R-035 | Pilih Google saja (hapus kata sandi dari daftar publik) atau buat endpoint masuk sungguhan dengan verifikasi hash, batas laju, dan kata sandi wajib |
| CC-007 | Tinggi | OutputGuard tidak memindai nilai jawaban tugas aktif dan varian base64/hex | Guardrails/OutputSanitizer.php:23-79 | Hanya regex tetap /KANCIL\{...\}/ dan pencocokan rahasia env; tidak menerima tugas aktif, tidak ada varian kodean | Jawaban non-flag (angka port, kata kunci) dan flag yang dikodekan base64/hex lolos ke mahasiswa. Melanggar 05-peran-ai §2 dan ai.md. R-041 | Teruskan nilai jawaban tugas aktif ke guard; periksa bentuk mentah, base64, hex; tambahkan tes |
| CC-008 | Tinggi | Tabel ai_queries dan learning_events tidak ada | grep di app/, routes/, database/migrations/, migrations/: nol hasil | Hanya ai_messages yang ditulis (AiGatewayService.php:305-317); tidak ada catatan peran, model, versi prompt, biaya, hasil guard, maupun peristiwa pembelajaran | Evaluasi skripsi (H1-H3, metrik per peran AI) tidak punya data; melanggar ai.md dan AGENTS.md. R-045, R-046 | Buat migrasi dan penulis peristiwa sesuai 05-peran-ai §7; isi ai_queries di AiGatewayService |
| CC-009 | Tinggi | Alur belajar inti (Pahami, Briefing, Jelaskan, tugas berurutan, petunjuk per tugas, nilai dan kemajuan terpisah) belum ada di sisi mahasiswa | routes/web.php:9-33; AdminUserController.php:500; tantangan-show.blade.php (1613 baris) | Skema tasks/hints/task_progress/hint_openings ada (migrations/0010) dan editor admin menulisnya (AdminChallengeController.php:264), tetapi tidak ada kode yang membaca task_progress/hint_openings untuk mahasiswa; tidak ada rute Pahami/Briefing/Jelaskan; Evaluator tidak ada | KEPUTUSAN 4, 7, 8, 9 dan peran Evaluator belum terpenuhi; layar tantangan masih tata letak lama. R-018 sampai R-020, R-049 | Selesaikan Fase 9b-9f sebagai satu sub-fase per layar dan hubungkan ke tabel tugas |
| CC-010 | Tinggi | Orchestrator turun ke runc bila gVisor tidak terpasang (gagal-terbuka) | orchestrator/src/sandbox.ts:141; orchestrator.ts:167-168 | runtime: useGvisor ? 'runsc' : 'runc'; hasGvisorRuntime() yang false tidak menghentikan spawn | Node lab tanpa runsc tetap menjalankan bilik rentan dengan runtime biasa tanpa peringatan; melanggar ADR 3. R-024 | Di produksi tolak spawn bila runsc tidak ada; fallback runc hanya untuk APP_ENV=development dan berlabel |
| CC-011 | Sedang | Tes PHP tidak dapat dijalankan secara sah: apps/web/.env.testing tidak ada | apps/web/ (ls), phpunit.xml:25-26 | phpunit.xml menetapkan DB_DATABASE=kancil_test, tetapi file .env.testing yang diwajibkan aturan audit tidak ada, sehingga tes tidak dijalankan | Tidak ada bukti lulus/gagal dari audit ini; ketergantungan pada angka '58 tes' di dokumen usang | Buat .env.testing (tanpa rahasia) yang mengarah ke kancil_test dan catat di README |
| CC-012 | Sedang | Admin tambahan dapat dibuat dan lolos requireRole walau KEPUTUSAN 18 menetapkan pemilik tunggal | AdminUserController.php:87, 295; AuthService.php:268; ApiController.php:1291, 1262 | Peran 'admin' diterima pada store/update; /api/soc/summary dan /api/appeals/{id}/review hanya memeriksa role admin + mfa_verified, bukan email pemilik | Pengguna admin kedua (tanpa akses /admin) tetap dapat memanggil endpoint API SOC/banding bila lolos MFA | Hapus 'admin' dari daftar peran yang dapat diberikan; periksa AdminOwner di requireRole untuk peran admin |
| CC-013 | Sedang | Halaman masuk admin terbuka dan menampilkan email pemilik; /soc lama tidak 404 | admin/masuk.blade.php:41, 64-66; AdminDashboardController.php:36-61; PageController.php:445-453; routes/web.php:15 dan routes/admin.php:102 | /hayo-admin dan /admin/masuk merender halaman untuk siapa pun bila ADMIN_OWNER_EMAIL terisi, termasuk email pemilik; /soc mengalihkan non-admin ke '/' sehingga keberadaannya terlihat | Email target (pemilik) terbuka untuk serangan phishing dan brute force; cloaking KEPUTUSAN 3 hanya sebagian. R-055 | Jangan cetak email; tampilkan tombol Google tanpa identitas; beri 404 pada /soc lama atau hapus; hapus rute duplikat |
| CC-014 | Sedang | Poin A (50% P) diberikan untuk Jalur 1 tunjuk baris tanpa verifikasi patch, dan tebakan baris tidak dibatasi | ChallengeScoringService.php:1018-1035; patch-runner.ts:139-200 | Setiap kiriman bernilai passed memicu A; Jalur 1 lulus bila baris benar dan penjelasan >=20 karakter. Tidak ada batas percobaan di submitCodeAnalysis (ApiController.php:945-970) | Mahasiswa mendapat 50% poin tambahan dengan mencoba nomor baris satu per satu dan menulis penjelasan asal; berbeda dari perancangan §6 ('hanya jika verifikasi patch lulus'). R-013 | Beri A hanya untuk patch lulus (Jalur 1 cukup lencana); batasi percobaan per tantangan |
| CC-015 | Sedang | CSRF dimatikan untuk seluruh /api/*; cookie sesi tidak Secure secara bawaan | bootstrap/app.php:28-30; AuthService.php:101-114 (COOKIE_SECURE bawaan false) | Semua POST/DELETE API (kirim flag, patch, token kelas, banding) hanya bergantung pada SameSite=Lax dan sesi kuki bertoken | Perlindungan CSRF bergantung pada perilaku peramban; kuki sesi dapat bocor lewat HTTP jika COOKIE_SECURE tidak diset. R-062 | Wajibkan token CSRF atau pemeriksaan Origin untuk /api/*; Secure=true di produksi |
| CC-016 | Sedang | Endpoint threat-intelligence tanpa autentikasi dapat memaksa pengambilan feed eksternal | ApiController.php:1375-1389; ThreatIntelligenceService.php:44-52 | ?refresh=1 menghapus cache dan memanggil feed luar pada setiap permintaan, tanpa login atau batas laju | Siapa pun dapat membanjiri node platform dengan permintaan keluar dan menghabiskan waktu worker | Wajibkan login dan batasi refresh ke admin atau job terjadwal |
| CC-017 | Sedang | Batas kirim flag tidak atomik, penundaan bertahap hanya informasional, dan pemindaian flag asing membaca semua bilik | ChallengeScoringService.php:649-712, 805-818; migrations/0002 (idx_lab_instances_flag_hash tidak dipakai) | Hitung lalu sisip tanpa transaksi (permintaan paralel melewati 5/menit); delayMs hanya dikembalikan; WHERE challenge_id = ? AND user_id <> ? memindai seluruh bilik lalu membandingkan satu per satu | Brute force paralel; biaya O(jumlah bilik) per salah kirim. R-011 | Gunakan RateLimitService atomik; cari dengan WHERE flag_hash = ? |
| CC-018 | Sedang | Audit log: kredensial DB yang sama dan hash tanpa kunci; pembacaan data pribadi tidak tercatat | config/database.php:65-73; AdminAuditService.php:99-118; AdminAuditMiddleware.php:24 | mysql_audit mewarisi DB_USERNAME/DB_PASSWORD utama; kalkulasi hash SHA-256 polos tanpa jangkar eksternal; hanya metode POST/PUT/PATCH/DELETE dicatat | Pelaku dengan akses DB dapat menulis ulang seluruh rantai; KEPUTUSAN 19 'akses data pribadi tercatat' tidak terpenuhi untuk GET. R-056, R-058 | Pengguna DB khusus audit hanya INSERT/SELECT; HMAC berkunci atau jangkar berkala; catat GET /admin/pengguna |
| CC-019 | Sedang | Pendaftaran publik terbuka tanpa verifikasi email dan tanpa token kelas; email pemilik dapat didaftarkan lebih dulu | ApiController.php:137-190; AuthService.php:741-800, 366-372 | registerPublicAccount tidak memeriksa kepemilikan email dan tidak menolak email pemilik admin; bootstrap admin hanya terjadi bila belum ada pengguna dengan email itu | Penyerang dapat mendaftarkan email pemilik sebagai mahasiswa sebelum pemilik masuk (akun admin tidak terbentuk); email palsu mengotori data penelitian. Belum dicatat di KEPUTUSAN.md. R-031 | Tolak email pemilik/staf di pendaftaran publik, verifikasi email, dan catat keputusan di KEPUTUSAN.md |
| CC-020 | Sedang | Masukan API tidak divalidasi dengan skema; prompt Pemandu tanpa batas panjang | ApiController.php:1005-1008, 1066-1090; AiGatewayService.php:172-175 | Cast manual (string)$request->input(...); tidak ada panjang maksimum prompt atau untrustedBilikContent | Prompt raksasa menguras kuota token/biaya dan memperlambat guardrail; melanggar AGENTS #6. R-038 | Pakai $request->validate atau skema zod bersama dengan batas panjang |
| CC-021 | Sedang | Jumlah tantangan di bawah target MVP | challenges/ (6 folder), apps/web/database/challenges/ (1 YAML) | 6 tantangan riil, target 8-12 | Cakupan evaluasi kurang; landing menyebut angka berbeda (review-alur §7) | Tambah tantangan atau turunkan klaim |
| CC-022 | Sedang | Kriptografi TOTP dan base32 ditulis sendiri | CryptoService.php:103-230 | generateTotpCode, base32Encode/Decode, verifyTotpCode implementasi sendiri (AES-GCM sudah memakai openssl) | Bertentangan dengan AGENTS #8; risiko cacat halus; tidak ada pembatasan pemakaian ulang kode TOTP dalam jendela | Pakai pustaka mapan (mis. spomky-labs/otphp) dan tolak kode yang sama dua kali |
| CC-023 | Rendah | Orchestrator menyuntik berkas config.php.bak dan flag.txt yang sama ke semua tantangan | orchestrator/src/orchestrator.ts:~186-196 | Daftar injectedFiles hardcode untuk tantangan 01 dipakai tanpa melihat deskriptor | Tantangan lain mendapat berkas yang tidak relevan, dan flag tersimpan di jalur yang tidak dikehendaki desainer | Ambil lokasi injeksi dari deskriptor |
| CC-024 | Rendah | Pint gagal pada 88 berkas; PHPStan/Larastan tidak terpasang | vendor/bin/pint --test | Keluaran: {"tool":"pint","result":"fail"} dengan 88 berkas | Gaya tidak konsisten dan tidak ada analisis tipe | Jalankan pint dalam commit terpisah; tambahkan larastan |
| CC-025 | Rendah | Rute duplikat, middleware tanpa isi, dan pesan TTL yang tidak cocok | routes/web.php:15 dan routes/admin.php:102; EnsureAdminSubdomain.php:17; EnforceAdminShortSession.php:158 vs config/admin.php:9 | /hayo-admin didaftarkan dua kali; EnsureAdminSubdomain hanya return $next; pesan '15 menit' padahal bawaan config 30 | Membingungkan pemelihara dan admin | Hapus duplikat dan kode mati; baca TTL dari config untuk pesan |
| CC-026 | Rendah | Dokumen acuan usang atau bertentangan dengan kode | docs/alur-sistem-kancil.md (subdomain admin.localhost, penalti 15%, bonus 40 poin, '58 tes'); docs/perancangan.md §7 (Next.js/PostgreSQL); KEPUTUSAN 3 (/admin) vs /hayo-admin | Kode memakai /hayo-admin dan potongan 10/25/40, A=50% P, Laravel/MySQL | Penguji skripsi akan menemukan klaim yang tidak sama dengan perilaku | Sinkronkan dokumen atau tandai sebagai riwayat |
| CC-027 | Rendah | Mock AI menjadi penyedia utama saat GEMINI_API_KEY kosong dan penyedia cadangan produksi, tanpa label ke mahasiswa | AiGatewayService.php:62-82; Providers/FallbackAiProvider.php | MockAiProvider/FallbackAiProvider melayani jawaban Pemandu seperti penyedia nyata | Mahasiswa dan data penelitian menganggap jawaban heuristik sebagai jawaban model | Tandai respons mock dan catat penyedia pada ai_queries |
| CC-028 | Rendah | Berkas sangat besar dan pekerjaan belum di-commit | ApiController.php (1395 baris), ChallengeScoringService.php (1086), AuthService.php (1036), tantangan-show.blade.php (1613); git status: 47 entri belum di-commit | Satu kelas menangani banyak tanggung jawab; AGENTS.md meminta satu commit per sub-fase | Sulit ditinjau dan diuji; risiko kehilangan jejak | Pecah per domain dan commit per sub-fase |
| CC-029 | Rendah | Logout mengarahkan ke /masuk yang langsung membuka modal masuk | ApiController.php:563 | redirect('/masuk', 303) | Pengguna merasa dipaksa masuk lagi | Arahkan ke '/' |

## 4. Kutipan kode temuan Kritis dan Tinggi
**CC-001**
```php
// ChallengeScoringService.php:238-243
'remainingMinutes' => $remainingMinutes,
// Khusus stub orchestrator Fase 2: mengembalikan flag simulasi ...
'stubSimulatedFlag' => $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, $prefix),

// tantangan-show.blade.php:408
>{{ $challenge['activeInstance']['stubSimulatedFlag'] ?? '' }}</code>

// orchestrator/src/orchestrator.ts:245
dynamicFlagForTesting: rawFlag,
```

**CC-002**
```ts
// services/orchestrator/src/patch-runner.ts:526-538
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

**CC-003**
```php
// CryptoService.php:240-244 (nilai disensor)
$secret = ... : (string) env(
    'FLAG_HMAC_SECRET',
    '[DISENSOR: hex 64 karakter tetap]'
);
// OrchestratorClient.php:37-40
return $this->getEnvVar('ORCHESTRATOR_API_SECRET', '[DISENSOR: hex 64 karakter tetap]');
// orchestrator/src/auth.ts:11-14
process.env.LAB_PROXY_HMAC_SECRET ?? "[DISENSOR: hex 64 karakter tetap]"

```

**CC-004**
```php
// OrchestratorClient.php:99-102 dan 128-148 (ringkas)
} catch (\Illuminate\Http\Client\ConnectionException $e) {
    return $this->handleLocalDevFallback($method, $path, $body, $corrId);
}
...
$rawFlag = $this->crypto->generateDynamicFlag($userId, $challengeId, $instanceId, 'KANCIL');
...
'labUrl' => "{$labProxyBase}/lab/{$instanceId}?ticket=dev_fallback_ticket",
'dynamicFlagForTesting' => $rawFlag,
```

**CC-005**
```php
// AuthService.php:20
public const SESSION_TTL_SECONDS = 28800; // 8 jam
// AdminDashboardController.php:212
->update(['mfa_verified' => 1]);
// EnforceAdminShortSession.php:49 (saat kedaluwarsa)
$request->session()->forget(['admin_totp_verified', 'admin_last_activity', 'admin_operational_mode']);
// EnsureAdminTotp.php:81-84
$isVerifiedInDb = ! empty($ctx['mfaVerified']);
$isVerifiedInSession = (bool) $request->session()->get('admin_totp_verified', false);
if (! $isVerifiedInDb && ! $isVerifiedInSession) { ... redirect('/admin/mfa'); }
```

**CC-006**
```php
// ApiController.php:470-483
$password = (string) $request->input('password', '');
$userRow = DB::table('users')->where('email', strtolower($email))->first();
if ($userRow !== null && ! empty($userRow->password_hash) && $password !== '') {
    if (! password_verify($password, (string) $userRow->password_hash)) {
        ... 'INVALID_PASSWORD' ...
    }
}
// lalu authenticateWithGoogleIdentity(['emailVerified' => true, ...]) dipanggil tanpa syarat
```

**CC-007**
```php
// Guardrails/OutputSanitizer.php:23-27
if (preg_match('/KANCIL\{[a-zA-Z0-9_\-]{8,64}\}/i', $text)) { ... }
// :40-49 hanya FLAG_HMAC_SECRET, ORCHESTRATOR_API_SECRET, LAB_PROXY_HMAC_SECRET,
//        SESSION_HMAC_SECRET, IP_HASH_SECRET, RESEARCH_PSEUDONYM_SECRET,
//        MFA_ENCRYPTION_KEY, GEMINI_API_KEY (tidak ada nilai jawaban tugas, base64, hex)
```

**CC-008**
```text
$ grep -rn "ai_queries" app database migrations routes   -> (kosong)
$ grep -rn "learning_events" app routes database/migrations migrations   -> (kosong)
// satu-satunya jejak AI: AiGatewayService.php:305-317  INSERT INTO ai_messages ...
```

**CC-009**
```php
// routes/web.php:21-27 (rute halaman mahasiswa)
Route::get('/placement-quiz', ...);  Route::get('/beranda', ...);
Route::get('/tantangan', ...);       Route::get('/tantangan/{challengeId}', ...);
Route::get('/ruang-tanya', ...);
// tidak ada /pahami, /briefing, /jelaskan
$ grep -rn "task_progress\|hint_openings" app   -> hanya DB::table(...)->delete() di
   AdminChallengeController.php:331-332, AdminUserController.php:498-500
```

**CC-010**
```ts
// orchestrator/src/sandbox.ts:136-142
const useGvisor = Boolean(params.hasGvisor);
return {
  useGvisor,
  runtime: useGvisor ? "runsc" : "runc",
  capDrop: ["ALL"],
```

## 5. Hasil alat statis dan tes
- php -l pada seluruh app/routes/config/database/bootstrap/tests: tidak ada galat sintaks. (Peringatan lingkungan: ekstensi `dom` gagal dimuat di LAMPP, bukan temuan kode.)
- vendor/bin/pint --test: `{"tool":"pint","result":"fail"}`, 88 berkas melanggar gaya (CC-024).
- PHPStan/Larastan, Psalm: tidak terpasang; dicatat, tidak dipasang.
- composer audit, npm audit: tidak dijalankan (jaringan); lihat bagian 8.
- php artisan test: TIDAK dijalankan. Alasan: apps/web/.env.testing tidak ada (CC-011). Inventaris statis: 16 berkas Feature dengan sekitar 125 metode tes (AiGatewayAndHygieneTest 9, AdminUserManagementTest 12, AdminFoundationTest 11, AdminOwnerConfigTest 10, AuthAndRegistrationTest 9, PartnerManagementTest 9, UserProfileAndUnifiedFlowTest 9, SocCaseManagementTest 8, LecturerDashboardAndSocTest 7, SecurityHardeningAndPenetrationTest 7, ChallengeAndScoringTest 5, CodeAnalysisAndPatchVerificationTest 5, OrchestratorIntegrationTest 5, AdminChallengeAndAiGeneratorTest 4, AuthzAndIdorTest 3, RateLimitTest 2), tests/Unit kosong, 7 berkas Vitest di services/orchestrator/tests, 9 spesifikasi Playwright di apps/web/e2e.
- Cakupan tes pada area berisiko: flag tidak ada di prompt Mentor (AiGatewayAndHygieneTest.php:85-110), guard keluaran KANCIL{} (:217-222), sesi pendek hanya permintaan pertama (AdminFoundationTest.php:142-168). Tidak ada tes bahwa respons API tidak memuat flag (ChallengeAndScoringTest justru memakai stubSimulatedFlag), tidak ada tes OutputGuard untuk base64/hex atau nilai jawaban, tidak ada tes runner patch dalam sandbox, tidak ada tes paralel untuk batas kirim flag.
- Kualitas struktur: tidak ada kelas Policy Laravel; otorisasi berupa middleware dan requireRole manual; indeks DB memadai untuk jalur utama (flag_submissions idx rate_window, lab_instances idx user_challenge, hint_unlocks UNIQUE, user_scores UNIQUE) kecuali pencarian flag asing (CC-017); penanganan galat memakai AppErrorException dengan pesan Indonesia (baik).

## 6. Hasil penelusuran alur
| Alur | Hasil | Alasan |
|---|---|---|
| a. Pendaftaran dan login | sebagian | Google dan /daftar (peran mahasiswa, onboarding, consent kosong) berfungsi (AuthService.php:741+), tetapi login kata sandi hanya ada di jalur dev (CC-006) |
| b. Modul Pahami > Briefing > Lab > Perbaiki > Jelaskan | sebagian | Hanya Lab dan Perbaiki yang ada; Pahami, Briefing, Jelaskan belum ada (CC-009) |
| c. Flag dan penilaian | sebagian | Rumus S = P x (1 - d_hint) + A (10/25/40; A=50% P) dan tangga 3 petunjuk benar (ChallengeScoringService.php:32-75, 549-610), tetapi flag bocor ke klien (CC-001) dan A diberikan untuk Jalur 1 (CC-014) |
| d. Pemisahan skor dan progres | tidak ada | task_progress tidak dipakai; hanya user_scores per tantangan (CC-009) |
| e. Gerbang admin | sebagian | owner+TOTP+404 pada /admin berfungsi; sesi pendek dapat dilewati (CC-005), email pemilik terbuka (CC-013), admin ganda (CC-012) |
| f. Audit berantai-hash | berfungsi | Rantai, trigger, dan verifyChain ada (AdminAuditService.php:16-195); hardening DB belum (CC-018) |
| g. AiGateway, peran AI, guard, zona data | sebagian | Mentor, ContextBuilder, kuota, saklar mati berfungsi; OutputGuard kurang (CC-007), ai_queries tidak ada (CC-008), Evaluator/Asisten/ML tidak ada |

## 7. Penilaian kebergunaan
**Mahasiswa**
- Mendaftar di /daftar lalu tidak bisa masuk kembali di produksi karena login kata sandi tidak ada (CC-006); tanpa jalur Google yang jelas mereka gagal menyelesaikan tugas pertama.
- Logout membuka modal masuk lagi (CC-029), terasa dipaksa.
- Layar tantangan padat (dua panel, banyak blok; review-alur-pengguna.md §7) dan tidak ada tahap Pahami/Briefing/Jelaskan, sehingga pemula tidak tahu urutan belajar (CC-009).
- Flag terpampang di layar membuat latihan terasa kosong, dan petunjuk menunjuk format `KANCIL{...}` (CC-001).
- Pesan galat berbahasa Indonesia dan batas kirim flag jelas (ChallengeScoringService.php:~690, 718): sisi positif.
- Hanya 6 tantangan (CC-021).
**Dosen**
- Tidak dapat mendaftar sendiri (benar secara keamanan) sehingga harus lewat BOOTSTRAP_LECTURER_EMAILS atau admin (AuthService.php:~463-470); tidak ada petunjuk di UI.
- Dasbor: tiga seksi empat tabel dalam satu halaman (review-alur-pengguna.md §5), belum berbentuk empat tab; fitur ekspor riset ter-pseudonim dan sakelar leaderboard sudah ada.
- Tidak ada Asisten dosen AI dan tidak ada mode ujian/timer di UI.
**Admin**
- Masuk lewat /hayo-admin lalu TOTP; pendaftaran TOTP awal harus lewat perintah server `admin:recover` (AuthService.php:~478), yang tidak dijelaskan di halaman.
- Pesan "batas 15 menit" tidak sama dengan TTL bawaan 30 menit (CC-025), dan sesi sebenarnya 8 jam (CC-005).
- Dua pintu dashboard SOC (/soc lama dan /admin/soc) membingungkan.

## 8. Hal yang tidak bisa diperiksa
- Tes PHPUnit, Vitest, Playwright: tidak dijalankan. .env.testing tidak ada, dan Vitest/Playwright membutuhkan layanan/peramban yang dilarang untuk audit ini.
- composer audit dan npm audit: membutuhkan jaringan; AGENTS.md melarang perintah jaringan tanpa persetujuan.
- PHPStan/Larastan: tidak terpasang (vendor/bin hanya berisi pint dan phpunit).
- Isi .env, nilai rahasia, dan nilai ADMIN_OWNER_EMAIL: tidak dibaca ([DISENSOR]); .env.example hanya dicek namanya.
- Perilaku orchestrator nyata, Docker, gVisor, aturan iptables, dan isolasi jaringan: tidak dijalankan.
- Tampilan di peramban (jumlah blok per layar, kontras, responsif 390/768/1280): tidak diperiksa; hanya struktur Blade.
- Perilaku nyata Gemini dan kualitas jawaban Pemandu; hasil red-team 50 prompt.
- Isi dan kualitas tantangan di challenges/ (soal, solusi referensi) serta sanitasi `safe_svg` logo mitra.
- Penjadwalan backup/prune chat dan uji restore.
- Setiap endpoint ApiController tidak diperiksa satu per satu; IDOR diperiksa sampel.
- Pemeriksaan mendalam SecurityLogService dan AutoBanService hanya sebatas pemakaian.
