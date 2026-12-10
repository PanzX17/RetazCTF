<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one place that measures how long a student took: from the FIRST bilik they opened on a challenge
 * to the correct flag. Reopening a bilik does not restart the clock. Two queries however many challenges.
 * A solve with no bilik on record has no time and is left out.
 */
final class SolveTimes
{
    /**
     * @param  list<string>  $challengeIds
     * @return array<string, array<string, array{userId: string, seconds: int, start: CarbonImmutable, end: CarbonImmutable}>> by challenge, then user
     */
    public function forChallenges(array $challengeIds): array
    {
        if ($challengeIds === []) {
            return [];
        }

        $opened = [];
        foreach (DB::table('lab_instances')->whereIn('challenge_id', $challengeIds)->groupBy('user_id', 'challenge_id')
            ->selectRaw('user_id, challenge_id, MIN(created_at) AS opened')->get() as $row) {
            $opened[$row->challenge_id.'|'.$row->user_id] = (string) $row->opened;
        }

        $out = [];
        foreach (DB::table('user_scores')->whereIn('challenge_id', $challengeIds)->get(['user_id', 'challenge_id', 'solved_at']) as $score) {
            $first = $opened[$score->challenge_id.'|'.$score->user_id] ?? null;
            if ($first === null) {
                continue;
            }
            $start = CarbonImmutable::parse($first, 'UTC');
            $end = CarbonImmutable::parse((string) $score->solved_at, 'UTC');
            $out[(string) $score->challenge_id][(string) $score->user_id] = [
                'userId' => (string) $score->user_id,
                'seconds' => max(0, (int) $start->diffInSeconds($end)),
                'start' => $start,
                'end' => $end,
            ];
        }

        return $out;
    }
}
