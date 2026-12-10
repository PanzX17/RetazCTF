<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-feature 3: proxy signals of a class-token (exam) challenge, recorded for a lecturer to read.
 * Nothing here detects screenshots and nothing blocks a student.
 */
class ExamIntegrityTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const EXAM = 'uji-ujian-1';

    /** @var array<string, mixed> */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->createStudentSession('ujian');
    }

    private function api(string $method, ?string $token, string $url, array $body = []): TestResponse
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $call = $token === null ? $this->withCredentials() : $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);

        return $call->json($method, $url, $body);
    }

    private function makeExam(string $id = self::EXAM, bool $fullscreen = false, bool $assign = true): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload($id))->assertRedirect();
        DB::table('challenges')->where('id', $id)->update(['require_fullscreen' => $fullscreen ? 1 : 0]);
        if ($assign) {
            DB::table('challenge_classes')->insert(['challenge_id' => $id, 'class_id' => $this->s['classId']]);
        }
    }

    private function send(string $kind, array $extra = [], ?string $token = null, string $id = self::EXAM): TestResponse
    {
        return $this->api('POST', $token ?? $this->s['token'], "/api/challenges/$id/integrity-event", ['kind' => $kind] + $extra);
    }

    private function rows(?string $kind = null): int
    {
        $q = DB::table('integrity_events');

        return $kind === null ? $q->count() : $q->where('kind', $kind)->count();
    }

    public function test_a_challenge_that_is_not_class_token_collects_nothing(): void
    {
        $this->makeExam(assign: false);

        $this->send('tab_hidden')->assertStatus(409)->assertJsonPath('code', 'NOT_EXAM_MODE');

        $this->assertSame(0, $this->rows());
    }

    public function test_a_student_outside_the_exam_class_collects_nothing(): void
    {
        $this->makeExam();
        $other = $this->createStudentSession('luar');

        $this->send('tab_hidden', token: $other['token'])->assertStatus(403);

        $this->assertSame(0, $this->rows());
    }

    public function test_only_a_signed_in_student_can_send_events(): void
    {
        $this->makeExam();

        $this->api('POST', null, '/api/challenges/'.self::EXAM.'/integrity-event', ['kind' => 'tab_hidden'])->assertStatus(401);
        $this->send('tab_hidden', token: $this->s['lecturerToken'])->assertStatus(403);

        $this->assertSame(0, $this->rows());
    }

    public function test_a_valid_event_is_stored_with_its_owner_and_kind(): void
    {
        $this->makeExam();

        $this->send('tab_visible', ['durationMs' => 4200])->assertStatus(202)->assertJsonPath('recorded', true);

        $row = DB::table('integrity_events')->first();
        $this->assertSame($this->s['userId'], $row->user_id);
        $this->assertSame(self::EXAM, $row->challenge_id);
        $this->assertSame('tab_visible', $row->kind);
        $this->assertSame(4200, (int) $row->duration_ms);
    }

    public function test_input_is_validated_on_the_server(): void
    {
        $this->makeExam();

        $this->send('screenshot')->assertStatus(422);
        $this->send('tab_visible', ['durationMs' => -5])->assertStatus(422);
        $this->send('tab_visible', ['durationMs' => 999999999])->assertStatus(422);
        $this->send('copy_task', ['target' => 'flag'])->assertStatus(422);
        $this->api('POST', $this->s['token'], '/api/challenges/'.self::EXAM.'/integrity-event', [])->assertStatus(422);

        $this->assertSame(0, $this->rows());
        $this->send('copy_task', ['target' => 'soal'])->assertStatus(202);
        $this->assertSame('soal', json_decode((string) DB::table('integrity_events')->value('metadata'), true)['target']);
    }

    public function test_leaving_fullscreen_is_recorded_only_when_the_challenge_requires_it(): void
    {
        $this->makeExam();
        $this->send('fullscreen_exit')->assertStatus(422);
        $this->assertSame(0, $this->rows());

        DB::table('challenges')->where('id', self::EXAM)->update(['require_fullscreen' => 1]);
        $this->send('fullscreen_exit')->assertStatus(202);
        $this->assertSame(1, $this->rows('fullscreen_exit'));
    }

    public function test_a_burst_of_events_does_not_flood_the_table(): void
    {
        $this->makeExam();

        for ($i = 0; $i < 12; $i++) {
            $this->send('tab_hidden')->assertStatus(202);
        }
        $this->assertSame(1, $this->rows('tab_hidden'));

        // Another kind is throttled on its own clock.
        $this->send('copy_task', ['target' => 'soal'])->assertJsonPath('recorded', true);
        $this->assertSame(1, $this->rows('copy_task'));

        // Two seconds later the same kind is accepted again.
        DB::table('integrity_events')->update(['created_at' => now()->subSeconds(3)]);
        $this->send('tab_hidden')->assertJsonPath('recorded', true);
        $this->assertSame(2, $this->rows('tab_hidden'));
    }

    public function test_one_student_cannot_fill_the_table_past_a_hard_cap(): void
    {
        $this->makeExam();
        $rows = [];
        for ($i = 0; $i < 500; $i++) {
            $rows[] = ['id' => (string) Str::uuid(), 'user_id' => $this->s['userId'], 'challenge_id' => self::EXAM, 'kind' => 'tab_hidden', 'duration_ms' => null, 'metadata' => null, 'created_at' => now()->subMinutes(5)];
        }
        DB::table('integrity_events')->insert($rows);

        $this->send('tab_visible')->assertStatus(202)->assertJsonPath('recorded', false);

        $this->assertSame(500, $this->rows());
    }

    public function test_exam_signals_live_apart_from_the_security_log(): void
    {
        $this->makeExam();
        $before = DB::table('security_events')->count();
        $audit = DB::table('admin_audit_logs')->count();

        $this->send('tab_hidden')->assertStatus(202);

        $this->assertSame($before, DB::table('security_events')->count());
        $this->assertSame($audit, DB::table('admin_audit_logs')->count());
    }

    public function test_the_script_loads_only_on_exam_pages(): void
    {
        app(ChallengeScoringService::class)->listAllDescriptors();
        DB::table('challenge_classes')->insert(['challenge_id' => '03-dokumen-idor', 'class_id' => $this->s['classId']]);

        $exam = $this->api('GET', $this->s['token'], '/tantangan/03-dokumen-idor/pahami');
        $plain = $this->api('GET', $this->s['token'], '/tantangan/00-pengenalan-http/pahami');

        $exam->assertOk()->assertSee('integritas-ujian.js', false)->assertSee('data-exam-challenge="03-dokumen-idor"', false);
        $plain->assertOk()->assertDontSee('integritas-ujian.js', false);
    }

    public function test_the_lecturer_sees_raw_data_ordered_by_signals_and_never_a_verdict(): void
    {
        $this->makeExam();
        $quiet = $this->createStudentSession('tenang');
        DB::table('class_memberships')->insert(['id' => (string) Str::uuid(), 'class_id' => $this->s['classId'], 'user_id' => $quiet['userId'], 'role_in_class' => 'mahasiswa', 'correlation_id' => (string) Str::uuid()]);
        $this->seedEvents($quiet['userId'], ['tab_hidden' => 1]);
        $this->seedEvents($this->s['userId'], ['tab_hidden' => 3, 'copy_task' => 2]);
        $this->solveFast($this->s['userId'], 20);
        // The student logged in well before solving, as in real use, and again from a second place.
        DB::table('sessions')->where('user_id', $this->s['userId'])->update(['created_at' => now()->subHour()]);
        $this->secondSession($this->s['userId']);

        $res = $this->api('GET', $this->s['lecturerToken'], '/api/classes/'.$this->s['classId'].'/exam-integrity')->assertOk()->assertJsonPath('ok', true);

        $students = $res->json('challenges.0.students');
        $this->assertCount(2, $students);
        $first = $students[0];
        $this->assertSame(3, $first['counts']['tab_hidden']);
        $this->assertSame(2, $first['counts']['copy_task']);
        $this->assertSame(20, $first['solveTime']['evidence']['seconds']);
        $this->assertSame(2, $first['activeSessions']);
        $this->assertGreaterThan($students[1]['signalKinds'], $first['signalKinds']);
        $this->assertNotEmpty($first['events'][0]['at']);
        $this->assertArrayNotHasKey('email', $first);

        $this->assertNoVerdictKeys($res->json());
    }

    public function test_the_summary_is_for_the_class_owner_only(): void
    {
        $this->makeExam();
        $other = $this->createStudentSession('lain');

        $this->api('GET', $other['lecturerToken'], '/api/classes/'.$this->s['classId'].'/exam-integrity')->assertStatus(403);
        $this->api('GET', $this->s['token'], '/api/classes/'.$this->s['classId'].'/exam-integrity')->assertStatus(403);
        $this->api('GET', null, '/api/classes/'.$this->s['classId'].'/exam-integrity')->assertStatus(401);
    }

    public function test_the_dashboard_has_the_exam_panel_with_a_plain_disclaimer(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $this->s['lecturerToken'])
            ->get('/dosen')->assertOk()
            ->assertSee('exam-integrity-body', false)
            ->assertSee('bukan vonis', false);
    }

    /** @param array<string, int> $counts */
    private function seedEvents(string $userId, array $counts): void
    {
        foreach ($counts as $kind => $n) {
            for ($i = 0; $i < $n; $i++) {
                DB::table('integrity_events')->insert([
                    'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => self::EXAM, 'kind' => $kind,
                    'duration_ms' => $kind === 'tab_hidden' ? 3000 : null, 'metadata' => null, 'created_at' => now()->subMinutes(10 - $i),
                ]);
            }
        }
    }

    private function solveFast(string $userId, int $seconds): void
    {
        $solved = now();
        DB::table('lab_instances')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => self::EXAM, 'state' => 'killed',
            'node_id' => 'stub-node-local', 'fake_address' => 'http://127.0.0.1:1', 'flag_hash' => str_repeat('a', 64),
            'expires_at' => now()->addHour(), 'correlation_id' => (string) Str::uuid(), 'created_at' => $solved->copy()->subSeconds($seconds),
        ]);
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => self::EXAM, 'base_points' => 100,
            'final_score' => 100, 'solved_at' => $solved, 'correlation_id' => (string) Str::uuid(),
        ]);
    }

    private function secondSession(string $userId): void
    {
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $userId,
            'token_hash' => hash('sha256', Str::random(32)), 'mfa_verified' => 0, 'expires_at' => now()->addHours(2), 'created_at' => now()->subMinutes(2),
        ]);
    }

    private function assertNoVerdictKeys(mixed $data): void
    {
        if (! is_array($data)) {
            return;
        }
        foreach ($data as $k => $v) {
            if (is_string($k)) {
                $this->assertDoesNotMatchRegularExpression('/curang|cheat|verdict|vonis|suspect|guilty|status|flagged|pelanggaran/i', $k, "Kunci vonis: $k");
            }
            $this->assertNoVerdictKeys($v);
        }
    }
}
