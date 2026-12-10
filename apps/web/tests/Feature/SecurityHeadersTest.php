<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;

/**
 * T-25: security headers on every response, a strict nonce-based CSP on the admin dashboard,
 * and no third-party scripts anywhere in the admin area.
 */
class SecurityHeadersTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    /** @var list<string> */
    private const ADMIN_PAGES = ['/pintu-uji-rahasia/dasbor', '/pintu-uji-rahasia/pengguna', '/pintu-uji-rahasia/tantangan', '/pintu-uji-rahasia/tantangan/buat', '/pintu-uji-rahasia/tampilan/mitra', '/pintu-uji-rahasia/soc', '/pintu-uji-rahasia/soc/kasus', '/pintu-uji-rahasia/audit'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function adminGet(string $path): TestResponse
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);

        return $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->withSession($this->adminMfaSession())->get($path);
    }

    public function test_every_response_carries_the_basic_security_headers(): void
    {
        foreach (['/', '/tantangan', '/api/threat-intelligence'] as $path) {
            $res = $this->get($path);
            $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'), $path);
            $this->assertSame('DENY', $res->headers->get('X-Frame-Options'), $path);
            $this->assertSame('strict-origin-when-cross-origin', $res->headers->get('Referrer-Policy'), $path);
            $this->assertNotEmpty($res->headers->get('Permissions-Policy'), $path);
            $this->assertNotEmpty($res->headers->get('Content-Security-Policy'), $path);
        }
    }

    public function test_hsts_is_sent_only_over_https_outside_local_and_testing(): void
    {
        $this->assertNull($this->get('/')->headers->get('Strict-Transport-Security'), 'testing + http');

        $this->app['env'] = 'production';
        $this->assertNull($this->get('/')->headers->get('Strict-Transport-Security'), 'production over plain http');

        $secure = $this->get('https://localhost/');
        $this->assertMatchesRegularExpression('/^max-age=\d{7,}; includeSubDomains$/', (string) $secure->headers->get('Strict-Transport-Security'));

        $this->app['env'] = 'local';
        $this->assertNull($this->get('https://localhost/')->headers->get('Strict-Transport-Security'), 'local');
    }

    public function test_public_pages_get_an_origin_restricted_csp_without_third_party_hosts(): void
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'", "connect-src 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertDoesNotMatchRegularExpression('#https?://#', $csp, 'Tidak ada host pihak ketiga yang diizinkan');
        $this->assertDoesNotMatchRegularExpression('/\s\*[\s;]/', $csp.' ', 'Tidak ada wildcard');
    }

    public function test_the_admin_dashboard_csp_is_nonce_based_and_matches_every_inline_tag(): void
    {
        $res = $this->adminGet('/pintu-uji-rahasia/dasbor');
        $res->assertStatus(200);
        $csp = (string) $res->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=_-]{16,})'(;|$)/", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        preg_match("/'nonce-([^']+)'/", $csp, $m);
        $nonce = $m[1];

        $html = (string) $res->getContent();
        preg_match_all('/<script(?![^>]*\ssrc=)[^>]*>/i', $html, $scripts);
        preg_match_all('/<style[^>]*>/i', $html, $styles);
        $this->assertNotEmpty($scripts[0]);
        foreach (array_merge($scripts[0], $styles[0]) as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag, 'Tag inline tanpa nonce: '.$tag);
        }
    }

    public function test_the_nonce_changes_on_every_request(): void
    {
        $a = (string) $this->adminGet('/pintu-uji-rahasia/dasbor')->headers->get('Content-Security-Policy');
        $b = (string) $this->adminGet('/pintu-uji-rahasia/dasbor')->headers->get('Content-Security-Policy');

        $this->assertNotSame($a, $b);
    }

    public function test_admin_pages_have_no_inline_handlers_no_third_party_scripts_and_load_local_assets(): void
    {
        foreach (self::ADMIN_PAGES as $path) {
            $res = $this->adminGet($path);
            $this->assertSame(200, $res->getStatusCode(), $path);
            $html = (string) $res->getContent();

            // Real tags only: escaped payloads shown as text (e.g. stored XSS samples) are not attributes.
            $this->assertDoesNotMatchRegularExpression('/<[a-z][^<>]*\son(click|change|submit|input|load|error)\s*=/i', $html, "{$path}: handler inline");
            $this->assertDoesNotMatchRegularExpression('#<script[^>]+src="https?://#i', $html, "{$path}: skrip pihak ketiga");
            $this->assertStringNotContainsString('cdn.tailwindcss.com', $html, $path);
            $this->assertStringNotContainsString('cdn.jsdelivr.net', $html, $path);
            $this->assertStringContainsString('/css/admin.css', $html, $path);
            $this->assertStringContainsString('/js/admin-actions.js', $html, $path);
        }
    }

    public function test_the_soc_dashboard_loads_no_chart_library(): void
    {
        $html = (string) $this->adminGet('/pintu-uji-rahasia/soc')->getContent();

        $this->assertStringNotContainsString('chart.umd.js', $html);
    }

    public function test_built_assets_are_committed_and_the_package_manager_stays_pnpm(): void
    {
        $css = public_path('css/admin.css');
        $chart = public_path('js/chart.umd.js');

        $this->assertFileExists($css);
        $this->assertGreaterThan(10000, filesize($css));
        $this->assertFileExists($chart);
        $this->assertStringContainsString('Chart.js v4', (string) file_get_contents($chart, false, null, 0, 400));

        $pkg = json_decode((string) file_get_contents(base_path('package.json')), true);
        $this->assertArrayHasKey('build:admin', $pkg['scripts']);
        $this->assertArrayHasKey('tailwindcss', $pkg['devDependencies']);
        $this->assertFileDoesNotExist(base_path('package-lock.json'));
        $this->assertFileDoesNotExist(base_path('../../package-lock.json'));
        $this->assertFileExists(base_path('../../pnpm-lock.yaml'));
    }
}
