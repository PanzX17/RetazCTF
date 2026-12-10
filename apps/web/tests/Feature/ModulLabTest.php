<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssertsModulScreen;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-stage 6a: the Lab screen, zones Misi and Bilik. The Bantuan zone (hints and Pemandu) is 6b.
 */
class ModulLabTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const BUNDLED = '00-pengenalan-http';

    private function page(string $token, string $id): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan/'.$id.'/lab');
    }

    private function contentChallenge(): string
    {
        $id = 'uji-lab-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($id))->assertRedirect('/pintu-uji-rahasia/tantangan');

        return $id;
    }

    public function test_without_a_bilik_the_primary_action_starts_it(): void
    {
        $s = $this->createStudentSession('lb1');
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString('data-zona="misi"', $html);
        $this->assertStringContainsString('data-zona="bilik"', $html);
        $this->assertStringContainsString('data-aksi="spawn"', $html);
        $this->assertStringContainsString('Jalankan bilik', $html);
        $this->assertStringContainsString('belum ada bilik aktif', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_with_a_running_bilik_the_primary_action_sends_the_flag_and_nothing_leaks(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('lb2');
        $inst = app(ChallengeScoringService::class)->spawnInstance($s['ctx'], self::BUNDLED);
        $flag = FlagHelper::flagFor($s['userId'], self::BUNDLED, (string) $inst['id']);

        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString('data-aksi="flag"', $html);
        $this->assertStringContainsString('Kirim flag', $html);
        $this->assertStringContainsString('berjalan, sisa', $html);
        $this->assertMatchesRegularExpression('/data-sisa-detik="\d+"/', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);

        $storedHash = (string) DB::table('lab_instances')->where('user_id', $s['userId'])->value('flag_hash');
        foreach ([$flag, hash('sha256', $flag), $storedHash, 'KANCIL{'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertModulScreenRules($html);
    }

    public function test_once_the_flag_is_solved_the_primary_action_moves_on(): void
    {
        $s = $this->createStudentSession('lb3');
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'challenge_id' => self::BUNDLED,
            'base_points' => 50, 'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0,
            'final_score' => 50, 'solved_at' => $now, 'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);

        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString('data-aksi="lanjut"', $html);
        // 00 has no verifiable patch, so Perbaiki is skipped for it.
        $this->assertStringContainsString('Lanjut ke Jelaskan', $html);
        $this->assertStringNotContainsString('Lanjut ke Perbaiki', $html);
        $this->assertStringNotContainsString('data-aksi="flag"', $html);
        $this->assertModulScreenRules($html);

        // A challenge whose patch the sandbox can verify goes on to Perbaiki.
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'challenge_id' => '03-dokumen-idor',
            'base_points' => 100, 'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0,
            'final_score' => 100, 'solved_at' => $now, 'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
        $html = $this->page($s['token'], '03-dokumen-idor')->assertOk()->getContent();
        $this->assertStringContainsString('Lanjut ke Perbaiki', $html);
        $this->assertStringContainsString('data-lanjut-label="Lanjut ke Perbaiki"', $html);
    }

    public function test_a_content_challenge_has_no_bilik_zone_and_shows_only_the_open_task(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('lb4');
        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertStringNotContainsString('data-zona="bilik"', $html);
        $this->assertStringContainsString('Tugas 1 dari 3', $html);
        $this->assertStringContainsString('Pertanyaan tugas pertama?', $html);
        $this->assertStringContainsString('data-aksi="jawab"', $html);
        $this->assertStringContainsString('Kirim jawaban', $html);

        foreach (['Pertanyaan tugas kedua?', 'Pertanyaan tugas ketiga?', 'alpha', 'bravo', 'charlie', hash('sha256', 'alpha'), 'petunjuk satu', 'petunjuk dua'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertModulScreenRules($html);
    }

    public function test_the_next_task_opens_after_a_correct_answer_and_the_end_moves_on(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('lb5');
        $answer = fn (int $n, string $text) => $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson("/api/challenges/{$id}/tasks/{$id}-t{$n}/answer", ['answer' => $text])->assertOk();

        $this->page($s['token'], $id)->assertOk();
        $answer(1, 'alpha');
        $html = $this->page($s['token'], $id)->assertOk()->getContent();
        $this->assertStringContainsString('Tugas 2 dari 3', $html);
        $this->assertStringContainsString('Pertanyaan tugas kedua?', $html);
        $this->assertStringNotContainsString('Pertanyaan tugas pertama?', $html);

        $answer(2, 'bravo');
        $answer(3, 'charlie');
        $html = $this->page($s['token'], $id)->assertOk()->getContent();
        $this->assertStringContainsString('data-aksi="lanjut"', $html);
        $this->assertStringContainsString('Lanjut ke Jelaskan', $html);
        $this->assertStringNotContainsString('data-aksi="jawab"', $html);
    }

    public function test_guests_are_redirected_and_unknown_or_draft_challenges_are_404(): void
    {
        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $s = $this->createStudentSession('lb6');

        $this->page($s['token'], 'tidak-ada-ini')->assertStatus(404);
        $this->page($s['token'], $draft)->assertStatus(404);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.self::BUNDLED.'/lab')->assertRedirect('/?masuk=1');
    }

    public function test_every_visit_records_one_module_event_for_lab(): void
    {
        $s = $this->createStudentSession('lb7');
        $this->page($s['token'], self::BUNDLED)->assertOk();

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'modul_dibuka')->get();
        $this->assertCount(1, $events);
        $this->assertSame(['tahap' => 'lab'], json_decode((string) $events[0]->payload_json, true));
    }

    public function test_the_screen_uses_local_assets_and_none_of_the_old_decorative_components(): void
    {
        $s = $this->createStudentSession('lb8');
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString('/css/lab.css', $html);
        $this->assertStringContainsString('/js/lab.js', $html);
        $this->assertFileExists(public_path('css/lab.css'));
        $this->assertFileExists(public_path('js/lab.js'));
        // The shared layout still loads those stylesheets for other pages; the Lab screen itself must not use them.
        preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $m);
        foreach (['thought-line', 'lattice-loader', 'prompt-bar', 'confirm('] as $old) {
            $this->assertStringNotContainsString($old, $m[1]);
        }
        $this->assertStringNotContainsString('innerHTML', (string) file_get_contents(public_path('js/lab.js')));
        $this->assertStringNotContainsString('confirm(', (string) file_get_contents(public_path('js/lab.js')));
    }
}
