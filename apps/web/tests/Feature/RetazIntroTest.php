<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\AssetVersion;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * The RetazCTF intro: full variant only on the public landing, short variant only after a
 * successful sign-in, scoped CSS variables, local fonts only, and an animated wordmark with no
 * flag-like text.
 */
class RetazIntroTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    public function test_only_the_public_landing_asks_for_the_full_intro(): void
    {
        $guest = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('src="'.AssetVersion::url('/js/retaz-intro.js').'" data-intro="penuh" data-retaz-masuk=""', $guest);

        $s = $this->createStudentSession('intro1');
        $dashboard = (string) $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/')->getContent();
        $this->assertStringContainsString('src="'.AssetVersion::url('/js/retaz-intro.js').'" data-intro="" data-retaz-masuk=""', $dashboard);

        $other = (string) $this->get('/aturan-main')->getContent();
        $this->assertStringNotContainsString('data-intro="penuh"', $other);
    }

    public function test_a_server_side_sign_in_marks_only_the_next_page(): void
    {
        $s = $this->createStudentSession('intro2');
        $first = (string) $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->withSession(['retaz_masuk' => true])->get('/')->getContent();
        $this->assertStringContainsString('data-retaz-masuk="1"', $first);
    }

    public function test_the_intro_css_is_scoped_and_uses_local_fonts_only(): void
    {
        $css = (string) file_get_contents(public_path('css/retaz-intro.css'));
        $this->assertStringNotContainsString(':root', $css);
        $this->assertDoesNotMatchRegularExpression('#https?://|@import#i', $css);
        // The loader palette is declared on #loader, not on html or body.
        $this->assertMatchesRegularExpression('/#loader\s*\{[^}]*--green:\s*#00ff88/i', $css);

        preg_match_all('#url\("(/fonts/[^"]+)"\)#', $css, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $url) {
            $this->assertFileExists(public_path(ltrim($url, '/')));
        }
        $this->assertFileExists(public_path('fonts/jetbrains-mono-OFL.txt'));
    }

    public function test_the_loader_shows_the_wordmark_and_login_failure_sets_nothing(): void
    {
        $js = (string) file_get_contents(public_path('js/retaz-intro.js'));
        $this->assertStringContainsString('<div id="wm"', $js);
        $this->assertStringContainsString('<span class="tag"><span>CTF</span></span>', $js);
        $this->assertStringNotContainsString('KANCIL{', $js);
        // The intro has no skip button.
        $this->assertStringNotContainsString('<button', $js);
        $this->assertDoesNotMatchRegularExpression('#https?://#', $js);

        $modal = (string) file_get_contents(resource_path('views/partials/auth-modal.blade.php'));
        $failure = strpos($modal, 'if (!res.ok || !data.ok)');
        $marker = strpos($modal, "sessionStorage.setItem('retaz_masuk'");
        $this->assertNotFalse($failure);
        $this->assertNotFalse($marker);
        // The marker is only written after the failure branch has returned.
        $this->assertGreaterThan($failure, $marker);
    }
}
