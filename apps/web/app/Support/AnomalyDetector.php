<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Behaviour anomalies for the Pengawas (role 6). Two plain methods, always reported side by side:
 *
 *  - rule: a fixed ceiling per metric (the baseline any statistic must justify itself against);
 *  - z:    the z-score of a user's count against everyone active in the same window.
 *
 * Both only PROPOSE something for the admin to look at. A z-score of a small cohort means little, so z is not used
 * below MIN_COHORT users; then only the rule can flag.
 */
final class AnomalyDetector
{
    public const MIN_COHORT = 8;

    public const Z_THRESHOLD = 3.0;

    /** Below this count a user is never flagged by z, however unusual compared with a quiet cohort. */
    public const MIN_ABSOLUTE = 10;

    public const RULE_CEILING = ['lonjakan_kiriman' => 40, 'lonjakan_mentor' => 30];

    public const GUARD_HITS = 3;

    /**
     * @param  list<array{userId: string, pseudonym: string, submissions: int, mentor: int, guardBlocked: int}>  $rows
     * @return list<array{userId: string, pseudonym: string, kind: string, method: string, severity: string, evidence: array<string, int|float>}>
     */
    public static function detect(array $rows): array
    {
        $out = [];
        $metrics = ['lonjakan_kiriman' => 'submissions', 'lonjakan_mentor' => 'mentor'];

        foreach ($metrics as $kind => $field) {
            $values = array_map(static fn (array $r): int => (int) $r[$field], $rows);
            $n = count($values);
            $mean = $n > 0 ? array_sum($values) / $n : 0.0;
            $sd = 0.0;
            if ($n > 1) {
                $sd = sqrt(array_sum(array_map(static fn (int $v): float => ($v - $mean) ** 2, $values)) / ($n - 1));
            }

            foreach ($rows as $r) {
                $v = (int) $r[$field];
                $byRule = $v >= self::RULE_CEILING[$kind];
                $z = ($n >= self::MIN_COHORT && $sd > 0.0) ? ($v - $mean) / $sd : null;
                $byZ = $z !== null && $z >= self::Z_THRESHOLD && $v >= self::MIN_ABSOLUTE;
                if (! $byRule && ! $byZ) {
                    continue;
                }
                $out[] = [
                    'userId' => $r['userId'], 'pseudonym' => $r['pseudonym'], 'kind' => $kind,
                    'method' => $byRule && $byZ ? 'z+aturan' : ($byZ ? 'z' : 'aturan'),
                    'severity' => $byRule && $byZ ? 'high' : 'low',
                    'evidence' => ['count' => $v, 'cohort' => $n, 'mean' => round($mean, 1), 'z' => $z === null ? 0.0 : round($z, 2)],
                ];
            }
        }

        foreach ($rows as $r) {
            if ((int) $r['guardBlocked'] >= self::GUARD_HITS) {
                $out[] = [
                    'userId' => $r['userId'], 'pseudonym' => $r['pseudonym'], 'kind' => 'guard_berulang', 'method' => 'aturan',
                    'severity' => 'medium', 'evidence' => ['count' => (int) $r['guardBlocked'], 'cohort' => count($rows), 'mean' => 0.0, 'z' => 0.0],
                ];
            }
        }

        return $out;
    }
}
