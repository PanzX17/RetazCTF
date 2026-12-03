<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\LearningPath;
use PHPUnit\Framework\TestCase;

/** The two ways of picking the next challenge, as pure functions (no database). */
class LearningPathTest extends TestCase
{
    /** @return list<array{id: string, category: string, level: string}> */
    private function catalog(): array
    {
        return [
            ['id' => 'a-pemula', 'category' => 'A01', 'level' => 'Pemula'],
            ['id' => 'b-dasar', 'category' => 'A03', 'level' => 'Dasar'],
            ['id' => 'c-menengah', 'category' => 'A01', 'level' => 'Menengah'],
            ['id' => 'd-mahir', 'category' => 'A03', 'level' => 'Mahir'],
        ];
    }

    public function test_difficulty_by_level(): void
    {
        $this->assertSame(800, LearningPath::difficulty('Pemula'));
        $this->assertSame(1000, LearningPath::difficulty('Dasar'));
        $this->assertSame(1600, LearningPath::difficulty('Ahli'));
        $this->assertSame(1000, LearningPath::difficulty('tidak dikenal'));
    }

    public function test_the_baseline_takes_the_easiest_unfinished_challenge(): void
    {
        $pick = LearningPath::baseline($this->catalog(), ['a-pemula']);

        $this->assertSame('b-dasar', $pick['id']);
        $this->assertNull(LearningPath::baseline($this->catalog(), ['a-pemula', 'b-dasar', 'c-menengah', 'd-mahir']));
    }

    public function test_elo_for_a_new_student_starts_with_the_easiest(): void
    {
        $pick = LearningPath::byElo($this->catalog(), [], []);

        $this->assertSame('a-pemula', $pick['id']);
    }

    public function test_elo_looks_at_the_category_rating_not_only_the_level(): void
    {
        // Strong in A01 (1500), weak in A03 (800): the A01 Menengah is the right stretch; the A03 Dasar is still
        // harder for this student than for the baseline's reading of the level alone.
        $pick = LearningPath::byElo($this->catalog(), ['A01' => 1500.0, 'A03' => 800.0], ['a-pemula']);

        $this->assertSame('c-menengah', $pick['id']);
        $this->assertSame('b-dasar', LearningPath::baseline($this->catalog(), ['a-pemula'])['id']);
    }

    public function test_elo_ignores_finished_challenges_and_returns_null_when_nothing_is_left(): void
    {
        $all = array_column($this->catalog(), 'id');

        $this->assertNull(LearningPath::byElo($this->catalog(), [], $all));
        $this->assertNotSame('a-pemula', LearningPath::byElo($this->catalog(), [], ['a-pemula'])['id']);
    }

    public function test_ties_resolve_to_the_easier_then_the_smaller_id(): void
    {
        $tie = [
            ['id' => 'z-dasar', 'category' => 'A01', 'level' => 'Dasar'],
            ['id' => 'm-dasar', 'category' => 'A01', 'level' => 'Dasar'],
        ];

        $this->assertSame('m-dasar', LearningPath::byElo($tie, [], [])['id']);
        $this->assertSame('m-dasar', LearningPath::baseline($tie, [])['id']);
    }

    public function test_the_synthetic_evaluation_is_reproducible_and_labelled(): void
    {
        $a = LearningPath::evaluate(seed: 7, students: 60, steps: 6);
        $b = LearningPath::evaluate(seed: 7, students: 60, steps: 6);

        $this->assertSame($a, $b);
        $this->assertTrue($a['synthetic']);
        $this->assertSame(60, $a['students']);
        foreach (['baseline', 'elo'] as $method) {
            $this->assertGreaterThanOrEqual(0.0, $a[$method]['productiveShare']);
            $this->assertLessThanOrEqual(1.0, $a[$method]['productiveShare']);
            $this->assertGreaterThan(0, $a[$method]['picks']);
        }
        $this->assertNotSame($a, LearningPath::evaluate(seed: 8, students: 60, steps: 6));
    }
}
