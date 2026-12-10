<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Solve times that are too short for one challenge, in the same two-method style as AnomalyDetector:
 *
 *  - rule: a fixed floor in seconds (the baseline any statistic must justify itself against);
 *  - z:    the z-score against everyone who solved the same challenge, only when the cohort is big enough
 *          and the time is also well under the median.
 *
 * It only PROPOSES a row for a lecturer to look at. It never decides that anyone cheated.
 */
final class SolveTimeAnomaly
{
    public const MIN_COHORT = 8;

    /** A z-score this far below the cohort mean counts. */
    public const Z_THRESHOLD = 2.0;

    /** Below this many seconds from opening the bilik to a correct flag, the rule alone flags it. */
    public const RULE_FLOOR_SECONDS = 60;

    /** z alone is not enough unless the time is also under this share of the median. */
    public const MAX_SHARE_OF_MEDIAN = 0.5;

    /**
     * @param  list<array{userId: string, seconds: int}>  $rows  One row per student who solved the challenge.
     * @return list<array{userId: string, method: string, evidence: array{seconds: int, median: float, cohort: int, z: float}}>
     */
    public static function detect(array $rows): array
    {
        $values = array_map(static fn (array $r): int => (int) $r['seconds'], $rows);
        $n = count($values);
        if ($n === 0) {
            return [];
        }

        $mean = array_sum($values) / $n;
        $sd = 0.0;
        if ($n > 1) {
            $sd = sqrt(array_sum(array_map(static fn (int $v): float => ($v - $mean) ** 2, $values)) / ($n - 1));
        }
        $sorted = $values;
        sort($sorted);
        $median = $n % 2 === 1 ? (float) $sorted[intdiv($n, 2)] : ($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2;

        $out = [];
        foreach ($rows as $r) {
            $seconds = (int) $r['seconds'];
            $byRule = $seconds < self::RULE_FLOOR_SECONDS;
            $z = ($n >= self::MIN_COHORT && $sd > 0.0) ? ($seconds - $mean) / $sd : null;
            $byZ = $z !== null && $z <= -self::Z_THRESHOLD && $seconds <= self::MAX_SHARE_OF_MEDIAN * $median;
            if (! $byRule && ! $byZ) {
                continue;
            }
            $out[] = [
                'userId' => (string) $r['userId'],
                'method' => $byRule && $byZ ? 'z+aturan' : ($byZ ? 'z' : 'aturan'),
                'evidence' => ['seconds' => $seconds, 'median' => round($median, 1), 'cohort' => $n, 'z' => $z === null ? 0.0 : round($z, 2)],
            ];
        }

        return $out;
    }
}
