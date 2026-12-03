<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * T-14: 5 attempts per minute per session and per IP on the second-factor endpoints.
 */
class MfaRateLimitTest extends TestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function newAdminSessionToken(): string
    {
        $admin = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 0,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        return $token;
    }

    private function mfaAttempt(string $token, string $ip = '203.0.113.10')
    {
        return $this->withCredentials()
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->postJson('/api/auth/mfa', ['code' => '000000']);
    }

    private function modeSwitchAttempt(string $token, string $ip = '203.0.113.10')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/mode/switch', [
                'target_mode' => 'darurat',
                'reason' => 'Uji batas laju untuk percobaan TOTP berulang kali.',
                'totp_code' => '000000',
            ]);
    }

    public function test_api_auth_mfa_sixth_attempt_in_a_minute_gets_429(): void
    {
        $token = $this->newAdminSessionToken();

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(403, $this->mfaAttempt($token)->getStatusCode(), "percobaan {$i}");
        }

        $sixth = $this->mfaAttempt($token);
        $this->assertSame(429, $sixth->getStatusCode());
        $this->assertNotEmpty($sixth->headers->get('Retry-After'));
    }

    public function test_api_auth_mfa_is_also_limited_per_ip_across_sessions(): void
    {
        $a = $this->newAdminSessionToken();
        $b = $this->newAdminSessionToken();

        foreach ([$a, $a, $a, $b, $b] as $token) {
            $this->assertSame(403, $this->mfaAttempt($token, '198.51.100.7')->getStatusCode());
        }

        $this->assertSame(429, $this->mfaAttempt($b, '198.51.100.7')->getStatusCode());
        // A different address is not affected.
        $this->assertSame(403, $this->mfaAttempt($b, '198.51.100.8')->getStatusCode());
    }

    public function test_mode_switch_sixth_totp_attempt_gets_429(): void
    {
        $token = $this->newAdminSessionToken();

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->modeSwitchAttempt($token);
            $this->assertNotSame(429, $res->getStatusCode(), "percobaan {$i}");
            $res->assertSessionHas('error');
        }

        $this->assertSame(429, $this->modeSwitchAttempt($token)->getStatusCode());
    }

    public function test_mode_switch_is_also_limited_per_ip(): void
    {
        $a = $this->newAdminSessionToken();
        $b = $this->newAdminSessionToken();

        foreach ([$a, $a, $a, $b, $b] as $token) {
            $this->assertNotSame(429, $this->modeSwitchAttempt($token, '198.51.100.9')->getStatusCode());
        }

        $this->assertSame(429, $this->modeSwitchAttempt($b, '198.51.100.9')->getStatusCode());
    }

    public function test_mode_switch_checks_the_code_through_admin_mfa_service(): void
    {
        $src = (string) file_get_contents(app_path('Http/Controllers/AdminDashboardController.php'));
        $start = (int) strpos($src, 'public function modeSwitch');
        $body = substr($src, $start, 3500);

        $this->assertStringContainsString('$this->mfa->verifyTotp(', $body);
        $this->assertStringNotContainsString('verifyTotpCode(', $body);
    }
}
