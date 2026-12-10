<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssertsModulScreen;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-stage 5: the Briefing screen (story and mission, the task table, the scoring and help rules).
 */
class ModulBriefingTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private string $challengeId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->challengeId = 'uji-briefing-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($this->challengeId))->assertRedirect('/pintu-uji-rahasia/tantangan');
    }

    private function page(string $token, string $step = 'briefing', ?string $id = null): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)
            ->get('/tantangan/'.($id ?? $this->challengeId).'/'.$step);
    }

    public function test_the_task_table_lists_number_type_and_points_of_every_task(): void
    {
        $s = $this->createStudentSession('br1');
        $html = $this->page($s['token'])->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/data-tugas="\d+"/', $html));
        foreach (['30 poin', '40 poin'] as $points) {
            $this->assertStringContainsString($points, $html);
        }
        $this->assertSame(3, substr_count($html, 'Jawaban teks'));
        $this->assertStringContainsString('Tingkat Dasar', $html);
        $this->assertStringContainsString('Sebuah portal akademik diduga rentan', $html);
        $this->assertStringContainsString('tidak memakai bilik', $html);
    }

    public function test_the_screen_keeps_the_module_screen_rules_and_marks_briefing_current(): void
    {
        $s = $this->createStudentSession('br2');
        $html = $this->page($s['token'])->assertOk()->getContent();

        $this->assertModulScreenRules($html);
        $this->assertSame(1, preg_match_all('/aria-current="step"/', $html));
        $this->assertMatchesRegularExpression('/aria-current="step"[^>]*>\s*(?:<[^>]+>\s*)*Briefing/s', $html);
        $this->assertStringContainsString('/css/modul.css', $html);
    }

    public function test_the_page_never_shows_task_questions_answers_hint_text_or_hashes(): void
    {
        $s = $this->createStudentSession('br3');
        $html = $this->page($s['token'])->assertOk()->getContent();

        foreach ([
            'Pertanyaan tugas pertama?', 'Pertanyaan tugas kedua?', 'Pertanyaan tugas ketiga?',
            'alpha', 'bravo', 'charlie', 'petunjuk satu', 'petunjuk dua', 'petunjuk tiga',
            hash('sha256', 'alpha'), 'expected_answer',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_hint_costs_come_from_the_stored_hints(): void
    {
        $s = $this->createStudentSession('br4');
        $html = $this->page($s['token'])->assertOk()->getContent();
        foreach (['10%', '25%', '40%'] as $cost) {
            $this->assertStringContainsString($cost, $html);
        }

        // Change the stored costs: the page must follow the data, not a fixed text.
        DB::table('hints')->where('challenge_id', $this->challengeId)->where('hint_level', 1)->update(['deduction_percent' => 5]);
        DB::table('hints')->where('challenge_id', $this->challengeId)->where('hint_level', 2)->update(['deduction_percent' => 15]);
        DB::table('hints')->where('challenge_id', $this->challengeId)->where('hint_level', 3)->update(['deduction_percent' => 30]);

        $html = $this->page($s['token'])->assertOk()->getContent();
        foreach (['5%', '15%', '30%'] as $cost) {
            $this->assertStringContainsString($cost, $html);
        }
        $this->assertStringNotContainsString('25%', $html);
    }

    public function test_a_bundled_challenge_shows_one_implicit_flag_task_and_the_bilik(): void
    {
        $s = $this->createStudentSession('br5');
        $html = $this->page($s['token'], 'briefing', '00-pengenalan-http')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/data-tugas="\d+"/', $html));
        $this->assertStringContainsString('Flag dari bilik', $html);
        $this->assertStringContainsString('60 menit', $html);
        $this->assertStringContainsString('Buka Lab', $html);
        $this->assertStringNotContainsString('tidak memakai bilik', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_the_primary_action_for_a_challenge_without_bilik_starts_the_tasks(): void
    {
        $s = $this->createStudentSession('br6');
        $html = $this->page($s['token'])->assertOk()->getContent();

        $this->assertStringContainsString('Mulai tugas', $html);
        $this->assertStringContainsString('href="/tantangan/'.$this->challengeId.'/lab"', $html);
    }

    public function test_pahami_now_leads_to_briefing(): void
    {
        $s = $this->createStudentSession('br7');
        $html = $this->page($s['token'], 'pahami')->assertOk()->getContent();

        $this->assertStringContainsString('href="/tantangan/'.$this->challengeId.'/briefing"', $html);
    }

    public function test_guests_are_redirected_and_unknown_or_draft_challenges_are_404(): void
    {
        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $s = $this->createStudentSession('br8');

        $this->page($s['token'], 'briefing', 'tidak-ada-ini')->assertStatus(404);
        $this->page($s['token'], 'briefing', $draft)->assertStatus(404);

        // The test client keeps cookies; a guest has none.
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.$this->challengeId.'/briefing')->assertRedirect('/?masuk=1');
    }

    public function test_every_visit_records_one_module_event_for_briefing(): void
    {
        $s = $this->createStudentSession('br9');
        $this->page($s['token'])->assertOk();
        $this->page($s['token'])->assertOk();

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'modul_dibuka')->get();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertSame(['tahap' => 'briefing'], json_decode((string) $event->payload_json, true));
            $this->assertSame($this->challengeId, $event->challenge_id);
        }
    }
}
