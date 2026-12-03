<?php

declare(strict_types=1);

namespace App\Support;

/**
 * TF-IDF cosine similarity between texts, computed on the server with no outside call: smoothed idf
 * (ln((1 + N) / (1 + df)) + 1), sublinear tf (1 + ln count) and l2 normalisation. The idf comes from the
 * texts being compared, so words everybody uses count for little. It is a review aid for the lecturer and
 * never an accusation. Embeddings from an outside provider are deliberately not used.
 */
final class TextSimilarity
{
    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public static function matrix(array $texts): array
    {
        $texts = array_values($texts);
        $n = count($texts);

        $counts = [];
        $df = [];
        foreach ($texts as $i => $text) {
            $counts[$i] = [];
            foreach (self::tokens($text) as $word) {
                $counts[$i][$word] = ($counts[$i][$word] ?? 0) + 1;
            }
            foreach (array_keys($counts[$i]) as $word) {
                $df[$word] = ($df[$word] ?? 0) + 1;
            }
        }

        $vectors = [];
        foreach ($counts as $i => $words) {
            $vector = [];
            $norm = 0.0;
            foreach ($words as $word => $count) {
                $weight = (1.0 + log($count)) * (log((1 + $n) / (1 + $df[$word])) + 1.0);
                $vector[$word] = $weight;
                $norm += $weight * $weight;
            }
            $norm = sqrt($norm);
            foreach ($vector as $word => $weight) {
                $vector[$word] = $weight / $norm;
            }
            $vectors[$i] = $vector;
        }

        $matrix = [];
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                $matrix[$i][$j] = $i === $j
                    ? ($vectors[$i] === [] ? 0.0 : 1.0)
                    : self::dot($vectors[$i], $vectors[$j]);
            }
        }

        return $matrix;
    }

    /**
     * @param  list<string>  $texts
     * @return list<array{a: int, b: int, similarity: float}> every pair at or above the threshold, once, a < b
     */
    public static function pairsAbove(array $texts, float $threshold): array
    {
        $texts = array_values($texts);
        if (count($texts) < 2) {
            return [];
        }

        $matrix = self::matrix($texts);
        $pairs = [];
        for ($i = 0; $i < count($texts); $i++) {
            for ($j = $i + 1; $j < count($texts); $j++) {
                if ($matrix[$i][$j] >= $threshold) {
                    $pairs[] = ['a' => $i, 'b' => $j, 'similarity' => $matrix[$i][$j]];
                }
            }
        }

        return $pairs;
    }

    /**
     * @param  array<string, float>  $x
     * @param  array<string, float>  $y
     */
    private static function dot(array $x, array $y): float
    {
        if (count($x) > count($y)) {
            [$x, $y] = [$y, $x];
        }
        $sum = 0.0;
        foreach ($x as $word => $weight) {
            if (isset($y[$word])) {
                $sum += $weight * $y[$word];
            }
        }

        return $sum;
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $m);

        return $m[0];
    }
}
