<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes one ai_queries row per AI call or guard rejection (.agents/rules/ai.md).
 * It stores metadata only: never a prompt, a reply, a flag or an answer.
 */
class AiQueryLogger
{
    /**
     * @param array{
     *   role: string, provider: string, model?: ?string, prompt_version: string,
     *   tokens_in?: int, tokens_out?: int, guard_result: string, guard_reason?: ?string,
     *   user_id?: ?string, challenge_id?: ?string, latency_ms?: ?int, correlation_id: string
     * } $row
     */
    public function record(array $row): void
    {
        $tokensIn = max(0, (int) ($row['tokens_in'] ?? 0));
        $tokensOut = max(0, (int) ($row['tokens_out'] ?? 0));

        DB::table('ai_queries')->insert([
            'id' => (string) Str::uuid(),
            'role' => $row['role'],
            'provider' => $row['provider'],
            'model' => $row['model'] ?? null,
            'prompt_version' => $row['prompt_version'],
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
            'guard_result' => $row['guard_result'],
            'guard_reason' => $row['guard_reason'] ?? null,
            'user_id' => $row['user_id'] ?? null,
            'challenge_id' => $row['challenge_id'] ?? null,
            'latency_ms' => $row['latency_ms'] ?? null,
            'correlation_id' => $row['correlation_id'],
            'created_at' => now()->utc()->format('Y-m-d H:i:s.v'),
        ]);
    }
}
