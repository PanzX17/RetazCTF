<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/** A2: the challenge catalogue uses the shared student shell and component styles. */
class CatalogPageTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function visit(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan');
    }

    public function test_the_catalogue_uses_the_sidebar_shell_and_marks_tantangan_current(): void
    {
        $s = $this->createStudentSession('kat');
        $html = $this->visit($s['token'])->assertOk()->getContent();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringNotContainsString('launch-header', $html);
        $this->assertMatchesRegularExpression('#href="/tantangan"[^>]*aria-current="page"#', $html);
        $this->assertStringContainsString('k-tabel', $html);
    }

    public function test_the_catalogue_keeps_its_filters_rows_and_actions(): void
    {
        $s = $this->createStudentSession('kat2');
        $html = $this->visit($s['token'])->assertOk()->getContent();

        foreach (['filter-skill-level', 'filter-status', 'data-challenge-row', 'catalog-summary-badges', 'open-challenge-00-pengenalan-http', 'filtered-empty-challenges'] as $hook) {
            $this->assertStringContainsString($hook, $html);
        }
        $this->assertStringContainsString('/js/katalog.js', $html);
    }

    public function test_the_catalogue_has_no_inline_styles_and_no_blue_stylesheet(): void
    {
        $s = $this->createStudentSession('kat3');
        $html = $this->visit($s['token'])->assertOk()->getContent();
        $start = (int) strpos($html, 'id="main-content"');
        $main = substr($html, $start, (int) strpos($html, '</main>') - $start);

        $this->assertSame(0, substr_count($main, ' style="'), 'use component classes instead of style attributes');

        $css = (string) file_get_contents(public_path('css/katalog.css'));
        $this->assertDoesNotMatchRegularExpression('/#0[0-9a-f]{2}[5-9a-f][0-9a-f]{2}/i', $css);
    }

    public function test_the_sidebar_offers_the_lecturer_menu_to_a_lecturer_only(): void
    {
        $s = $this->createStudentSession('kat4');

        $this->assertStringNotContainsString('Kelas dan evaluasi', $this->visit($s['token'])->getContent());
        $this->assertStringContainsString('Kelas dan evaluasi', $this->visit($s['lecturerToken'])->assertOk()->getContent());
    }
}
