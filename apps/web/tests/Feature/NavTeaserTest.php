<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesAdminChallenge;
use App\Support\PublicChallengeCard;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-feature 1: the one-line teaser in the "Tantangan" dropdown.
 */
class NavTeaserTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use SyncsBundledChallenges;

    private const CHALLENGES = [
        '00-pengenalan-http', '01-berkas-cadangan-terlupa', '02-pencarian-pantul-xss',
        '03-dokumen-idor', '04-masuk-tanpa-sandi-sqli', '07-kata-sandi-tersimpan-lemah',
    ];

    /** @return array<string, mixed> */
    private function descriptor(array $extra = []): array
    {
        return $extra + ['id' => 'ok-1', 'title' => 'Judul', 'summary' => 'Ringkasan.', 'owaspCategory' => 'A01:2021 - Broken Access Control', 'skillLevel' => 'Dasar'];
    }

    public function test_the_teaser_is_projected(): void
    {
        $card = PublicChallengeCard::fromDescriptor($this->descriptor(['navTeaser' => '  Satu kalimat pemancing.  ']));

        $this->assertSame('Satu kalimat pemancing.', $card['navTeaser']);
    }

    public function test_a_missing_or_invalid_teaser_becomes_an_empty_string(): void
    {
        $this->assertSame('', PublicChallengeCard::fromDescriptor($this->descriptor())['navTeaser']);
        $this->assertSame('', PublicChallengeCard::fromDescriptor($this->descriptor(['navTeaser' => ['x']]))['navTeaser']);
        $this->assertSame('', PublicChallengeCard::fromDescriptor($this->descriptor(['navTeaser' => '   ']))['navTeaser']);
        $this->assertSame('', PublicChallengeCard::fromDescriptor($this->descriptor(['navTeaser' => str_repeat('a', 81)]))['navTeaser']);
        $this->assertSame(80, mb_strlen(PublicChallengeCard::fromDescriptor($this->descriptor(['navTeaser' => str_repeat('a', 80)]))['navTeaser']));
    }

    public function test_the_whitelist_still_drops_secret_fields(): void
    {
        $card = PublicChallengeCard::fromDescriptor($this->descriptor([
            'navTeaser' => 'Teaser.',
            'referenceSolution' => ['summary' => 'RAHASIA-SOLUSI'],
            'flag' => ['files' => [['path' => '/var/www/flag.txt']]],
            'image' => ['digest' => 'sha256:abc'],
        ]));

        $this->assertSame(['id', 'judul', 'kategori', 'tingkat', 'tingkatSlug', 'ringkasan', 'navTeaser'], array_keys($card));
        $this->assertStringNotContainsString('RAHASIA-SOLUSI', json_encode($card));
        $this->assertStringNotContainsString('sha256:', json_encode($card));
        $this->assertStringNotContainsString('flag.txt', json_encode($card));
    }

    public function test_every_built_in_challenge_has_a_teaser_within_the_limit(): void
    {
        foreach (self::CHALLENGES as $id) {
            $yaml = Yaml::parseFile(base_path('../../challenges/'.$id.'/challenge.yaml'));
            $this->assertIsString($yaml['navTeaser'] ?? null, "{$id} tanpa navTeaser");
            $this->assertLessThanOrEqual(80, mb_strlen($yaml['navTeaser']), "{$id} navTeaser terlalu panjang");
            $this->assertNotSame('', trim($yaml['navTeaser']));
        }
    }

    public function test_the_dropdown_shows_the_teaser_as_main_line_and_category_as_badge(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $html = $this->get('/')->assertOk()->getContent();
        $cards = PublicChallengeCard::fromDescriptors(app(ChallengeScoringService::class)->listAllDescriptors());

        $withTeaser = array_values(array_filter($cards, static fn (array $c): bool => $c['navTeaser'] !== ''));
        $this->assertNotEmpty($withTeaser);
        foreach ($withTeaser as $card) {
            $this->assertStringContainsString('<span class="v2-mega__teaser">'.e($card['navTeaser']).'</span>', $html);
        }
        $this->assertStringContainsString('v2-mega__badge', $html);
    }

    public function test_without_a_teaser_the_dropdown_falls_back_to_category_and_level(): void
    {
        $html = view('landing.profil.navbar', ['tantangan' => [[
            'id' => 'ok-1', 'judul' => 'Judul', 'kategori' => 'A01:2021 - Broken Access Control', 'tingkat' => 'Dasar',
            'tingkatSlug' => 'dasar', 'ringkasan' => '', 'navTeaser' => '',
        ]]])->render();

        $this->assertStringContainsString('v2-mega__desc', $html);
        $this->assertStringContainsString('A01:2021 - Broken Access Control', $html);
        $this->assertStringNotContainsString('v2-mega__teaser', $html);
    }

    public function test_the_admin_form_requires_a_manually_written_teaser(): void
    {
        $payload = $this->threeTaskPayload('soal-teaser-kosong');
        unset($payload['nav_teaser']);

        $this->storeAdminChallenge($payload)->assertStatus(422);
        $this->assertSame(0, DB::table('challenges')->where('id', 'soal-teaser-kosong')->count());
    }

    public function test_the_admin_form_refuses_a_teaser_over_80_characters(): void
    {
        $payload = array_replace($this->threeTaskPayload('soal-teaser-panjang'), ['nav_teaser' => str_repeat('a', 81)]);

        $this->storeAdminChallenge($payload)->assertStatus(422);
        $this->assertSame(0, DB::table('challenges')->where('id', 'soal-teaser-panjang')->count());
    }

    public function test_a_valid_teaser_is_stored_in_the_descriptor(): void
    {
        $payload = array_replace($this->threeTaskPayload('soal-teaser-ok'), ['nav_teaser' => 'Satu kalimat pemancing tanpa bocoran.']);

        $this->storeAdminChallenge($payload)->assertRedirect()->assertSessionHasNoErrors();

        $descriptor = json_decode((string) DB::table('challenges')->where('id', 'soal-teaser-ok')->value('descriptor_json'), true);
        $this->assertSame('Satu kalimat pemancing tanpa bocoran.', $descriptor['navTeaser'] ?? null);
    }
}
