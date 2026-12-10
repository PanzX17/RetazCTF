<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\ClassSummaryService;
use App\Services\LecturerReportingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

class ClassQuizAccessTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;

    private const QUIZ = 'kuis-kelas-uji';

    /** Unique on purpose: the shared fixture title also appears on public challenges other tests leave behind. */
    private const TITLE = 'Kuis Kelas Uji Khusus Kelas';

    /** @var array<string, mixed> */
    private array $member;

    /** @var array<string, mixed> */
    private array $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createStudentSession('anggota');
        $this->outsider = $this->createStudentSession('luar');

        $this->storeAdminChallenge($this->threeTaskPayload(self::QUIZ))->assertSessionHasNoErrors();
        DB::table('challenges')->where('id', self::QUIZ)->update(['lecturer_id' => $this->member['lecturerId'], 'title' => self::TITLE]);
        DB::table('challenge_classes')->insert(['challenge_id' => self::QUIZ, 'class_id' => $this->member['classId']]);
    }

    private function as_(?string $token): static
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $token === null ? $this : $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
    }

    private function score(string $userId, int $points): void
    {
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'challenge_id' => self::QUIZ,
            'base_points' => 100,
            'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0,
            'code_analysis_points' => 0,
            'final_score' => $points,
            'solved_at' => now(),
            'correlation_id' => (string) Str::uuid(),
            'updated_at' => now(),
        ]);
    }

    /** Every route that takes a challenge id, so routes added later are covered too. */
    private function challengeRoutes(string $id): array
    {
        $calls = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_contains($route->uri(), '{challengeId}')) {
                continue;
            }
            $url = '/'.strtr($route->uri(), ['{challengeId}' => $id, '{taskId}' => $id.'-t1', '{stage}' => 'pahami']);
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $calls[] = [$method, $url];
            }
        }
        $this->assertGreaterThan(20, count($calls));

        return $calls;
    }

    public function test_every_challenge_route_hides_the_quiz_from_outsiders_and_guests(): void
    {
        $admin = [null, $this->outsider['token'], $this->outsider['lecturerToken']];

        foreach ($this->challengeRoutes(self::QUIZ) as [$method, $url]) {
            foreach ($admin as $token) {
                $client = $this->as_($token);
                $response = str_starts_with($url, '/api/') ? $client->json($method, $url) : $client->call($method, $url);
                $this->assertSame(404, $response->getStatusCode(), "{$method} {$url}");
                $this->assertStringNotContainsString(self::TITLE, (string) $response->getContent());
            }
        }
    }

    public function test_id_variants_do_not_get_around_the_check(): void
    {
        foreach (['KUIS-KELAS-UJI', self::QUIZ.'%20', '%20'.self::QUIZ] as $variant) {
            $this->as_($this->outsider['token'])->getJson('/api/challenges/'.$variant)->assertNotFound();
        }
    }

    public function test_a_student_of_the_class_can_open_and_answer_it(): void
    {
        $this->as_($this->member['token'])->getJson('/api/challenges/'.self::QUIZ)->assertOk();
        $this->as_($this->member['token'])->get('/tantangan/'.self::QUIZ.'/briefing')->assertOk();
        $this->as_($this->member['token'])
            ->postJson('/api/challenges/'.self::QUIZ.'/tasks/'.self::QUIZ.'-t1/answer', ['answer' => 'alpha'])
            ->assertOk();
    }

    public function test_the_catalogue_lists_it_only_for_the_class(): void
    {
        $ids = fn (array $who): array => array_column(
            $this->as_($who['token'])->getJson('/api/challenges')->assertOk()->json('challenges'),
            'id'
        );

        $this->assertContains(self::QUIZ, $ids($this->member));
        $this->assertNotContains(self::QUIZ, $ids($this->outsider));
    }

    public function test_a_draft_or_orphaned_quiz_is_hidden_from_everyone(): void
    {
        DB::table('challenges')->where('id', self::QUIZ)->update(['status' => 'draft']);
        $this->as_($this->member['token'])->getJson('/api/challenges/'.self::QUIZ)->assertNotFound();

        DB::table('challenges')->where('id', self::QUIZ)->update(['status' => 'published']);
        DB::table('challenge_classes')->where('challenge_id', self::QUIZ)->delete();
        $this->as_($this->member['token'])->getJson('/api/challenges/'.self::QUIZ)->assertNotFound();
        $this->as_($this->outsider['token'])->getJson('/api/challenges/'.self::QUIZ)->assertNotFound();
    }

    public function test_a_class_of_another_lecturer_gives_no_access(): void
    {
        DB::table('challenge_classes')->insert(['challenge_id' => self::QUIZ, 'class_id' => $this->outsider['classId']]);

        $this->as_($this->outsider['token'])->getJson('/api/challenges/'.self::QUIZ)->assertNotFound();
    }

    public function test_quiz_results_stay_inside_the_assigned_class(): void
    {
        // The outsider has a score left over from leaving the class; it must not show in their class.
        $this->score($this->member['userId'], 90);
        $this->score($this->outsider['userId'], 70);
        $reports = app(LecturerReportingService::class);

        foreach ([[$this->member, true, 90], [$this->outsider, false, 0]] as [$who, $listed, $total]) {
            $overview = $reports->getClassOverview($who['classId'], $who['lecturerId'], 'dosen');
            $this->assertSame($listed, in_array(self::QUIZ, array_column($overview['challenges'], 'id'), true));
            $this->assertSame($total, $overview['students'][0]['totalScore']);

            $board = $reports->getClassLeaderboard($who['classId'], $who['lecturerId'], 'dosen');
            $this->assertSame($total, $board['students'][0]['totalScore']);

            $grades = $reports->exportGradesCsv($who['classId'], $who['lecturerId']);
            $this->assertSame($listed, str_contains($grades, self::TITLE));

            DB::table('users')->where('id', $who['userId'])->update(['research_consent' => 1]);
            $research = $reports->exportResearchCsv($who['classId'], $who['lecturerId'], 'dosen');
            $this->assertSame($listed, str_contains($research, self::QUIZ));

            $summary = app(ClassSummaryService::class)->aggregate($who['classId']);
            $this->assertSame($listed ? 1 : 0, $summary['students'][0]['solved']);
        }
    }
}
