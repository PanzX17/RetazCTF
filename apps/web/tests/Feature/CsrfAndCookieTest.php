<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * T-09: /api/* is covered by CSRF protection and session cookies are Secure outside local.
 */
class CsrfAndCookieTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    /** @var array<string, string|null> */
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            $value === null ? Env::getRepository()->clear($name) : Env::getRepository()->set($name, $value);
        }
        parent::tearDown();
    }

    /** Laravel skips CSRF while running tests; this binding makes the real check run. */
    private function enforceCsrf(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_api_paths_are_not_excluded_from_csrf_validation(): void
    {
        // The exclusion list is registered lazily, when the HTTP kernel builds its middleware.
        $this->get('/')->assertStatus(200);
        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        $this->assertNotContains('api/*', $excluded);
        $this->assertSame([], array_values(array_filter($excluded, fn ($p) => str_starts_with((string) $p, 'api'))));
    }

    public function test_state_changing_api_post_without_token_gets_419(): void
    {
        $this->enforceCsrf();
        $s = $this->createStudentSession('csrf1');

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/auth/logout');

        $res->assertStatus(419);
    }

    public function test_api_post_with_a_valid_token_is_accepted(): void
    {
        $this->enforceCsrf();
        $s = $this->createStudentSession('csrf2');

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->withSession(['_token' => 'token-uji-csrf'])
            ->postJson('/api/auth/logout', [], ['X-CSRF-TOKEN' => 'token-uji-csrf']);

        $this->assertNotSame(419, $res->getStatusCode());
    }

    public function test_pages_expose_the_token_and_load_the_csrf_helper_script(): void
    {
        $res = $this->get('/');
        $res->assertStatus(200);
        $res->assertSee('<meta name="csrf-token"', false);
        $res->assertSee('/js/csrf.js', false);

        $this->assertFileExists(public_path('js/csrf.js'));
        $js = (string) file_get_contents(public_path('js/csrf.js'));
        $this->assertStringContainsString('X-CSRF-TOKEN', $js);
    }

    public function test_admin_layout_also_loads_the_csrf_helper(): void
    {
        config(['admin.owner_email' => 'admin.soc@kampus.ac.id']);
        $admin = $this->ensureOwnerAdmin('admin.soc@kampus.ac.id');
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

        $res = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->get('/pintu-uji-rahasia/audit');

        $res->assertStatus(200);
        $res->assertSee('<meta name="csrf-token"', false);
        $res->assertSee('/js/csrf.js', false);
    }

    public function test_every_logout_form_carries_a_csrf_field(): void
    {
        foreach (['dashboard/v2/sidebar.blade.php', 'profil.blade.php'] as $view) {
            $src = (string) file_get_contents(resource_path('views/'.$view));
            preg_match_all('#<form[^>]*action="/api/[^"]*"[^>]*>.*?</form>#s', $src, $forms);
            $this->assertNotEmpty($forms[0], "{$view}: form ke /api tidak ditemukan");
            foreach ($forms[0] as $form) {
                $this->assertStringContainsString('@csrf', $form, "{$view}: form ke /api tanpa @csrf");
            }
        }
    }

    public function test_session_cookies_are_secure_outside_local_even_without_cookie_secure_env(): void
    {
        $this->saved['COOKIE_SECURE'] = Env::getRepository()->get('COOKIE_SECURE');
        Env::getRepository()->clear('COOKIE_SECURE');
        putenv('COOKIE_SECURE');
        unset($_ENV['COOKIE_SECURE'], $_SERVER['COOKIE_SECURE']);
        $auth = app(AuthService::class);

        foreach (['production', 'staging', 'testing'] as $env) {
            $this->app['env'] = $env;
            $this->assertTrue($auth->makeCookie('kancil_session', 'x', 60)->isSecure(), "Cookie harus Secure di {$env}");
        }

        $this->app['env'] = 'local';
        $this->assertFalse($auth->makeCookie('kancil_session', 'x', 60)->isSecure(), 'Pengembangan lokal boleh tanpa HTTPS');
    }
}
