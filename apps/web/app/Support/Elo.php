<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * The standard Elo formulas, used to estimate a student's proficiency per OWASP category. A "match" is a
 * student against a challenge whose difficulty is a rating too. Nothing more than the textbook formulas;
 * checked against a separate implementation in EloTest.
 */
final class Elo
{
    public const K = 32.0;

    public const DEFAULT_RATING = 1000.0;

    /** Chance that a student of rating $rating solves a challenge of rating $difficulty. */
    public static function expected(float $rating, float $difficulty): float
    {
        return 1.0 / (1.0 + 10.0 ** (($difficulty - $rating) / 400.0));
    }

    /** @param float $score 0 to 1: 1 = solved without help, lower = solved with help */
    public static function update(float $rating, float $difficulty, float $score, float $k = self::K): float
    {
        if ($score < 0.0 || $score > 1.0) {
            throw new InvalidArgumentException('Skor harus antara 0 dan 1.');
        }

        return $rating + $k * ($score - self::expected($rating, $difficulty));
    }

    /** The challenge difficulty at which a student of this rating has the given chance of success. */
    public static function difficultyFor(float $rating, float $targetSuccess): float
    {
        return $rating - 400.0 * log10($targetSuccess / (1.0 - $targetSuccess));
    }
}
