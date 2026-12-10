<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use App\Support\PublicChallengeCard;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/** D2: the public landing in identity v2 shows only real, safe data and a keyboard-operable navbar. */
class LandingV2Test extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    private function guestHtml(): string
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->get('/')->assertOk()->getContent();
    }

    public function test_the_card_projection_keeps_only_display_fields(): void
    {
        $card = PublicChallengeCard::fromDescriptor([
            'id' => '04-masuk-tanpa-sandi-sqli',
            'title' => 'Otentikasi Tanpa Kata Sandi',
            'summary' => 'Ringkasan.',
            'owaspCategory' => 'A03:2021 - Injection',
            'skillLevel' => 'Menengah',
            'referenceSolution' => ['summary' => 'RAHASIA-SOLUSI'],
            'flag' => ['files' => [['path' => '/var/www/flag.txt']]],
            'image' => ['digest' => 'sha256:abc'],
        ]);

        $this->assertSame(['id', 'judul', 'kategori', 'tingkat', 'tingkatSlug', 'ringkasan', 'navTeaser'], array_keys($card));
        $this->assertSame('menengah', $card['tingkatSlug']);
        $this->assertStringNotContainsString('RAHASIA-SOLUSI', json_encode($card));
    }

    public function test_the_projection_rejects_unsafe_ids_and_falls_back_to_a_known_level(): void
    {
        $this->assertNull(PublicChallengeCard::fromDescriptor(['id' => '../etc/passwd', 'title' => 'X']));
        $this->assertNull(PublicChallengeCard::fromDescriptor(['id' => 'ok-1', 'title' => '  ']));
        $this->assertSame('pemula', PublicChallengeCard::fromDescriptor(['id' => 'ok-1', 'title' => 'X', 'skillLevel' => 'Sakti'])['tingkatSlug']);
        $this->assertLessThanOrEqual(153, mb_strlen(PublicChallengeCard::fromDescriptor(['id' => 'ok-1', 'title' => 'X', 'summary' => str_repeat('a', 400)])['ringkasan']));
    }

    public function test_the_controller_sends_the_projection_and_never_the_full_descriptors(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $response = $this->get('/')->assertOk()->assertViewHas('tantangan')->assertViewMissing('challenges');
        $cards = $response->viewData('tantangan');
        $this->assertNotEmpty($cards);
        foreach ($cards as $card) {
            $this->assertSame(['id', 'judul', 'kategori', 'tingkat', 'tingkatSlug', 'ringkasan', 'navTeaser'], array_keys($card));
        }
    }

    public function test_the_html_carries_no_answers_flags_or_image_digests(): void
    {
        $html = $this->guestHtml();

        foreach (['referenceSolution', 'patchSummary', 'reproductionSteps', 'sha256:', 'KANCIL{', 'flag.txt', 'registry.kancil.local'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "Halaman publik memuat {$needle}");
        }
    }

    public function test_the_challenge_cards_match_the_catalogue_and_show_the_level_as_text(): void
    {
        $html = $this->guestHtml();
        $cards = PublicChallengeCard::fromDescriptors(app(ChallengeScoringService::class)->listAllDescriptors());

        $this->assertNotEmpty($cards);
        $this->assertSame(count($cards), substr_count($html, 'v2-challenge"'));
        foreach ($cards as $card) {
            $this->assertStringContainsString('v2-level--'.$card['tingkatSlug'].'">'.$card['tingkat'].'</span>', $html);
            $this->assertStringContainsString('href="/tantangan/'.$card['id'].'"', $html);
        }
        // The hero counter is the real catalogue size.
        $this->assertStringContainsString('<span class="v2-stat__num">'.count($cards).'</span>', $html);
    }

    public function test_the_navbar_is_operable_and_labelled(): void
    {
        $html = $this->guestHtml();

        $this->assertStringContainsString('data-nav-toggle', $html);
        $this->assertStringContainsString('aria-controls="v2-nav-panel"', $html);
        $this->assertStringContainsString('aria-controls="v2-mega-tantangan"', $html);
        $this->assertSame(2, substr_count($html, 'aria-expanded="false"'));
        $this->assertStringContainsString('aria-label="Navigasi utama"', $html);
        $this->assertStringContainsString('data-testid="nav-login-btn"', $html);
        $this->assertStringContainsString('data-testid="nav-register-btn"', $html);
        $this->assertStringNotContainsString('theme-toggle', $html);
        foreach (['jaminan', 'alur', 'tantangan', 'faq', 'beranda'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html, "Bagian #{$id} hilang");
        }
    }

    public function test_the_name_comes_from_the_config_and_changes_in_one_place(): void
    {
        config(['identitas.nama' => 'Nama Uji Landing']);
        $html = $this->guestHtml();

        $this->assertStringContainsString('<title>Nama Uji Landing - Laboratorium Virtual Keamanan Siber</title>', $html);
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'Nama Uji Landing'));
        $this->assertStringNotContainsString('CyberRange', $html);
    }

    public function test_the_page_has_no_invented_content_and_the_script_does_not_touch_web_storage(): void
    {
        $html = $this->guestHtml();
        $visible = strip_tags((string) preg_replace('/<(script|style)\b.*?<\/\1>/is', '', $html));

        foreach (['Testimoni', 'testimoni', 'Lorem', 'John Doe', 'OSINT', 'Sertifikat', 'Papan peringkat'] as $needle) {
            $this->assertStringNotContainsString($needle, $visible, "Konten karangan: {$needle}");
        }
        $js = (string) file_get_contents(public_path('js/landing-v2.js'));
        $this->assertDoesNotMatchRegularExpression('/localStorage|sessionStorage|document\.cookie/', $js);
    }

    public function test_the_script_handles_escape_outside_click_and_current_section(): void
    {
        $js = (string) file_get_contents(public_path('js/landing-v2.js'));

        $this->assertStringContainsString('"Escape"', $js);
        $this->assertStringContainsString('nav.contains(ev.target)', $js);
        $this->assertStringContainsString('IntersectionObserver', $js);
        $this->assertStringContainsString('aria-current', $js);
    }
}
