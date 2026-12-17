<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\EmailVerificationMail;
use App\Services\AuthService;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;

/**
 * T-11 (K1 = B): registration stays public, but an account gets no session until its email is verified,
 * and the owner and staff addresses can never be claimed through public sign-up.
 */
class PublicRegistrationVerificationTest extends IsolatedTestCase
{
    private const PASSWORD = 'RahasiaKuat123#';

    /** @var array<string, string|null> */
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            if ($value === null) {
                Env::getRepository()->clear($name);
                putenv($name);
            } else {
                Env::getRepository()->set($name, $value);
                putenv("{$name}={$value}");
            }
        }
        parent::tearDown();
    }

    private function setEnv(string $name, string $value): void
    {
        $this->saved[$name] ??= Env::getRepository()->get($name);
        Env::getRepository()->set($name, $value);
        putenv("{$name}={$value}");
    }

    private function email(string $prefix = 'umum'): string
    {
        return "{$prefix}.".bin2hex(random_bytes(4)).'@cyberlab.org';
    }

    private function register(string $email, string $ip = '203.0.113.100'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/register-public', [
            'fullName' => 'Peserta Umum',
            'email' => $email,
            'profession' => 'Umum',
            'password' => self::PASSWORD,
        ]);
    }

    private function mailedToken(string $email): string
    {
        $token = '';
        Mail::assertSent(EmailVerificationMail::class, function (EmailVerificationMail $m) use ($email, &$token): bool {
            if (! $m->hasTo($email)) {
                return false;
            }
            parse_str((string) parse_url($m->url, PHP_URL_QUERY), $q);
            $token = (string) ($q['token'] ?? '');

            return $token !== '';
        });

        return $token;
    }

    private function verify(string $token, string $ip = '203.0.113.110'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/verify-email', ['token' => $token]);
    }

    public function test_registration_gives_no_session_and_mails_a_verification_link(): void
    {
        Mail::fake();
        $email = $this->email();

        $res = $this->register($email);

        $res->assertStatus(200);
        $res->assertJsonPath('ok', true);
        $res->assertJsonPath('requiresVerification', true);
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        $this->assertNull($res->json('sessionToken'));
        $this->assertNull(DB::table('users')->where('email', $email)->value('email_verified_at'));
        $this->assertSame(0, DB::table('sessions')->where('user_id', DB::table('users')->where('email', $email)->value('id'))->count());

        $raw = $this->mailedToken($email);
        $this->assertSame(hash('sha256', $raw), DB::table('email_verification_tokens')->orderByDesc('created_at')->value('token_hash'));
        $this->assertStringNotContainsString($raw, (string) $res->getContent());
    }

    public function test_owner_and_staff_addresses_cannot_be_registered_publicly(): void
    {
        Mail::fake();
        $run = bin2hex(random_bytes(3));
        $owner = "pemilik.{$run}@kampus.ac.id";
        $lecturer = "dosen.{$run}@kampus.ac.id";
        $assistant = "asisten.{$run}@kampus.ac.id";
        config(['admin.owner_email' => $owner]);
        $this->setEnv('BOOTSTRAP_LECTURER_EMAILS', $lecturer);
        $this->setEnv('BOOTSTRAP_ASSISTANT_EMAILS', $assistant);

        foreach ([$owner, strtoupper($owner), $lecturer, $assistant] as $i => $email) {
            $res = $this->register($email, '198.51.100.'.(10 + $i));
            $this->assertContains($res->getStatusCode(), [400, 403], $email);
            $this->assertSame(0, DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($email)])->count(), $email);
        }
        Mail::assertNothingSent();
    }

    public function test_valid_token_verifies_the_email_once(): void
    {
        Mail::fake();
        $email = $this->email();
        $this->register($email);
        $raw = $this->mailedToken($email);

        $this->verify($raw)->assertStatus(200)->assertJsonPath('ok', true);
        $this->assertNotNull(DB::table('users')->where('email', $email)->value('email_verified_at'));

        $this->verify($raw, '203.0.113.111')->assertStatus(400);
    }

    public function test_wrong_and_expired_tokens_are_rejected(): void
    {
        Mail::fake();
        $email = $this->email();
        $this->register($email);
        $raw = $this->mailedToken($email);

        $this->verify(str_repeat('c', 64), '203.0.113.120')->assertStatus(400);

        DB::table('email_verification_tokens')->where('token_hash', hash('sha256', $raw))->update(['expires_at' => now()->subMinute()]);
        $this->verify($raw, '203.0.113.121')->assertStatus(400);
        $this->assertNull(DB::table('users')->where('email', $email)->value('email_verified_at'));
    }

    public function test_opening_the_link_page_does_not_verify_anything(): void
    {
        Mail::fake();
        $email = $this->email();
        $this->register($email);
        $raw = $this->mailedToken($email);

        $page = $this->get('/verifikasi-email?token='.$raw);

        $page->assertStatus(200);
        $this->assertNull(DB::table('users')->where('email', $email)->value('email_verified_at'));
        $this->assertSame(0, DB::table('email_verification_tokens')->whereNotNull('used_at')->where('token_hash', hash('sha256', $raw))->count());
    }

    public function test_resend_answers_the_same_for_every_address_and_mails_only_unverified_accounts(): void
    {
        Mail::fake();
        $pending = $this->email('pending');
        $this->register($pending, '203.0.113.130');
        $verified = $this->email('verified');
        $this->register($verified, '203.0.113.131');
        $this->verify($this->mailedToken($verified), '203.0.113.132');
        Mail::fake(); // forget the sign-up mails

        $shape = fn (TestResponse $r) => [$r->getStatusCode(), collect($r->json())->except('correlationId')->all()];
        $r1 = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.133'])->postJson('/api/auth/resend-verification', ['email' => $pending]);
        $r2 = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.134'])->postJson('/api/auth/resend-verification', ['email' => $verified]);
        $r3 = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.135'])->postJson('/api/auth/resend-verification', ['email' => $this->email('nouser')]);

        $this->assertSame($shape($r1), $shape($r2));
        $this->assertSame($shape($r1), $shape($r3));
        $this->assertSame(202, $r1->getStatusCode());
        Mail::assertSent(EmailVerificationMail::class, 1);
    }

    public function test_registration_answers_503_and_creates_no_account_when_the_mail_cannot_be_sent(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused 127.0.0.1:2525'));
        $email = $this->email('gagalkirim');
        $tokens = DB::table('email_verification_tokens')->count();

        $res = $this->register($email, '203.0.113.150');

        $res->assertStatus(503);
        $res->assertJsonPath('ok', false);
        $res->assertJsonPath('code', 'EMAIL_UNAVAILABLE');
        $this->assertStringContainsString('Email verifikasi belum dapat dikirim', (string) $res->json('message'));
        $this->assertStringNotContainsString('2525', (string) $res->getContent());
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);
        $this->assertSame(0, DB::table('users')->where('email', $email)->count());
        $this->assertSame($tokens, DB::table('email_verification_tokens')->count());
    }

    public function test_resend_keeps_the_same_answer_when_the_mail_cannot_be_sent(): void
    {
        Mail::fake();
        $pending = $this->email('pending');
        $this->register($pending, '203.0.113.151');

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));
        $shape = fn (TestResponse $r) => [$r->getStatusCode(), collect($r->json())->except('correlationId')->all()];
        $known = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.152'])->postJson('/api/auth/resend-verification', ['email' => $pending]);
        $unknown = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.153'])->postJson('/api/auth/resend-verification', ['email' => $this->email('nouser')]);

        $this->assertSame(202, $known->getStatusCode());
        $this->assertSame($shape($known), $shape($unknown));
    }

    public function test_verification_endpoints_are_rate_limited(): void
    {
        Mail::fake();
        for ($i = 1; $i <= 10; $i++) {
            $this->assertSame(400, $this->verify(str_repeat('d', 64), '198.51.100.60')->getStatusCode());
        }
        $this->assertSame(429, $this->verify(str_repeat('d', 64), '198.51.100.60')->getStatusCode());

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(202, $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.61'])->postJson('/api/auth/resend-verification', ['email' => "r{$i}@cyberlab.org"])->getStatusCode());
        }
        $this->assertSame(429, $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.61'])->postJson('/api/auth/resend-verification', ['email' => 'r6@cyberlab.org'])->getStatusCode());
    }

    public function test_google_sign_in_creates_a_verified_account(): void
    {
        $email = $this->email('google');
        $this->setEnv('ALLOWED_EMAIL_DOMAINS', 'cyberlab.org');
        $this->setEnv('REQUIRE_CLASS_TOKEN_FOR_SIGNUP', 'false');

        $out = app(AuthService::class)->authenticateWithGoogleIdentity([
            'email' => $email, 'emailVerified' => true, 'fullName' => 'Pengguna Google', 'googleSub' => 'sub-'.$email,
        ]);

        $this->assertTrue($out['ok'], (string) ($out['message'] ?? ''));
        $this->assertNotNull(DB::table('users')->where('email', $email)->value('email_verified_at'));
    }

    public function test_google_sign_in_claims_a_pre_registered_unverified_account_and_drops_its_password(): void
    {
        Mail::fake();
        $email = $this->email('claim');
        $this->register($email); // someone registers the address first, with a password they know
        $this->assertNotNull(DB::table('users')->where('email', $email)->value('password_hash'));

        $out = app(AuthService::class)->authenticateWithGoogleIdentity([
            'email' => $email, 'emailVerified' => true, 'fullName' => 'Pemilik Sebenarnya', 'googleSub' => 'sub-'.$email,
        ]);

        $this->assertTrue($out['ok']);
        $row = DB::table('users')->where('email', $email)->first();
        $this->assertNotNull($row->email_verified_at);
        $this->assertNull($row->password_hash, 'Kata sandi yang dipasang sebelum verifikasi harus dihapus.');
    }

    public function test_google_sign_in_keeps_the_password_of_an_already_verified_account(): void
    {
        Mail::fake();
        $email = $this->email('keep');
        $this->register($email);
        $this->verify($this->mailedToken($email), '203.0.113.140');

        app(AuthService::class)->authenticateWithGoogleIdentity([
            'email' => $email, 'emailVerified' => true, 'fullName' => 'Pengguna', 'googleSub' => 'sub-'.$email,
        ]);

        $this->assertNotNull(DB::table('users')->where('email', $email)->value('password_hash'));
    }

    public function test_registration_is_refused_when_verification_mail_cannot_be_sent(): void
    {
        Mail::fake();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $email = $this->email('nomail');

        $out = app(AuthService::class)->registerPublicAccount([
            'fullName' => 'Tanpa Email', 'email' => $email, 'password' => self::PASSWORD, 'profession' => 'Umum',
        ]);

        $this->assertFalse($out['ok']);
        $this->assertSame(503, $out['statusCode']);
        $this->assertSame(0, DB::table('users')->where('email', $email)->count());
    }

    public function test_raw_verification_token_is_never_logged(): void
    {
        Mail::fake();
        Log::spy();
        $email = $this->email('log');
        $this->register($email);
        $raw = $this->mailedToken($email);

        $this->assertSame(0, DB::table('security_events')->where('metadata_sanitized', 'like', "%{$raw}%")->count());
        Log::shouldNotHaveReceived('info', [\Mockery::on(fn ($m) => is_string($m) && str_contains($m, $raw))]);
    }
}
