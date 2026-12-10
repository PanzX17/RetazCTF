<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Next-challenge choice for the learning adapter (role 5, "Penyesuai belajar"). Two pure methods:
 *
 *  - baseline: the easiest unfinished challenge (a plain rule, the thing any ML must beat);
 *  - byElo:    the unfinished challenge whose predicted chance of success, from the student's Elo rating in that
 *              OWASP category, is closest to TARGET (hard enough to learn from, not so hard that it blocks).
 *
 * Both are deterministic. evaluate() compares them on SYNTHETIC students (invented skills, invented catalog) as a
 * sanity check of the logic. It says nothing about real students until real class data exists.
 */
final class LearningPath
{
    public const TARGET = 0.7;

    /** Band of success chance regarded as productive struggle in the synthetic evaluation. */
    public const BAND_LOW = 0.5;

    public const BAND_HIGH = 0.85;

    private const DIFFICULTY = ['Pemula' => 800, 'Dasar' => 1000, 'Menengah' => 1200, 'Mahir' => 1400, 'Ahli' => 1600];

    public static function difficulty(string $level): int
    {
        return self::DIFFICULTY[$level] ?? 1000;
    }

    /**
     * @param  list<array{id: string, category: string, level: string}>  $catalog
     * @param  list<string>  $finished
     * @return array{id: string, category: string, level: string}|null
     */
    public static function baseline(array $catalog, array $finished): ?array
    {
        $open = self::unfinished($catalog, $finished);
        usort($open, static fn (array $a, array $b): int => [self::difficulty($a['level']), $a['id']] <=> [self::difficulty($b['level']), $b['id']]);

        return $open[0] ?? null;
    }

    private const ORDER = ['Pemula' => 0, 'Dasar' => 1, 'Menengah' => 2, 'Mahir' => 3, 'Ahli' => 4];

    /**
     * The rule for a student who has no history yet but chose a starting level: the unfinished challenge at that level
     * first, then the nearest level above, then the nearest below (so a level with no challenge still gets a suggestion).
     * For Pemula it gives the same pick as baseline().
     *
     * @param  list<array{id: string, category: string, level: string}>  $catalog
     * @param  list<string>  $finished
     * @return array{id: string, category: string, level: string}|null
     */
    public static function forLevel(array $catalog, array $finished, string $level): ?array
    {
        $open = self::unfinished($catalog, $finished);
        $target = self::ORDER[$level] ?? 0;
        $key = static function (array $c) use ($target): array {
            $diff = (self::ORDER[$c['level']] ?? 0) - $target;
            $group = $diff === 0 ? 0 : ($diff > 0 ? 1 : 2);

            return [$group, abs($diff), $c['id']];
        };
        usort($open, static fn (array $a, array $b): int => $key($a) <=> $key($b));

        return $open[0] ?? null;
    }

    /**
     * @param  list<array{id: string, category: string, level: string}>  $catalog
     * @param  array<string, float>  $ratings  Elo rating per category (missing = default)
     * @param  list<string>  $finished
     * @return array{id: string, category: string, level: string}|null
     */
    public static function byElo(array $catalog, array $ratings, array $finished): ?array
    {
        $open = self::unfinished($catalog, $finished);
        // A category without observations starts from the average of the categories seen so far (what a student can do in
        // one area says something about another), or the default rating for a student with no history at all.
        $prior = $ratings === [] ? Elo::DEFAULT_RATING : array_sum($ratings) / count($ratings);
        $distance = static function (array $c) use ($ratings, $prior): float {
            $p = Elo::expected($ratings[$c['category']] ?? $prior, self::difficulty($c['level']));

            return round(abs($p - self::TARGET), 9);
        };
        usort($open, static fn (array $a, array $b): int => [$distance($a), self::difficulty($a['level']), $a['id']] <=> [$distance($b), self::difficulty($b['level']), $b['id']]);

        return $open[0] ?? null;
    }

    /**
     * Compares both methods on synthetic students. Each student has a hidden skill per category; a pick is
     * "productive" when the true chance of success lies in [BAND_LOW, BAND_HIGH]. A solve and a failed attempt
     * both update the rating. The baseline has no way to react to a failure, as a plain rule.
     *
     * @return array<string, mixed>
     */
    public static function evaluate(int $seed, int $students, int $steps): array
    {
        $catalog = [];
        foreach (['A01', 'A02', 'A03', 'A05', 'A07'] as $category) {
            foreach (['Pemula', 'Dasar', 'Menengah', 'Mahir'] as $level) {
                $catalog[] = ['id' => $category.'-'.$level, 'category' => $category, 'level' => $level];
            }
        }

        $result = ['synthetic' => true, 'seed' => $seed, 'students' => $students, 'steps' => $steps, 'catalogSize' => count($catalog)];
        foreach (['baseline', 'elo'] as $method) {
            $picks = $productive = $solved = 0;
            for ($s = 0; $s < $students; $s++) {
                $rng = self::rng($seed * 100003 + $s);
                $skill = [];
                foreach (['A01', 'A02', 'A03', 'A05', 'A07'] as $category) {
                    $skill[$category] = 1000.0 + 250.0 * self::gauss($rng);
                }
                $ratings = [];
                $finished = [];
                for ($t = 0; $t < $steps; $t++) {
                    $pick = $method === 'elo' ? self::byElo($catalog, $ratings, $finished) : self::baseline($catalog, $finished);
                    if ($pick === null) {
                        break;
                    }
                    $d = self::difficulty($pick['level']);
                    $p = Elo::expected($skill[$pick['category']], $d);
                    $picks++;
                    if ($p >= self::BAND_LOW && $p <= self::BAND_HIGH) {
                        $productive++;
                    }
                    $current = $ratings[$pick['category']] ?? ($ratings === [] ? Elo::DEFAULT_RATING : array_sum($ratings) / count($ratings));
                    $ok = $rng() < $p;
                    // A solve and a failed attempt are both observations (score 1 and 0), as in the real system, where an
                    // unfinished challenge with repeated wrong answers counts as one failure.
                    $ratings[$pick['category']] = Elo::update($current, $d, $ok ? 1.0 : 0.0);
                    if ($ok) {
                        $solved++;
                        $finished[] = $pick['id'];
                    }
                }
            }
            $result[$method] = [
                'picks' => $picks,
                'productiveShare' => $picks === 0 ? 0.0 : $productive / $picks,
                'solveRate' => $picks === 0 ? 0.0 : $solved / $picks,
            ];
        }

        return $result;
    }

    /**
     * @param  list<array{id: string, category: string, level: string}>  $catalog
     * @param  list<string>  $finished
     * @return list<array{id: string, category: string, level: string}>
     */
    private static function unfinished(array $catalog, array $finished): array
    {
        return array_values(array_filter($catalog, static fn (array $c): bool => ! in_array($c['id'], $finished, true)));
    }

    /** A small seeded generator (LCG), so the evaluation never touches PHP's global random state. Products stay below 2^63. */
    private static function rng(int $seed): \Closure
    {
        $a = $seed & 0x7FFFFFFF;

        return static function () use (&$a): float {
            $a = ($a * 1103515245 + 12345) & 0x7FFFFFFF;

            return $a / 2147483648.0;
        };
    }

    private static function gauss(\Closure $rng): float
    {
        $u = max($rng(), 1e-12);

        return sqrt(-2.0 * log($u)) * cos(2.0 * M_PI * $rng());
    }
}
