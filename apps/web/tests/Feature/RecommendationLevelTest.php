<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\LearningPathService;
use App\Support\LearningPath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/**
 * B4: the level the student chose after the placement test steers the first suggestions and is visible in the
 * catalogue. It never locks anything: every challenge stays open from the catalogue.
 */
class RecommendationLevelTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private function setLevel(string $userId, string $level): void
    {
        DB::table('users')->where('id', $userId)->update(['skill_level' => $level]);
    }

    /** @return array<string, string> challenge id => level, as bundled */
    private function levels(): array
    {
        return DB::table('challenges')->where('status', 'published')->whereNull('lecturer_id')->pluck('skill_level', 'id')->all();
    }

    private function recommend(string $userId): ?array
    {
        return app(LearningPathService::class)->recommendFor($userId);
    }

    private function solve(string $userId, string $challengeId): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId, 'base_points' => 100, 'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0, 'code_analysis_points' => 0, 'final_score' => 100, 'solved_at' => $now,
            'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    public function test_the_rule_for_a_level_prefers_that_level_then_above_then_below(): void
    {
        $catalog = [
            ['id' => 'a', 'category' => 'X', 'level' => 'Pemula'],
            ['id' => 'b', 'category' => 'X', 'level' => 'Dasar'],
            ['id' => 'c', 'category' => 'X', 'level' => 'Menengah'],
        ];

        $this->assertSame('b', LearningPath::forLevel($catalog, [], 'Dasar')['id']);
        $this->assertSame('c', LearningPath::forLevel($catalog, ['b'], 'Dasar')['id'], 'above comes before below');
        $this->assertSame('a', LearningPath::forLevel($catalog, ['b', 'c'], 'Dasar')['id']);
        $this->assertSame('c', LearningPath::forLevel($catalog, [], 'Mahir')['id'], 'nothing at or above: the nearest below');
        $this->assertNull(LearningPath::forLevel($catalog, ['a', 'b', 'c'], 'Dasar'));
        $this->assertSame(LearningPath::baseline($catalog, [])['id'], LearningPath::forLevel($catalog, [], 'Pemula')['id'], 'Pemula equals the old rule');
    }

    public function test_a_student_without_history_is_steered_to_the_chosen_level(): void
    {
        $levels = $this->levels();
        foreach (['Pemula', 'Dasar', 'Menengah'] as $i => $level) {
            $s = $this->createStudentSession('rl'.$i);
            $this->setLevel($s['userId'], $level);
            $rec = $this->recommend($s['userId']);

            $this->assertSame($level, $levels[$rec['challengeId']], "a {$level} student gets a {$level} challenge");
            $this->assertSame('aturan', $rec['method']);
        }
    }

    public function test_a_chosen_level_with_no_challenge_falls_back_to_the_nearest_below(): void
    {
        $s = $this->createStudentSession('rl3');
        $this->setLevel($s['userId'], 'Mahir');
        $top = max(array_map(fn ($l) => array_search($l, ['Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli'], true), $this->levels()));

        $rec = $this->recommend($s['userId']);

        $this->assertSame($top, array_search($this->levels()[$rec['challengeId']], ['Pemula', 'Dasar', 'Menengah', 'Mahir', 'Ahli'], true));
    }

    public function test_the_reason_names_the_chosen_level_and_a_pemula_keeps_the_old_text(): void
    {
        $a = $this->createStudentSession('rl4');
        $this->setLevel($a['userId'], 'Dasar');
        $this->assertStringContainsString('tingkat awal yang Anda pilih', $this->recommend($a['userId'])['reason']);

        $b = $this->createStudentSession('rl5');
        $this->assertStringContainsString('paling dasar', $this->recommend($b['userId'])['reason']);
    }

    public function test_history_still_takes_over_from_the_chosen_level(): void
    {
        $s = $this->createStudentSession('rl6');
        $this->setLevel($s['userId'], 'Menengah');
        $this->solve($s['userId'], array_key_first($this->levels()));

        $this->assertSame('elo', $this->recommend($s['userId'])['method']);
    }

    private function catalogue(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan');
    }

    public function test_the_catalogue_marks_the_chosen_level_and_keeps_every_challenge_open(): void
    {
        $s = $this->createStudentSession('rl7');
        $this->setLevel($s['userId'], 'Dasar');
        $html = $this->catalogue($s['token'])->assertOk()->getContent();

        $this->assertStringContainsString('Tingkat awal Anda', $html);
        $this->assertStringContainsString('data-pl-tingkat-saya', $html);
        $this->assertMatchesRegularExpression('#data-skill-level="Dasar"[^>]*>.*?Tingkat Anda#s', $html);
        foreach (array_keys($this->levels()) as $id) {
            $this->assertStringContainsString('href="/tantangan/'.$id.'/lanjut"', $html, "{$id} must stay reachable");
        }
    }

    public function test_the_primary_button_in_the_catalogue_is_the_suggestion(): void
    {
        $s = $this->createStudentSession('rl8');
        $this->setLevel($s['userId'], 'Menengah');
        $rec = $this->recommend($s['userId']);
        $html = $this->catalogue($s['token'])->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/class="k-btn k-btn--utama k-btn--kecil"/', $html));
        $this->assertMatchesRegularExpression('#href="/tantangan/'.preg_quote($rec['challengeId'], '#').'/lanjut"\s+class="k-btn k-btn--utama#', $html);
    }
}
