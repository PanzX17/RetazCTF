<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

/**
 * T-08: the short admin session cannot be bypassed through sessions.mfa_verified.
 */
class AdminSessionTtlTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 15]);
    }

    /** Admin with a long-lived login cookie whose DB row says mfa_verified = 1 (the old bypass). */
    private function adminCookie(): string
    {
        $admin = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        return $token;
    }

    public function test_freshly_verified_admin_session_is_accepted(): void
    {
        $token = $this->adminCookie();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->get('/pintu-uji-rahasia/dasbor')
            ->assertStatus(200);
    }

    public function test_first_and_second_request_after_ttl_both_go_to_mfa(): void
    {
        $token = $this->adminCookie();

        $first = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession(now()->subMinutes(16)->timestamp))
            ->get('/pintu-uji-rahasia/dasbor');
        $first->assertRedirect('/pintu-uji-rahasia/mfa');

        // No re-seeding: this is the request that used to slip through on sessions.mfa_verified = 1.
        $second = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->get('/pintu-uji-rahasia/dasbor');
        $second->assertRedirect('/pintu-uji-rahasia/mfa');

        // The MFA page must show the form, not bounce back to /admin (no redirect loop).
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/pintu-uji-rahasia/mfa')
            ->assertStatus(200);
    }

    public function test_db_flag_alone_never_grants_admin_access(): void
    {
        $token = $this->adminCookie();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/pintu-uji-rahasia/dasbor')
            ->assertRedirect('/pintu-uji-rahasia/mfa');
    }

    public function test_json_admin_endpoint_after_ttl_returns_mfa_required(): void
    {
        $token = $this->adminCookie();

        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession(now()->subMinutes(16)->timestamp))
            ->postJson('/pintu-uji-rahasia/audit/verify')
            ->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
    }

    public function test_ttl_is_read_from_one_config_value_including_the_error_message(): void
    {
        config(['admin.session_ttl_minutes' => 5]);
        $token = $this->adminCookie();

        // Verified 4 minutes ago but idle for 6: the idle limit comes from the same config value.
        $res = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession([
                'admin_totp_verified_at' => now()->subMinutes(4)->timestamp,
                'admin_last_activity' => now()->subMinutes(6)->timestamp,
            ])
            ->get('/pintu-uji-rahasia/dasbor');

        $res->assertRedirectContains('/pintu-uji-rahasia');
        $this->assertStringContainsString('5 menit', rawurldecode((string) $res->headers->get('Location')));
        $this->assertStringNotContainsString('15 menit', rawurldecode((string) $res->headers->get('Location')));
    }
}
