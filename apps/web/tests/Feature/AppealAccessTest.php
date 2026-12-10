<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\AppealLinkMail;
use App\Services\AppealService;
use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * T-12: appeals need a session or a one-time emailed token; the email path never reveals
 * whether an address is registered, and it is rate limited.
 */
class AppealAccessTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private const REASON = 'Saya merasa penangguhan ini keliru dan mohon ditinjau ulang oleh dosen.';

    /** @return array{email: string, userId: string, token: string} */
    private function suspendedUser(string $prefix = 'ap'): array
    {
        $s = $this->createStudentSession($prefix);
        DB::table('users')->where('id', $s['userId'])->update(['status' => 'suspended']);
        $email = (string) DB::table('users')->where('id', $s['userId'])->value('email');

        return ['email' => $email, 'userId' => $s['userId'], 'token' => $s['token']];
    }

    private function post_(array $body, string $ip = '203.0.113.50', ?string $cookie = null): TestResponse
    {
        $req = $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => $ip]);
        if ($cookie !== null) {
            $req = $req->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $cookie);
        }

        return $req->postJson('/api/appeals', $body);
    }

    /** @return string raw token taken from the mailed link */
    private function mailedToken(string $email): string
    {
        $token = null;
        Mail::assertSent(AppealLinkMail::class, function (AppealLinkMail $mail) use ($email, &$token): bool {
            if (! $mail->hasTo($email)) {
                return false;
            }
            parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $q);
            $token = (string) ($q['token'] ?? '');

            return $token !== '';
        });

        return (string) $token;
    }

    public function test_guest_without_token_or_email_gets_401(): void
    {
        Mail::fake();

        $this->post_(['reason' => self::REASON])->assertStatus(401);
        Mail::assertNothingSent();
    }

    public function test_email_path_answers_identically_for_every_address_and_mails_only_suspended_accounts(): void
    {
        Mail::fake();
        $suspended = $this->suspendedUser('apA');
        $active = $this->createStudentSession('apB');
        $activeEmail = (string) DB::table('users')->where('id', $active['userId'])->value('email');

        $responses = [
            $this->post_(['email' => $suspended['email']], '203.0.113.51'),
            $this->post_(['email' => $activeEmail], '203.0.113.52'),
            $this->post_(['email' => 'tidak.ada.'.bin2hex(random_bytes(4)).'@mhs.kampus.ac.id'], '203.0.113.53'),
        ];

        $shape = fn (TestResponse $r) => ['status' => $r->getStatusCode(), 'body' => collect($r->json())->except('correlationId')->all()];
        $this->assertSame($shape($responses[0]), $shape($responses[1]));
        $this->assertSame($shape($responses[0]), $shape($responses[2]));
        $this->assertSame(202, $responses[0]->getStatusCode());

        Mail::assertSent(AppealLinkMail::class, 1);
        $this->assertTrue(Mail::sent(AppealLinkMail::class)->first()->hasTo($suspended['email']) === true);
    }

    public function test_raw_token_is_only_in_the_email_not_in_responses_db_or_logs(): void
    {
        Mail::fake();
        Log::spy();
        $u = $this->suspendedUser('apC');

        $res = $this->post_(['email' => $u['email']]);
        $raw = $this->mailedToken($u['email']);

        $this->assertNotSame('', $raw);
        $this->assertStringNotContainsString($raw, (string) $res->getContent());
        $this->assertSame(
            hash('sha256', $raw),
            DB::table('appeal_tokens')->where('user_id', $u['userId'])->orderByDesc('created_at')->value('token_hash')
        );
        $this->assertSame(0, DB::table('appeal_tokens')->where('token_hash', $raw)->count());
        $this->assertSame(0, DB::table('security_events')->where('metadata_sanitized', 'like', "%{$raw}%")->count());
        Log::shouldNotHaveReceived('info', [\Mockery::on(fn ($m) => is_string($m) && str_contains($m, $raw))]);
    }

    public function test_email_path_is_rate_limited_per_ip_and_per_address(): void
    {
        Mail::fake();

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame(202, $this->post_(['email' => "a{$i}@mhs.kampus.ac.id"], '198.51.100.20')->getStatusCode());
        }
        $this->assertSame(429, $this->post_(['email' => 'a6@mhs.kampus.ac.id'], '198.51.100.20')->getStatusCode());

        $same = 'sama.'.bin2hex(random_bytes(3)).'@mhs.kampus.ac.id';
        foreach (['198.51.100.31', '198.51.100.32', '198.51.100.33'] as $ip) {
            $this->assertSame(202, $this->post_(['email' => $same], $ip)->getStatusCode());
        }
        $this->assertSame(429, $this->post_(['email' => $same], '198.51.100.34')->getStatusCode());
    }

    public function test_token_submits_one_appeal_and_cannot_be_reused(): void
    {
        Mail::fake();
        $u = $this->suspendedUser('apD');
        $this->post_(['email' => $u['email']]);
        $raw = $this->mailedToken($u['email']);

        $this->post_(['token' => $raw, 'reason' => self::REASON], '203.0.113.61')->assertStatus(201);
        $this->assertSame(1, DB::table('account_appeals')->where('user_id', $u['userId'])->count());

        $this->post_(['token' => $raw, 'reason' => self::REASON], '203.0.113.62')->assertStatus(400);
        $this->assertSame(1, DB::table('account_appeals')->where('user_id', $u['userId'])->count());
    }

    public function test_wrong_and_expired_tokens_are_rejected(): void
    {
        Mail::fake();
        $u = $this->suspendedUser('apE');
        $this->post_(['email' => $u['email']]);
        $raw = $this->mailedToken($u['email']);

        $this->post_(['token' => str_repeat('a', 64), 'reason' => self::REASON], '203.0.113.71')->assertStatus(400);

        DB::table('appeal_tokens')->where('token_hash', hash('sha256', $raw))->update(['expires_at' => now()->subMinute()]);
        $this->post_(['token' => $raw, 'reason' => self::REASON], '203.0.113.72')->assertStatus(400);
        $this->assertSame(0, DB::table('account_appeals')->where('user_id', $u['userId'])->count());
    }

    public function test_a_too_short_reason_does_not_burn_the_token(): void
    {
        Mail::fake();
        $u = $this->suspendedUser('apF');
        $this->post_(['email' => $u['email']]);
        $raw = $this->mailedToken($u['email']);

        $this->post_(['token' => $raw, 'reason' => 'pendek'], '203.0.113.81')->assertStatus(422);
        $this->post_(['token' => $raw, 'reason' => self::REASON], '203.0.113.82')->assertStatus(201);
    }

    public function test_signed_in_suspended_user_can_still_appeal_with_a_session(): void
    {
        $u = $this->suspendedUser('apG');

        $this->post_(['reason' => self::REASON], '203.0.113.91', $u['token'])->assertStatus(201);
    }

    public function test_log_mailer_is_never_used_for_tokens_outside_local_and_testing(): void
    {
        Mail::fake();
        $u = $this->suspendedUser('apH');
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);

        app(AppealService::class)->requestAppealLink($u['email'], 'corr-log-mailer');

        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('appeal_tokens')->where('user_id', $u['userId'])->count());
    }

    public function test_mail_default_is_not_the_log_driver(): void
    {
        $src = (string) file_get_contents(base_path('config/mail.php'));
        $this->assertDoesNotMatchRegularExpression("/env\('MAIL_MAILER',\s*'log'\)/", $src);
    }

    public function test_appeal_page_opens_for_a_guest_only_with_a_token_link(): void
    {
        $this->get('/banding')->assertRedirect('/?masuk=1');

        $res = $this->get('/banding?token='.str_repeat('b', 64));
        $res->assertStatus(200);
        $res->assertSee('id="appeal-form"', false);
        $res->assertDontSee('Kembali ke Beranda'); // no signed-in shell, no account data
    }
}
