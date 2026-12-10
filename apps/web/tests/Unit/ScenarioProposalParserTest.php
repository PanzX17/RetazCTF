<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ScenarioProposalParser;
use PHPUnit\Framework\TestCase;

class ScenarioProposalParserTest extends TestCase
{
    /** @return array<string, mixed> */
    private function opt(string $n, array $over = []): array
    {
        return $over + ['judul' => "Skenario $n", 'pola' => "Pola serangan $n pada formulir pencarian.", 'kesulitan' => 'sedang', 'langkahRantai' => 3];
    }

    private function raw(array $options): string
    {
        return (string) json_encode(['opsi' => $options], JSON_UNESCAPED_UNICODE);
    }

    public function test_exactly_three_valid_options_are_parsed(): void
    {
        $out = ScenarioProposalParser::parse($this->raw([$this->opt('1'), $this->opt('2', ['kesulitan' => 'mudah']), $this->opt('3', ['kesulitan' => 'sulit', 'langkahRantai' => 6])]));

        $this->assertIsArray($out);
        $this->assertCount(3, $out);
        $this->assertSame(['judul', 'pola', 'kesulitan', 'langkahRantai'], array_keys($out[0]));
        $this->assertSame(6, $out[2]['langkahRantai']);
    }

    public function test_a_markdown_fence_around_the_json_is_accepted(): void
    {
        $raw = "```json\n".$this->raw([$this->opt('1'), $this->opt('2'), $this->opt('3')])."\n```";

        $this->assertCount(3, (array) ScenarioProposalParser::parse($raw));
    }

    public function test_any_count_other_than_three_is_refused(): void
    {
        $this->assertNull(ScenarioProposalParser::parse($this->raw([$this->opt('1'), $this->opt('2')])));
        $this->assertNull(ScenarioProposalParser::parse($this->raw([$this->opt('1'), $this->opt('2'), $this->opt('3'), $this->opt('4')])));
        $this->assertNull(ScenarioProposalParser::parse($this->raw([])));
    }

    public function test_malformed_options_are_refused(): void
    {
        $three = fn (array $bad): string => $this->raw([$this->opt('1'), $this->opt('2'), $bad]);

        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['kesulitan' => 'gila']))));
        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['judul' => '  ']))));
        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['pola' => '']))));
        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['langkahRantai' => 0]))));
        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['langkahRantai' => 'banyak']))));
        $this->assertNull(ScenarioProposalParser::parse($three($this->opt('3', ['judul' => str_repeat('x', 121)]))));
        $this->assertNull(ScenarioProposalParser::parse('bukan json'));
        $this->assertNull(ScenarioProposalParser::parse('{"opsi": "x"}'));
    }

    public function test_the_ai_cannot_smuggle_extra_fields_through(): void
    {
        $out = (array) ScenarioProposalParser::parse($this->raw([
            $this->opt('1', ['direkomendasikan' => true, 'alasanRekomendasi' => 'x', 'flag' => 'KANCIL{x}', 'kode' => '<?php']),
            $this->opt('2'),
            $this->opt('3'),
        ]));

        $this->assertSame(['judul', 'pola', 'kesulitan', 'langkahRantai'], array_keys($out[0]));
    }
}
