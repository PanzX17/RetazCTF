<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\ChallengeDescriptorService;
use App\Services\CryptoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public const SEED_JOIN_TOKEN = 'KCL-IF4021WEB';
    public const SEED_STUDENT_PASSWORD = 'Mahasiswa123!';

    private ?string $adminTotpSecret = null;

    public function run(): void
    {
        $crypto = app(CryptoService::class);
        $descriptorService = app(ChallengeDescriptorService::class);
        $correlationId = (string) Str::uuid();
        $now = now()->utc()->format('Y-m-d H:i:s.v');
        $demoPasswordHash = password_hash(self::SEED_STUDENT_PASSWORD, PASSWORD_BCRYPT);

        DB::transaction(function () use ($crypto, $correlationId, $now, $demoPasswordHash): void {
            // 1. Dosen Pengampu
            $lecturerEmail = 'dosen.pengampu@kampus.ac.id';
            $existingLecturer = DB::table('users')->where('email', $lecturerEmail)->first();
            $lecturerId = $existingLecturer ? (string) $existingLecturer->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, status, tos_accepted_at,
                    research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Dr. Hendra Wijaya, M.Kom.', 'google-sub-dosen-hendra', 'dosen',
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

            // 2. Kelas awal
            $existingClass = DB::table('classes')
                ->where('lecturer_id', $lecturerId)
                ->where('name', 'Keamanan Aplikasi Web A')
                ->first();
            $classId = $existingClass ? (string) $existingClass->id : (string) Str::uuid();

            if (! $existingClass) {
                DB::table('classes')->insert([
                    'id' => $classId,
                    'name' => 'Keamanan Aplikasi Web A',
                    'period' => 'Genap 2026/2027',
                    'lecturer_id' => $lecturerId,
                    'correlation_id' => $correlationId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::statement(
                "INSERT IGNORE INTO class_memberships (id, user_id, class_id, role_in_class, correlation_id)
                 VALUES (?, ?, ?, 'dosen', ?)",
                [(string) Str::uuid(), $lecturerId, $classId, $correlationId]
            );

            // 3. Token kelas aktif (berlaku 7 hari)
            $tokenHash = $crypto->sha256Hex(self::SEED_JOIN_TOKEN);
            $existingToken = DB::table('class_join_tokens')->where('token_hash', $tokenHash)->first();
            $tokenId = $existingToken ? (string) $existingToken->id : (string) Str::uuid();
            $expiresAt = now()->utc()->addDays(7)->format('Y-m-d H:i:s.v');

            DB::statement(
                'INSERT INTO class_join_tokens (
                    id, class_id, token_hash, token_prefix, expires_at, max_uses, used_count, created_by, correlation_id
                ) VALUES (?, ?, ?, ?, ?, 1000, 0, ?, ?)
                ON DUPLICATE KEY UPDATE
                    expires_at = VALUES(expires_at),
                    max_uses = 1000,
                    used_count = 0,
                    revoked_at = NULL',
                [
                    $tokenId,
                    $classId,
                    $tokenHash,
                    substr(self::SEED_JOIN_TOKEN, 0, 8),
                    $expiresAt,
                    $lecturerId,
                    $correlationId,
                ]
            );

            // 4. Mahasiswa contoh
            $studentEmail = 'nadia.pratama@mhs.kampus.ac.id';
            $existingStudent = DB::table('users')->where('email', $studentEmail)->first();
            $studentId = $existingStudent ? (string) $existingStudent->id : (string) Str::uuid();

            DB::statement(
                "INSERT INTO users (
                    id, email, email_verified_at, password_hash, full_name, google_sub, role, profession, status, skill_level,
                    tos_accepted_at, research_consent, research_consent_at, research_pseudonym, correlation_id
                ) VALUES (?, ?, ?, ?, 'Nadia Pratama', 'google-sub-mhs-nadia', 'mahasiswa', 'Mahasiswa',
                    'active', 'Pemula', ?, 1, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    full_name = VALUES(full_name),
                    password_hash = VALUES(password_hash),
                    email_verified_at = COALESCE(users.email_verified_at, VALUES(email_verified_at)),
                    status = 'active',
                    tos_accepted_at = COALESCE(users.tos_accepted_at, VALUES(tos_accepted_at)),
                    research_pseudonym = VALUES(research_pseudonym)",
                [
                    $studentId,
                    $studentEmail,
                    $now,
                    $demoPasswordHash,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($studentId),
                    $correlationId,
                ]
            );

            DB::statement(
                "INSERT IGNORE INTO class_memberships (
                    id, user_id, class_id, role_in_class, joined_via_token_id, correlation_id
                ) VALUES (?, ?, ?, 'mahasiswa', ?, ?)",
                [(string) Str::uuid(), $studentId, $classId, $tokenId, $correlationId]
            );

            // 5. Admin SOC contoh dengan MFA wajib
            $adminEmail = 'admin.soc@kampus.ac.id';
            $existingAdmin = DB::table('users')->where('email', $adminEmail)->first();
            $adminId = $existingAdmin ? (string) $existingAdmin->id : (string) Str::uuid();
            // Random per run; shown once in the terminal and never stored in plain text.
            $adminTotpSecret = $this->adminTotpSecret = $crypto->generateMfaSecret();
            $encryptedMfa = $crypto->encryptMfaSecret($adminTotpSecret);

            DB::statement(
                "INSERT INTO users (
                    id, email, full_name, google_sub, role, status,
                    tos_accepted_at, research_consent, research_consent_at,
                    research_pseudonym, mfa_secret_encrypted, mfa_enabled, correlation_id
                ) VALUES (?, ?, 'Bima Santoso', 'google-sub-admin-bima', 'admin', 'active',
                    ?, 0, ?, ?, ?, 1, ?)
                ON DUPLICATE KEY UPDATE
                    mfa_secret_encrypted = VALUES(mfa_secret_encrypted),
                    mfa_enabled = 1,
                    status = 'active',
                    research_pseudonym = VALUES(research_pseudonym)",
                [
                    $adminId,
                    $adminEmail,
                    $now,
                    $now,
                    $crypto->deriveResearchPseudonym($adminId),
                    $encryptedMfa,
                    $correlationId,
                ]
            );
        });

        DB::statement(
            'UPDATE class_join_tokens t
             SET used_count = (
                 SELECT COUNT(*) FROM class_memberships cm WHERE cm.joined_via_token_id = t.id
             )
             WHERE t.token_hash = ?',
            [$crypto->sha256Hex(self::SEED_JOIN_TOKEN)]
        );

        $descriptorService->syncDescriptorsToDatabase($correlationId);

        if ($this->adminTotpSecret !== null) {
            $this->command?->warn('Rahasia TOTP admin contoh (hanya tampil sekali, catat sekarang): '.$this->adminTotpSecret);
        }
    }
}
