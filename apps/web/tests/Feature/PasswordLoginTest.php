<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use App\Support\DevAdminMock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;

/**
 * T-10 (K2 = B): a safe password login. password_verify always runs, empty passwords never pass,
 * attempts are rate limited, and failures look the same whether or not the address exists.
 */
class PasswordLoginTest extends IsolatedTestCase
{
    private const PASSWORD = 'RahasiaKuat123#';

    /** @param array<string, mixed> $over */
    private function makeUser(array $over = []): array
    {
        $email = $over['email'] ?? ('login.'.bin2hex(random_bytes(4)).'@cyberlab.org');
        $id = (string) Str::uuid();
        DB::table('users')->insert(array_merge([
            'id' => $id,
            'correlation_id' => (string) Str::uuid(),
            'email' => $email,
            'email_verified_at' => now()->utc()->format('Y-m-d H:i:s.v'),
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT),
            'full_name' => 'Pengguna Login',
            'google_sub' => 'pwd-sub-'.$id,
            'role' => 'mahasiswa',
            'status' => 'active',
            'skill_level' => 'Pemula',
            'tos_accepted_at' => now(),
            'research_pseudonym' => app(CryptoService::class)->deriveResearchPseudonym($id),
            'mfa_enabled' => 0,
        ], $over));

        return ['id' => $id, 'email' => $email];
    }

    private function login(string $email, string $password, string $ip = '203.0.113.200'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    public function test_correct_password_of_a_verified_account_gets_a_session(): void
    {
        $u = $this->makeUser();

        $res = $this->login($u['email'], self::PASSWORD);

        $res->assertStatus(200);
        $res->assertJsonPath('ok', true);
        $res->assertCookie(AuthService::SESSION_COOKIE_NAME);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $u['id'])->count());
    }

    public function test_every_kind_of_failure_looks_identical(): void
    {
        $withPassword = $this->makeUser();
        $googleOnly = $this->makeUser(['password_hash' => null, 'google_sub' => 'sub-'.Str::random(8)]);

        $shape = fn (TestResponse $r) => [$r->getStatusCode(), collect($r->json())->except('correlationId')->all()];
        $wrong = $this->login($withPassword['email'], 'SandiSalah999', '203.0.113.201');
        $unknown = $this->login('tidak.ada.'.bin2hex(random_bytes(3)).'@cyberlab.org', self::PASSWORD, '203.0.113.202');
        $noPassword = $this->login($googleOnly['email'], self::PASSWORD, '203.0.113.203');

        $this->assertSame(401, $wrong->getStatusCode());
        $this->assertSame($shape($wrong), $shape($unknown));
        $this->assertSame($shape($wrong), $shape($noPassword));
        $wrong->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
    }

    public function test_empty_or_missing_password_never_logs_in(): void
    {
        $u = $this->makeUser();

        foreach (['', '   '] as $i => $pw) {
            $res = $this->login($u['email'], $pw, '203.0.113.21'.$i);
            $this->assertContains($res->getStatusCode(), [400, 401, 422]);
            $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        }
        $res = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.219'])->postJson('/api/auth/login', ['email' => $u['email']]);
        $this->assertContains($res->getStatusCode(), [400, 401, 422]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u['id'])->count());
    }

    public function test_unverified_account_is_refused_even_with_the_right_password(): void
    {
        $u = $this->makeUser(['email_verified_at' => null]);

        $res = $this->login($u['email'], self::PASSWORD);

        $res->assertStatus(403);
        $res->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);

        // A wrong password on the same account stays indistinguishable from any other failure.
        $this->login($u['email'], 'SandiSalah999', '203.0.113.231')->assertStatus(401);
    }

    public function test_failed_attempts_are_limited_per_address_and_per_ip(): void
    {
        $u = $this->makeUser();
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(401, $this->login($u['email'], 'SandiSalah'.$i, '198.51.100.'.(80 + $i))->getStatusCode());
        }
        // Sixth attempt for the same address, from yet another IP, is blocked - even with the right password.
        $this->assertSame(429, $this->login($u['email'], self::PASSWORD, '198.51.100.99')->getStatusCode());

        // One IP gets a looser budget (a classroom shares an address): 30 attempts, then blocked.
        for ($i = 1; $i <= 30; $i++) {
            $this->assertSame(401, $this->login("x{$i}@cyberlab.org", 'SandiSalah', '198.51.100.120')->getStatusCode(), "percobaan {$i}");
        }
        $this->assertSame(429, $this->login('x31@cyberlab.org', 'SandiSalah', '198.51.100.120')->getStatusCode());
    }

    public function test_suspended_account_is_sent_to_the_appeal_page_and_banned_is_refused(): void
    {
        $suspended = $this->makeUser(['status' => 'suspended']);
        $banned = $this->makeUser(['status' => 'banned']);

        $s = $this->login($suspended['email'], self::PASSWORD, '203.0.113.241');
        $s->assertStatus(200);
        $s->assertJsonPath('redirectTo', '/banding');

        $this->login($banned['email'], self::PASSWORD, '203.0.113.242')->assertStatus(403);
    }

    public function test_admin_accounts_cannot_use_the_password_login(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $res = $this->login($admin['email'], self::PASSWORD, '203.0.113.251');

        $res->assertStatus(401);
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
    }

    public function test_registration_enforces_a_password_policy_the_login_can_rely_on(): void
    {
        $auth = app(AuthService::class);
        foreach (['pendek1', str_repeat('a', 73)] as $pw) {
            $out = $auth->registerPublicAccount([
                'fullName' => 'Uji Sandi', 'email' => 'sandi.'.bin2hex(random_bytes(3)).'@cyberlab.org',
                'password' => $pw, 'profession' => 'Umum',
            ]);
            $this->assertFalse($out['ok'], strlen($pw).' karakter');
        }
    }

    public function test_dev_callback_no_longer_lets_an_empty_password_through(): void
    {
        $u = $this->makeUser();

        foreach ([['email' => $u['email']], ['email' => $u['email'], 'password' => '']] as $i => $body) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->postJson('/api/auth/dev-callback', $body);
            $this->assertNotSame(200, $res->getStatusCode(), 'kasus '.$i);
            $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        }
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u['id'])->count());
    }

    public function test_dev_callback_is_off_outside_local_and_testing(): void
    {
        $request = Request::create('/api/auth/dev-callback', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1']);

        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            $this->assertFalse(DevAdminMock::enabled($request), $env);
        }
    }

    public function test_login_forms_use_the_password_endpoint(): void
    {
        foreach (['masuk.blade.php', 'partials/auth-modal.blade.php'] as $view) {
            $src = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('/api/auth/login', $src, $view);
            $this->assertStringNotContainsString('/api/auth/dev-callback', $src, $view);
        }
    }
}
