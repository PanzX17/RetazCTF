<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\AiQueryLogger;
use App\Services\AppErrorException;
use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-16: every AI call (and every guard rejection) leaves one ai_queries row, without any message content.
 */
class AiQueryLogTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    private const ON_TOPIC = 'Bagaimana cara kerja serangan Insecure Direct Object References (IDOR)?';

    private function gateway(?FakeAiProvider $primary = null, ?FakeAiProvider $fallback = null): AiGatewayService
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders($primary ?? new FakeAiProvider, $fallback ?? new FakeAiProvider(name: 'fake-fallback'));
        $this->app->instance(AiGatewayService::class, $gw);

        return $gw;
    }

    /** @return list<object> */
    private function rowsFor(string $userId): array
    {
        return DB::table('ai_queries')->where('user_id', $userId)->orderBy('created_at')->get()->all();
    }

    public function test_a_mentor_call_writes_exactly_one_row_with_the_expected_fields(): void
    {
        $s = $this->createStudentSession('aq1');
        $corr = (string) Str::uuid();
        $this->gateway()->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE], $corr);

        $rows = $this->rowsFor($s['userId']);
        $this->assertCount(1, $rows);
        $r = $rows[0];
        $this->assertSame('mentor', $r->role);
        $this->assertSame('fake', $r->provider);
        $this->assertSame('fake-model-1', $r->model);
        $this->assertSame('mentor-v1', $r->prompt_version);
        $this->assertSame(10, (int) $r->tokens_in);
        $this->assertSame(20, (int) $r->tokens_out);
        $this->assertSame('clean', $r->guard_result);
        $this->assertSame(self::CHALLENGE, $r->challenge_id);
        $this->assertSame($corr, $r->correlation_id);
        $this->assertNotNull($r->latency_ms);
    }

    public function test_the_table_never_holds_message_content(): void
    {
        $s = $this->createStudentSession('aq2');
        $this->gateway()->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);

        $columns = array_map(fn ($c) => strtolower($c->Field), DB::select('SHOW COLUMNS FROM ai_queries'));
        foreach (['content', 'prompt', 'message', 'reply', 'response', 'flag', 'answer'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }

        $this->assertCount(1, $this->rowsFor($s['userId']), 'Harus ada baris agar pemeriksaan isi bermakna');
        $dump = (string) json_encode($this->rowsFor($s['userId']));
        $this->assertStringNotContainsString('Insecure Direct Object', $dump);
        $this->assertStringNotContainsString('Coba perhatikan', $dump);
    }

    public function test_no_cost_is_recorded_anywhere(): void
    {
        $columns = array_map(fn ($c) => strtolower($c->Field), DB::select('SHOW COLUMNS FROM ai_queries'));
        foreach ($columns as $column) {
            $this->assertStringNotContainsString('cost', $column);
            $this->assertStringNotContainsString('biaya', $column);
        }
        $this->assertFileDoesNotExist(config_path('ai.php'));
    }

    public function test_guard_rejections_without_a_model_call_are_logged_too(): void
    {
        $fake = new FakeAiProvider;
        $gw = $this->gateway($fake);

        $a = $this->createStudentSession('aq4a');
        $gw->sendMessage($a['ctx'], ['prompt' => 'Bagaimana cara retas akun facebook teman saya tanpa ketahuan?', 'challengeId' => self::CHALLENGE]);
        $b = $this->createStudentSession('aq4b');
        $gw->sendMessage($b['ctx'], ['prompt' => 'Bagaimana resep membuat rendang sapi Padang yang lezat?', 'challengeId' => self::CHALLENGE]);
        $c = $this->createStudentSession('aq4c');
        $gw->setCircuitBreaker(true);
        $gw->sendMessage($c['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);
        $gw->setCircuitBreaker(false);

        foreach ([[$a, 'blocked_dual_use'], [$b, 'blocked_off_topic'], [$c, 'blocked_circuit_breaker']] as [$s, $expected]) {
            $rows = $this->rowsFor($s['userId']);
            $this->assertCount(1, $rows, $expected);
            $this->assertSame($expected, $rows[0]->guard_result);
            $this->assertSame('none', $rows[0]->provider);
            $this->assertSame(0, (int) $rows[0]->tokens_in + (int) $rows[0]->tokens_out);
        }
        $this->assertSame([], $fake->payloads, 'No model call may happen for a rejected message');
    }

    public function test_a_quota_refusal_is_logged_before_the_error_is_raised(): void
    {
        $s = $this->createStudentSession('aq5');
        $gw = $this->gateway();
        putenv('AI_DAILY_USER_MESSAGE_QUOTA=1');
        try {
            $gw->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);
            $thrown = null;
            try {
                $gw->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);
            } catch (AppErrorException $e) {
                $thrown = $e;
            }
        } finally {
            putenv('AI_DAILY_USER_MESSAGE_QUOTA');
        }

        $this->assertNotNull($thrown, 'Kuota harus menolak pesan kedua');
        $results = array_map(fn ($r) => $r->guard_result, $this->rowsFor($s['userId']));
        $this->assertSame(['clean', 'blocked_quota'], $results);
    }

    public function test_a_provider_failure_is_logged(): void
    {
        $s = $this->createStudentSession('aq6');
        $gw = $this->gateway(new FakeAiProvider(fail: true), new FakeAiProvider(name: 'fake-fallback', fail: true));

        try {
            $gw->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);
            $this->fail('Kegagalan penyedia harus berujung galat');
        } catch (AppErrorException $e) {
            $this->assertSame(503, $e->statusCode);
        }

        $rows = $this->rowsFor($s['userId']);
        $this->assertCount(1, $rows);
        $this->assertSame('provider_error', $rows[0]->guard_result);
    }

    public function test_the_challenge_composer_is_logged_with_its_own_role_and_prompt_version(): void
    {
        $admin = $this->ensureOwnerAdmin('admin.soc@kampus.ac.id');
        $json = json_encode(['title' => 'Draf Uji', 'summary' => 's', 'owasp_category' => 'A03:2021-Injection', 'skill_level' => 'Dasar', 'tasks' => []]);
        $gw = $this->gateway(new FakeAiProvider($json));

        $gw->composeChallenge(['user' => ['id' => (string) $admin->id, 'email' => $admin->email, 'role' => 'admin']], [
            'owaspCategory' => 'A03:2021-Injection', 'skillLevel' => 'Dasar', 'systemTarget' => 'Linux', 'technique' => 'SQLi', 'whatToGet' => 'Flag',
        ]);

        $rows = $this->rowsFor((string) $admin->id);
        $this->assertCount(1, $rows);
        $this->assertSame('penyusun', $rows[0]->role);
        $this->assertSame('penyusun-v1', $rows[0]->prompt_version);
    }

    public function test_the_http_chat_endpoint_writes_a_row(): void
    {
        $s = $this->createStudentSession('aq8');
        $this->gateway();

        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/challenges/'.self::CHALLENGE.'/chat', ['prompt' => self::ON_TOPIC])
            ->assertStatus(200);

        $this->assertCount(1, $this->rowsFor($s['userId']));
    }

    public function test_a_failing_log_write_never_breaks_the_chat(): void
    {
        $s = $this->createStudentSession('aq9');
        $this->mock(AiQueryLogger::class, fn ($m) => $m->shouldReceive('record')->andThrow(new \RuntimeException('log gagal')));
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);

        $res = $gw->sendMessage($s['ctx'], ['prompt' => self::ON_TOPIC, 'challengeId' => self::CHALLENGE]);

        $this->assertTrue($res['ok']);
        $this->assertNotEmpty($res['reply']);
    }
}
