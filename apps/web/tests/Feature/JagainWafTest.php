<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\IsolatedTestCase;

class JagainWafTest extends IsolatedTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.jagain' => ['enabled' => true, 'url' => 'https://waf.test', 'key' => 'swaf_secretkey']]);
    }

    public function test_blocked_request_gets_403_with_incident_code(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'BLOCKED', 'log_id' => 42])]);

        $this->get("/?id=1' OR '1'='1")->assertStatus(403)->assertSee('Kode insiden: #42');
    }

    public function test_allowed_request_passes(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'ALLOWED', 'log_id' => 1])]);

        $this->get('/?q=halo')->assertOk();
    }

    public function test_plain_visit_is_tracked_and_gets_a_device_cookie(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'ALLOWED'])]);

        $this->get('/')->assertOk()->assertCookie('jagain_device');

        Http::assertSent(fn (HttpRequest $r) => $r['track'] === true && $r['query_params'] === '' && $r['body'] === '');
    }

    public function test_block_page_from_the_waf_is_shown(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'BLOCKED', 'page' => '<h1>KAMU DIBLOKIR</h1>', 'page_status' => 429])]);

        $this->get('/')->assertStatus(429)->assertSee('KAMU DIBLOKIR');
    }

    public function test_login_attack_gets_the_normal_failed_login_answer(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'BLOCKED', 'decoy' => true, 'page' => 'DITOLAK'])]);

        $response = $this->postJson('/api/auth/login', ['email' => "admin' OR '1'='1", 'password' => 'x']);

        // A well-formed random address reaches the app, so it fails as a wrong login, not as bad input.
        $this->assertNotSame(403, $response->status());
        $this->assertStringNotContainsString('DITOLAK', (string) $response->getContent());
        $this->assertStringNotContainsString('INVALID_INPUT', (string) $response->getContent());
    }

    public function test_exercise_payloads_are_not_sent(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'ALLOWED'])]);

        $this->post('/api/challenges/sqli-1/jelaskan?x=1', ['penjelasan' => "' OR 1=1 --"]);

        Http::assertSent(fn (HttpRequest $r) => $r['body'] === '' && $r['query_params'] === '');
    }

    public function test_admin_area_is_never_sent(): void
    {
        config(['admin.login_path' => 'pintu-rahasia']);
        Http::fake();

        $this->get('/pintu-rahasia/dasbor?q=1');

        Http::assertNothingSent();
    }

    public function test_fail_open_when_waf_is_down(): void
    {
        Http::fake(['waf.test/*' => Http::response('', 500)]);
        $this->get('/?q=halo')->assertOk();
    }

    public function test_sensitive_fields_and_key_are_not_leaked(): void
    {
        Http::fake(['waf.test/*' => Http::response(['action' => 'ALLOWED', 'log_id' => 1])]);
        Log::spy();

        $this->post('/api/auth/login', ['email' => 'a@b.id', 'password' => 'rahasia123', 'flag' => 'FLAG{x}', '_token' => 't']);

        Http::assertSent(function (HttpRequest $r) {
            $body = (string) $r['body'];

            return $r->hasHeader('X-API-Key', 'swaf_secretkey')
                && str_contains($body, 'a@b.id')
                && ! str_contains($body, 'rahasia123')
                && ! str_contains($body, 'FLAG{x}');
        });
    }
}
