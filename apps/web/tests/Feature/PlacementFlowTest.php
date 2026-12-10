<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;
use Tests\IsolatedTestCase;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;

/**
 * B1: the placement flow. One question per screen, the key stays on the server, the objective score gives a
 * suggested level 0 to 3, and nothing here uses AI yet. The result is a suggestion; the student decides later.
 */
class PlacementFlowTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    /** @return list<array<string, mixed>> */
    private function bank(): array
    {
        return Yaml::parseFile(database_path('placement/soal.yaml'))['soal'];
    }

    /** @return array<string, string> question id => correct letter, for the multiple-choice questions */
    private function key(): array
    {
        $key = [];
        foreach ($this->bank() as $q) {
            if ($q['jenis'] === 'pilihan_ganda') {
                $key[$q['id']] = $q['kunci'];
            }
        }

        return $key;
    }

    private function wrongFor(string $id): string
    {
        $correct = $this->key()[$id];

        return $correct === 'A' ? 'B' : 'A';
    }

    private function state(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->getJson('/api/placement/state');
    }

    private function answer(string $token, string $id, string $value): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/placement/answer', ['questionId' => $id, 'answer' => $value]);
    }

    /**
     * Walks the whole flow. $correctLevels lists the levels whose multiple-choice questions are answered correctly.
     *
     * @param  list<int>  $correctLevels
     */
    private function walk(string $token, array $correctLevels): TestResponse
    {
        $levelOf = [];
        foreach ($this->bank() as $q) {
            if ($q['jenis'] === 'pilihan_ganda') {
                $levelOf[$q['id']] = (int) $q['tingkat'];
            }
        }
        $last = null;
        for ($i = 0; $i < 30; $i++) {
            $st = $this->state($token)->assertOk()->json();
            if (($st['done'] ?? false) === true) {
                return $this->state($token);
            }
            $q = $st['question'];
            $value = match ($q['jenis']) {
                'pilihan_ganda' => in_array($levelOf[$q['id']], $correctLevels, true) ? $this->key()[$q['id']] : $this->wrongFor($q['id']),
                'skala' => '3',
                default => 'jawaban singkat uji',
            };
            $last = $this->answer($token, $q['id'], $value);
            $last->assertOk();
        }
        $this->fail('the flow did not finish');
    }

    // ---- the bank

    public function test_the_bank_is_well_formed_and_covers_levels_0_to_3(): void
    {
        $ids = [];
        $perLevel = [0 => 0, 1 => 0, 2 => 0, 3 => 0];
        $letters = [];
        foreach ($this->bank() as $q) {
            $this->assertNotContains($q['id'], $ids);
            $ids[] = $q['id'];
            $this->assertStringNotContainsString('!', (string) $q['teks']);
            $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}]/u', (string) $q['teks']);
            if ($q['jenis'] === 'pilihan_ganda') {
                $this->assertSame(['A', 'B', 'C', 'D'], array_keys($q['pilihan']));
                $this->assertContains($q['kunci'], ['A', 'B', 'C', 'D']);
                $this->assertCount(4, array_unique(array_map('strval', $q['pilihan'])), 'options must differ');
                $perLevel[(int) $q['tingkat']]++;
                $letters[] = $q['kunci'];
            }
        }
        foreach ($perLevel as $level => $n) {
            $this->assertGreaterThanOrEqual(2, $n, "level {$level} needs at least two questions");
        }
        $this->assertGreaterThanOrEqual(3, count(array_unique($letters)), 'correct letters must be spread out');
    }

    // ---- access and the key

    public function test_the_api_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/placement/state')->assertStatus(401);
        $this->postJson('/api/placement/answer', ['questionId' => 'q01', 'answer' => 'A'])->assertStatus(401);
        $this->postJson('/api/placement/skip')->assertStatus(401);
    }

    public function test_the_first_question_never_carries_the_key_or_any_correctness(): void
    {
        $s = $this->createStudentSession('pl1');
        $res = $this->state($s['token'])->assertOk();
        $raw = (string) $res->getContent();

        $this->assertFalse($res->json('done'));
        $this->assertSame(1, $res->json('position'));
        $this->assertNotEmpty($res->json('question.id'));
        foreach (['kunci', 'correct', 'benar', 'jawaban_benar', 'answerKey'] as $word) {
            $this->assertStringNotContainsString($word, $raw);
        }
    }

    public function test_an_answer_response_does_not_reveal_whether_it_was_right(): void
    {
        $s = $this->createStudentSession('pl2');
        $q = $this->state($s['token'])->json('question');
        $right = $this->answer($s['token'], $q['id'], $this->key()[$q['id']])->assertOk();
        $this->assertStringNotContainsString('benar', strtolower((string) $right->getContent()));

        $s2 = $this->createStudentSession('pl2b');
        $q2 = $this->state($s2['token'])->json('question');
        $wrong = $this->answer($s2['token'], $q2['id'], $this->wrongFor($q2['id']))->assertOk();

        $this->assertSame(array_keys($right->json()), array_keys($wrong->json()), 'a right and a wrong answer must look the same');
    }

    public function test_the_page_does_not_embed_the_questions_or_the_key(): void
    {
        $s = $this->createStudentSession('pl3');
        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/placement-quiz')->assertOk()->getContent();

        $this->assertStringContainsString('v2-side', $html);
        $this->assertStringContainsString('/js/placement.js', $html);
        foreach ($this->bank() as $q) {
            $this->assertStringNotContainsString((string) $q['teks'], $html);
        }
    }

    // ---- validation

    public function test_a_question_out_of_order_or_an_invalid_option_is_refused(): void
    {
        $s = $this->createStudentSession('pl4');
        $first = $this->state($s['token'])->json('question.id');
        $other = collect($this->bank())->pluck('id')->first(fn ($id) => $id !== $first);

        $this->answer($s['token'], $other, 'A')->assertStatus(422);
        $this->answer($s['token'], $first, 'Z')->assertStatus(422);
        $this->answer($s['token'], 'tidak-ada', 'A')->assertStatus(422);
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->postJson('/api/placement/answer', ['questionId' => $first])->assertStatus(422);
        $this->assertSame($first, $this->state($s['token'])->json('question.id'), 'a refused answer must not move the flow');
    }

    public function test_progress_is_kept_per_student(): void
    {
        $a = $this->createStudentSession('pl5a');
        $b = $this->createStudentSession('pl5b');
        $q = $this->state($a['token'])->json('question');
        $this->answer($a['token'], $q['id'], 'A')->assertOk();

        $this->assertSame(1, $this->state($b['token'])->json('position'));
        $this->assertSame(2, $this->state($a['token'])->json('position'));
    }

    // ---- scoring

    public function test_all_wrong_suggests_pemula(): void
    {
        $s = $this->createStudentSession('pl6');
        $res = $this->walk($s['token'], []);

        $this->assertTrue($res->json('done'));
        $this->assertSame(0, $res->json('result.suggestedLevel'));
        $this->assertSame('Pemula', $res->json('result.suggestedLabel'));
    }

    public function test_passing_levels_0_and_1_suggests_menengah(): void
    {
        $s = $this->createStudentSession('pl7');
        $res = $this->walk($s['token'], [0, 1]);

        $this->assertSame(2, $res->json('result.suggestedLevel'));
        $this->assertSame('Menengah', $res->json('result.suggestedLabel'));
    }

    public function test_passing_everything_is_capped_at_mahir(): void
    {
        $s = $this->createStudentSession('pl8');
        $res = $this->walk($s['token'], [0, 1, 2, 3]);

        $this->assertSame(3, $res->json('result.suggestedLevel'));
        $this->assertSame('Mahir', $res->json('result.suggestedLabel'));
    }

    public function test_a_failed_low_level_stops_the_climb(): void
    {
        $s = $this->createStudentSession('pl9');
        $res = $this->walk($s['token'], [1, 2, 3]);

        $this->assertSame(0, $res->json('result.suggestedLevel'), 'level 0 not passed, so the suggestion stays at Pemula');
    }

    public function test_finishing_sets_the_students_level_and_records_one_event_without_text(): void
    {
        $s = $this->createStudentSession('pl10');
        $this->walk($s['token'], [0, 1]);

        $this->assertSame('Menengah', DB::table('users')->where('id', $s['userId'])->value('skill_level'));
        $row = DB::table('placement_results')->where('user_id', $s['userId'])->first();
        $this->assertSame('selesai', $row->status);
        $this->assertSame(2, (int) $row->suggested_level);

        $event = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'penempatan_selesai')->first();
        $this->assertNotNull($event);
        $payload = json_decode((string) $event->payload_json, true);
        $this->assertSame(['suggested_level', 'objective_correct', 'objective_total', 'skipped'], array_keys($payload));
        $this->assertFalse($payload['skipped']);
    }

    public function test_short_answers_are_not_part_of_the_flow_until_the_ai_step_exists(): void
    {
        $s = $this->createStudentSession('pl11');
        $seen = [];
        for ($i = 0; $i < 30; $i++) {
            $st = $this->state($s['token'])->json();
            if ($st['done']) {
                break;
            }
            $seen[] = $st['question']['jenis'];
            $this->answer($s['token'], $st['question']['id'], $st['question']['jenis'] === 'skala' ? '2' : 'A');
        }

        $this->assertNotContains('singkat', $seen);
        $this->assertContains('skala', $seen);
        $this->assertContains('pilihan_ganda', $seen);
    }

    // ---- skip and limits

    public function test_skipping_keeps_pemula_and_records_a_skipped_event(): void
    {
        $s = $this->createStudentSession('pl12');
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->postJson('/api/placement/skip')->assertOk();

        $this->assertSame('Pemula', DB::table('users')->where('id', $s['userId'])->value('skill_level'));
        $this->assertSame('dilewati', DB::table('placement_results')->where('user_id', $s['userId'])->value('status'));
        $payload = json_decode((string) DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'penempatan_selesai')->value('payload_json'), true);
        $this->assertTrue($payload['skipped']);
    }

    public function test_at_most_three_attempts_a_day(): void
    {
        $s = $this->createStudentSession('pl13');
        for ($i = 0; $i < 2; $i++) {
            $this->walk($s['token'], [0]);
            $this->postStart($s['token'])->assertOk();
        }
        $this->walk($s['token'], [0]);
        $this->postStart($s['token'])->assertStatus(429);
    }

    private function postStart(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/placement/start');
    }

    // ---- B2: the student chooses the level

    private function choose(string $token, mixed $level): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/placement/choose', ['level' => $level]);
    }

    public function test_choosing_needs_a_signed_in_user(): void
    {
        $this->postJson('/api/placement/choose', ['level' => 1])->assertStatus(401);
    }

    public function test_the_result_lists_the_levels_the_student_may_pick(): void
    {
        $s = $this->createStudentSession('pc1');
        $res = $this->walk($s['token'], [0, 1]);

        $this->assertSame(2, $res->json('result.suggestedLevel'));
        $this->assertSame([0, 1, 2, 3], array_column($res->json('result.options'), 'level'));
        $suggested = array_values(array_filter($res->json('result.options'), fn ($o) => $o['suggested']));
        $this->assertCount(1, $suggested);
        $this->assertSame(2, $suggested[0]['level']);
        $this->assertNull($res->json('result.chosenLevel'));
    }

    public function test_the_student_may_choose_the_suggestion_a_lower_level_or_one_above(): void
    {
        foreach ([2, 1, 0, 3] as $i => $level) {
            $s = $this->createStudentSession('pc2'.$i);
            $this->walk($s['token'], [0, 1]);
            $this->choose($s['token'], $level)->assertOk();

            $this->assertSame(\App\Services\PlacementService::LEVELS[$level], DB::table('users')->where('id', $s['userId'])->value('skill_level'));
            $this->assertSame($level, (int) DB::table('placement_results')->where('user_id', $s['userId'])->value('chosen_level'));
            $this->assertSame($level, $this->state($s['token'])->json('result.chosenLevel'));
        }
    }

    public function test_a_level_more_than_one_above_the_suggestion_is_refused(): void
    {
        $s = $this->createStudentSession('pc3');
        $this->walk($s['token'], []); // suggestion 0

        $this->choose($s['token'], 2)->assertStatus(422);
        $this->choose($s['token'], 3)->assertStatus(422);
        $this->choose($s['token'], 1)->assertOk();
        $this->assertSame('Dasar', DB::table('users')->where('id', $s['userId'])->value('skill_level'));
    }

    public function test_the_cap_holds_and_bad_values_are_refused(): void
    {
        $s = $this->createStudentSession('pc4');
        $this->walk($s['token'], [0, 1, 2, 3]); // suggestion 3

        $this->choose($s['token'], 4)->assertStatus(422);
        $this->choose($s['token'], -1)->assertStatus(422);
        $this->choose($s['token'], 'dua')->assertStatus(422);
        $this->choose($s['token'], 1.5)->assertStatus(422);
        $this->choose($s['token'], null)->assertStatus(422);
        $this->assertSame('Mahir', DB::table('users')->where('id', $s['userId'])->value('skill_level'), 'a refused choice must not change the level');
    }

    public function test_choosing_is_refused_before_the_test_is_finished_and_after_a_skip(): void
    {
        $s = $this->createStudentSession('pc5');
        $this->state($s['token']);
        $this->choose($s['token'], 0)->assertStatus(409);

        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->postJson('/api/placement/skip')->assertOk();
        $this->choose($s['token'], 1)->assertStatus(409);
        $this->assertSame('Pemula', DB::table('users')->where('id', $s['userId'])->value('skill_level'));
    }

    public function test_a_choice_can_be_changed_and_each_choice_is_recorded_without_text(): void
    {
        $s = $this->createStudentSession('pc6');
        $this->walk($s['token'], [0, 1]);
        $this->choose($s['token'], 3)->assertOk();
        $this->choose($s['token'], 1)->assertOk();

        $this->assertSame('Dasar', DB::table('users')->where('id', $s['userId'])->value('skill_level'));
        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'tingkat_dipilih')->orderBy('created_at')->get();
        $this->assertCount(2, $events);
        $payload = json_decode((string) $events[1]->payload_json, true);
        $this->assertSame(['suggested_level', 'chosen_level'], array_keys($payload));
        $this->assertSame([2, 1], array_values($payload));
    }

    public function test_the_page_offers_the_choice_and_says_it_is_only_a_suggestion(): void
    {
        $js = (string) file_get_contents(public_path('js/placement.js'));

        $this->assertStringContainsString('/api/placement/choose', $js);
        $this->assertStringContainsString('hanya saran', $js);
        $this->assertStringNotContainsString('Selamat', $js);
    }
}
