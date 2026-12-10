<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Services\MaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/** Maintenance mode closes the site to everyone except the owner. */
class MaintenanceModeTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private const OWNER = 'admin.rawat@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
        app(MaintenanceMode::class)->set(false);
    }

    protected function tearDown(): void
    {
        // The switch lives in the database and would close the site for every later test.
        app(MaintenanceMode::class)->set(false);
        parent::tearDown();
    }

    private function ownerToken(): string
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);

        return $token;
    }

    private function signedIn(string $token): static
    {
        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
    }

    private function toggle(string $token, array $data): TestResponse
    {
        return $this->signedIn($token)->withSession($this->adminMfaSession())->post('/pintu-uji-rahasia/pemeliharaan', $data);
    }

    public function test_enabling_needs_a_fresh_code_and_is_audited(): void
    {
        $token = $this->ownerToken();
        $mode = app(MaintenanceMode::class);

        $this->toggle($token, ['aktif' => '1'])->assertSessionHas('error');
        $this->toggle($token, ['aktif' => '1', 'totp_code' => '000000'])->assertSessionHas('error');
        $this->assertFalse($mode->isActive());

        $code = app(CryptoService::class)->generateTotpCode(self::TEST_TOTP_SECRET);
        $this->toggle($token, ['aktif' => '1', 'totp_code' => $code])->assertSessionHas('success');
        $this->assertTrue($mode->isActive());
        $this->assertNotNull(AdminAudit::on('mysql_audit')->where('action', 'maintenance_enabled')->first());

        $this->toggle($token, ['aktif' => '0'])->assertSessionHas('success');
        $this->assertFalse($mode->isActive());
        $this->assertNotNull(AdminAudit::on('mysql_audit')->where('action', 'maintenance_disabled')->first());
    }

    public function test_visitors_and_students_are_blocked_while_it_is_on(): void
    {
        $student = $this->createStudentSession('mnt');
        app(MaintenanceMode::class)->set(true);

        foreach (['/', '/masuk', '/daftar', '/tantangan'] as $path) {
            $this->get($path)->assertStatus(503)->assertSee('Sedang dalam pemeliharaan');
        }
        $this->signedIn($student['token'])->get('/beranda')->assertStatus(503);
        $this->postJson('/api/auth/login', ['email' => 'a@b.test', 'password' => 'x'])
            ->assertStatus(503)->assertJsonPath('code', 'MAINTENANCE');
        $this->post('/pintu-uji-rahasia/pemeliharaan', ['aktif' => '0'])->assertStatus(404);
        $this->assertTrue(app(MaintenanceMode::class)->isActive());
    }

    public function test_the_owner_and_the_admin_sign_in_stay_reachable(): void
    {
        $token = $this->ownerToken();
        app(MaintenanceMode::class)->set(true);

        $this->get('/pintu-uji-rahasia')->assertStatus(200);
        $this->get('/up')->assertStatus(200);
        $this->get('/api/auth/google/start')->assertRedirectContains('accounts.google.com');
        $this->signedIn($token)->get('/')->assertSuccessful();
        $this->signedIn($token)->withSession($this->adminMfaSession())->get('/pintu-uji-rahasia/dasbor')
            ->assertOk()->assertSee('PEMELIHARAAN AKTIF');
    }

    public function test_google_sign_in_creates_nothing_for_other_accounts_while_it_is_on(): void
    {
        app(MaintenanceMode::class)->set(true);
        $email = 'baru.'.Str::random(6).'@mhs.kampus.ac.id';
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'uji']),
            'openidconnect.googleapis.com/*' => Http::response(['email' => $email, 'email_verified' => true, 'sub' => Str::random(20), 'name' => 'Uji']),
        ]);

        $res = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::OAUTH_STATE_COOKIE_NAME, 'keadaan')
            ->withUnencryptedCookie(AuthService::OAUTH_VERIFIER_COOKIE_NAME, 'pemeriksa')
            ->get('/api/auth/google/callback?code=abc&state=keadaan');

        $res->assertRedirect('/');
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        $this->assertSame(0, DB::table('users')->where('email', $email)->count());
    }
}
