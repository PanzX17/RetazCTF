<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\TextSimilarity;
use PHPUnit\Framework\TestCase;

/**
 * TF-IDF cosine similarity (smoothed idf, sublinear tf, l2 normalisation). The reference values come from
 * a separate Python implementation of the same definition. It is a review aid for the lecturer, never an
 * accusation, and it never leaves the server.
 */
class TextSimilarityTest extends TestCase
{
    private const DOCS = [
        'Celah ini terjadi karena kueri hanya memeriksa nomor dokumen dan tidak memeriksa pemilik.',
        'Celah terjadi karena kueri hanya memeriksa nomor dokumen, tidak memeriksa pemilik dokumen.',
        'Penyerang dapat membaca dokumen orang lain lalu perbaikannya memakai kueri berparameter.',
        'Kata sandi disimpan sebagai hash MD5 tanpa garam sehingga mudah dipecahkan.',
    ];

    public function test_it_matches_the_reference_values(): void
    {
        $m = TextSimilarity::matrix(self::DOCS);

        $this->assertEqualsWithDelta(0.870587825168103, $m[0][1], 1e-9);
        $this->assertEqualsWithDelta(0.08694805282149785, $m[0][2], 1e-9);
        $this->assertEqualsWithDelta(0.12614423662969731, $m[1][2], 1e-9);
        $this->assertSame(0.0, $m[0][3]);
        $this->assertSame(0.0, $m[2][3]);
    }

    public function test_the_matrix_is_symmetric_with_a_unit_diagonal(): void
    {
        $m = TextSimilarity::matrix(self::DOCS);

        foreach (array_keys(self::DOCS) as $i) {
            $this->assertEqualsWithDelta(1.0, $m[$i][$i], 1e-12);
            foreach (array_keys(self::DOCS) as $j) {
                $this->assertEqualsWithDelta($m[$i][$j], $m[$j][$i], 1e-12);
            }
        }
    }

    public function test_identical_text_scores_one_and_case_and_punctuation_do_not_matter(): void
    {
        $m = TextSimilarity::matrix(['Kueri tidak aman, bukan?', 'kueri TIDAK aman bukan', 'Sesuatu yang sama sekali berbeda isinya.']);

        $this->assertEqualsWithDelta(1.0, $m[0][1], 1e-12);
        $this->assertLessThan(0.2, $m[0][2]);
    }

    public function test_words_every_text_shares_count_for_less_than_rare_shared_words(): void
    {
        // "yang" is in all four texts, "enkripsi" in only two: sharing the rare word is stronger evidence.
        $common = TextSimilarity::matrix(['yang a b', 'yang c d', 'yang e f', 'yang g h']);
        $rare = TextSimilarity::matrix(['enkripsi a b', 'enkripsi c d', 'x e f', 'y g h']);

        $this->assertLessThan($rare[0][1], $common[0][1]);
    }

    public function test_empty_text_is_similar_to_nothing(): void
    {
        $m = TextSimilarity::matrix(['', 'kata kata', '   ']);

        $this->assertSame(0.0, $m[0][1]);
        $this->assertSame(0.0, $m[0][2]);
        $this->assertSame(0.0, $m[1][2]);
    }

    public function test_pairs_at_or_above_a_threshold_are_listed_once_with_their_indexes(): void
    {
        $pairs = TextSimilarity::pairsAbove(self::DOCS, 0.7);

        $this->assertCount(1, $pairs);
        $this->assertSame([0, 1], [$pairs[0]['a'], $pairs[0]['b']]);
        $this->assertEqualsWithDelta(0.870587825168103, $pairs[0]['similarity'], 1e-9);
        $this->assertSame([], TextSimilarity::pairsAbove(self::DOCS, 0.95));
        $this->assertSame([], TextSimilarity::pairsAbove(['satu'], 0.5));
    }
}
