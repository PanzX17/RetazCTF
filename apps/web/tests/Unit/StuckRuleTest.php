<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\StuckRule;
use PHPUnit\Framework\TestCase;

class StuckRuleTest extends TestCase
{
    public function test_a_student_with_few_wrong_answers_and_recent_activity_is_not_flagged(): void
    {
        $this->assertSame([], StuckRule::evaluate(2, 1, true));
    }

    public function test_three_wrong_answers_on_one_unfinished_challenge_is_flagged(): void
    {
        $this->assertSame(['salah_beruntun'], StuckRule::evaluate(3, 0, true));
    }

    public function test_a_week_without_activity_is_flagged_only_with_an_unfinished_challenge(): void
    {
        $this->assertSame(['tanpa_aktivitas'], StuckRule::evaluate(0, 7, true));
        $this->assertSame([], StuckRule::evaluate(0, 30, false));
        $this->assertSame([], StuckRule::evaluate(0, null, true));
    }

    public function test_both_reasons_can_apply(): void
    {
        $this->assertSame(['salah_beruntun', 'tanpa_aktivitas'], StuckRule::evaluate(5, 10, true));
    }
}
