<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\RateLimitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class RateLimitTest extends IsolatedTestCase
{
    public function test_enforces_login_rate_limit_and_logs_rate_limit_exceeded(): void
    {
        $rateLimit = app(RateLimitService::class);
        $subject = 'test-ip-login-'.bin2hex(random_bytes(4));

        $r1 = $rateLimit->consumeRateLimit(['action' => 'login', 'subjectKey' => $subject, 'limit' => 3, 'windowSeconds' => 60]);
        $r2 = $rateLimit->consumeRateLimit(['action' => 'login', 'subjectKey' => $subject, 'limit' => 3, 'windowSeconds' => 60]);
        $r3 = $rateLimit->consumeRateLimit(['action' => 'login', 'subjectKey' => $subject, 'limit' => 3, 'windowSeconds' => 60]);

        $this->assertTrue($r1['allowed']);
        $this->assertTrue($r2['allowed']);
        $this->assertTrue($r3['allowed']);
        $this->assertSame(0, $r3['remaining']);

        $correlationId = (string) Str::uuid();
        $r4 = $rateLimit->consumeRateLimit([
            'action' => 'login',
            'subjectKey' => $subject,
            'correlationId' => $correlationId,
            'limit' => 3,
            'windowSeconds' => 60,
        ]);

        $this->assertFalse($r4['allowed']);
        $this->assertGreaterThan(0, $r4['retryAfterSeconds']);

        $event = DB::table('security_events')->where('correlation_id', $correlationId)->first();
        $this->assertNotNull($event);
        $this->assertSame('rate_limit_exceeded', $event->event_type);
    }

    public function test_enforces_registration_and_token_creation_rate_limits(): void
    {
        $rateLimit = app(RateLimitService::class);
        $regSubject = 'test-ip-reg-'.bin2hex(random_bytes(4));
        $tokenSubject = 'test-user-tok-'.bin2hex(random_bytes(4));

        $this->assertTrue($rateLimit->consumeRateLimit(['action' => 'register', 'subjectKey' => $regSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);
        $this->assertTrue($rateLimit->consumeRateLimit(['action' => 'register', 'subjectKey' => $regSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);
        $this->assertFalse($rateLimit->consumeRateLimit(['action' => 'register', 'subjectKey' => $regSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);

        $this->assertTrue($rateLimit->consumeRateLimit(['action' => 'create_token', 'subjectKey' => $tokenSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);
        $this->assertTrue($rateLimit->consumeRateLimit(['action' => 'create_token', 'subjectKey' => $tokenSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);
        $this->assertFalse($rateLimit->consumeRateLimit(['action' => 'create_token', 'subjectKey' => $tokenSubject, 'limit' => 2, 'windowSeconds' => 60])['allowed']);
    }
}
