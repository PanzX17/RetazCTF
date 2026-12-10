<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LandingPartnerService;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/** T-36: the public landing is the tidy profile, free of unverified claims and decoration, built from partials. */
class LandingPageTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private function guestHtml(): string
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->get('/')->assertOk()->getContent();
    }

    public function test_the_guest_page_has_the_tidy_profile_and_no_unverified_claims(): void
    {
        $html = $this->guestHtml();

        // The headline now wraps a highlighted phrase in a span, so compare the visible text.
        $flat = trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));
        $this->assertStringContainsString('Laboratorium virtual keamanan siber berbahasa Indonesia', $flat);
        $this->assertStringContainsString('data-testid="hero-register-btn"', $html);
        $this->assertStringContainsString('data-testid="hero-login-btn"', $html);
        // Only visible text counts: `width: 100%` in a style attribute is not a claim.
        $visible = strip_tags((string) preg_replace(['/<(script|style)\b.*?<\/\1>/is', '/\sstyle="[^"]*"/i'], '', $html));
        foreach (['100%', 'BSSN', 'CSIRT', 'Live Threat Intel'] as $claim) {
            $this->assertStringNotContainsString($claim, $visible, "Klaim tak terverifikasi masih ada: {$claim}");
        }
        $this->assertStringContainsString('/css/identitas-v2.css', $html);
        $this->assertStringContainsString('/css/landing-v2.css', $html);
    }

    public function test_no_window_mockup_markup_remains_and_v2_css_keeps_the_v1_token_names_free(): void
    {
        $html = $this->guestHtml();

        // docs/KEPUTUSAN.md item 26 lifted the v1 bans on gradients, glass and glow for the landing;
        // the macOS-style mockup and a clash with the v1 colour tokens stay forbidden.
        $this->assertStringNotContainsString('#ef4444', $html, 'Tiga titik jendela macOS (titik merah) masih ada.');
        $this->assertStringNotContainsString('launch-mockup', $html);
        foreach (['css/landing-v2.css', 'css/identitas-v2.css'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/^\s*--(kertas|tinta|aksen|garis)\s*:/m', (string) file_get_contents(public_path($file)), "{$file} tidak boleh menimpa token warna situs.");
        }
        $this->assertFileDoesNotExist(public_path('css/landing.css'));
    }

    public function test_the_page_is_split_into_partials_and_the_template_calls_no_service(): void
    {
        foreach (['navbar', 'hero', 'alur', 'jaminan', 'tantangan', 'mitra', 'faq', 'ajakan', 'kaki'] as $part) {
            $this->assertFileExists(resource_path("views/landing/profil/{$part}.blade.php"));
        }
        foreach (['sidebar', 'lanjutkan', 'ringkasan'] as $part) {
            $this->assertFileExists(resource_path("views/dashboard/v2/{$part}.blade.php"));
        }
        $this->assertFileExists(resource_path('views/landing/ancaman.blade.php'));

        $files = [resource_path('views/landing.blade.php')];
        foreach (['landing', 'dashboard'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path("views/{$dir}"), \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $f) {
                $files[] = $f->getPathname();
            }
        }
        foreach ($files as $path) {
            $this->assertDoesNotMatchRegularExpression('/\bapp\(|LandingPartnerService/', (string) file_get_contents($path), basename($path).' memanggil service dari template.');
        }
    }

    public function test_partner_data_is_injected_by_the_controller(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $this->get('/')->assertOk()->assertViewHas('partners')->assertViewHas('partnerSection');
    }

    public function test_default_partners_carry_no_institution_logos_that_were_not_agreed(): void
    {
        $names = array_column((new \ReflectionMethod(LandingPartnerService::class, 'getDefaultPartners'))->invoke(app(LandingPartnerService::class)), 'name');

        foreach (['BSSN', 'CSIRT', 'Kampus'] as $name) {
            $this->assertNotContains($name, $names);
        }
    }

    public function test_the_signed_in_home_keeps_welcome_and_the_threat_bulletin(): void
    {
        $s = $this->createStudentSession('ld1');
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Selamat Datang Kembali', $html);
        $this->assertStringContainsString('id="threat-feed-container"', $html);
        $this->assertStringNotContainsString('CSIRT', $html);
        $this->assertStringNotContainsString('BSSN', $html);
    }
}
