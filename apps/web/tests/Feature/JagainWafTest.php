<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class JagainWafTest extends TestCase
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

    public function test_plain_request_is_not_sent_to_waf(): void
    {
        Http::fake();
        $this->get('/')->assertOk();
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

        $this->post('/masuk-uji', ['email' => 'a@b.id', 'password' => 'rahasia123', 'flag' => 'FLAG{x}', '_token' => 't']);

        Http::assertSent(function (HttpRequest $r) {
            $body = (string) $r['body'];

            return $r->hasHeader('X-API-Key', 'swaf_secretkey')
                && str_contains($body, 'a@b.id')
                && ! str_contains($body, 'rahasia123')
                && ! str_contains($body, 'FLAG{x}');
        });
    }
}
