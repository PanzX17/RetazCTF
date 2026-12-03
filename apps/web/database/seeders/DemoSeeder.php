<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\ChallengeDescriptorService;
use App\Services\CryptoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public const DEMO_JOIN_TOKEN = 'KCL-CYBER2026';
    public const DEMO_STUDENT_PASSWORD = 'Mahasiswa123!';

    private ?string $adminTotpSecret = null;

    public function run(): void
    {
        $crypto = app(CryptoService::class);
        $descriptorService = app(ChallengeDescriptorService::class);
        $correlationId = (string) Str::uuid();
        $now = now()->utc()->format('Y-m-d H:i:s.v');
        $demoPasswordHash = password_hash(self::DEMO_STUDENT_PASSWORD, PASSWORD_BCRYPT);

        DB::transaction(function () use ($crypto, $correlationId, $now, $descriptorService, $demoPasswordHash): void {
            // 1. Dosen Pengampu Laboratorium
            $lecturerEmail = 'dosen.pengampu@kampus.ac.id';
            $existingLecturer = DB::table('users')->where('email', $lecturerEmail)->first();
            $lecturerId = $existingLecturer ? (string) $existingLecturer->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, status, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Dr. Budi Santoso, M.Kom.', 'google-sub-dosen-budi', 'dosen',
                    'active', ?, 0, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'active',
                    tos_accepted_at = COALESCE(users.tos_accepted_at, VALUES(tos_accepted_at)),
                    research_pseudonym = VALUES(research_pseudonym)",
                [
                    $lecturerId,
                    $lecturerEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($lecturerId),
                    $correlationId,
                ]
            );

            // 2. Kelas Praktikum Keamanan Siber
            $existingClass = DB::table('classes')->where('name', 'Praktikum Keamanan Siber 2026')->first();
            $classId = $existingClass ? (string) $existingClass->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO classes (
                    id, name, period, lecturer_id, correlation_id, leaderboard_enabled
                ) VALUES (?, 'Praktikum Keamanan Siber 2026', '2026/2027 Ganjil', ?, ?, 1)
                ON DUPLICATE KEY UPDATE
                    period = VALUES(period),
                    lecturer_id = VALUES(lecturer_id),
                    leaderboard_enabled = 1",
                [$classId, $lecturerId, $correlationId]
            );

            // 3. Token Bergabung Kelas Praktikum
            $tokenHash = hash('sha256', self::DEMO_JOIN_TOKEN);
            $tokenPrefix = substr(self::DEMO_JOIN_TOKEN, 0, 8);
            $expiresAt = now()->addMonths(12)->utc()->format('Y-m-d H:i:s.v');

            DB::statement(
                'INSERT INTO class_join_tokens (
                    id, class_id, token_hash, token_prefix, expires_at, max_uses, used_count,
                    created_by, correlation_id
                ) VALUES (?, ?, ?, ?, ?, 100, 3, ?, ?)
                ON DUPLICATE KEY UPDATE
                    class_id = VALUES(class_id),
                    expires_at = VALUES(expires_at),
                    max_uses = 100',
                [
                    (string) Str::uuid(),
                    $classId,
                    $tokenHash,
                    $tokenPrefix,
                    $expiresAt,
                    $lecturerId,
                    $correlationId,
                ]
            );

            // 4. Mahasiswa Demo Utama (Akun Baru Siap Praktikum)
            $demoStudentEmail = 'mahasiswa.demo@kampus.ac.id';
            $existingDemoStudent = DB::table('users')->where('email', $demoStudentEmail)->first();
            $demoStudentId = $existingDemoStudent ? (string) $existingDemoStudent->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, profession, status, skill_level, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Mahasiswa Demo', 'google-sub-mhs-demo', 'mahasiswa', 'Mahasiswa',
                    'active', 'Pemula', ?, 1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'active',
                    skill_level = VALUES(skill_level),
                    tos_accepted_at = COALESCE(users.tos_accepted_at, VALUES(tos_accepted_at)),
                    research_pseudonym = VALUES(research_pseudonym)",
                [
                    $demoStudentId,
                    $demoStudentEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($demoStudentId),
                    $correlationId,
                ]
            );

            DB::statement(
                "INSERT INTO class_memberships (
                    id, user_id, class_id, role_in_class, correlation_id
                ) VALUES (?, ?, ?, 'mahasiswa', ?)
                ON DUPLICATE KEY UPDATE role_in_class = 'mahasiswa'",
                [(string) Str::uuid(), $demoStudentId, $classId, $correlationId]
            );

            // 5. Mahasiswa Aktif Laboratorium
            $mhsActiveEmail = 'nadia.pratama@mhs.kampus.ac.id';
            $existingMhs = DB::table('users')->where('email', $mhsActiveEmail)->first();
            $mhsActiveId = $existingMhs ? (string) $existingMhs->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, profession, status, skill_level, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Nadia Pratama', 'google-sub-mhs-nadia', 'mahasiswa', 'Mahasiswa',
                    'active', 'Dasar', ?, 1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'active',
                    skill_level = 'Dasar'",
                [
                    $mhsActiveId,
                    $mhsActiveEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($mhsActiveId),
                    $correlationId,
                ]
            );

            DB::statement(
                "INSERT INTO class_memberships (
                    id, user_id, class_id, role_in_class, correlation_id
                ) VALUES (?, ?, ?, 'mahasiswa', ?)
                ON DUPLICATE KEY UPDATE role_in_class = 'mahasiswa'",
                [(string) Str::uuid(), $mhsActiveId, $classId, $correlationId]
            );

            // 6. Mahasiswa Berprestasi (Tuntas Tantangan 01 & Lencana Penguasaan)
            $mhsAchieverEmail = 'ahmad.fauzi@mhs.kampus.ac.id';
            $existingAchiever = DB::table('users')->where('email', $mhsAchieverEmail)->first();
            $achieverId = $existingAchiever ? (string) $existingAchiever->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, profession, status, skill_level, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Ahmad Fauzi', 'google-sub-mhs-fauzi', 'mahasiswa', 'Mahasiswa',
                    'active', 'Dasar', ?, 1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'active'",
                [
                    $achieverId,
                    $mhsAchieverEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($achieverId),
                    $correlationId,
                ]
            );

            DB::statement(
                "INSERT INTO class_memberships (
                    id, user_id, class_id, role_in_class, correlation_id
                ) VALUES (?, ?, ?, 'mahasiswa', ?)
                ON DUPLICATE KEY UPDATE role_in_class = 'mahasiswa'",
                [(string) Str::uuid(), $achieverId, $classId, $correlationId]
            );

            // Skor Tantangan 01
            DB::statement(
                "INSERT INTO user_scores (
                    id, user_id, challenge_id, base_points, highest_hint_level,
                    hint_deduction_ratio, code_analysis_points, final_score, solved_at, correlation_id
                ) VALUES (?, ?, '01-berkas-cadangan-terlupa', 100, 0, 0, 50, 150, ?, ?)
                ON DUPLICATE KEY UPDATE final_score = 150",
                [(string) Str::uuid(), $achieverId, $now, $correlationId]
            );

            DB::statement(
                "INSERT INTO user_badges (
                    id, user_id, badge_code, badge_name, challenge_id, correlation_id, awarded_at
                ) VALUES (?, ?, 'mastery:01-berkas-cadangan-terlupa', 'Penguasaan: Berkas Cadangan Terlupa', '01-berkas-cadangan-terlupa', ?, ?)
                ON DUPLICATE KEY UPDATE awarded_at = VALUES(awarded_at)",
                [(string) Str::uuid(), $achieverId, $correlationId, $now]
            );

            // 7. Mahasiswa Ditangguhkan Sementara (Pemohon Banding)
            $mhsSuspendedEmail = 'rizky.kurniawan@mhs.kampus.ac.id';
            $existingSuspended = DB::table('users')->where('email', $mhsSuspendedEmail)->first();
            $suspendedId = $existingSuspended ? (string) $existingSuspended->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, profession, status, skill_level, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id,
                    suspension_reason, suspended_until
                ) VALUES (?, ?, ?, ?, 'Rizky Kurniawan', 'google-sub-mhs-rizky', 'mahasiswa', 'Mahasiswa',
                    'suspended', 'Pemula', ?, 1, ?, ?, ?, 'Terdeteksi pengujian batas laju berulang pada portal', DATE_ADD(NOW(), INTERVAL 15 MINUTE))
                ON DUPLICATE KEY UPDATE
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'suspended',
                    suspension_reason = 'Terdeteksi pengujian batas laju berulang pada portal',
                    suspended_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)",
                [
                    $suspendedId,
                    $mhsSuspendedEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($suspendedId),
                    $correlationId,
                ]
            );

            DB::statement(
                "INSERT INTO class_memberships (
                    id, user_id, class_id, role_in_class, correlation_id
                ) VALUES (?, ?, ?, 'mahasiswa', ?)
                ON DUPLICATE KEY UPDATE role_in_class = 'mahasiswa'",
                [(string) Str::uuid(), $suspendedId, $classId, $correlationId]
            );

            $existingAppeal = DB::table('account_appeals')->where('user_id', $suspendedId)->first();
            if (! $existingAppeal) {
                DB::statement(
                    "INSERT INTO account_appeals (
                        id, user_id, reason, status, correlation_id, created_at
                    ) VALUES (?, ?, 'Pengujian otomatis skrip terhadap endpoint melampaui batas kecepatan saat praktikum modul.', 'pending', ?, ?)",
                    [(string) Str::uuid(), $suspendedId, $correlationId, $now]
                );
            }

            // 8. Admin Operasional SOC & MFA
            $adminEmail = 'admin.soc@kampus.ac.id';
            $existingAdmin = DB::table('users')->where('email', $adminEmail)->first();
            $adminId = $existingAdmin ? (string) $existingAdmin->id : (string) Str::uuid();
            // Random per run; shown once in the terminal and never stored in plain text.
            $adminTotpSecret = $this->adminTotpSecret = $crypto->generateMfaSecret();
            $encryptedTotpSecret = $crypto->encryptMfaSecret($adminTotpSecret);

            DB::statement(
                "INSERT INTO users (
                    id, email, full_name, google_sub, role, status, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, mfa_secret_encrypted,
                    mfa_enabled, correlation_id
                ) VALUES (?, ?, 'Admin Operasional SOC', 'google-sub-admin-soc', 'admin',
                    'active', ?, 0, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    role = 'admin',
                    status = 'active',
                    mfa_secret_encrypted = VALUES(mfa_secret_encrypted),
                    mfa_enabled = 1",
                [
                    $adminId,
                    $adminEmail,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($adminId),
                    $encryptedTotpSecret,
                    $correlationId,
                ]
            );

            // 8. Pra-isi Metrik Sistem dan Telemetri SOC
            DB::statement(
                "INSERT INTO system_metrics (
                    id, metric_name, user_id, metric_value, dimensions_json, correlation_id, created_at
                ) VALUES 
                (UUID(), 'active_containers', NULL, 12, '{\"node\":\"lab-01\"}', ?, NOW()),
                (UUID(), 'cpu_usage_pct', NULL, 24.5, '{\"node\":\"lab-01\"}', ?, NOW()),
                (UUID(), 'ram_usage_mb', NULL, 3072, '{\"node\":\"lab-01\"}', ?, NOW()),
                (UUID(), 'spawn_latency_ms', NULL, 28.4, '{\"action\":\"spawn\"}', ?, NOW())",
                [$correlationId, $correlationId, $correlationId, $correlationId]
            );

            // 9. Sinkronisasi Deskriptor Tantangan
            $descriptorService->syncDescriptorsToDatabase($correlationId);
        });

        $this->command?->info('');
        $this->command?->info('================================================================================');
        $this->command?->info('                    KREDENSIAL PENGGUNA DEMO KANCIL LAB');
        $this->command?->info('================================================================================');
        $this->command?->info('Mahasiswa Demo Utama  : mahasiswa.demo@kampus.ac.id  | Password: '.self::DEMO_STUDENT_PASSWORD);
        $this->command?->info('Mahasiswa Aktif       : nadia.pratama@mhs.kampus.ac.id | Password: '.self::DEMO_STUDENT_PASSWORD);
        $this->command?->info('Mahasiswa Berprestasi : ahmad.fauzi@mhs.kampus.ac.id  | Password: '.self::DEMO_STUDENT_PASSWORD);
        $this->command?->info('Mahasiswa Ditangguhkan: rizky.kurniawan@mhs.kampus.ac.id | Password: '.self::DEMO_STUDENT_PASSWORD);
        $this->command?->info('Dosen Pengampu        : dosen.pengampu@kampus.ac.id   | Password: '.self::DEMO_STUDENT_PASSWORD);
        $this->command?->info('Token Kelas Praktikum : '.self::DEMO_JOIN_TOKEN);
        $this->command?->info('================================================================================');
        $this->command?->info('');

        if ($this->adminTotpSecret !== null) {
            $this->command?->warn('Rahasia TOTP admin contoh (hanya tampil sekali, catat sekarang): '.$this->adminTotpSecret);
        }
    }
}
