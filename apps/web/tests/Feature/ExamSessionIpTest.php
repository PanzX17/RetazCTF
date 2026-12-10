<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * L3a: sessions keep a keyed hash of the login IP, and the lecturer's exam panel shows how many
 * different IPs the overlapping sessions came from. Raw numbers only, never the hash itself.
 */
class ExamSessionIpTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;

    private const EXAM = 'uji-ujian-ip';

    /** @var array<string, mixed> */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->createStudentSession('ip');
    }

    private function hash(string $ip): string
    {
        return app(CryptoService::class)->hashClientIp($ip);
    }

    private function api(string $method, string $token, string $url, array $body = []): TestResponse
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->json($method, $url, $body);
    }

    /** One tab_hidden event so the student appears in the panel, plus the given IP hashes on overlapping sessions. */
    private function examWithSessions(array $hashes): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload(self::EXAM))->assertRedirect();
        DB::table('challenge_classes')->insert(['challenge_id' => self::EXAM, 'class_id' => $this->s['classId']]);
        $this->api('POST', $this->s['token'], '/api/challenges/'.self::EXAM.'/integrity-event', ['kind' => 'tab_hidden'])->assertSuccessful();

        DB::table('sessions')->where('user_id', $this->s['userId'])->delete();
        foreach ($hashes as $hash) {
            DB::table('sessions')->insert([
                'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $this->s['userId'],
                'token_hash' => hash('sha256', Str::random(32)), 'mfa_verified' => 0, 'ip_hash' => $hash,
                'expires_at' => now()->addHours(2), 'created_at' => now()->subMinutes(1),
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function row(): array
    {
        $res = $this->api('GET', $this->s['lecturerToken'], '/api/classes/'.$this->s['classId'].'/exam-integrity')->assertOk();
        $this->assertStringNotContainsString($this->hash('203.0.113.7'), (string) $res->getContent());

        return $res->json('challenges.0.students.0');
    }

    public function test_create_session_stores_the_given_ip_hash_and_never_a_raw_ip(): void
    {
        $hash = $this->hash('203.0.113.7');
        $session = app(AuthService::class)->createSession(['userId' => $this->s['userId'], 'ipHash' => $hash]);

        $row = DB::table('sessions')->where('id', $session['sessionId'])->first();
        $this->assertSame($hash, $row->ip_hash);
        $this->assertStringNotContainsString('203.0.113.7', json_encode($row));
    }

    public function test_a_session_without_an_ip_stores_null(): void
    {
        $session = app(AuthService::class)->createSession(['userId' => $this->s['userId']]);

        $this->assertNull(DB::table('sessions')->where('id', $session['sessionId'])->value('ip_hash'));
    }

    public function test_a_real_login_keeps_the_hash_the_controller_computed(): void
    {
        $email = (string) DB::table('users')->where('id', $this->s['userId'])->value('email');
        $hash = $this->hash('198.51.100.9');

        $outcome = app(AuthService::class)->authenticateWithGoogleIdentity([
            'email' => $email, 'emailVerified' => true, 'fullName' => 'Mahasiswa Uji',
            'googleSub' => 'sub-mhs-'.$email, 'ipHash' => $hash,
        ]);

        $this->assertTrue((bool) ($outcome['ok'] ?? false));
        $this->assertTrue(DB::table('sessions')->where('user_id', $this->s['userId'])->where('ip_hash', $hash)->exists());
    }

    public function test_the_panel_counts_different_ips_across_overlapping_sessions(): void
    {
        $this->examWithSessions([$this->hash('203.0.113.7'), $this->hash('198.51.100.9')]);

        $row = $this->row();
        $this->assertSame(2, $row['activeSessions']);
        $this->assertSame(2, $row['distinctIps']);
    }

    public function test_two_sessions_from_one_ip_count_as_one(): void
    {
        $this->examWithSessions([$this->hash('203.0.113.7'), $this->hash('203.0.113.7')]);

        $row = $this->row();
        $this->assertSame(2, $row['activeSessions']);
        $this->assertSame(1, $row['distinctIps']);
    }

    public function test_the_count_is_unknown_when_an_overlapping_session_has_no_hash(): void
    {
        $this->examWithSessions([$this->hash('203.0.113.7'), null]);

        $this->assertNull($this->row()['distinctIps']);
    }
}
