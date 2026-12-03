<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClassService
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly CryptoService $crypto,
        private readonly RateLimitService $rateLimit,
        private readonly SecurityLogService $securityLog
    ) {}

    /**
     * @param  array<string, mixed>  $rawInput
     * @return array<string, mixed>
     */
    public function validateJoinTokenForRegistration(array $rawInput, ?string $correlationId = null, ?string $ipHash = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $joinToken = isset($rawInput['joinToken']) ? trim((string) $rawInput['joinToken']) : '';

        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $joinToken) !== 1) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'register_invalid_token_format',
                'source' => 'auth',
                'severity' => 'low',
                'ipHash' => $ipHash,
            ]);
            throw new AppErrorException(400, 'INVALID_TOKEN_FORMAT', 'Format token kelas tidak valid.');
        }

        $normalizedToken = strtoupper($joinToken);
        $tokenHash = $this->crypto->sha256Hex($normalizedToken);

        $rows = DB::select(
            'SELECT
                t.id,
                t.class_id,
                t.expires_at,
                t.max_uses,
                t.used_count,
                t.revoked_at,
                c.name AS class_name,
                c.period AS class_period,
                u.full_name AS lecturer_name
             FROM class_join_tokens t
             INNER JOIN classes c ON c.id = t.class_id
             INNER JOIN users u ON u.id = c.lecturer_id
             WHERE t.token_hash = ?',
            [$tokenHash]
        );

        $row = $rows[0] ?? null;
        $now = CarbonImmutable::now('UTC');
        $isExpired = $row !== null && CarbonImmutable::parse((string) $row->expires_at, 'UTC')->lessThanOrEqualTo($now);
        $isQuotaFull = $row !== null && $row->max_uses !== null && (int) $row->used_count >= (int) $row->max_uses;

        if ($row === null || $row->revoked_at !== null || $isExpired || $isQuotaFull) {
            $reason = $row === null
                ? 'not_found'
                : ($row->revoked_at !== null ? 'revoked' : ($isExpired ? 'expired' : 'quota_full'));

            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'register_invalid_token',
                'source' => 'auth',
                'severity' => 'low',
                'ipHash' => $ipHash,
                'metadata' => ['reason' => $reason],
            ]);

            throw new AppErrorException(
                403,
                'INVALID_CLASS_TOKEN',
                'Token kelas tidak ditemukan, sudah kedaluwarsa, atau kuota pendaftarannya telah penuh.'
            );
        }

        return [
            'id' => (string) $row->id,
            'classId' => (string) $row->class_id,
            'className' => (string) $row->class_name,
            'classPeriod' => (string) $row->class_period,
            'lecturerName' => (string) $row->lecturer_name,
            'expiresAt' => CarbonImmutable::parse((string) $row->expires_at, 'UTC')->toIso8601String(),
        ];
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @param  array<string, mixed>  $rawInput
     * @return array<string, mixed>
     */
    public function createClassForLecturer(?array $ctx, array $rawInput, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $verifiedCtx = $this->auth->requireRole($ctx, ['dosen']);

        $name = isset($rawInput['name']) ? trim((string) $rawInput['name']) : '';
        $period = isset($rawInput['period']) ? trim((string) $rawInput['period']) : '';

        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            throw new AppErrorException(400, 'VALIDATION_ERROR', 'Nama kelas minimal 3 karakter.');
        }
        if (mb_strlen($period) < 3 || mb_strlen($period) > 60) {
            throw new AppErrorException(400, 'VALIDATION_ERROR', 'Periode akademik wajib diisi.');
        }

        $classId = (string) Str::uuid();
        $lecturerId = (string) $verifiedCtx['user']['id'];
        $now = CarbonImmutable::now('UTC');
        $nowStr = $now->format('Y-m-d H:i:s.v');

        DB::transaction(function () use ($classId, $name, $period, $lecturerId, $corrId, $nowStr): void {
            DB::table('classes')->insert([
                'id' => $classId,
                'name' => $name,
                'period' => $period,
                'lecturer_id' => $lecturerId,
                'correlation_id' => $corrId,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ]);

            DB::statement(
                "INSERT IGNORE INTO class_memberships (id, user_id, class_id, role_in_class, correlation_id, created_at)
                 VALUES (?, ?, ?, 'dosen', ?, ?)",
                [(string) Str::uuid(), $lecturerId, $classId, $corrId, $nowStr]
            );
        });

        return [
            'id' => $classId,
            'name' => $name,
            'period' => $period,
            'lecturerId' => $lecturerId,
            'createdAt' => $now->toIso8601String(),
            'studentCount' => 0,
        ];
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @param  array<string, mixed>  $rawInput
     * @return array<string, mixed>
     */
    public function createJoinTokenForClass(?array $ctx, array $rawInput, ?string $correlationId = null, ?string $ipHash = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $verifiedCtx = $this->auth->requireRole($ctx, ['dosen']);

        $classId = isset($rawInput['classId']) ? trim((string) $rawInput['classId']) : '';
        $expiresInHours = isset($rawInput['expiresInHours']) ? (int) $rawInput['expiresInHours'] : 168;
        $maxUses = isset($rawInput['maxUses']) && $rawInput['maxUses'] !== null && $rawInput['maxUses'] !== ''
            ? (int) $rawInput['maxUses']
            : null;

        if ($classId === '' || $expiresInHours < 1 || $expiresInHours > 720) {
            throw new AppErrorException(400, 'VALIDATION_ERROR', 'Masukan pembuatan token kelas tidak valid.');
        }

        $classRows = DB::select('SELECT id, lecturer_id FROM classes WHERE id = ?', [$classId]);
        $classRow = $classRows[0] ?? null;
        if ($classRow === null) {
            throw new AppErrorException(404, 'CLASS_NOT_FOUND', 'Kelas tidak ditemukan.');
        }

        $lecturerId = (string) $verifiedCtx['user']['id'];
        if ((string) $classRow->lecturer_id !== $lecturerId) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'unauthorized_access_attempt',
                'source' => 'rbac',
                'severity' => 'high',
                'userId' => $lecturerId,
                'ipHash' => $ipHash,
                'metadata' => [
                    'resource' => 'class_join_token',
                    'targetClassId' => $classId,
                ],
            ]);
            throw new AppErrorException(403, 'FORBIDDEN', 'Anda tidak berhak membuat token untuk kelas milik dosen lain.');
        }

        $rl = $this->rateLimit->consumeRateLimit([
            'action' => 'create_token',
            'subjectKey' => $lecturerId,
            'correlationId' => $corrId,
            'userId' => $lecturerId,
            'ipHash' => $ipHash,
        ]);

        if (! $rl['allowed']) {
            throw new AppErrorException(
                429,
                'RATE_LIMIT_EXCEEDED',
                $this->rateLimit->formatRateLimitErrorMessage('create_token', $rl['retryAfterSeconds'])
            );
        }

        $tokenId = (string) Str::uuid();
        $generated = $this->crypto->generateClassJoinToken();
        $now = CarbonImmutable::now('UTC');
        $expiresAt = $now->addHours($expiresInHours);

        DB::table('class_join_tokens')->insert([
            'id' => $tokenId,
            'class_id' => $classId,
            'token_hash' => $generated['tokenHash'],
            'token_prefix' => $generated['tokenPrefix'],
            'expires_at' => $expiresAt->format('Y-m-d H:i:s.v'),
            'max_uses' => $maxUses,
            'used_count' => 0,
            'revoked_at' => null,
            'created_by' => $lecturerId,
            'correlation_id' => $corrId,
            'created_at' => $now->format('Y-m-d H:i:s.v'),
        ]);

        return [
            'rawToken' => $generated['rawToken'],
            'token' => [
                'id' => $tokenId,
                'classId' => $classId,
                'tokenPrefix' => $generated['tokenPrefix'],
                'expiresAt' => $expiresAt->toIso8601String(),
                'maxUses' => $maxUses,
                'usedCount' => 0,
                'revokedAt' => null,
                'createdAt' => $now->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     */
    public function revokeJoinTokenForClass(?array $ctx, string $classId, string $tokenId, ?string $correlationId = null): void
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $verifiedCtx = $this->auth->requireRole($ctx, ['dosen']);
        $lecturerId = (string) $verifiedCtx['user']['id'];

        $classRows = DB::select('SELECT lecturer_id FROM classes WHERE id = ?', [$classId]);
        $classRow = $classRows[0] ?? null;
        if ($classRow === null || (string) $classRow->lecturer_id !== $lecturerId) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'unauthorized_access_attempt',
                'source' => 'rbac',
                'severity' => 'high',
                'userId' => $lecturerId,
                'metadata' => [
                    'resource' => 'revoke_join_token',
                    'targetClassId' => $classId,
                    'targetTokenId' => $tokenId,
                ],
            ]);
            throw new AppErrorException(403, 'FORBIDDEN', 'Anda tidak berhak mencabut token kelas ini.');
        }

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::update(
            'UPDATE class_join_tokens SET revoked_at = ?, correlation_id = ? WHERE id = ? AND class_id = ?',
            [$nowStr, $corrId, $tokenId, $classId]
        );
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @return list<array<string, mixed>>
     */
    public function getLecturerDashboardData(?array $ctx): array
    {
        $verifiedCtx = $this->auth->requireRole($ctx, ['dosen']);
        $lecturerId = (string) $verifiedCtx['user']['id'];

        $classRows = DB::select(
            "SELECT
                c.id,
                c.name,
                c.period,
                c.lecturer_id,
                c.created_at,
                COALESCE(SUM(CASE WHEN cm.role_in_class = 'mahasiswa' THEN 1 ELSE 0 END), 0) AS student_count
             FROM classes c
             LEFT JOIN class_memberships cm ON cm.class_id = c.id
             WHERE c.lecturer_id = ?
             GROUP BY c.id, c.name, c.period, c.lecturer_id, c.created_at
             ORDER BY c.created_at DESC",
            [$lecturerId]
        );

        if (count($classRows) === 0) {
            return [];
        }

        $classIds = array_map(static fn (object $r): string => (string) $r->id, $classRows);
        $placeholders = implode(', ', array_fill(0, count($classIds), '?'));
        $tokenRows = DB::select(
            "SELECT id, class_id, token_prefix, expires_at, max_uses, used_count, revoked_at, created_at
             FROM class_join_tokens
             WHERE class_id IN ({$placeholders})
             ORDER BY created_at DESC",
            $classIds
        );

        $tokensByClass = [];
        foreach ($tokenRows as $t) {
            $cid = (string) $t->class_id;
            $tokensByClass[$cid][] = [
                'id' => (string) $t->id,
                'classId' => $cid,
                'tokenPrefix' => (string) $t->token_prefix,
                'expiresAt' => CarbonImmutable::parse((string) $t->expires_at, 'UTC')->toIso8601String(),
                'maxUses' => $t->max_uses !== null ? (int) $t->max_uses : null,
                'usedCount' => (int) $t->used_count,
                'revokedAt' => $t->revoked_at !== null ? CarbonImmutable::parse((string) $t->revoked_at, 'UTC')->toIso8601String() : null,
                'createdAt' => CarbonImmutable::parse((string) $t->created_at, 'UTC')->toIso8601String(),
            ];
        }

        $result = [];
        foreach ($classRows as $c) {
            $cid = (string) $c->id;
            $result[] = [
                'id' => $cid,
                'name' => (string) $c->name,
                'period' => (string) $c->period,
                'lecturerId' => (string) $c->lecturer_id,
                'createdAt' => CarbonImmutable::parse((string) $c->created_at, 'UTC')->toIso8601String(),
                'studentCount' => (int) $c->student_count,
                'tokens' => $tokensByClass[$cid] ?? [],
            ];
        }

        return $result;
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function getStudentOverviewForUser(?array $ctx, string $targetUserId, ?string $correlationId = null, ?string $ipHash = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $verifiedCtx = $this->auth->requireRole($ctx, ['mahasiswa']);
        $actorId = (string) $verifiedCtx['user']['id'];

        // Anti-IDOR: mahasiswa A dilarang membaca data mahasiswa B
        if ($actorId !== $targetUserId) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'unauthorized_access_attempt',
                'source' => 'rbac',
                'severity' => 'high',
                'userId' => $actorId,
                'ipHash' => $ipHash,
                'metadata' => [
                    'resource' => 'student_overview',
                    'actorUserId' => $actorId,
                    'targetUserId' => $targetUserId,
                ],
            ]);
            throw new AppErrorException(403, 'IDOR_FORBIDDEN', 'Anda tidak diizinkan membaca data progres milik mahasiswa lain.');
        }

        $rows = DB::select(
            "SELECT
                c.id AS class_id,
                c.name AS class_name,
                c.period,
                u.full_name AS lecturer_name,
                cm.created_at
             FROM class_memberships cm
             INNER JOIN classes c ON c.id = cm.class_id
             INNER JOIN users u ON u.id = c.lecturer_id
             WHERE cm.user_id = ? AND cm.role_in_class = 'mahasiswa'
             ORDER BY cm.created_at DESC",
            [$actorId]
        );

        $enrollments = [];
        foreach ($rows as $r) {
            $enrollments[] = [
                'classId' => (string) $r->class_id,
                'className' => (string) $r->class_name,
                'period' => (string) $r->period,
                'lecturerName' => (string) $r->lecturer_name,
                'joinedAt' => CarbonImmutable::parse((string) $r->created_at, 'UTC')->toIso8601String(),
            ];
        }

        return [
            'userId' => $actorId,
            'email' => (string) $verifiedCtx['user']['email'],
            'fullName' => (string) $verifiedCtx['user']['fullName'],
            'skillLevel' => (string) $verifiedCtx['user']['skillLevel'],
            'researchConsent' => $verifiedCtx['user']['researchConsent'],
            'tosAcceptedAt' => $verifiedCtx['user']['tosAcceptedAt'],
            'enrollments' => $enrollments,
            'completedChallengesCount' => 0,
            'availableChallenges' => [],
            'announcements' => [],
        ];
    }

    /**
     * @param  ?array<string, mixed>  $ctx
     * @return list<array<string, mixed>>
     */
    public function listAdminAuditLogs(?array $ctx, ?string $correlationId = null): array
    {
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $verifiedCtx = $this->auth->requireRole($ctx, ['admin']);
        $actorId = (string) $verifiedCtx['user']['id'];

        $this->securityLog->recordAdminAuditLog([
            'correlationId' => $corrId,
            'actorId' => $actorId,
            'action' => 'read_admin_audit_logs',
            'targetType' => 'admin_audit_logs',
            'targetId' => 'recent',
        ]);

        $rows = DB::select(
            'SELECT id, correlation_id, actor_id, action, target_type, target_id, created_at
             FROM admin_audit_logs
             ORDER BY created_at DESC
             LIMIT 50'
        );

        return array_map(static fn (object $r): array => [
            'id' => (string) $r->id,
            'correlationId' => (string) $r->correlation_id,
            'actorId' => (string) $r->actor_id,
            'action' => (string) $r->action,
            'targetType' => (string) $r->target_type,
            'targetId' => (string) $r->target_id,
            'createdAt' => CarbonImmutable::parse((string) $r->created_at, 'UTC')->toIso8601String(),
        ], $rows);
    }

    /**
     * Bergabung ke kelas praktikum menggunakan token kelas ala PIN Kahoot.
     *
     * @param  ?array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function joinClassWithToken(?array $ctx, string $rawJoinToken, ?string $correlationId = null, ?string $ipHash = null): array
    {
        if ($ctx === null || empty($ctx['user'])) {
            throw new AppErrorException(401, 'UNAUTHORIZED', 'Sesi tidak sah. Silakan masuk terlebih dahulu.');
        }

        $userId = (string) $ctx['user']['id'];
        $corrId = $this->securityLog->ensureCorrelationId($correlationId);
        $cleanToken = trim($rawJoinToken);

        if (preg_match('/^[A-Za-z0-9_-]{8,64}$/', $cleanToken) !== 1) {
            throw new AppErrorException(400, 'INVALID_TOKEN_FORMAT', 'Format token kelas harus minimal 8 karakter huruf, angka, atau tanda hubung.');
        }

        $normalizedToken = strtoupper($cleanToken);
        $tokenHash = $this->crypto->sha256Hex($normalizedToken);

        return DB::transaction(function () use ($tokenHash, $userId, $corrId, $ipHash): array {
            $tokenRows = DB::select(
                'SELECT
                    t.id,
                    t.class_id,
                    t.expires_at,
                    t.max_uses,
                    t.used_count,
                    t.revoked_at,
                    c.name AS class_name,
                    c.period AS class_period,
                    u.full_name AS lecturer_name
                 FROM class_join_tokens t
                 INNER JOIN classes c ON c.id = t.class_id
                 INNER JOIN users u ON u.id = c.lecturer_id
                 WHERE t.token_hash = ?
                 FOR UPDATE',
                [$tokenHash]
            );

            $tokenRow = $tokenRows[0] ?? null;
            $nowUtc = CarbonImmutable::now('UTC');

            if ($tokenRow === null) {
                throw new AppErrorException(404, 'TOKEN_NOT_FOUND', 'Token kelas tidak ditemukan. Periksa kembali token dari dosen Anda.');
            }

            if ($tokenRow->revoked_at !== null) {
                throw new AppErrorException(403, 'TOKEN_REVOKED', 'Token kelas ini telah dicabut oleh dosen.');
            }

            if (CarbonImmutable::parse((string) $tokenRow->expires_at, 'UTC')->lessThanOrEqualTo($nowUtc)) {
                throw new AppErrorException(403, 'TOKEN_EXPIRED', 'Masa berlaku token kelas ini telah habis.');
            }

            if ($tokenRow->max_uses !== null && (int) $tokenRow->used_count >= (int) $tokenRow->max_uses) {
                throw new AppErrorException(403, 'TOKEN_LIMIT_REACHED', 'Kuota penggunaan token kelas ini telah penuh.');
            }

            // Cek apakah sudah pernah gabung ke kelas ini
            $existingMembership = DB::table('class_memberships')
                ->where('user_id', $userId)
                ->where('class_id', (string) $tokenRow->class_id)
                ->first();

            if ($existingMembership !== null) {
                return [
                    'ok' => true,
                    'alreadyJoined' => true,
                    'message' => 'Anda sudah terdaftar sebagai anggota dalam kelas ini.',
                    'classId' => (string) $tokenRow->class_id,
                    'className' => (string) $tokenRow->class_name,
                    'period' => (string) $tokenRow->class_period,
                    'lecturerName' => (string) $tokenRow->lecturer_name,
                ];
            }

            $membershipId = (string) Str::uuid();
            $nowStr = $nowUtc->format('Y-m-d H:i:s.v');

            DB::table('class_memberships')->insert([
                'id' => $membershipId,
                'user_id' => $userId,
                'class_id' => (string) $tokenRow->class_id,
                'role_in_class' => 'mahasiswa',
                'joined_via_token_id' => (string) $tokenRow->id,
                'correlation_id' => $corrId,
                'created_at' => $nowStr,
            ]);

            DB::update(
                'UPDATE class_join_tokens SET used_count = used_count + 1 WHERE id = ?',
                [(string) $tokenRow->id]
            );

            $this->securityLog->recordSecurityEvent([
                'correlationId' => $corrId,
                'eventType' => 'class_joined_via_token',
                'source' => 'class',
                'severity' => 'low',
                'userId' => $userId,
                'ipHash' => $ipHash,
                'metadata' => [
                    'classId' => (string) $tokenRow->class_id,
                    'className' => (string) $tokenRow->class_name,
                    'tokenId' => (string) $tokenRow->id,
                ],
            ]);

            return [
                'ok' => true,
                'alreadyJoined' => false,
                'message' => 'Berhasil bergabung ke kelas praktikum!',
                'classId' => (string) $tokenRow->class_id,
                'className' => (string) $tokenRow->class_name,
                'period' => (string) $tokenRow->class_period,
                'lecturerName' => (string) $tokenRow->lecturer_name,
            ];
        });
    }
}
