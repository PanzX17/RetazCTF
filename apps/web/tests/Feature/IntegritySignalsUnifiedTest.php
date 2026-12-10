<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * L4: the integrity review list and the exam panel read solve times from one source (SolveTimeAnomaly,
 * measured from the first bilik opening). The foreign-flag and writeup-similarity signals stay as they were.
 */
class IntegritySignalsUnifiedTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;

    private const CH = 'uji-sinyal-satu';

    /** @var array<string, mixed> */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->createStudentSession('sinyal');
        $this->storeAdminChallenge($this->threeTaskPayload(self::CH))->assertRedirect();
        DB::table('challenge_classes')->insert(['challenge_id' => self::CH, 'class_id' => $this->s['classId']]);
    }

    private function api(string $url): TestResponse
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $this->s['lecturerToken'])->getJson($url);
    }

    /** @return list<array<string, mixed>> */
    private function signals(string $type): array
    {
        $all = $this->api('/api/classes/'.$this->s['classId'].'/integrity-signals')->assertOk()->json('signals');

        return array_values(array_filter($all, static fn (array $s): bool => $s['type'] === $type));
    }

    /** @return array<string, mixed> */
    private function member(string $prefix): array
    {
        $m = $this->createStudentSession($prefix);
        DB::table('class_memberships')->insert(['id' => (string) Str::uuid(), 'class_id' => $this->s['classId'], 'user_id' => $m['userId'], 'role_in_class' => 'mahasiswa', 'correlation_id' => (string) Str::uuid()]);

        return $m;
    }

    /** Opens a bilik at each of $openedSecondsBefore (relative to the solve) and records the solve. */
    private function solve(string $userId, array $openedSecondsBefore): void
    {
        $solved = now()->subMinutes(5);
        foreach ($openedSecondsBefore as $seconds) {
            DB::table('lab_instances')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => self::CH, 'state' => 'killed',
                'node_id' => 'stub-node-local', 'fake_address' => 'http://127.0.0.1:1', 'flag_hash' => str_repeat('a', 64),
                'expires_at' => now()->addHour(), 'correlation_id' => (string) Str::uuid(), 'created_at' => $solved->copy()->subSeconds($seconds),
            ]);
        }
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => self::CH, 'base_points' => 100,
            'final_score' => 100, 'solved_at' => $solved, 'correlation_id' => (string) Str::uuid(),
        ]);
    }

    public function test_foreign_flag_and_writeup_similarity_signals_are_unchanged(): void
    {
        $other = $this->member('lain');
        DB::table('flag_submissions')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->s['userId'], 'challenge_id' => self::CH, 'submitted_flag_hash' => str_repeat('b', 64),
            'verdict' => 'foreign_flag', 'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
        ]);
        foreach ([$this->s['userId'], $other['userId']] as $uid) {
            DB::table('challenge_patches')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $uid, 'challenge_id' => self::CH, 'submission_type' => 'line_explanation',
                'target_file' => 'app.js', 'explanation' => 'kueri memakai penyambungan string sehingga tanda kutip memutus perintah sql',
                'correlation_id' => (string) Str::uuid(), 'created_at' => now(),
            ]);
        }

        $this->assertCount(1, $this->signals('foreign_flag'));
        $this->assertCount(1, $this->signals('writeup_similarity'));
    }

    public function test_a_45_second_solve_is_listed_because_the_floor_is_60_seconds(): void
    {
        $this->solve($this->s['userId'], [45]);

        $sig = $this->signals('abnormal_duration');
        $this->assertCount(1, $sig);
        $this->assertSame(45, $sig[0]['evidence']['seconds']);
        $this->assertSame('aturan', $sig[0]['method']);
        $this->assertSame('medium', $sig[0]['severity']);
    }

    public function test_a_respawned_bilik_does_not_make_a_slow_solve_look_fast(): void
    {
        // First opened 10 minutes before the solve, opened again 10 seconds before it.
        $this->solve($this->s['userId'], [600, 10]);

        $this->assertSame([], $this->signals('abnormal_duration'));
    }

    public function test_both_panels_agree_on_method_and_seconds(): void
    {
        $this->solve($this->s['userId'], [20]);

        $sig = $this->signals('abnormal_duration')[0];
        $student = $this->api('/api/classes/'.$this->s['classId'].'/exam-integrity')->assertOk()->json('challenges.0.students.0');

        $this->assertSame($student['solveTime']['method'], $sig['method']);
        $this->assertSame($student['solveTime']['evidence']['seconds'], $sig['evidence']['seconds']);
    }

    public function test_the_z_method_flags_an_outlier_in_a_big_enough_cohort(): void
    {
        $this->solve($this->s['userId'], [150]);
        foreach (range(0, 8) as $i) {
            $this->solve($this->member('kohort'.$i)['userId'], [580 + $i * 5]);
        }

        $sig = $this->signals('abnormal_duration');
        $this->assertCount(1, $sig);
        $this->assertSame('z', $sig[0]['method']);
        $this->assertSame(10, $sig[0]['evidence']['cohort']);
    }

    public function test_a_solve_without_any_bilik_gives_no_duration_signal(): void
    {
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->s['userId'], 'challenge_id' => self::CH, 'base_points' => 100,
            'final_score' => 100, 'solved_at' => now(), 'correlation_id' => (string) Str::uuid(),
        ]);

        $this->assertSame([], $this->signals('abnormal_duration'));
    }
}
