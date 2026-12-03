<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\AppErrorException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AiQuotaService
{
    private const CIRCUIT_CACHE_KEY_FAILURES = 'kancil_ai_circuit_failures';

    private const CIRCUIT_CACHE_KEY_OPEN_UNTIL = 'kancil_ai_circuit_open_until';

    private function getEnvInt(string $key, int $default): int
    {
        $val = getenv($key);
        if ($val !== false && trim($val) !== '') {
            return (int) $val;
        }
        $appEnv = env($key, $default);

        return is_numeric($appEnv) ? (int) $appEnv : $default;
    }

    public function getUserDailyMessageQuota(): int
    {
        return $this->getEnvInt('AI_DAILY_USER_MESSAGE_QUOTA', 50);
    }

    public function getUserDailyTokenQuota(): int
    {
        return $this->getEnvInt('AI_DAILY_USER_TOKEN_QUOTA', 50000);
    }

    public function getGlobalDailyBudgetTokens(): int
    {
        return $this->getEnvInt('AI_GLOBAL_DAILY_BUDGET_TOKENS', 500000);
    }

    public function getCircuitBreakerMaxErrors(): int
    {
        return $this->getEnvInt('AI_CIRCUIT_BREAKER_MAX_ERRORS', 5);
    }

    public function getCircuitBreakerResetSeconds(): int
    {
        return $this->getEnvInt('AI_CIRCUIT_BREAKER_RESET_SECONDS', 60);
    }

    /**
     * Memeriksa status circuit breaker peladen.
     */
    public function assertCircuitClosed(): void
    {
        $openUntil = Cache::get(self::CIRCUIT_CACHE_KEY_OPEN_UNTIL);
        if ($openUntil !== null && is_numeric($openUntil)) {
            $now = CarbonImmutable::now('UTC')->timestamp;
            if ($now < (int) $openUntil) {
                $wait = (int) $openUntil - $now;
                throw new AppErrorException(
                    503,
                    'AI_CIRCUIT_BREAKER_OPEN',
                    "Layanan AI sedang mengalami gangguan sementara dari penyedia model. Circuit breaker aktif, silakan coba kembali dalam {$wait} detik."
                );
            }
        }
    }

    public function recordFailure(): void
    {
        $failures = (int) Cache::get(self::CIRCUIT_CACHE_KEY_FAILURES, 0) + 1;
        $maxErrors = $this->getCircuitBreakerMaxErrors();
        $resetSec = $this->getCircuitBreakerResetSeconds();

        if ($failures >= $maxErrors) {
            $openUntil = CarbonImmutable::now('UTC')->timestamp + $resetSec;
            Cache::put(self::CIRCUIT_CACHE_KEY_OPEN_UNTIL, $openUntil, $resetSec);
            Cache::forget(self::CIRCUIT_CACHE_KEY_FAILURES);
        } else {
            Cache::put(self::CIRCUIT_CACHE_KEY_FAILURES, $failures, 120);
        }
    }

    public function recordSuccess(): void
    {
        Cache::forget(self::CIRCUIT_CACHE_KEY_FAILURES);
        Cache::forget(self::CIRCUIT_CACHE_KEY_OPEN_UNTIL);
    }

    /**
     * Memeriksa kuota harian pengguna dan anggaran global.
     *
     * @return array{
     *   allowed: bool,
     *   remainingMessages: int,
     *   remainingTokens: int,
     *   messagesUsed: int,
     *   tokensUsed: int
     * }
     */
    public function checkAndEnforceQuota(string $userId): array
    {
        $this->assertCircuitClosed();

        $today = CarbonImmutable::now('UTC')->format('Y-m-d');
        $maxMessages = $this->getUserDailyMessageQuota();
        $maxTokens = $this->getUserDailyTokenQuota();
        $maxGlobalTokens = $this->getGlobalDailyBudgetTokens();

        // 1. Cek anggaran global
        $globalRow = DB::selectOne(
            'SELECT COALESCE(SUM(tokens_used), 0) AS total_global_tokens FROM ai_quotas WHERE quota_date = ?',
            [$today]
        );
        $totalGlobal = (int) ($globalRow->total_global_tokens ?? 0);
        if ($totalGlobal >= $maxGlobalTokens) {
            throw new AppErrorException(
                429,
                'AI_GLOBAL_BUDGET_EXCEEDED',
                'Batas penggunaan harian Pemandu AI untuk seluruh pengguna telah tercapai. Layanan akan aktif kembali besok.'
            );
        }

        // 2. Cek kuota pengguna
        $userRow = DB::selectOne(
            'SELECT messages_count, tokens_used FROM ai_quotas WHERE user_id = ? AND quota_date = ?',
            [$userId, $today]
        );

        $messagesUsed = (int) ($userRow->messages_count ?? 0);
        $tokensUsed = (int) ($userRow->tokens_used ?? 0);

        if ($messagesUsed >= $maxMessages) {
            throw new AppErrorException(
                429,
                'AI_USER_MESSAGE_QUOTA_EXCEEDED',
                "Batas pesan harian Pemandu AI Anda ({$maxMessages} pesan) telah tercapai. Batas akan diperbarui besok."
            );
        }

        if ($tokensUsed >= $maxTokens) {
            throw new AppErrorException(
                429,
                'AI_USER_TOKEN_QUOTA_EXCEEDED',
                'Batas penggunaan harian Pemandu AI Anda telah tercapai. Batas akan diperbarui besok.'
            );
        }

        return [
            'allowed' => true,
            'remainingMessages' => max(0, $maxMessages - $messagesUsed),
            'remainingTokens' => max(0, $maxTokens - $tokensUsed),
            'messagesUsed' => $messagesUsed,
            'tokensUsed' => $tokensUsed,
        ];
    }

    /**
     * Mencatat pemakaian token dan pesan ke tabel ai_quotas.
     */
    public function recordUsage(string $userId, int $tokensUsed, float $cost = 0.0): void
    {
        $today = CarbonImmutable::now('UTC')->format('Y-m-d');
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        $affected = DB::affectingStatement(
            'UPDATE ai_quotas 
             SET tokens_used = tokens_used + ?,
                 messages_count = messages_count + 1,
                 cost_estimate = cost_estimate + ?,
                 updated_at = ?
             WHERE user_id = ? AND quota_date = ?',
            [$tokensUsed, $cost, $nowStr, $userId, $today]
        );

        if ($affected === 0) {
            DB::insert(
                'INSERT INTO ai_quotas (id, user_id, quota_date, tokens_used, messages_count, cost_estimate, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 1, ?, ?, ?)',
                [(string) Str::uuid(), $userId, $today, $tokensUsed, $cost, $nowStr, $nowStr]
            );
        }
    }
}
