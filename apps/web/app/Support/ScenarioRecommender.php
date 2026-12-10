<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Picks the ONE scenario to recommend, from measured data and never from the AI.
 *
 *  - With enough history for this category and level, the solve rate says how hard the next one should be:
 *    solved easily -> recommend a harder scenario; rarely solved -> an easier one; otherwise the middle one.
 *  - Without enough history, the scenario with the fewest steps in its attack chain wins, because it is the
 *    easiest to verify automatically.
 *
 * The reason is a plain string shown to the lecturer, so the choice can be checked and overruled.
 */
final class ScenarioRecommender
{
    /** Fewer people than this who tried the same category and level is not a rate worth trusting. */
    public const MIN_ATTEMPTS = 5;

    public const HIGH_RATE = 0.75;

    public const LOW_RATE = 0.35;

    private const RANK = ['mudah' => 0, 'sedang' => 1, 'sulit' => 2];

    /**
     * @param  list<array{judul: string, pola: string, kesulitan: string, langkahRantai: int}>  $options
     * @param  array{attempted: int, solved: int}|null  $history
     * @return list<array{judul: string, pola: string, kesulitan: string, langkahRantai: int, direkomendasikan: bool, alasanRekomendasi: string}>
     */
    public static function recommend(array $options, ?array $history): array
    {
        $options = array_values(array_map(static fn (array $o): array => [
            'judul' => (string) $o['judul'], 'pola' => (string) $o['pola'],
            'kesulitan' => (string) $o['kesulitan'], 'langkahRantai' => (int) $o['langkahRantai'],
        ], $options));
        if ($options === []) {
            return [];
        }

        $attempted = (int) ($history['attempted'] ?? 0);
        if ($history !== null && $attempted >= self::MIN_ATTEMPTS) {
            $solved = min((int) $history['solved'], $attempted);
            $rate = $solved / $attempted;
            [$target, $why] = match (true) {
                $rate >= self::HIGH_RATE => ['sulit', 'tantangan serupa relatif mudah diselesaikan, jadi dipilih skenario yang lebih sulit'],
                $rate <= self::LOW_RATE => ['mudah', 'tantangan serupa jarang diselesaikan, jadi dipilih skenario yang lebih mudah'],
                default => ['sedang', 'tingkat penyelesaian tantangan serupa sedang, jadi dipilih skenario tingkat sedang'],
            };
            $best = self::nearest($options, $target);
            $reason = sprintf('solve-rate historis %d%% (%d dari %d peserta) untuk kategori dan tingkat ini; %s', (int) round($rate * 100), $solved, $attempted, $why);
            if ($options[$best]['kesulitan'] !== $target) {
                $reason .= sprintf(' (tingkat %s tidak tersedia, dipilih yang terdekat)', $target);
            }
        } else {
            $best = self::fewestSteps($options);
            $reason = sprintf(
                'belum ada data historis untuk kategori dan tingkat ini; dipilih skenario dengan %d langkah rantai serangan, paling sedikit sehingga paling mudah diverifikasi otomatis',
                $options[$best]['langkahRantai']
            );
        }

        foreach ($options as $i => $o) {
            $options[$i]['direkomendasikan'] = $i === $best;
            $options[$i]['alasanRekomendasi'] = $i === $best ? $reason : '';
        }

        return $options;
    }

    /** @param list<array{kesulitan: string, langkahRantai: int}> $options */
    private static function nearest(array $options, string $target): int
    {
        $best = 0;
        foreach ($options as $i => $o) {
            $d = abs(self::RANK[$o['kesulitan']] - self::RANK[$target]);
            $bd = abs(self::RANK[$options[$best]['kesulitan']] - self::RANK[$target]);
            if ($d < $bd || ($d === $bd && $o['langkahRantai'] < $options[$best]['langkahRantai'])) {
                $best = $i;
            }
        }

        return $best;
    }

    /** @param list<array{langkahRantai: int}> $options */
    private static function fewestSteps(array $options): int
    {
        $best = 0;
        foreach ($options as $i => $o) {
            if ($o['langkahRantai'] < $options[$best]['langkahRantai']) {
                $best = $i;
            }
        }

        return $best;
    }
}
