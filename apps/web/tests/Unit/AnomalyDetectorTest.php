<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\AnomalyDetector;
use PHPUnit\Framework\TestCase;

class AnomalyDetectorTest extends TestCase
{
    /** @return list<array{userId: string, pseudonym: string, submissions: int, mentor: int, guardBlocked: int}> */
    private function cohort(int $size, int $each = 2): array
    {
        $rows = [];
        for ($i = 1; $i <= $size; $i++) {
            $rows[] = ['userId' => "u$i", 'pseudonym' => "R-$i", 'submissions' => $each, 'mentor' => $each, 'guardBlocked' => 0];
        }

        return $rows;
    }

    public function test_a_quiet_cohort_flags_nobody(): void
    {
        $this->assertSame([], AnomalyDetector::detect($this->cohort(20)));
    }

    public function test_the_rule_flags_without_a_cohort_and_z_stays_silent_for_a_small_one(): void
    {
        $rows = $this->cohort(3);
        $rows[0]['submissions'] = 45;

        $found = AnomalyDetector::detect($rows);

        $this->assertCount(1, $found);
        $this->assertSame('aturan', $found[0]['method']);
        $this->assertSame('lonjakan_kiriman', $found[0]['kind']);
        $this->assertSame(0.0, $found[0]['evidence']['z']);
    }

    public function test_z_flags_an_outlier_below_the_fixed_ceiling_in_a_large_cohort(): void
    {
        $rows = $this->cohort(20);
        $rows[7]['submissions'] = 30;

        $found = AnomalyDetector::detect($rows);

        $this->assertCount(1, $found);
        $this->assertSame('z', $found[0]['method']);
        $this->assertSame('R-8', $found[0]['pseudonym']);
        $this->assertGreaterThanOrEqual(AnomalyDetector::Z_THRESHOLD, $found[0]['evidence']['z']);
    }

    public function test_both_methods_agreeing_raises_the_severity(): void
    {
        $rows = $this->cohort(20);
        $rows[0]['mentor'] = 60;

        $found = AnomalyDetector::detect($rows);

        $this->assertSame('z+aturan', $found[0]['method']);
        $this->assertSame('high', $found[0]['severity']);
    }

    public function test_a_small_absolute_count_is_never_flagged_by_z(): void
    {
        $rows = $this->cohort(20, 0);
        $rows[0]['submissions'] = 6;

        $this->assertSame([], AnomalyDetector::detect($rows));
    }

    public function test_repeated_guard_hits_are_proposed_by_rule(): void
    {
        $rows = $this->cohort(5);
        $rows[2]['guardBlocked'] = 3;

        $found = AnomalyDetector::detect($rows);

        $this->assertCount(1, $found);
        $this->assertSame('guard_berulang', $found[0]['kind']);
        $this->assertSame('medium', $found[0]['severity']);
    }
}
