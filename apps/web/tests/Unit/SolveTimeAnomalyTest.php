<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SolveTimeAnomaly;
use PHPUnit\Framework\TestCase;

/**
 * Too-fast solves, judged like AnomalyDetector does: a fixed floor (the baseline) and a z-score against the
 * same challenge's other solvers. Both only PROPOSE something for a lecturer to look at.
 */
class SolveTimeAnomalyTest extends TestCase
{
    /** @return list<array{userId: string, seconds: int}> */
    private function cohort(int $size): array
    {
        $rows = [];
        for ($i = 0; $i < $size; $i++) {
            $rows[] = ['userId' => "u$i", 'seconds' => 600 + ($i % 5) * 40]; // 600..760 s
        }

        return $rows;
    }

    /** @param list<array{userId: string, seconds: int}> $rows
     * @return array<string, array<string, mixed>> */
    private function byUser(array $rows): array
    {
        $out = [];
        foreach (SolveTimeAnomaly::detect($rows) as $f) {
            $out[$f['userId']] = $f;
        }

        return $out;
    }

    public function test_a_normal_cohort_flags_nobody(): void
    {
        $this->assertSame([], SolveTimeAnomaly::detect($this->cohort(12)));
    }

    public function test_a_very_fast_solve_in_a_large_cohort_is_flagged_by_rule_and_z(): void
    {
        $rows = $this->cohort(12);
        $rows[] = ['userId' => 'cepat', 'seconds' => 25];

        $found = $this->byUser($rows);

        $this->assertSame(['cepat'], array_keys($found));
        $this->assertSame('z+aturan', $found['cepat']['method']);
        $this->assertSame(25, $found['cepat']['evidence']['seconds']);
        $this->assertSame(13, $found['cepat']['evidence']['cohort']);
        $this->assertLessThan(0, $found['cepat']['evidence']['z']);
        $this->assertGreaterThan(600, $found['cepat']['evidence']['median']);
    }

    public function test_a_fast_but_not_instant_solve_is_flagged_by_z_only(): void
    {
        $rows = $this->cohort(12);
        $rows[] = ['userId' => 'agak-cepat', 'seconds' => 150];

        $found = $this->byUser($rows);

        $this->assertSame('z', $found['agak-cepat']['method']);
    }

    public function test_a_small_cohort_uses_only_the_fixed_floor(): void
    {
        $rows = $this->cohort(4);
        $rows[] = ['userId' => 'sangat-cepat', 'seconds' => 20];
        $rows[] = ['userId' => 'agak-cepat', 'seconds' => 200];

        $found = $this->byUser($rows);

        $this->assertSame(['sangat-cepat'], array_keys($found));
        $this->assertSame('aturan', $found['sangat-cepat']['method']);
    }

    public function test_the_floor_boundary(): void
    {
        $at = $this->byUser([['userId' => 'a', 'seconds' => SolveTimeAnomaly::RULE_FLOOR_SECONDS - 1]]);
        $over = $this->byUser([['userId' => 'b', 'seconds' => SolveTimeAnomaly::RULE_FLOOR_SECONDS]]);

        $this->assertArrayHasKey('a', $at);
        $this->assertSame([], $over);
    }

    public function test_a_uniformly_fast_cohort_is_not_flagged_by_z(): void
    {
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $rows[] = ['userId' => "u$i", 'seconds' => 300];
        }

        $this->assertSame([], SolveTimeAnomaly::detect($rows));
    }

    public function test_the_output_carries_evidence_and_no_verdict(): void
    {
        $rows = $this->cohort(12);
        $rows[] = ['userId' => 'cepat', 'seconds' => 25];

        $f = SolveTimeAnomaly::detect($rows)[0];

        $this->assertSame(['userId', 'method', 'evidence'], array_keys($f));
        $this->assertSame(['seconds', 'median', 'cohort', 'z'], array_keys($f['evidence']));
    }
}
