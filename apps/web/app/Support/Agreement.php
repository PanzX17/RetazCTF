<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Agreement between two raters on an ordinal scale (the AI and the lecturer scoring 0 to 2).
 * Quadratic weighted Cohen's kappa: 1 minus (weighted observed disagreement / weighted expected
 * disagreement), with weight (i - j)^2 / (k - 1)^2. Plain textbook formula, checked against a separate
 * implementation in AgreementTest.
 */
final class Agreement
{
    /**
     * @param  list<int>  $a  scores of the first rater
     * @param  list<int>  $b  scores of the second rater for the same items
     * @return float|null null when it is not defined: fewer than two pairs, or both raters never vary
     */
    public static function weightedKappa(array $a, array $b, int $categories = 3): ?float
    {
        self::assertPairs($a, $b, $categories);
        $n = count($a);
        if ($n < 2) {
            return null;
        }

        $observed = array_fill(0, $categories, array_fill(0, $categories, 0));
        $rows = array_fill(0, $categories, 0);
        $cols = array_fill(0, $categories, 0);
        foreach ($a as $i => $x) {
            $y = $b[$i];
            $observed[$x][$y]++;
            $rows[$x]++;
            $cols[$y]++;
        }

        $num = 0.0;
        $den = 0.0;
        for ($i = 0; $i < $categories; $i++) {
            for ($j = 0; $j < $categories; $j++) {
                $w = (($i - $j) ** 2) / (($categories - 1) ** 2);
                $num += $w * $observed[$i][$j];
                $den += $w * $rows[$i] * $cols[$j] / $n;
            }
        }

        return $den === 0.0 ? null : 1.0 - $num / $den;
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     */
    public static function exactAgreement(array $a, array $b): ?float
    {
        self::assertPairs($a, $b, PHP_INT_MAX);
        if ($a === []) {
            return null;
        }

        $same = 0;
        foreach ($a as $i => $x) {
            if ($x === $b[$i]) {
                $same++;
            }
        }

        return $same / count($a);
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     */
    private static function assertPairs(array $a, array $b, int $categories): void
    {
        if (count($a) !== count($b)) {
            throw new InvalidArgumentException('Kedua daftar skor harus sama panjang.');
        }
        foreach ([$a, $b] as $scores) {
            foreach ($scores as $score) {
                if (! is_int($score) || $score < 0 || $score >= $categories) {
                    throw new InvalidArgumentException('Skor harus bilangan bulat dalam skala yang ditentukan.');
                }
            }
        }
    }
}
