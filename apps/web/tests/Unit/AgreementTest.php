<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Agreement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Quadratic weighted Cohen's kappa for ordinal scores 0 to 2. The expected values were computed with a
 * separate implementation (plain Python, the textbook formula), not with the code under test.
 */
class AgreementTest extends TestCase
{
    /** @return array<string, array{list<int>, list<int>, ?float}> */
    public static function cases(): array
    {
        return [
            'perfect agreement' => [[0, 1, 2, 2, 1, 0], [0, 1, 2, 2, 1, 0], 1.0],
            'partial agreement' => [[0, 0, 1, 1, 2, 2], [0, 1, 1, 2, 2, 2], 0.75],
            'complete opposite' => [[0, 0, 2, 2], [2, 2, 0, 0], -1.0],
            'ten pairs' => [[2, 2, 1, 1, 0, 2, 1, 0, 0, 2], [2, 1, 1, 2, 0, 2, 0, 0, 1, 2], 0.7101449275362319],
            'both raters always give the same score' => [[1, 1, 1, 1], [1, 1, 1, 1], null],
        ];
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     */
    #[DataProvider('cases')]
    public function test_weighted_kappa_matches_the_reference_values(array $a, array $b, ?float $expected): void
    {
        $kappa = Agreement::weightedKappa($a, $b);

        if ($expected === null) {
            $this->assertNull($kappa, 'Kappa tidak terdefinisi bila kedua penilai tidak pernah berbeda skor.');

            return;
        }
        $this->assertEqualsWithDelta($expected, $kappa, 1e-12);
    }

    public function test_exact_agreement_is_the_share_of_equal_pairs(): void
    {
        $this->assertEqualsWithDelta(4 / 6, Agreement::exactAgreement([0, 0, 1, 1, 2, 2], [0, 1, 1, 2, 2, 2]), 1e-12);
        $this->assertNull(Agreement::exactAgreement([], []));
    }

    public function test_it_refuses_input_that_is_not_a_valid_pairing(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Agreement::weightedKappa([0, 1], [0]);
    }

    public function test_it_refuses_scores_outside_the_scale(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Agreement::weightedKappa([0, 3], [0, 2]);
    }

    public function test_too_few_pairs_give_no_kappa(): void
    {
        $this->assertNull(Agreement::weightedKappa([], []));
        $this->assertNull(Agreement::weightedKappa([2], [1]));
    }
}
