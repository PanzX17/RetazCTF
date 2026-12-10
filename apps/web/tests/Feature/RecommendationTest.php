<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use App\Services\LearningEventService;
use App\Services\LearningPathService;
use App\Support\Elo;
use App\Support\LearningPath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * P5 5.2: the learning adapter (role 5). A plain rule is the baseline; an Elo estimate per OWASP category is
 * used once a student has history. It is a system role (no LLM), shown on the home page, and every showing and
 * click is written to learning_events.
 */
class RecommendationTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    /** @return list<array{id: string, category: string, level: string, title: string}> */
    private function catalog(): array
    {
        return array_map(
            static fn (array $c): array => ['id' => $c['id'], 'category' => $c['owaspCategory'], 'level' => $c['skillLevel'], 'title' => $c['title']],
            app(ChallengeScoringService::class)->listPublishedChallengesForUser((string) Str::uuid())
        );
    }

    private function solve(string $userId, string $challengeId, int $hints = 0, ?string $at = null): void
    {
        $now = $at ?? CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId, 'base_points' => 100, 'highest_hint_level' => $hints,
            'hint_deduction_ratio' => 0, 'code_analysis_points' => 0, 'final_score' => 100, 'solved_at' => $now,
            'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    private function wrong(string $userId, string $challengeId, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            app(LearningEventService::class)->record($userId, 'jawaban_dikirim', $challengeId, null, ['task_number' => 1, 'verdict' => 'incorrect', 'attempt' => $i + 1]);
        }
    }

    private function home(string $token): TestResponse
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/');
    }

    public function test_a_new_student_gets_the_easiest_challenge_by_the_rule(): void
    {
        $s = $this->createStudentSession('rc1');
        $expected = LearningPath::baseline($this->catalog(), []);

        $rec = app(LearningPathService::class)->recommendFor($s['userId']);

        $this->assertSame($expected['id'], $rec['challengeId']);
        $this->assertSame('aturan', $rec['method']);
        $this->assertNotSame('', $rec['reason']);
    }

    public function test_ratings_come_from_solves_with_help_counted_as_a_weaker_result(): void
    {
        $cat = $this->catalog();
        $a = $cat[0];
        $clean = $this->createStudentSession('rc2a');
        $helped = $this->createStudentSession('rc2b');
        $this->solve($clean['userId'], $a['id'], 0);
        $this->solve($helped['userId'], $a['id'], 3);

        $svc = app(LearningPathService::class);
        $r1 = $svc->ratingsFor($clean['userId']);
        $r2 = $svc->ratingsFor($helped['userId']);

        $d = LearningPath::difficulty($a['level']);
        $this->assertEqualsWithDelta(Elo::update(Elo::DEFAULT_RATING, $d, 1.0), $r1[$a['category']], 1e-9);
        $this->assertEqualsWithDelta(Elo::update(Elo::DEFAULT_RATING, $d, 0.4), $r2[$a['category']], 1e-9);
        $this->assertGreaterThan($r2[$a['category']], $r1[$a['category']]);
    }

    public function test_repeated_wrong_answers_on_an_unfinished_challenge_count_as_one_failure(): void
    {
        $a = $this->catalog()[0];
        $s = $this->createStudentSession('rc3');
        $svc = app(LearningPathService::class);

        $this->wrong($s['userId'], $a['id'], 2);
        $this->assertSame([], $svc->ratingsFor($s['userId']), 'Dua jawaban salah belum dihitung sebagai kegagalan.');

        $this->wrong($s['userId'], $a['id'], 2);
        $r = $svc->ratingsFor($s['userId']);
        $this->assertEqualsWithDelta(Elo::update(Elo::DEFAULT_RATING, LearningPath::difficulty($a['level']), 0.0), $r[$a['category']], 1e-9);

        // Once it is solved, the wrong answers no longer count as a failure.
        $this->solve($s['userId'], $a['id']);
        $this->assertEqualsWithDelta(Elo::update(Elo::DEFAULT_RATING, LearningPath::difficulty($a['level']), 1.0), $svc->ratingsFor($s['userId'])[$a['category']], 1e-9);
    }

    public function test_with_history_it_uses_elo_and_never_recommends_a_finished_challenge(): void
    {
        $cat = $this->catalog();
        $s = $this->createStudentSession('rc4');
        $this->solve($s['userId'], $cat[0]['id']);

        $rec = app(LearningPathService::class)->recommendFor($s['userId']);

        $this->assertSame('elo', $rec['method']);
        $this->assertNotSame($cat[0]['id'], $rec['challengeId']);
        $this->assertContains($rec['challengeId'], array_column($cat, 'id'));
    }

    public function test_nothing_is_recommended_when_everything_is_finished(): void
    {
        $s = $this->createStudentSession('rc5');
        foreach ($this->catalog() as $c) {
            $this->solve($s['userId'], $c['id']);
        }

        $this->assertNull(app(LearningPathService::class)->recommendFor($s['userId']));
        $page = $this->home($s['token'])->assertOk()->getContent();
        $this->assertStringNotContainsString('data-rekomendasi', $page);
    }

    public function test_the_home_page_shows_the_recommendation_and_records_one_showing(): void
    {
        $s = $this->createStudentSession('rc6');
        $rec = app(LearningPathService::class)->recommendFor($s['userId']);

        $page = $this->home($s['token'])->assertOk()->getContent();

        $this->assertStringContainsString('data-rekomendasi', $page);
        $this->assertStringContainsString('Disarankan berikutnya', $page);
        $this->assertStringContainsString($rec['title'], $page);
        $this->assertStringContainsString('href="/tantangan/'.$rec['challengeId'].'/lanjut"', $page);
        $this->assertStringContainsString('/js/rekomendasi.js', $page);
        $this->assertDoesNotMatchRegularExpression('/\b(rating|elo)\b/i', (string) preg_replace('/<script.*?<\/script>|<style.*?<\/style>/s', '', substr($page, (int) strpos($page, 'data-rekomendasi'), 1500)));

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'rekomendasi_tampil')->get();
        $this->assertCount(1, $events);
        $this->assertSame($rec['challengeId'], $events[0]->challenge_id);
        $this->assertSame(['method' => 'aturan', 'level' => $rec['level']], json_decode((string) $events[0]->payload_json, true));
    }

    public function test_a_guest_sees_no_recommendation(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $this->get('/')->assertOk()->assertDontSee('data-rekomendasi', false);
    }

    public function test_a_click_is_recorded_for_a_real_challenge_only(): void
    {
        $s = $this->createStudentSession('rc7');
        $id = $this->catalog()[0]['id'];
        $post = fn (array $b) => $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->postJson('/api/rekomendasi/klik', $b);

        $post(['challengeId' => $id, 'method' => 'elo'])->assertOk()->assertJson(['ok' => true]);
        $post(['challengeId' => 'tidak-ada-ini', 'method' => 'elo'])->assertStatus(404);
        $post(['challengeId' => $id, 'method' => 'acak'])->assertStatus(422);
        $post([])->assertStatus(422);

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'rekomendasi_diklik')->get();
        $this->assertCount(1, $events);
        $this->assertSame($id, $events[0]->challenge_id);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->postJson('/api/rekomendasi/klik', ['challengeId' => $id, 'method' => 'elo'])->assertStatus(401);
    }

    public function test_the_evaluation_command_prints_a_synthetic_comparison(): void
    {
        $this->artisan('kancil:eval-penyesuai', ['--seed' => 5, '--students' => 40, '--steps' => 8])
            ->expectsOutputToContain('DATA SINTETIK')
            ->expectsOutputToContain('Pembanding (aturan)')
            ->expectsOutputToContain('Elo')
            ->assertSuccessful();
    }
}
