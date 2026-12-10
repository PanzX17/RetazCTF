<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ScenarioRecommender;
use PHPUnit\Framework\TestCase;

/**
 * The recommendation is backend logic, not an AI opinion: it is tested without any AI call.
 */
class ScenarioRecommenderTest extends TestCase
{
    /** @return list<array{judul: string, pola: string, kesulitan: string, langkahRantai: int}> */
    private function options(): array
    {
        return [
            ['judul' => 'A', 'pola' => 'pola a', 'kesulitan' => 'sulit', 'langkahRantai' => 5],
            ['judul' => 'B', 'pola' => 'pola b', 'kesulitan' => 'mudah', 'langkahRantai' => 2],
            ['judul' => 'C', 'pola' => 'pola c', 'kesulitan' => 'sedang', 'langkahRantai' => 3],
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function pick(?array $history, ?array $options = null): array
    {
        $out = ScenarioRecommender::recommend($options ?? $this->options(), $history);
        $chosen = array_values(array_filter($out, static fn (array $o): bool => $o['direkomendasikan'] === true));
        $this->assertCount(1, $chosen, 'Tepat satu opsi direkomendasikan.');

        return [$chosen[0], $out];
    }

    public function test_a_high_historical_solve_rate_recommends_the_harder_option(): void
    {
        [$chosen] = $this->pick(['attempted' => 10, 'solved' => 9]);

        $this->assertSame('A', $chosen['judul']);
        $this->assertStringContainsString('90%', $chosen['alasanRekomendasi']);
        $this->assertStringContainsString('solve-rate', $chosen['alasanRekomendasi']);
    }

    public function test_a_low_historical_solve_rate_recommends_the_easier_option(): void
    {
        [$chosen] = $this->pick(['attempted' => 10, 'solved' => 2]);

        $this->assertSame('B', $chosen['judul']);
        $this->assertStringContainsString('20%', $chosen['alasanRekomendasi']);
    }

    public function test_a_middling_solve_rate_recommends_the_middle_option(): void
    {
        [$chosen] = $this->pick(['attempted' => 10, 'solved' => 5]);

        $this->assertSame('C', $chosen['judul']);
    }

    public function test_without_enough_history_the_simplest_chain_to_verify_wins(): void
    {
        foreach ([null, ['attempted' => 0, 'solved' => 0], ['attempted' => ScenarioRecommender::MIN_ATTEMPTS - 1, 'solved' => 4]] as $history) {
            [$chosen] = $this->pick($history);

            $this->assertSame('B', $chosen['judul'], 'Langkah rantai paling sedikit.');
            $this->assertStringContainsString('belum ada data historis', $chosen['alasanRekomendasi']);
            $this->assertStringContainsString('langkah', $chosen['alasanRekomendasi']);
        }
    }

    public function test_a_missing_target_difficulty_falls_back_to_the_nearest_then_the_fewest_steps(): void
    {
        $options = [
            ['judul' => 'A', 'pola' => 'a', 'kesulitan' => 'mudah', 'langkahRantai' => 4],
            ['judul' => 'B', 'pola' => 'b', 'kesulitan' => 'mudah', 'langkahRantai' => 2],
            ['judul' => 'C', 'pola' => 'c', 'kesulitan' => 'sedang', 'langkahRantai' => 3],
        ];

        // Target "sulit": nearest available is "sedang".
        [$chosen] = $this->pick(['attempted' => 10, 'solved' => 9], $options);
        $this->assertSame('C', $chosen['judul']);

        // Target "mudah" with two candidates: the one with fewer steps.
        [$chosen] = $this->pick(['attempted' => 10, 'solved' => 1], $options);
        $this->assertSame('B', $chosen['judul']);
    }

    public function test_only_the_recommended_option_carries_a_reason_and_nothing_else_changes(): void
    {
        [, $out] = $this->pick(['attempted' => 10, 'solved' => 5]);

        foreach ($out as $o) {
            $this->assertSame($o['direkomendasikan'], $o['alasanRekomendasi'] !== '');
        }
        $this->assertSame(['A', 'B', 'C'], array_column($out, 'judul'));
    }

    public function test_an_ai_supplied_recommendation_is_ignored(): void
    {
        $options = $this->options();
        $options[0]['direkomendasikan'] = true;
        $options[0]['alasanRekomendasi'] = 'AI bilang ini paling bagus';

        [$chosen, $out] = $this->pick(null, $options);

        $this->assertSame('B', $chosen['judul']);
        $this->assertStringNotContainsString('AI bilang', json_encode($out));
    }
}
