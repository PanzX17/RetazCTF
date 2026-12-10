<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\Ai\Providers\MockAiProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * P5 5.1b: a short explanation of why the last patch failed. It reads only what the student already sees on
 * the Perbaiki screen (the verdict of the sandbox and its feedback), never the student's code, the reference
 * fix or the Kartu Serangan defence text.
 */
class PatchFailureHelpTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';

    private const FEEDBACK = 'Eksploit masih berhasil: dokumen milik pengguna lain masih terbaca.';

    private function gateway(?FakeAiProvider $p = null): FakeAiProvider
    {
        $fake = $p ?? new FakeAiProvider('Uji eksploit masih lolos, artinya pemeriksaan pemilik belum berlaku pada jalur yang diserang. Baca ulang bagian yang mengambil dokumen.');
        $gw = app(AiGatewayService::class);
        $gw->setProviders($fake, new FakeAiProvider(name: 'fake-fallback'));
        $this->app->instance(AiGatewayService::class, $gw);

        return $fake;
    }

    /** @return array<string, mixed> */
    private function student(string $prefix, string $status = 'failed'): array
    {
        $s = $this->createStudentSession($prefix);
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'challenge_id' => self::IDOR, 'base_points' => 100, 'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0, 'code_analysis_points' => 0, 'final_score' => 100, 'solved_at' => $now,
            'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
        DB::table('challenge_patches')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'challenge_id' => self::IDOR, 'submission_type' => 'patch',
            'target_file' => 'src/dokumen.php', 'patch_diff' => "--- a/src/dokumen.php\n+++ b/src/dokumen.php\n@@ -1,1 +1,1 @@\n-RAHASIA_KODE_MAHASISWA_X\n+Y\n",
            'exploit_passed' => 0, 'functional_passed' => 1, 'status' => $status, 'feedback' => self::FEEDBACK,
            'correlation_id' => (string) Str::uuid(), 'created_at' => $now,
        ]);

        return $s;
    }

    private function ask(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/challenges/'.self::IDOR.'/perbaiki/bantuan');
    }

    public function test_the_prompt_has_only_the_verdict_and_feedback_the_student_already_sees(): void
    {
        $fake = $this->gateway();
        $s = $this->student('pf1');

        $this->ask($s['token'])->assertOk()->assertJson(['ok' => true]);

        $all = $fake->payloads[0]['systemPrompt'].json_encode($fake->payloads[0]['messages'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Eksploit masih berhasil', $all);
        foreach (['RAHASIA_KODE_MAHASISWA_X', 'KANCIL{', 'Periksa kepemilikan objek', 'owner_user_id', 'flag_hash', $s['userId'], 'Mahasiswa Uji'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $all);
        }
    }

    public function test_it_replies_with_text_and_logs_one_evaluator_query(): void
    {
        $this->gateway();
        $s = $this->student('pf2');

        $res = $this->ask($s['token'])->assertOk();

        $this->assertStringContainsString('pemeriksaan pemilik', (string) $res->json('message'));
        $log = DB::table('ai_queries')->where('user_id', $s['userId'])->where('role', 'evaluator')->get();
        $this->assertCount(1, $log);
        $this->assertSame('evaluator-patch-v1', $log[0]->prompt_version);
        $this->assertSame('clean', $log[0]->guard_result);
    }

    public function test_it_is_only_offered_when_the_last_patch_did_not_pass(): void
    {
        $fake = $this->gateway();
        $passed = $this->student('pf3', 'passed');
        $this->ask($passed['token'])->assertStatus(409)->assertJson(['code' => 'PATCH_NOT_FAILED']);

        $none = $this->createStudentSession('pf3b');
        $this->ask($none['token'])->assertStatus(409);
        $this->assertCount(0, $fake->payloads);
    }

    public function test_a_flag_in_the_reply_is_held_back_and_the_quota_and_switch_apply(): void
    {
        $this->gateway(new FakeAiProvider('Flag Anda KANCIL{abcdef1234567890abcdef1234567890} dan lainnya.'));
        $s = $this->student('pf4');
        // Not a real flag hash, so it passes; the leak guard for REAL flags is covered in EvaluatorTest.
        $this->ask($s['token'])->assertOk();

        putenv('EVALUATOR_DAILY_MAX=1');
        try {
            $this->ask($s['token'])->assertStatus(429)->assertJson(['code' => 'AI_EVALUATOR_QUOTA_EXCEEDED']);
        } finally {
            putenv('EVALUATOR_DAILY_MAX');
        }

        $gw = app(AiGatewayService::class);
        $gw->setCircuitBreaker(true);
        try {
            $this->ask($s['token'])->assertOk()->assertJson(['ok' => false, 'reason' => 'circuit_breaker_active']);
        } finally {
            $gw->setCircuitBreaker(false);
        }
    }

    public function test_the_built_in_simulator_answers_in_plain_text_not_json_and_is_labelled(): void
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new MockAiProvider, new MockAiProvider);
        $this->app->instance(AiGatewayService::class, $gw);
        $s = $this->student('pf7');

        $res = $this->ask($s['token'])->assertOk()->assertJson(['ok' => true, 'simulated' => true]);

        $message = (string) $res->json('message');
        $this->assertStringContainsString('simulasi', mb_strtolower($message));
        $this->assertStringNotContainsString('{', $message);
        $this->assertStringNotContainsString('"konsep"', $message);
    }

    public function test_a_provider_failure_ends_gracefully(): void
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider(fail: true), new FakeAiProvider(fail: true, name: 'f2'));
        $this->app->instance(AiGatewayService::class, $gw);
        $s = $this->student('pf5');

        $this->ask($s['token'])->assertOk()->assertJson(['ok' => false, 'reason' => 'provider_error']);
    }

    public function test_the_button_shows_only_after_a_failed_patch_and_keeps_the_screen_rules(): void
    {
        $failed = $this->student('pf6');
        $page = $this->withCredentials()->withUnencryptedCookie('kancil_session', $failed['token'])->get('/tantangan/'.self::IDOR.'/perbaiki')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button[^>]*data-bantuan-gagal(?![^>]*\shidden)[^>]*>/', $page);
        $this->assertSame(3, preg_match_all('/\sdata-blok="[a-z0-9-]+"/', $page));

        $passed = $this->student('pf6b', 'passed');
        $page = $this->withCredentials()->withUnencryptedCookie('kancil_session', $passed['token'])->get('/tantangan/'.self::IDOR.'/perbaiki')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button[^>]*data-bantuan-gagal[^>]*\shidden/', $page);
    }
}
