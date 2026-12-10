<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Providers\FallbackAiProvider;
use App\Services\Ai\Providers\GeminiAiProvider;
use App\Services\Ai\Providers\MockAiProvider;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-26: the Gemini key never travels in a URL, composer output goes through the guard,
 * and simulated (mock) answers are labelled and recorded as such.
 */
class AiProviderSecurityTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const KEY = 'AIzaSyUJI-KUNCI-RAHASIA-0123456789abcdef';

    private const MOCK_LABEL = '(Jawaban simulasi: layanan AI sungguhan sedang tidak aktif.)';

    private const SPEC = ['owaspCategory' => 'A03:2021-Injection', 'skillLevel' => 'Dasar', 'systemTarget' => 'Linux', 'technique' => 'SQLi', 'whatToGet' => 'Flag'];

    private function payload(): array
    {
        return ['systemPrompt' => 'Anda Pemandu.', 'messages' => [['role' => 'user', 'content' => 'Halo']]];
    }

    private function fakeGemini(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Jawaban uji.']]]]],
            'usageMetadata' => ['promptTokenCount' => 5, 'candidatesTokenCount' => 7],
        ], 200)]);
    }

    public function test_the_gemini_key_is_sent_in_a_header_and_never_in_the_url(): void
    {
        $this->fakeGemini();

        $res = (new GeminiAiProvider(self::KEY, 'gemini-test'))->generateResponse($this->payload());

        $this->assertSame('Jawaban uji.', $res['content']);
        Http::assertSent(function (HttpRequest $req): bool {
            return ! str_contains($req->url(), self::KEY)
                && ! str_contains($req->url(), 'key=')
                && $req->hasHeader('x-goog-api-key', self::KEY);
        });
    }

    public function test_transport_failures_never_surface_the_url_or_the_key(): void
    {
        $leaky = 'cURL error 28 for https://generativelanguage.googleapis.com/v1beta/models/x:generateContent?key='.self::KEY;

        foreach ([new ConnectionException($leaky), new \RuntimeException($leaky)] as $exception) {
            Http::fake(['*' => function () use ($exception) {
                throw $exception;
            }]);

            $thrown = null;
            try {
                (new GeminiAiProvider(self::KEY))->generateResponse($this->payload());
            } catch (\Throwable $e) {
                $thrown = $e;
            }

            $this->assertInstanceOf(AppErrorException::class, $thrown, get_class($exception));
            $this->assertStringNotContainsString(self::KEY, $thrown->getMessage());
            $this->assertStringNotContainsString('googleapis', $thrown->getMessage());
            $this->assertStringNotContainsString('https://', $thrown->getMessage());
        }
    }

    public function test_an_error_response_message_is_not_passed_on_verbatim(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'API key '.self::KEY.' tidak valid untuk https://generativelanguage.googleapis.com']], 400)]);

        $thrown = null;
        try {
            (new GeminiAiProvider(self::KEY))->generateResponse($this->payload());
        } catch (AppErrorException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown);
        $this->assertStringNotContainsString(self::KEY, $thrown->getMessage());
        $this->assertStringNotContainsString('googleapis', $thrown->getMessage());
    }

    private function adminCtx(): array
    {
        $admin = $this->ensureOwnerAdmin('admin.soc@kampus.ac.id');

        return ['user' => ['id' => (string) $admin->id, 'email' => $admin->email, 'role' => 'admin']];
    }

    private function draftJson(string $summary): string
    {
        return (string) json_encode(['title' => 'Draf Uji', 'summary' => $summary, 'owasp_category' => 'A03:2021-Injection', 'skill_level' => 'Dasar', 'tasks' => []]);
    }

    private function compose(string $summary): array
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider($this->draftJson($summary)), new FakeAiProvider);

        return $gw->composeChallenge($this->adminCtx(), self::SPEC);
    }

    public function test_a_composer_draft_that_leaks_a_server_secret_is_withheld(): void
    {
        $secret = (string) env('ORCHESTRATOR_API_SECRET');
        $this->assertGreaterThanOrEqual(16, strlen($secret));

        foreach ([$secret, base64_encode($secret), bin2hex($secret)] as $form) {
            $res = $this->compose('Ringkasan '.$form);

            $this->assertFalse($res['ok']);
            $this->assertStringNotContainsString($secret, (string) json_encode($res));
            $this->assertStringNotContainsString($form, (string) json_encode($res));
            $this->assertArrayNotHasKey('draft', $res);
            $this->assertArrayNotHasKey('raw', $res);
        }
    }

    public function test_a_composer_draft_that_contains_a_real_flag_is_withheld_even_when_encoded(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('ps1');
        $inst = app(ChallengeScoringService::class)->spawnStubInstance($s['ctx'], '01-berkas-cadangan-terlupa');
        $flag = FlagHelper::flagFor($s['userId'], '01-berkas-cadangan-terlupa', (string) $inst['id']);

        foreach ([$flag, base64_encode($flag), bin2hex($flag)] as $form) {
            $res = $this->compose('Contoh flag: '.$form);
            $this->assertFalse($res['ok'], $form);
        }
    }

    public function test_a_composer_draft_with_a_made_up_example_flag_is_allowed(): void
    {
        $res = $this->compose('Format flag adalah KANCIL{contoh_flag_dummy_12345678} sebagai contoh.');

        $this->assertTrue($res['ok']);
        $this->assertSame('Draf Uji', $res['draft']['title']);
    }

    public function test_composer_calls_are_recorded_with_the_guard_outcome(): void
    {
        $adminId = $this->adminCtx()['user']['id'];
        $known = DB::table('ai_queries')->where('user_id', $adminId)->where('role', 'penyusun')->pluck('id')->all();

        // Read each call's own row by id, not by created_at: two rows can share a millisecond.
        $results = [];
        foreach (['Ringkasan biasa.', 'Ringkasan '.(string) env('ORCHESTRATOR_API_SECRET')] as $summary) {
            $this->compose($summary);
            $row = DB::table('ai_queries')->where('user_id', $adminId)->where('role', 'penyusun')->whereNotIn('id', $known)->get(['id', 'guard_result']);
            $this->assertCount(1, $row);
            $known[] = $row[0]->id;
            $results[] = $row[0]->guard_result;
        }

        $this->assertSame(['clean', 'intercepted'], $results);
    }

    public function test_mock_answers_are_labelled_for_students_and_recorded_as_mock(): void
    {
        $s = $this->createStudentSession('ps2');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new MockAiProvider, new MockAiProvider);
        $this->app->instance(AiGatewayService::class, $gw);

        $res = $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $s['token'])
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/chat', ['prompt' => 'Jelaskan konsep IDOR secara singkat.']);

        $res->assertStatus(200);
        $this->assertStringContainsString(self::MOCK_LABEL, (string) $res->json('reply'));
        $this->assertSame('mock', DB::table('ai_queries')->where('user_id', $s['userId'])->value('provider'));
    }

    public function test_the_label_survives_a_fallback_wrapper_and_is_absent_for_other_providers(): void
    {
        $a = $this->createStudentSession('ps3a');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider(fail: true, name: 'gagal'), new FallbackAiProvider(new MockAiProvider));
        $viaFallback = $gw->sendMessage($a['ctx'], ['prompt' => 'Jelaskan konsep IDOR secara singkat.', 'challengeId' => '01-berkas-cadangan-terlupa']);
        $this->assertStringContainsString(self::MOCK_LABEL, $viaFallback['reply']);
        $this->assertStringContainsString('mock', (string) DB::table('ai_queries')->where('user_id', $a['userId'])->value('provider'));

        $b = $this->createStudentSession('ps3b');
        $gw->setProviders(new FakeAiProvider('Jawaban asli dari model.'), new FakeAiProvider);
        $real = $gw->sendMessage($b['ctx'], ['prompt' => 'Jelaskan konsep IDOR secara singkat.', 'challengeId' => '01-berkas-cadangan-terlupa']);
        $this->assertStringNotContainsString(self::MOCK_LABEL, $real['reply']);
    }

    public function test_a_simulated_composer_draft_is_marked_as_such(): void
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new MockAiProvider, new MockAiProvider);

        $res = $gw->composeChallenge($this->adminCtx(), self::SPEC);

        $this->assertTrue($res['ok']);
        $this->assertTrue($res['simulated']);
    }
}
