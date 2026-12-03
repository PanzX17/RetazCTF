<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Elo;
use PHPUnit\Framework\TestCase;

/** Reference values come from a separate implementation of the standard Elo formulas (plain Python). */
class EloTest extends TestCase
{
    public function test_expected_success_follows_the_logistic_curve(): void
    {
        $this->assertSame(0.5, Elo::expected(1000, 1000));
        $this->assertEqualsWithDelta(0.9090909090909091, Elo::expected(1400, 1000), 1e-12);
        $this->assertEqualsWithDelta(0.2402530733520421, Elo::expected(1000, 1200), 1e-12);
    }

    public function test_update_moves_the_rating_by_k_times_the_surprise(): void
    {
        $this->assertEqualsWithDelta(1016.0, Elo::update(1000, 1000, 1.0), 1e-9);
        $this->assertEqualsWithDelta(1024.3119016527346, Elo::update(1000, 1200, 1.0), 1e-9);
        $this->assertEqualsWithDelta(1003.2, Elo::update(1000, 1000, 0.6), 1e-9);
    }

    public function test_a_sequence_of_updates_matches_the_reference(): void
    {
        $r = 1000.0;
        foreach ([[800, 1.0], [1000, 1.0], [1200, 0.6]] as [$d, $s]) {
            $r = Elo::update($r, $d, $s);
        }
        $this->assertEqualsWithDelta(1034.034333178088, $r, 1e-9);
    }

    public function test_the_difficulty_that_gives_a_target_success_chance(): void
    {
        $d = Elo::difficultyFor(1000, 0.7);
        $this->assertEqualsWithDelta(0.7, Elo::expected(1000, $d), 1e-9);
        $this->assertLessThan(1000, $d);
    }

    public function test_scores_outside_zero_to_one_are_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Elo::update(1000, 1000, 1.5);
    }
}
