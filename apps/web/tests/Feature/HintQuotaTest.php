<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * L1a: challenges.hint_quota caps how many hints one student may open on a class-token challenge.
 * Empty means no limit, 0 means none. Challenges without a class are never limited.
 */
class HintQuotaTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const BUNDLED = '00-pengenalan-http';

    private function quizFor(array $student, ?int $quota, bool $classToken = true): string
    {
        $id = 'uji-kuota-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($id))->assertSessionHasNoErrors();
        DB::table('challenges')->where('id', $id)->update(['hint_quota' => $quota]);
        if ($classToken) {
            DB::table('challenge_classes')->insert(['challenge_id' => $id, 'class_id' => $student['classId']]);
        }

        return $id;
    }

    private function postJsonAs(string $token, string $path, array $body): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson($path, $body);
    }

    private function taskHint(string $token, string $id, int $task, int $level): TestResponse
    {
        return $this->postJsonAs($token, "/api/challenges/{$id}/tasks/{$id}-t{$task}/hints/unlock", ['level' => $level]);
    }

    public function test_a_student_cannot_pass_the_quota_through_direct_requests(): void
    {
        $s = $this->createStudentSession('kq1');
        $id = $this->quizFor($s, 2);

        $this->taskHint($s['token'], $id, 1, 1)->assertOk();
        $this->taskHint($s['token'], $id, 1, 2)->assertOk();
        $this->taskHint($s['token'], $id, 1, 3)->assertStatus(409)->assertJson(['code' => 'HINT_QUOTA_EXCEEDED']);

        $this->assertSame(2, DB::table('hint_openings')->where('user_id', $s['userId'])->where('challenge_id', $id)->count());
    }

    public function test_reopening_an_opened_hint_does_not_use_quota(): void
    {
        $s = $this->createStudentSession('kq2');
        $id = $this->quizFor($s, 1);

        $this->taskHint($s['token'], $id, 1, 1)->assertOk();
        $this->taskHint($s['token'], $id, 1, 1)->assertOk();
    }

    public function test_the_quota_counts_across_the_tasks_of_one_challenge(): void
    {
        $s = $this->createStudentSession('kq3');
        $id = $this->quizFor($s, 1);

        $this->taskHint($s['token'], $id, 1, 1)->assertOk();
        $this->postJsonAs($s['token'], "/api/challenges/{$id}/tasks/{$id}-t1/answer", ['answer' => 'alpha'])->assertOk();

        $this->taskHint($s['token'], $id, 2, 1)->assertStatus(409)->assertJson(['code' => 'HINT_QUOTA_EXCEEDED']);
    }

    public function test_a_quota_of_zero_allows_no_hints(): void
    {
        $s = $this->createStudentSession('kq4');
        $id = $this->quizFor($s, 0);

        $this->taskHint($s['token'], $id, 1, 1)->assertStatus(409)->assertJson(['code' => 'HINT_QUOTA_EXCEEDED']);
        $this->assertSame(0, DB::table('hint_openings')->where('user_id', $s['userId'])->count());
    }

    public function test_an_empty_quota_means_no_limit(): void
    {
        $s = $this->createStudentSession('kq5');
        $id = $this->quizFor($s, null);

        foreach ([1, 2, 3] as $level) {
            $this->taskHint($s['token'], $id, 1, $level)->assertOk();
        }
    }

    public function test_a_challenge_without_a_class_ignores_the_quota(): void
    {
        $s = $this->createStudentSession('kq6');
        $id = $this->quizFor($s, 0, classToken: false);

        $this->taskHint($s['token'], $id, 1, 1)->assertOk();
    }

    public function test_the_quota_is_per_student(): void
    {
        $a = $this->createStudentSession('kq7a');
        $b = $this->createStudentSession('kq7b');
        $id = $this->quizFor($a, 1);
        DB::table('challenge_classes')->insert(['challenge_id' => $id, 'class_id' => $b['classId']]);

        $this->taskHint($a['token'], $id, 1, 1)->assertOk();
        $this->taskHint($a['token'], $id, 1, 2)->assertStatus(409);
        $this->taskHint($b['token'], $id, 1, 1)->assertOk();
    }

    public function test_the_challenge_level_route_enforces_the_quota_too(): void
    {
        $s = $this->createStudentSession('kq8');
        $this->postJsonAs($s['token'], '/api/challenges/'.self::BUNDLED.'/hints/unlock', ['level' => 1])->assertOk();
        DB::table('hint_unlocks')->where('user_id', $s['userId'])->delete();
        DB::table('challenges')->where('id', self::BUNDLED)->update(['hint_quota' => 1]);
        DB::table('challenge_classes')->insert(['challenge_id' => self::BUNDLED, 'class_id' => $s['classId']]);

        $this->postJsonAs($s['token'], '/api/challenges/'.self::BUNDLED.'/hints/unlock', ['level' => 1])->assertOk();
        $this->postJsonAs($s['token'], '/api/challenges/'.self::BUNDLED.'/hints/unlock', ['level' => 2])
            ->assertStatus(409)->assertJson(['code' => 'HINT_QUOTA_EXCEEDED']);
    }
}
