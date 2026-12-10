<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\IsolatedTestCase;

/**
 * T-28: the public threat feed cannot be used to force outbound fetches.
 */
class ThreatIntelligenceRefreshTest extends IsolatedTestCase
{
    private const FEED = 'https://feed.invalid/ancaman.json';

    protected function setUp(): void
    {
        parent::setUp();
        Env::getRepository()->set('THREAT_INTEL_FEED_URL', self::FEED);
        putenv('THREAT_INTEL_FEED_URL='.self::FEED);
        Cache::flush();
        Http::fake([self::FEED => Http::response(['items' => []], 200)]);
    }

    protected function tearDown(): void
    {
        Env::getRepository()->clear('THREAT_INTEL_FEED_URL');
        putenv('THREAT_INTEL_FEED_URL');
        parent::tearDown();
    }

    public function test_refresh_parameter_from_a_guest_does_not_force_a_new_fetch(): void
    {
        $this->getJson('/api/threat-intelligence')->assertStatus(200);
        Http::assertSentCount(1); // the first call fills the cache

        for ($i = 0; $i < 5; $i++) {
            $this->getJson('/api/threat-intelligence?refresh=1')->assertStatus(200);
            $this->getJson('/api/threat-intelligence?refresh=true')->assertStatus(200);
        }

        Http::assertSentCount(1);
    }

    public function test_the_service_method_that_forces_a_refresh_is_not_reachable_from_the_public_controller(): void
    {
        $src = (string) file_get_contents(app_path('Http/Controllers/ApiController.php'));
        $start = (int) strpos($src, 'public function threatIntelligence');
        $body = substr($src, $start, 900);

        $this->assertStringNotContainsString('refreshThreatAdvisories', $body);
        $this->assertStringNotContainsString("query('refresh')", $body);
    }

    public function test_a_scheduled_command_refreshes_the_feed(): void
    {
        $this->getJson('/api/threat-intelligence')->assertStatus(200); // warm the cache
        Http::assertSentCount(1);

        $this->assertSame(0, Artisan::call('kancil:refresh-threat-intel'));

        Http::assertSentCount(2);
        $scheduled = collect(app(Schedule::class)->events())->contains(
            fn ($event) => str_contains((string) $event->command, 'kancil:refresh-threat-intel')
        );
        $this->assertTrue($scheduled, 'Perintah penyegaran harus dijadwalkan');
    }

    public function test_pages_no_longer_ask_for_a_forced_refresh(): void
    {
        foreach (['landing.blade.php', 'beranda.blade.php'] as $view) {
            $src = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringNotContainsString('threat-intelligence?refresh', $src, $view);
        }
    }
}
