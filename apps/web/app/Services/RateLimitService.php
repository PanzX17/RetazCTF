<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RateLimitService
{
    public const CONFIGS = [
        'login' => ['limit' => 10, 'windowSeconds' => 900],
        'register' => ['limit' => 5, 'windowSeconds' => 900],
        'create_token' => ['limit' => 10, 'windowSeconds' => 3600],
        // Second-factor guesses: 5 per minute, counted per session and per IP.
        'admin_mfa' => ['limit' => 5, 'windowSeconds' => 60],
        'admin_reauth' => ['limit' => 5, 'windowSeconds' => 60],
        // Appeals without a session: link requests per IP and per address, token submissions per IP.
        'appeal_request' => ['limit' => 5, 'windowSeconds' => 900],
        'appeal_request_email' => ['limit' => 3, 'windowSeconds' => 3600],
        'appeal_token' => ['limit' => 10, 'windowSeconds' => 900],
        // Email verification: token submissions per IP, link requests per IP and per address.
        'email_verify' => ['limit' => 10, 'windowSeconds' => 900],
        'verification_resend' => ['limit' => 5, 'windowSeconds' => 900],
        // Messages to the guide, per user. Failed calls cost no quota, so this is what stops flooding.
        'ai_chat' => ['limit' => 8, 'windowSeconds' => 60],
        'verification_resend_email' => ['limit' => 3, 'windowSeconds' => 3600],
        // Password login: tight per address, looser per IP because a classroom shares one address.
        'password_login_ip' => ['limit' => 30, 'windowSeconds' => 900],
        'login_email' => ['limit' => 5, 'windowSeconds' => 900],
        // Flag submissions: one atomic counter per user and challenge (limit and window come from env at the call site).
        'flag_submit' => ['limit' => 5, 'windowSeconds' => 60],
        // Line guesses in Analisis Kode Jalur 1 (limit and window come from env at the call site).
        'code_line_guess' => ['limit' => 5, 'windowSeconds' => 900],
        // Patch submissions to the sandbox (limit and window come from env at the call site).
        'code_patch_submit' => ['limit' => 10, 'windowSeconds' => 600],
        // Module screen events (limit and window are passed at the call site).
        'modul_event' => ['limit' => 30, 'windowSeconds' => 3600],
        // Saving an explanation in Jelaskan (limit comes from JELASKAN_MAX_PER_HOUR at the call site).
        'modul_explain' => ['limit' => 20, 'windowSeconds' => 3600],
    ];

    public function __construct(private readonly SecurityLogService $securityLog) {}

    /**
     * @param array{
     *   action: 'login'|'register'|'create_token'|'admin_mfa'|'admin_reauth'|'appeal_request'|'appeal_request_email'|'appeal_token'|'email_verify'|'verification_resend'|'verification_resend_email'|'password_login_ip'|'login_email'|'flag_submit'|'code_line_guess'|'code_patch_submit'|'modul_event'|'modul_explain'|'ai_chat',
     *   subjectKey: string,
     *   correlationId?: ?string,
     *   userId?: ?string,
     *   ipHash?: ?string,
     *   limit?: ?int,
     *   windowSeconds?: ?int,
     *   silent?: bool
     * } $params
     * @return array{allowed: bool, remaining: int, retryAfterSeconds: int, currentCount: int, limit: int}
     */
    public function consumeRateLimit(array $params): array
    {
        $action = $params['action'];
        $base = self::CONFIGS[$action] ?? ['limit' => 10, 'windowSeconds' => 900];
        $limit = $params['limit'] ?? $base['limit'];
        $windowSeconds = $params['windowSeconds'] ?? $base['windowSeconds'];
        $correlationId = $this->securityLog->ensureCorrelationId($params['correlationId'] ?? null);
        $key = "kancil:rl:{$action}:{$params['subjectKey']}";

        $now = CarbonImmutable::now('UTC');
        $nextReset = $now->addSeconds($windowSeconds);

        $outcome = DB::transaction(function () use ($key, $now, $nextReset, $windowSeconds): array {
            $rows = DB::select(
                'SELECT hit_count, reset_at FROM rate_limits WHERE rate_key = ? FOR UPDATE',
                [$key]
            );
            $row = $rows[0] ?? null;

            if ($row === null || CarbonImmutable::parse((string) $row->reset_at, 'UTC')->lessThanOrEqualTo($now)) {
                DB::statement(
                    'INSERT INTO rate_limits (rate_key, hit_count, reset_at)
                     VALUES (?, 1, ?)
                     ON DUPLICATE KEY UPDATE hit_count = 1, reset_at = VALUES(reset_at)',
                    [$key, $nextReset->format('Y-m-d H:i:s.v')]
                );

                return [
                    'currentCount' => 1,
                    'retryAfterSeconds' => max(1, $windowSeconds),
                ];
            }

            $updatedCount = ((int) $row->hit_count) + 1;
            DB::update(
                'UPDATE rate_limits SET hit_count = ? WHERE rate_key = ?',
                [$updatedCount, $key]
            );

            $resetAt = CarbonImmutable::parse((string) $row->reset_at, 'UTC');
            $ttlSec = max(1, (int) ceil($now->diffInMilliseconds($resetAt, false) / 1000));

            return [
                'currentCount' => $updatedCount,
                'retryAfterSeconds' => $ttlSec,
            ];
        });

        $currentCount = (int) $outcome['currentCount'];
        $retryAfterSeconds = (int) $outcome['retryAfterSeconds'];
        $allowed = $currentCount <= $limit;
        $remaining = max(0, $limit - $currentCount);

        // `silent` lets a caller that records its own, more specific event avoid a duplicate one.
        if (! $allowed && empty($params['silent'])) {
            $this->securityLog->recordSecurityEvent([
                'correlationId' => $correlationId,
                'eventType' => 'rate_limit_exceeded',
                'source' => 'rate_limiter',
                'severity' => 'medium',
                'userId' => $params['userId'] ?? null,
                'ipHash' => $params['ipHash'] ?? null,
                'metadata' => [
                    'action' => $action,
                    'currentCount' => $currentCount,
                    'limit' => $limit,
                    'retryAfterSeconds' => $retryAfterSeconds,
                ],
            ]);
        }

        return [
            'allowed' => $allowed,
            'remaining' => $remaining,
            'retryAfterSeconds' => $retryAfterSeconds,
            'currentCount' => $currentCount,
            'limit' => $limit,
        ];
    }

    /**
     * Counts one attempt against both the session and the client address. Both counters
     * always advance; the attempt is allowed only when neither is over its limit.
     *
     * @return array{allowed: bool, retryAfterSeconds: int}
     */
    public function consumeForSessionAndIp(
        string $action,
        string $sessionId,
        string $ipHash,
        ?string $correlationId = null,
        ?string $userId = null
    ): array {
        $bySession = $this->consumeRateLimit([
            'action' => $action,
            'subjectKey' => 'session:'.$sessionId,
            'correlationId' => $correlationId,
            'userId' => $userId,
            'ipHash' => $ipHash,
        ]);
        $byIp = $this->consumeRateLimit([
            'action' => $action,
            'subjectKey' => 'ip:'.$ipHash,
            'correlationId' => $correlationId,
            'userId' => $userId,
            'ipHash' => $ipHash,
        ]);

        return [
            'allowed' => $bySession['allowed'] && $byIp['allowed'],
            'retryAfterSeconds' => max($bySession['retryAfterSeconds'], $byIp['retryAfterSeconds']),
        ];
    }

    public function clearRateLimits(): void
    {
        DB::table('rate_limits')->delete();
    }

    public function formatRateLimitErrorMessage(string $action, int $retryAfterSeconds): string
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

        return match ($action) {
            'flag_submit' => "Terlalu banyak percobaan pengiriman flag. Coba lagi dalam {$minutes} menit.",
            'login', 'password_login_ip', 'login_email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$minutes} menit.",
            'register' => "Terlalu banyak percobaan verifikasi token kelas. Coba lagi dalam {$minutes} menit.",
            'email_verify', 'verification_resend', 'verification_resend_email' => "Terlalu banyak percobaan verifikasi email. Coba lagi dalam {$minutes} menit.",
            'appeal_request', 'appeal_request_email', 'appeal_token' => "Terlalu banyak permintaan banding. Coba lagi dalam {$minutes} menit.",
            'ai_chat' => "Terlalu banyak pesan ke Pemandu. Coba lagi dalam {$minutes} menit.",
            'admin_mfa', 'admin_reauth' => "Terlalu banyak percobaan kode verifikasi. Coba lagi dalam {$minutes} menit.",
            default => "Batas pembuatan token kelas tercapai. Coba lagi dalam {$minutes} menit.",
        };
    }
}
