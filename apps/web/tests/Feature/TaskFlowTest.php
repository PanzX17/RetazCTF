<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\ContextBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-17 (data side): tasks, hints and progress for the student, per task, in order. Score and
 * progress are separate: finishing with every hint open still opens the next task.
 */
class TaskFlowTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private string $challengeId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->challengeId = 'uji-tugas-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($this->challengeId))->assertRedirect('/pintu-uji-rahasia/tantangan');
    }

    private function taskId(int $n): string
    {
        return $this->challengeId.'-t'.$n;
    }

    private function api(string $token, string $method, string $path, array $body = []): TestResponse
    {
        $base = '/api/challenges/'.$this->challengeId.$path;

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)
            ->json($method, $base, $body);
    }

    private function answer(string $token, int $n, string $answer): TestResponse
    {
        return $this->api($token, 'POST', '/tasks/'.$this->taskId($n).'/answer', ['answer' => $answer]);
    }

    private function openHint(string $token, int $n, int $level): TestResponse
    {
        return $this->api($token, 'POST', '/tasks/'.$this->taskId($n).'/hints/unlock', ['level' => $level]);
    }

    public function test_listing_opens_only_the_first_task_and_locks_the_others(): void
    {
        $s = $this->createStudentSession('tf1');
        $res = $this->api($s['token'], 'GET', '/tasks')->assertOk();

        $tasks = $res->json('tasks');
        $this->assertCount(3, $tasks);
        $this->assertSame('open', $tasks[0]['status']);
        $this->assertSame('Pertanyaan tugas pertama?', $tasks[0]['question']);
        $this->assertSame('locked', $tasks[1]['status']);
        $this->assertNull($tasks[1]['question']);
        $this->assertSame('locked', $tasks[2]['status']);

        $body = $res->getContent();
        foreach (['alpha', 'bravo', 'charlie', 'petunjuk satu', 'petunjuk dua', 'petunjuk tiga', hash('sha256', 'alpha'), 'expected_answer'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $body);
        }
    }

    public function test_a_locked_task_cannot_be_answered_or_given_hints(): void
    {
        $s = $this->createStudentSession('tf2');

        $this->answer($s['token'], 2, 'bravo')->assertStatus(403)->assertJson(['code' => 'TASK_LOCKED']);
        $this->openHint($s['token'], 2, 1)->assertStatus(403)->assertJson(['code' => 'TASK_LOCKED']);

        $this->assertSame(0, DB::table('task_progress')->where('user_id', $s['userId'])->where('status', 'completed')->count());
        $this->assertSame(0, DB::table('hint_openings')->where('user_id', $s['userId'])->count());
    }

    public function test_hints_open_in_order_and_text_appears_only_after_opening(): void
    {
        $s = $this->createStudentSession('tf3');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();

        $this->openHint($s['token'], 1, 2)->assertStatus(400)->assertJson(['code' => 'HINT_PREREQUISITE_REQUIRED']);

        $res = $this->openHint($s['token'], 1, 1)->assertOk();
        $this->assertStringContainsString('Satu petunjuk satu', (string) $res->json('hint.text'));

        $list = $this->api($s['token'], 'GET', '/tasks')->assertOk();
        $this->assertStringContainsString('Satu petunjuk satu', (string) $list->getContent());
        $this->assertStringNotContainsString('petunjuk dua', (string) $list->getContent());

        $opening = DB::table('hint_openings')->where('user_id', $s['userId'])->first();
        $this->assertSame(30, (int) $opening->points_before);
        $this->assertSame(27, (int) $opening->points_after);
        $this->assertSame(10, (int) $opening->deduction_applied);

        // Opening the same hint again is harmless and records nothing new.
        $this->openHint($s['token'], 1, 1)->assertOk();
        $this->assertSame(1, DB::table('hint_openings')->where('user_id', $s['userId'])->count());
    }

    public function test_finishing_with_every_hint_open_still_opens_the_next_task(): void
    {
        $s = $this->createStudentSession('tf4');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();
        foreach ([1, 2, 3] as $level) {
            $this->openHint($s['token'], 1, $level)->assertOk();
        }

        $res = $this->answer($s['token'], 1, '  ALPHA ')->assertOk();
        $this->assertTrue($res->json('correct'));
        $this->assertSame(18, $res->json('awardedPoints')); // 30 * (1 - 0.40)
        $this->assertGreaterThan(0, $res->json('awardedPoints'));

        $tasks = $this->api($s['token'], 'GET', '/tasks')->json('tasks');
        $this->assertSame('completed', $tasks[0]['status']);
        $this->assertSame('open', $tasks[1]['status']);
        $this->assertSame('Pertanyaan tugas kedua?', $tasks[1]['question']);
    }

    public function test_a_wrong_answer_counts_the_attempt_and_reveals_nothing(): void
    {
        $s = $this->createStudentSession('tf5');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();

        $res = $this->answer($s['token'], 1, 'salah')->assertOk();
        $this->assertFalse($res->json('correct'));
        $this->assertSame(1, $res->json('attempts'));
        $this->assertStringNotContainsString('alpha', (string) $res->getContent());
        $this->assertSame(1, (int) DB::table('task_progress')->where('user_id', $s['userId'])->where('task_id', $this->taskId(1))->value('attempts_count'));
        $this->assertSame('pending', DB::table('task_progress')->where('user_id', $s['userId'])->where('task_id', $this->taskId(1))->value('status'));
    }

    public function test_answers_are_rate_limited_per_user_and_task(): void
    {
        $s = $this->createStudentSession('tf6');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();

        for ($i = 1; $i <= 5; $i++) {
            $this->answer($s['token'], 1, 'salah'.$i)->assertOk();
        }
        $this->answer($s['token'], 1, 'alpha')->assertStatus(429)->assertJson(['code' => 'TASK_ANSWER_RATE_LIMITED']);
        $this->assertSame('pending', DB::table('task_progress')->where('user_id', $s['userId'])->where('task_id', $this->taskId(1))->value('status'));
    }

    public function test_progress_is_private_and_task_ids_are_bound_to_their_challenge(): void
    {
        $a = $this->createStudentSession('tf7a');
        $b = $this->createStudentSession('tf7b');

        $this->api($a['token'], 'GET', '/tasks')->assertOk();
        $this->answer($a['token'], 1, 'alpha')->assertOk();

        // B starts from scratch and cannot reuse A's progress.
        $bTasks = $this->api($b['token'], 'GET', '/tasks')->json('tasks');
        $this->assertSame('open', $bTasks[0]['status']);
        $this->assertSame('locked', $bTasks[1]['status']);
        $this->answer($b['token'], 2, 'bravo')->assertStatus(403);

        // A task of another challenge, addressed through this challenge's URL.
        $otherId = 'uji-lain-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($otherId))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->api($b['token'], 'POST', '/tasks/'.$otherId.'-t1/answer', ['answer' => 'alpha'])->assertStatus(404);
        $this->api($b['token'], 'POST', '/tasks/'.$otherId.'-t1/hints/unlock', ['level' => 1])->assertStatus(404);
    }

    public function test_the_task_list_needs_a_session(): void
    {
        $this->getJson('/api/challenges/'.$this->challengeId.'/tasks')->assertStatus(401);
    }

    public function test_completing_every_task_writes_one_score_row_with_the_total(): void
    {
        $s = $this->createStudentSession('tf8');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();

        $this->openHint($s['token'], 1, 1)->assertOk(); // task 1: 30 * 0.9 = 27
        $this->answer($s['token'], 1, 'alpha')->assertOk();
        $this->answer($s['token'], 2, 'bravo')->assertOk();   // 30
        $last = $this->answer($s['token'], 3, 'charlie')->assertOk(); // 40
        $this->assertTrue($last->json('challengeCompleted'));

        $score = DB::table('user_scores')->where('user_id', $s['userId'])->where('challenge_id', $this->challengeId)->get();
        $this->assertCount(1, $score);
        $this->assertSame(97, (int) $score[0]->final_score);
        $this->assertSame(100, (int) $score[0]->base_points);

        $this->answer($s['token'], 3, 'charlie')->assertStatus(409)->assertJson(['code' => 'TASK_ALREADY_COMPLETED']);
        $this->openHint($s['token'], 3, 1)->assertStatus(409);
        $this->assertSame(1, DB::table('user_scores')->where('user_id', $s['userId'])->where('challenge_id', $this->challengeId)->count());
    }

    public function test_events_record_start_hint_and_answer_without_any_answer_text(): void
    {
        $s = $this->createStudentSession('tf9');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();
        $this->openHint($s['token'], 1, 1)->assertOk();
        $this->answer($s['token'], 1, 'salah')->assertOk();
        $this->answer($s['token'], 1, 'alpha')->assertOk();

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->orderBy('created_at')->get();
        $byType = $events->groupBy('event_type');

        $this->assertCount(1, $byType['tugas_mulai']);
        $this->assertSame($this->taskId(1), $byType['tugas_mulai'][0]->task_id);

        $hint = json_decode((string) $byType['petunjuk_dibuka'][0]->payload_json, true);
        $this->assertSame(1, $hint['level']);
        $this->assertSame(30, $hint['score_before']);
        $this->assertSame(27, $hint['score_after']);

        $answers = $byType['jawaban_dikirim'];
        $this->assertCount(2, $answers);
        $this->assertSame('incorrect', json_decode((string) $answers[0]->payload_json, true)['verdict']);
        $this->assertSame('correct', json_decode((string) $answers[1]->payload_json, true)['verdict']);
        $this->assertSame(2, json_decode((string) $answers[1]->payload_json, true)['attempt']);

        foreach ($events as $event) {
            $this->assertStringNotContainsString('alpha', (string) $event->payload_json);
            $this->assertStringNotContainsString('salah', (string) $event->payload_json);
        }

        // Asking again for the list must not log the same task start twice.
        $this->api($s['token'], 'GET', '/tasks')->assertOk();
        $this->assertSame(1, DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'tugas_mulai')->where('task_id', $this->taskId(1))->count());
    }

    public function test_the_mentor_context_has_only_the_open_task_and_its_opened_hints(): void
    {
        $s = $this->createStudentSession('tf10');
        $this->api($s['token'], 'GET', '/tasks')->assertOk();
        $this->openHint($s['token'], 1, 1)->assertOk();

        $built = app(ContextBuilder::class)->build([
            'mode' => 'tantangan',
            'userId' => $s['userId'],
            'challengeId' => $this->challengeId,
            'userPrompt' => 'Saya bingung harus mulai dari mana.',
        ]);
        $prompt = $built['systemPrompt'];

        $this->assertStringContainsString('Pertanyaan tugas pertama?', $prompt);
        $this->assertStringContainsString('Satu petunjuk satu', $prompt);
        foreach (['Satu petunjuk dua', 'Satu petunjuk tiga', 'Pertanyaan tugas kedua?', 'alpha', 'bravo', 'charlie', hash('sha256', 'alpha')] as $secret) {
            $this->assertStringNotContainsString($secret, $prompt);
        }
    }

    public function test_a_challenge_without_task_rows_has_no_task_flow(): void
    {
        $s = $this->createStudentSession('tf11');

        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->getJson('/api/challenges/00-pengenalan-http/tasks')
            ->assertStatus(404)->assertJson(['code' => 'TASKS_NOT_AVAILABLE']);
    }

    public function test_a_task_that_needs_a_bilik_cannot_be_published_only_drafted(): void
    {
        $payload = $this->threeTaskPayload('uji-flag-'.bin2hex(random_bytes(3)));
        $payload['tasks'][1]['type'] = 'flag';
        unset($payload['tasks'][1]['expected_answer']);

        $this->storeAdminChallenge($payload)->assertStatus(422)->assertSee('Belum tersimpan');
        $this->assertSame(0, DB::table('challenges')->where('id', $payload['id'])->count());

        $payload['status'] = 'draft';
        $this->storeAdminChallenge($payload)->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->assertSame(1, DB::table('challenges')->where('id', $payload['id'])->where('status', 'draft')->count());
    }
}
