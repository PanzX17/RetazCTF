<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/** A2: the learning-path page uses the student shell, stays within three blocks and links only real challenges. */
class LearnPageTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function html(): string
    {
        $s = $this->createStudentSession('bel');

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/belajar')->assertOk()->getContent();
    }

    private function main(string $html): string
    {
        $start = (int) strpos($html, 'id="main-content"');

        return substr($html, $start, (int) strpos($html, '</main>') - $start);
    }

    public function test_it_uses_the_sidebar_shell_without_a_page_footer_or_inline_styles(): void
    {
        $html = $this->html();
        $main = $this->main($html);

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringNotContainsString('launch-header', $html);
        $this->assertMatchesRegularExpression('#href="/belajar"[^>]*aria-current="page"#', $html);
        $this->assertSame(0, substr_count($main, ' style="'));
        $this->assertStringNotContainsString('<footer', $html);
    }

    public function test_it_has_at_most_three_content_blocks(): void
    {
        $this->assertLessThanOrEqual(3, substr_count($this->main($this->html()), '<section'));
    }

    public function test_every_module_links_to_a_real_challenge(): void
    {
        $html = $this->html();
        preg_match_all('#href="/tantangan/([a-z0-9-]+)/lanjut"#', $html, $m);
        $real = array_map('basename', glob(base_path('../../challenges/*'), GLOB_ONLYDIR) ?: []);

        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $id) {
            $this->assertContains($id, $real, "unknown challenge {$id}");
        }
        $this->assertStringNotContainsString('dokumen-transkrip-milik-pengguna-lain', $html);
    }

    public function test_the_level_filter_is_real_and_the_quiz_size_is_not_misstated(): void
    {
        $main = $this->main($this->html());

        $this->assertSame(1, preg_match_all('/data-filter-tingkat="semua"/', $main));
        $this->assertGreaterThanOrEqual(4, preg_match_all('/data-modul-tingkat="[0-4]"/', $main));
        $this->assertStringNotContainsString('10 Soal', $main);
        $this->assertStringNotContainsString('Selamat', $main);
    }
}
