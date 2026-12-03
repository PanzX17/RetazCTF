<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AutoBanService
{
    public const MAX_LOGIN_ATTEMPTS = 5;

    public const MAX_TOKEN_ATTEMPTS = 5;

    public const MAX_FOREIGN_FLAGS = 3;

    public const DEFAULT_SUSPENSION_MINUTES = 15;

    public function __construct(
        private readonly TrustProxyService $trustProxy,
        private readonly SecurityLogService $securityLog,
        private readonly CryptoService $crypto
    ) {}

    /**
     * Checks whether an account is suspended or banned.
     * Automatically lifts temporary suspension once the suspension duration expires.
     *
     * @throws AppErrorException
     */
    public function checkAccountStatus(?string $userId): void
    {
        if ($userId === null) {
            return;
        }

        $user = DB::table('users')->where('id', $userId)->first();
        if ($user === null) {
            return;
        }

        if ($user->status === 'banned') {
            throw new AppErrorException(
                403,
                'ACCOUNT_BANNED',
                'Akun Anda telah dinonaktifkan secara permanen. Silakan ajukan banding melalui halaman yang tersedia.'
            );
        }

        if ($user->status === 'suspended') {
            $now = CarbonImmutable::now();
            if ($user->suspended_until !== null && CarbonImmutable::parse((string) $user->suspended_until)->isPast()) {
                // Auto-lift expired temporary suspension
                DB::table('users')
                    ->where('id', $userId)
                    ->update([
                        'status' => 'active',
                        'suspension_reason' => null,
                        'suspended_until' => null,
                        'updated_at' => $now->format('Y-m-d H:i:s.v'),
                    ]);

                $this->securityLog->logSecurityEvent(
                    'account_suspension_expired',
                    'auth',
                    'low',
                    [
                        'user_id' => $userId,
                        'message' => 'Penangguhan sementara berakhir secara otomatis',
                    ],
                    Str::uuid()->toString(),
                    $userId
                );

                return;
            }

            $reason = is_string($user->suspension_reason) && $user->suspension_reason !== ''
                ? $user->suspension_reason
                : 'Terdeteksi aktivitas mencurigakan berulang pada akun Anda.';

            throw new AppErrorException(
                403,
                'ACCOUNT_SUSPENDED',
                'Akun Anda ditangguhkan sementara: '.$reason.' Silakan ajukan banding jika ini merupakan kekeliruan.'
            );
        }
    }

    /**
     * Records a failed security action (login, token guess, foreign flag submission).
     * Enforces graduated tarpit for IPs and temporary account suspension for repeated account abuse.
     */
    public function recordFailedAttempt(
        string $action,
        ?string $userId,
        string $clientIp,
        string $correlationId,
        array $extraMetadata = []
    ): void {
        $ipHash = $this->crypto->hashClientIp($clientIp);
        $windowMinutes = 15;
        $now = CarbonImmutable::now();
        $rateKey = sprintf('brute:%s:%s', $action, $ipHash);

        // Update rate limits table for IP tarpit tracking
        $currentCount = $this->incrementRateCounter($rateKey, $windowMinutes);

        // Check if IP is in allowlist (campus admin or trusted subnet)
        $isAllowlisted = $this->trustProxy->isIpAllowlisted($clientIp);

        // Account-level progressive suspension check
        if ($userId !== null) {
            $userRateKey = sprintf('brute:user:%s:%s', $action, $userId);
            $userAttempts = $this->incrementRateCounter($userRateKey, $windowMinutes);

            $threshold = match ($action) {
                'login' => self::MAX_LOGIN_ATTEMPTS,
                'class_token' => self::MAX_TOKEN_ATTEMPTS,
                'foreign_flag' => self::MAX_FOREIGN_FLAGS,
                default => 5,
            };

            if ($userAttempts >= $threshold) {
                $reason = match ($action) {
                    'login' => 'Terdeteksi 5 kali percobaan masuk gagal berturut-turut.',
                    'class_token' => 'Terdeteksi 5 kali percobaan token kelas yang tidak valid.',
                    'foreign_flag' => 'Terdeteksi pengiriman flag milik peserta lain secara berulang.',
                    default => 'Terdeteksi pelanggaran batas percobaan pada sistem.',
                };

                $this->suspendUser($userId, $reason, self::DEFAULT_SUSPENSION_MINUTES, $correlationId);
            }
        }

        // Log security event for suspicious attempt
        $severity = $currentCount > 5 ? 'high' : ($currentCount > 2 ? 'medium' : 'low');
        $this->securityLog->logSecurityEvent(
            'failed_security_action',
            'auto_ban',
            $severity,
            array_merge([
                'action' => $action,
                'ip_hash' => $ipHash,
                'is_allowlisted' => $isAllowlisted,
                'ip_attempt_count' => $currentCount,
            ], $extraMetadata),
            $correlationId,
            $userId,
            $ipHash
        );
    }

    /**
     * Determines whether an IP should undergo a tarpit delay (response delay)
     * instead of outright banning entire campus IP subnets.
     */
    public function getTarpitDelayMs(string $clientIp, string $action): int
    {
        if ($this->trustProxy->isIpAllowlisted($clientIp)) {
            return 0;
        }

        $ipHash = $this->crypto->hashClientIp($clientIp);
        $rateKey = sprintf('brute:%s:%s', $action, $ipHash);
        $row = DB::table('rate_limits')->where('rate_key', $rateKey)->first();
        if ($row === null) {
            return 0;
        }

        $count = (int) $row->hit_count;
        if ($count >= 10) {
            return 3000;
        }
        if ($count >= 5) {
            return 1000;
        }

        return 0;
    }

    public function suspendUser(
        string $userId,
        string $reason,
        int $durationMinutes,
        string $correlationId
    ): void {
        $now = CarbonImmutable::now();
        $until = $now->addMinutes($durationMinutes);

        DB::table('users')
            ->where('id', $userId)
            ->update([
                'status' => 'suspended',
                'suspension_reason' => $reason,
                'suspended_until' => $until->format('Y-m-d H:i:s.v'),
                'updated_at' => $now->format('Y-m-d H:i:s.v'),
            ]);

        $this->securityLog->logSecurityEvent(
            'account_suspended_temporary',
            'auto_ban',
            'high',
            [
                'user_id' => $userId,
                'reason' => $reason,
                'duration_minutes' => $durationMinutes,
                'suspended_until' => $until->toISOString(),
            ],
            $correlationId,
            $userId
        );
    }

    public function unsuspendUser(
        string $userId,
        string $reviewerId,
        ?string $notes,
        string $correlationId
    ): void {
        $now = CarbonImmutable::now();

        DB::table('users')
            ->where('id', $userId)
            ->update([
                'status' => 'active',
                'suspension_reason' => null,
                'suspended_until' => null,
                'updated_at' => $now->format('Y-m-d H:i:s.v'),
            ]);

        $this->securityLog->logAdminAudit(
            $reviewerId,
            'unsuspend_user',
            'user',
            $userId,
            [
                'notes' => $notes,
                'reactivated_at' => $now->toISOString(),
            ],
            $correlationId
        );
    }

    private function incrementRateCounter(string $rateKey, int $windowMinutes): int
    {
        $now = CarbonImmutable::now('UTC');
        $resetAt = $now->addMinutes($windowMinutes);

        $row = DB::table('rate_limits')->where('rate_key', $rateKey)->first();

        if ($row === null || CarbonImmutable::parse((string) $row->reset_at, 'UTC')->lessThanOrEqualTo($now)) {
            DB::statement(
                'INSERT INTO rate_limits (rate_key, hit_count, reset_at)
                 VALUES (?, 1, ?)
                 ON DUPLICATE KEY UPDATE hit_count = 1, reset_at = VALUES(reset_at)',
                [$rateKey, $resetAt->format('Y-m-d H:i:s.v')]
            );

            return 1;
        }

        $newCount = ((int) $row->hit_count) + 1;
        DB::table('rate_limits')
            ->where('rate_key', $rateKey)
            ->update([
                'hit_count' => $newCount,
                'updated_at' => $now->format('Y-m-d H:i:s.v'),
            ]);

        return $newCount;
    }
}
