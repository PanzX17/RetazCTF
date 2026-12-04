<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Services\AdminTrustedDevice;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Support\AdminDoor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The owner signs in only from the secret page; a trusted browser may skip the code. */
class AdminSignInDoorTest extends TestCase
{
    private const OWNER = 'admin.pintu@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30, 'admin.trusted_device_days' => 30]);
    }

    private function fakeGoogle(string $email): void
    {
        $sub = DB::table('users')->where('email', $email)->value('google_sub') ?: 'sub-'.Str::random(16);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'uji']),
            'openidconnect.googleapis.com/*' => Http::response(['email' => $email, 'email_verified' => true, 'sub' => $sub, 'name' => 'Uji']),
        ]);
    }

    /** @param array<string, string> $cookies */
    private function googleBack(array $cookies = []): TestResponse
    {
        return $this->withCredentials()
            ->withUnencryptedCookie(AuthService::OAUTH_STATE_COOKIE_NAME, 'keadaan')
            ->withUnencryptedCookie(AuthService::OAUTH_VERIFIER_COOKIE_NAME, 'pemeriksa')
            ->withCookies($cookies)
            ->get('/api/auth/google/callback?code=abc&state=keadaan');
    }

    private function door(string $state = 'keadaan'): array
    {
        return [AdminDoor::COOKIE => 'state|'.(now()->timestamp + 300).'|'.$state];
    }

    private function sessionsOf(string $userId): int
    {
        return DB::table('sessions')->where('user_id', $userId)->count();
    }

    public function test_public_sign_in_rejects_the_owner_with_a_visible_notice(): void
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $before = $this->sessionsOf($owner->id);
        $this->fakeGoogle(self::OWNER);

        foreach ([[], $this->door('state-lain'), [AdminDoor::COOKIE => 'buka|'.(now()->timestamp + 300)]] as $cookies) {
            $res = $this->googleBack($cookies);
            $res->assertRedirect('/?masuk=1')->assertSessionHas('auth_error', 'Akun ini ditolak. Gunakan halaman masuk admin.');
            $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        }
        $this->assertSame($before, $this->sessionsOf($owner->id));
        $this->withSession(['auth_error' => 'Akun ini ditolak. Gunakan halaman masuk admin.'])->get('/?masuk=1')
            ->assertSee('Akun ini ditolak. Gunakan halaman masuk admin.');

        $this->postJson('/api/auth/dev-callback', ['email' => self::OWNER])
            ->assertStatus(403)->assertJsonPath('code', 'ADMIN_ACCOUNT_REJECTED');
    }

    public function test_the_secret_page_opens_the_door_and_the_start_binds_it(): void
    {
        $page = $this->get('/pintu-uji-rahasia')->assertOk()->assertCookie(AdminDoor::COOKIE);
        $this->assertStringStartsWith('buka|', (string) $page->getCookie(AdminDoor::COOKIE)->getValue());

        $start = $this->withCredentials()->withCookie(AdminDoor::COOKIE, 'buka|'.(now()->timestamp + 300))->get('/api/auth/google/start');
        $this->assertStringStartsWith('state|', (string) $start->getCookie(AdminDoor::COOKIE)->getValue());
    }

    public function test_starting_without_the_secret_page_gives_no_door(): void
    {
        // The query flag alone proves nothing.
        $this->get('/api/auth/google/start?admin=1')->assertCookieMissing(AdminDoor::COOKIE);
    }

    public function test_the_secret_page_registers_nobody_else(): void
    {
        $email = 'asing.'.Str::random(6).'@mhs.kampus.ac.id';
        $this->fakeGoogle($email);

        $res = $this->googleBack($this->door());

        $res->assertRedirectContains('/pintu-uji-rahasia');
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        $this->assertSame(0, DB::table('users')->where('email', $email)->count());
    }

    public function test_an_unknown_browser_is_asked_for_the_code(): void
    {
        $this->ensureOwnerAdmin(self::OWNER);
        $this->fakeGoogle(self::OWNER);

        $this->googleBack($this->door())->assertRedirect('/pintu-uji-rahasia/mfa');
    }

    public function test_a_trusted_browser_goes_straight_in_until_the_totp_secret_changes(): void
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $this->fakeGoogle(self::OWNER);
        $trust = app(AdminTrustedDevice::class)->issue($owner->id)->getValue();
        $cookies = $this->door() + [AdminTrustedDevice::COOKIE => $trust];

        $this->googleBack($cookies)->assertRedirect('/pintu-uji-rahasia/dasbor')->assertSessionHas('admin_totp_verified_at');
        $row = AdminAudit::on('mysql_audit')->where('action', 'admin_login_success')->orderByDesc('id')->first();
        $this->assertSame('trusted_device', $row->details_sanitized['method']);

        $original = $owner->mfa_secret_encrypted;
        DB::table('users')->where('id', $owner->id)->update(['mfa_secret_encrypted' => app(CryptoService::class)->encryptMfaSecret('KRSXG5CTMVRXEZLU')]);
        try {
            $this->googleBack($cookies)->assertRedirect('/pintu-uji-rahasia/mfa');
        } finally {
            DB::table('users')->where('id', $owner->id)->update(['mfa_secret_encrypted' => $original]);
        }
    }

    public function test_trust_is_only_granted_when_ticked(): void
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 0,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $submit = function (array $extra) use ($token): TestResponse {
            DB::table('users')->where('email', self::OWNER)->update(['mfa_last_used_step' => null]);
            $code = app(CryptoService::class)->generateTotpCode(self::TEST_TOTP_SECRET);

            return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
                ->post('/pintu-uji-rahasia/mfa', ['code' => $code] + $extra);
        };

        $submit([])->assertRedirect('/pintu-uji-rahasia/dasbor')->assertCookieMissing(AdminTrustedDevice::COOKIE);
        $submit(['percaya' => '1'])->assertRedirect('/pintu-uji-rahasia/dasbor')->assertCookie(AdminTrustedDevice::COOKIE);
    }

    public function test_the_short_session_still_ends_on_a_trusted_browser(): void
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);

        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withCookie(AdminTrustedDevice::COOKIE, (string) app(AdminTrustedDevice::class)->issue($owner->id)->getValue())
            ->withSession($this->adminMfaSession(now()->subHour()->timestamp))
            ->get('/pintu-uji-rahasia/dasbor')
            ->assertRedirectContains('/pintu-uji-rahasia');
        $this->assertSame(0, DB::table('sessions')->where('token_hash', app(CryptoService::class)->sha256Hex($token))->count());
    }
}
