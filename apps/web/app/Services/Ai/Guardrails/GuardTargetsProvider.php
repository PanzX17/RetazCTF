<?php

declare(strict_types=1);

namespace App\Services\Ai\Guardrails;

use App\Services\ChallengeDescriptorService;
use Illuminate\Support\Facades\DB;

/**
 * Collects the hashes the output guard needs for one student on one challenge.
 */
class GuardTargetsProvider
{
    public function __construct(private readonly ChallengeDescriptorService $descriptors) {}

    public function forChallenge(string $userId, string $challengeId): GuardTargets
    {
        $flagHashes = DB::table('lab_instances')
            ->where('user_id', $userId)
            ->where('challenge_id', $challengeId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->pluck('flag_hash')
            ->map(fn ($h) => strtolower((string) $h))
            ->all();

        $answerHashes = DB::table('tasks')
            ->where('challenge_id', $challengeId)
            ->whereNotNull('expected_answer_hash')
            ->pluck('expected_answer_hash')
            ->map(fn ($h) => strtolower((string) $h))
            ->all();

        $prefixes = ['KANCIL'];
        try {
            $descriptor = $this->descriptors->getDescriptorById($challengeId);
            $prefix = (string) ($descriptor['flag']['prefix'] ?? '');
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
        } catch (\Throwable) {
            // A challenge without a readable descriptor still gets the default prefix.
        }

        return new GuardTargets(array_values($flagHashes), array_values(array_unique($prefixes)), array_values($answerHashes));
    }

    /**
     * For roles that talk about a whole class and not one challenge (Asisten dosen): the default flag prefix and
     * every stored task answer hash. The output is checked as if a student could see it.
     */
    public function forAllChallenges(): GuardTargets
    {
        $answerHashes = DB::table('tasks')
            ->whereNotNull('expected_answer_hash')
            ->pluck('expected_answer_hash')
            ->map(fn ($h) => strtolower((string) $h))
            ->all();

        return new GuardTargets([], ['KANCIL'], array_values(array_unique($answerHashes)));
    }
}
