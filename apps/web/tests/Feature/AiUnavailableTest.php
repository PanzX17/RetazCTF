<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Providers\FallbackAiProvider;
use App\Services\Ai\Providers\MockAiProvider;
use App\Services\AppErrorException;
use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;

/** Outside local and testing there are no simulated answers, and a failed call costs no quota. */
class AiUnavailableTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    private const PROMPT = 'Jelaskan konsep IDOR secara singkat.';

    private function gateway(object $primary): AiGatewayService
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders($primary, new FallbackAiProvider(new MockAiProvider));
        $this->app->instance(AiGatewayService::class, $gw);

        return $gw;
    }

    private function assertRefusedWithoutCost(object $primary, string $prefix): void
    {
        $s = $this->createStudentSession($prefix);
        $gw = $this->gateway($primary);
        $this->app['env'] = 'production';

        try {
            $gw->sendMessage($s['ctx'], ['prompt' => self::PROMPT, 'challengeId' => self::CHALLENGE]);
            $this->fail('A simulated answer must not be served.');
        } catch (AppErrorException $e) {
            $this->assertSame(503, $e->statusCode);
            $this->assertSame('AI_UNAVAILABLE', $e->errorCode);
            $this->assertStringContainsString('Pemandu sedang tidak tersedia', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(0, DB::table('ai_quotas')->where('user_id', $s['userId'])->count());
        $this->assertSame(0, DB::table('ai_messages')->where('user_id', $s['userId'])->count());
        $this->assertSame('unavailable', DB::table('ai_queries')->where('user_id', $s['userId'])->value('guard_reason'));
    }

    public function test_a_missing_key_is_reported_as_unavailable(): void
    {
        $this->assertRefusedWithoutCost(new MockAiProvider, 'un1');
    }

    public function test_a_failing_real_provider_is_reported_as_unavailable(): void
    {
        $this->assertRefusedWithoutCost(new FakeAiProvider(fail: true, name: 'gagal'), 'un2');
    }

    public function test_a_real_answer_still_costs_one_message(): void
    {
        $s = $this->createStudentSession('un3');
        $gw = $this->gateway(new FakeAiProvider('Jawaban asli dari model.'));
        $this->app['env'] = 'production';

        try {
            $gw->sendMessage($s['ctx'], ['prompt' => self::PROMPT, 'challengeId' => self::CHALLENGE]);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(1, (int) DB::table('ai_quotas')->where('user_id', $s['userId'])->value('messages_count'));
    }

    public function test_an_unavailable_guide_still_shows_the_hint_that_was_just_unlocked(): void
    {
        $s = $this->createStudentSession('un4');
        $gw = $this->gateway(new MockAiProvider);
        $this->app['env'] = 'production';

        try {
            $result = $gw->requestHintGuidance($s['ctx'], self::CHALLENGE, 1);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertNotSame('', (string) $result['hint']['text']);
        $this->assertSame(AiGatewayService::UNAVAILABLE_MESSAGE, $result['pemanduReply']);
    }

    public function test_the_ninth_message_within_a_minute_is_refused(): void
    {
        $s = $this->createStudentSession('un5');
        $this->gateway(new FakeAiProvider('Jawaban.'));
        $send = fn () => $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/ruang-tanya/chat', ['prompt' => self::PROMPT]);

        for ($i = 0; $i < 8; $i++) {
            $send()->assertStatus(200);
        }
        $send()->assertStatus(429)->assertJsonPath('code', 'RATE_LIMIT_EXCEEDED');
    }
}
