<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SentenceCounter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The server decides how many sentences a text has. The browser has a twin (public/js/kalimat.js) for the
 * live hint; both read tests/fixtures/kalimat.json, and packages/shared/tests/kalimat.test.ts checks the twin.
 */
class SentenceCounterTest extends TestCase
{
    /** @return array<string, array{string, int}> */
    public static function cases(): array
    {
        $rows = json_decode((string) file_get_contents(__DIR__.'/../fixtures/kalimat.json'), true, 512, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($rows as $row) {
            $out[$row['nama']] = [$row['teks'], $row['kalimat']];
        }

        return $out;
    }

    #[DataProvider('cases')]
    public function test_it_counts_like_the_shared_fixture(string $text, int $expected): void
    {
        $this->assertSame($expected, SentenceCounter::count($text));
    }

    public function test_the_limits_match_the_browser_twin(): void
    {
        $this->assertSame(
            ['minSentences' => 3, 'warnAbove' => 5, 'minChars' => 60, 'maxChars' => 1200],
            SentenceCounter::LIMITS
        );
        $js = (string) file_get_contents(__DIR__.'/../../public/js/kalimat.js');
        $this->assertStringContainsString('minSentences: 3', $js);
        $this->assertStringContainsString('warnAbove: 5', $js);
        $this->assertStringContainsString('minChars: 60', $js);
        $this->assertStringContainsString('maxChars: 1200', $js);
    }
}
