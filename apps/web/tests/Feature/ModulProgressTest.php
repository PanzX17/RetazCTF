<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ModulProgressService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-stage 9: the catalog knows where a student is in the module flow and the single entry
 * /tantangan/{id}/lanjut takes them to the right screen.
 */
class ModulProgressTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';       // has a verifiable patch (Perbaiki applies)

    private const INTRO = '00-pengenalan-http';   // no Perbaiki step

    private function visit(string $token, string $path): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get($path);
    }

    private function enter(string $token, string $id): TestResponse
    {
        return $this->visit($token, '/tantangan/'.$id.'/lanjut');
    }

    private function solved(string $userId, string $challengeId): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId,
            'base_points' => 100, 'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0,
            'final_score' => 100, 'solved_at' => $now, 'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    private function passedPatch(string $userId, string $challengeId): void
    {
        DB::table('challenge_patches')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId, 'submission_type' => 'patch',
            'target_file' => 'src/dokumen.php', 'vulnerable_line' => null, 'explanation' => null, 'patch_diff' => "--- a/x\n+++ b/x\n",
            'exploit_passed' => 1, 'functional_passed' => 1, 'status' => 'passed', 'feedback' => 'ok',
            'correlation_id' => (string) Str::uuid(), 'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
    }

    private function explained(string $userId, string $challengeId): void
    {
        DB::table('module_explanations')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId, 'version' => 1,
            'explanation' => 'Satu. Dua. Tiga.', 'char_count' => 16, 'sentence_count' => 3,
            'correlation_id' => (string) Str::uuid(), 'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
        ]);
    }

    /** @return array<string, array{array<int, string>, bool, bool, bool, bool, string, string}> */
    public static function states(): array
    {
        // opened stages, solved, verifiable, passed, explained => next stage, action
        return [
            'nothing yet' => [[], false, true, false, false, 'pahami', 'mulai'],
            'only Pahami opened' => [['pahami'], false, true, false, false, 'pahami', 'lanjutkan'],
            'Briefing opened' => [['pahami', 'briefing'], false, true, false, false, 'briefing', 'lanjutkan'],
            'Lab opened, flag not found' => [['pahami', 'briefing', 'lab'], false, true, false, false, 'lab', 'lanjutkan'],
            'flag found, patch step applies' => [['pahami', 'briefing', 'lab'], true, true, false, false, 'perbaiki', 'lanjutkan'],
            'flag found, no patch step' => [['pahami', 'briefing', 'lab'], true, false, false, false, 'jelaskan', 'lanjutkan'],
            'patch passed' => [['pahami', 'briefing', 'lab', 'perbaiki'], true, true, true, false, 'jelaskan', 'lanjutkan'],
            'skipped Perbaiki and opened Jelaskan' => [['lab', 'jelaskan'], true, true, false, false, 'jelaskan', 'lanjutkan'],
            'solved before the module flow existed' => [[], true, true, false, false, 'perbaiki', 'lanjutkan'],
            'explanation saved' => [['pahami', 'briefing', 'lab', 'jelaskan'], true, false, false, true, 'jelaskan', 'tinjau'],
        ];
    }

    /**
     * @dataProvider states
     *
     * @param  array<int, string>  $opened
     */
    public function test_the_rule_picks_the_right_next_stage(array $opened, bool $solved, bool $verifiable, bool $passed, bool $explained, string $next, string $action): void
    {
        $r = ModulProgressService::resolve($opened, $solved, $verifiable, $passed, $explained);

        $this->assertSame($next, $r['next']);
        $this->assertSame($action, $r['action']);
        $this->assertSame($explained, $r['done']);
        $this->assertSame($explained ? 'Selesai' : ucfirst($next), $r['label']);
    }

    public function test_the_position_counts_only_the_stages_that_apply(): void
    {
        $withPatch = ModulProgressService::resolve(['pahami', 'briefing', 'lab'], true, true, false, false);
        $this->assertSame([4, 5], [$withPatch['position'], $withPatch['total']]);

        $noPatch = ModulProgressService::resolve(['pahami', 'briefing', 'lab'], true, false, false, false);
        $this->assertSame([4, 4], [$noPatch['position'], $noPatch['total']]);
    }

    public function test_the_entry_walks_a_student_through_the_flow(): void
    {
        $s = $this->createStudentSession('mp1');
        $id = self::IDOR;

        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/pahami");
        $this->visit($s['token'], "/tantangan/{$id}/pahami")->assertOk();
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/pahami");

        $this->visit($s['token'], "/tantangan/{$id}/briefing")->assertOk();
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/briefing");

        $this->visit($s['token'], "/tantangan/{$id}/lab")->assertOk();
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/lab");

        $this->solved($s['userId'], $id);
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/perbaiki");

        $this->passedPatch($s['userId'], $id);
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/jelaskan");

        $this->explained($s['userId'], $id);
        $this->enter($s['token'], $id)->assertRedirect("/tantangan/{$id}/jelaskan");
    }

    public function test_a_challenge_without_a_patch_step_goes_from_the_flag_to_jelaskan(): void
    {
        $s = $this->createStudentSession('mp2');
        $this->solved($s['userId'], self::INTRO);

        $this->enter($s['token'], self::INTRO)->assertRedirect('/tantangan/'.self::INTRO.'/jelaskan');
    }

    public function test_the_entry_rejects_guests_and_unknown_or_draft_challenges(): void
    {
        $s = $this->createStudentSession('mp3');
        $this->enter($s['token'], 'tidak-ada-ini')->assertStatus(404);
        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->enter($s['token'], $draft)->assertStatus(404);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.self::IDOR.'/lanjut')->assertRedirect('/?masuk=1');
    }

    public function test_the_old_address_enters_the_flow_and_the_old_page_moved(): void
    {
        $s = $this->createStudentSession('mp4');

        $this->visit($s['token'], '/tantangan/'.self::IDOR)->assertRedirect('/tantangan/'.self::IDOR.'/lanjut');
        $old = $this->visit($s['token'], '/tantangan/'.self::IDOR.'/lama')->assertOk()->getContent();
        $this->assertStringContainsString('workspace-split-container', $old);
    }

    public function test_the_catalog_shows_the_stage_and_an_entry_link_for_every_row(): void
    {
        $s = $this->createStudentSession('mp5');
        $this->visit($s['token'], '/tantangan/'.self::IDOR.'/briefing')->assertOk();
        $this->solved($s['userId'], self::INTRO);
        $this->explained($s['userId'], self::INTRO);

        $html = $this->visit($s['token'], '/tantangan')->assertOk()->getContent();

        $row = static function (string $html, string $id): string {
            preg_match('/<tr[^>]*data-testid="challenge-row-'.preg_quote($id, '/').'".*?<\/tr>/s', $html, $m);

            return (string) ($m[0] ?? '');
        };
        $idor = $row($html, self::IDOR);
        $this->assertStringContainsString('data-tahap="briefing"', $idor);
        $this->assertStringContainsString('Lanjutkan', $idor);
        $this->assertStringContainsString('href="/tantangan/'.self::IDOR.'/lanjut"', $idor);
        $this->assertStringContainsString('data-status="sedang"', $idor);

        $intro = $row($html, self::INTRO);
        $this->assertStringContainsString('data-status="selesai"', $intro);
        $this->assertStringContainsString('Selesai', $intro);
        $this->assertStringContainsString('Tinjau', $intro);

        $fresh = $row($html, '02-pencarian-pantul-xss');
        $this->assertStringContainsString('data-status="belum"', $fresh);
        $this->assertStringContainsString('Mulai', $fresh);

        // No row links straight to the old page any more, and exactly one row carries the primary action.
        $this->assertDoesNotMatchRegularExpression('#href="/tantangan/[a-z0-9-]+"#', $html);
        $this->assertSame(1, preg_match_all('/class="k-btn k-btn--utama/', (string) preg_replace('/^.*?<main/s', '<main', $html)));
    }

    public function test_the_catalog_only_shows_the_students_own_progress(): void
    {
        $a = $this->createStudentSession('mp6a');
        $b = $this->createStudentSession('mp6b');
        $this->visit($a['token'], '/tantangan/'.self::IDOR.'/lab')->assertOk();
        $this->solved($a['userId'], self::INTRO);
        $this->explained($a['userId'], self::INTRO);

        $html = $this->visit($b['token'], '/tantangan')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-status="selesai"', $html);
        $this->assertStringNotContainsString('data-status="sedang"', $html);
        // Every row is untouched for this student, whatever number of published challenges the database holds.
        $this->assertGreaterThanOrEqual(6, substr_count($html, 'data-challenge-row'));
        $this->assertSame(substr_count($html, 'data-challenge-row'), substr_count($html, 'data-status="belum"'));
    }

    public function test_the_catalog_does_not_run_more_queries_when_there_are_more_challenges(): void
    {
        $s = $this->createStudentSession('mp7');
        $this->visit($s['token'], '/tantangan')->assertOk(); // warm up

        $count = function () use ($s): int {
            $n = 0;
            DB::listen(function () use (&$n): void {
                $n++;
            });
            $this->visit($s['token'], '/tantangan')->assertOk();

            return $n;
        };
        $before = $count();

        foreach (range(1, 3) as $i) {
            $this->storeAdminChallenge($this->threeTaskPayload('uji-kat-'.$i.'-'.bin2hex(random_bytes(2))))->assertRedirect('/pintu-uji-rahasia/tantangan');
        }
        // storeAdminChallenge left the admin cookie on the client; go back to the student.
        $after = $count();

        $this->assertSame($before, $after, 'Jumlah kueri katalog tidak boleh tumbuh bersama jumlah tantangan.');
    }

    public function test_every_link_to_a_challenge_enters_the_flow(): void
    {
        $s = $this->createStudentSession('mp8');
        $this->solved($s['userId'], self::INTRO);
        foreach (['/', '/profil', '/profil?tab=progres'] as $page) {
            $res = $this->visit($s['token'], $page);
            $this->assertSame(200, $res->getStatusCode(), "{$page} tidak menjawab 200 (Location: ".(string) $res->headers->get('Location').')');
            $html = $res->getContent();
            $this->assertDoesNotMatchRegularExpression('#href="/tantangan/[a-z0-9-]+"#', $html, "{$page} masih menaut ke halaman lama.");
        }
    }
}
