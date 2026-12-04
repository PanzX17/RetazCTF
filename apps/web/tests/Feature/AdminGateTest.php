<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use App\Support\AdminLoginPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\TestCase;

/**
 * T-21: one admin gate (/admin), no legacy /soc, no duplicate login route, no owner email on the login page.
 */
class AdminGateTest extends TestCase
{
    use CreatesStudentSession;

    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function ownerCookie(): string
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        return $token;
    }

    public function test_legacy_soc_route_is_404_for_everyone(): void
    {
        $this->get('/soc')->assertStatus(404);

        $student = $this->createStudentSession('t21');
        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/soc')->assertStatus(404);

        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $this->ownerCookie())
            ->withSession($this->adminMfaSession())
            ->get('/soc')->assertStatus(404);
    }

    public function test_the_sign_in_page_exists_only_at_the_configured_address(): void
    {
        $this->get('/pintu-uji-rahasia')->assertStatus(200);
        foreach (['/hayo-admin', '/admin/masuk', '/portal-admin/masuk', '/pintu-uji-lain'] as $path) {
            $this->get($path)->assertStatus(404);
        }

        // The address follows the configuration at request time, so a route cache cannot freeze it.
        config(['admin.login_path' => 'alamat-baru-sekali']);
        $this->get('/alamat-baru-sekali')->assertStatus(200);
        $this->get('/pintu-uji-rahasia')->assertStatus(404);
    }

    public function test_a_missing_or_short_address_means_no_sign_in_page(): void
    {
        foreach (['', 'pendek', 'ada spasi di sini'] as $value) {
            config(['admin.login_path' => $value]);
            $this->assertNull(AdminLoginPath::path(), $value);
        }
        config(['admin.login_path' => '']);
        $this->get('/pintu-uji-rahasia')->assertStatus(404);
    }

    public function test_anonymous_visitors_are_never_told_the_address(): void
    {
        $this->get('/admin/mfa')->assertStatus(404);
        $this->post('/admin/mfa', ['totp_code' => '000000'])->assertStatus(404);
        foreach (['/', '/masuk', '/daftar', '/dosen/masuk'] as $path) {
            $this->assertStringNotContainsString('pintu-uji-rahasia', (string) $this->get($path)->getContent(), $path);
        }
    }

    public function test_login_page_never_prints_the_owner_email(): void
    {
        foreach (['/pintu-uji-rahasia'] as $path) {
            $res = $this->get($path);
            $res->assertStatus(200);
            $this->assertStringNotContainsStringIgnoringCase(self::OWNER, (string) $res->getContent(), $path);
        }
    }

    public function test_dev_login_still_works_without_a_posted_email(): void
    {
        $this->ensureOwnerAdmin(self::OWNER);

        $res = $this->post('/admin/dev-login');

        $res->assertRedirect('/admin/mfa');
    }

    public function test_admin_never_gets_redirected_to_the_legacy_soc_path(): void
    {
        foreach (['/beranda', '/'] as $path) {
            $res = $this->withCredentials()
                ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $this->ownerCookie())
                ->get($path);
            $this->assertStringNotContainsString('/soc', (string) $res->headers->get('Location'), $path);
        }

        $sources = '';
        foreach (['app/Http/Controllers/PageController.php', 'app/Http/Controllers/ApiController.php', 'resources/views/partials/app-shell.blade.php'] as $f) {
            $sources .= file_get_contents(base_path($f));
        }
        $this->assertDoesNotMatchRegularExpression("#['\"]/soc['\"]#", $sources);
    }

    public function test_admin_sidebar_links_to_the_admin_dashboard(): void
    {
        $html = view('partials.app-shell', [
            'user' => ['role' => 'admin', 'email' => 'x@y.z', 'fullName' => 'X', 'full_name' => 'X'],
            'active' => 'soc',
        ])->render();

        $this->assertStringContainsString('href="/admin"', $html);
        $this->assertStringNotContainsString('href="/soc"', $html);
    }

    public function test_admin_logout_returns_to_the_home_page(): void
    {
        $owner = $this->ensureOwnerAdmin((string) config('admin.owner_email'));

        $this->actingAs($owner)->withSession($this->adminMfaSession())
            ->post('/admin/logout')
            ->assertRedirect('/');
    }

    public function test_the_closed_profile_overlay_cannot_swallow_clicks(): void
    {
        $css = (string) file_get_contents(public_path('css/reflective-card.css'));

        $this->assertMatchesRegularExpression('/\.reflective-profile-modal-backdrop\s*\{[^}]*visibility:\s*hidden;/', $css);
    }
}
