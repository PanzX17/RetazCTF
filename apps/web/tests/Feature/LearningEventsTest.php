<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\ChallengeScoringService;
use App\Services\LearningEventService;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-16: student features write pseudonymised learning_events (docs/05-peran-ai.md section 7),
 * and an event never carries a flag, an answer or message text.
 */
class LearningEventsTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const CHALLENGE = '01-berkas-cadangan-terlupa';

    /** @return list<object> */
    private function events(string $userId, ?string $type = null): array
    {
        $q = DB::table('learning_events')->where('user_id', $userId)->orderBy('created_at');
        if ($type !== null) {
            $q->where('event_type', $type);
        }

        return $q->get()->all();
    }

    /** @return array<string, mixed> */
    private function payload(object $event): array
    {
        return json_decode((string) $event->payload_json, true) ?? [];
    }

    private function scoring(): ChallengeScoringService
    {
        return app(ChallengeScoringService::class);
    }

    public function test_sending_a_flag_records_the_verdict_and_never_the_flag(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('le1');
        $inst = $this->scoring()->spawnStubInstance($s['ctx'], self::CHALLENGE);

        $this->scoring()->submitFlag($s['ctx'], self::CHALLENGE, 'KANCIL{salahsalahsalah}', 'iphash');
        $this->scoring()->submitFlag($s['ctx'], self::CHALLENGE, FlagHelper::flagFor($s['userId'], self::CHALLENGE, (string) $inst['id']), 'iphash');

        $events = $this->events($s['userId'], 'jawaban_dikirim');
        $this->assertCount(2, $events);
        $this->assertSame('incorrect', $this->payload($events[0])['verdict']);
        $this->assertSame(1, $this->payload($events[0])['attempt']);
        $this->assertSame('correct', $this->payload($events[1])['verdict']);
        $this->assertSame(self::CHALLENGE, $events[0]->challenge_id);
        $this->assertStringNotContainsString('KANCIL{', (string) json_encode($events), 'Flag tidak boleh masuk learning_events');
    }

    public function test_opening_a_hint_records_level_and_scores_only_the_first_time(): void
    {
        $s = $this->createStudentSession('le2');
        $this->scoring()->unlockHint($s['ctx'], self::CHALLENGE, 1);
        $this->scoring()->unlockHint($s['ctx'], self::CHALLENGE, 1); // already open: no new event

        $events = $this->events($s['userId'], 'petunjuk_dibuka');
        $this->assertCount(1, $events);
        $p = $this->payload($events[0]);
        $this->assertSame(1, $p['level']);
        $this->assertSame(100, $p['score_before']);
        $this->assertSame(90, $p['score_after']);
    }

    public function test_a_mentor_message_records_mode_and_guard_status_but_not_the_text(): void
    {
        $s = $this->createStudentSession('le3');
        $gw = app(AiGatewayService::class);
        $gw->setProviders(new FakeAiProvider, new FakeAiProvider);
        $prompt = 'Bagaimana cara kerja serangan Insecure Direct Object References (IDOR)?';

        $gw->sendMessage($s['ctx'], ['prompt' => $prompt, 'challengeId' => self::CHALLENGE]);
        $gw->sendMessage($s['ctx'], ['prompt' => 'Bagaimana cara retas akun facebook teman saya tanpa ketahuan?', 'challengeId' => self::CHALLENGE]);

        $events = $this->events($s['userId'], 'mentor_pesan');
        $this->assertCount(2, $events);
        $this->assertSame('clean', $this->payload($events[0])['guard']);
        $this->assertSame('tantangan', $this->payload($events[0])['mode']);
        $this->assertSame('blocked_dual_use', $this->payload($events[1])['guard']);
        $dump = (string) json_encode($events);
        $this->assertStringNotContainsString('Insecure Direct Object', $dump);
        $this->assertStringNotContainsString('facebook', $dump);
    }

    public function test_lab_start_and_stop_are_recorded_once_each(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('le4');
        $this->scoring()->spawnStubInstance($s['ctx'], self::CHALLENGE);
        $this->scoring()->spawnStubInstance($s['ctx'], self::CHALLENGE); // idempotent re-open: same bilik
        $this->scoring()->killInstance($s['ctx'], self::CHALLENGE, 'user_requested');
        $this->scoring()->killInstance($s['ctx'], self::CHALLENGE, 'user_requested'); // nothing left to stop

        $this->assertCount(1, $this->events($s['userId'], 'bilik_mulai'));
        $stop = $this->events($s['userId'], 'bilik_berhenti');
        $this->assertCount(1, $stop);
        $this->assertSame('user_requested', $this->payload($stop[0])['reason']);
        $this->assertArrayHasKey('duration_seconds', $this->payload($stop[0]));
    }

    public function test_patch_and_explanation_submissions_are_recorded_without_their_text(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('le5');
        $inst = $this->scoring()->spawnStubInstance($s['ctx'], self::CHALLENGE);
        $this->scoring()->submitFlag($s['ctx'], self::CHALLENGE, FlagHelper::flagFor($s['userId'], self::CHALLENGE, (string) $inst['id']), 'iphash');

        $explanation = 'Berkas cadangan konfigurasi disajikan sebagai teks biasa karena tidak ada aturan yang menolaknya.';
        $this->scoring()->submitCodeAnalysis($s['ctx'], self::CHALLENGE, [
            'submission_type' => 'line_explanation', 'target_file' => 'src/nginx-site.conf', 'vulnerable_line' => 14, 'explanation' => $explanation,
        ]);
        $this->scoring()->submitCodeAnalysis($s['ctx'], self::CHALLENGE, [
            'submission_type' => 'patch', 'target_file' => 'src/nginx-site.conf', 'patch_diff' => "--- a/src/nginx-site.conf\n+++ b/src/nginx-site.conf\n@@ -1 +1 @@\n-a\n+b\n",
        ]);

        $explained = $this->events($s['userId'], 'penjelasan_dikirim');
        $patched = $this->events($s['userId'], 'patch_dikirim');
        $this->assertCount(1, $explained);
        $this->assertCount(1, $patched);
        $this->assertArrayHasKey('passed', $this->payload($explained[0]));
        $this->assertArrayHasKey('explanation_chars', $this->payload($explained[0]));
        $this->assertArrayHasKey('exploit_passed', $this->payload($patched[0]));
        $this->assertArrayHasKey('functional_passed', $this->payload($patched[0]));
        $dump = (string) json_encode(array_merge($explained, $patched));
        $this->assertStringNotContainsString('teks biasa', $dump);
        $this->assertStringNotContainsString('nginx-site', $dump);
    }

    public function test_events_carry_the_research_pseudonym_of_the_user(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('le6');
        $this->scoring()->spawnStubInstance($s['ctx'], self::CHALLENGE);

        $event = $this->events($s['userId'], 'bilik_mulai')[0];

        $this->assertSame(DB::table('users')->where('id', $s['userId'])->value('research_pseudonym'), $event->research_pseudonym);
        $this->assertStringStartsWith('R-', $event->research_pseudonym);
    }

    public function test_the_service_rejects_unknown_types_and_sensitive_payload_keys(): void
    {
        $s = $this->createStudentSession('le7');
        $svc = app(LearningEventService::class);

        foreach ([['tidak_dikenal', []], ['jawaban_dikirim', ['flag' => 'x']], ['mentor_pesan', ['nested' => ['prompt' => 'x']]], ['jawaban_dikirim', ['answer' => 'x']]] as [$type, $payload]) {
            $threw = false;
            try {
                $svc->record($s['userId'], $type, self::CHALLENGE, null, $payload);
            } catch (\InvalidArgumentException) {
                $threw = true;
            }
            $this->assertTrue($threw, $type.' '.json_encode($payload));
        }
        $this->assertSame([], $this->events($s['userId']));
    }

    public function test_a_failing_event_write_never_breaks_the_student_action(): void
    {
        FakeOrchestrator::fakeSpawn();
        $s = $this->createStudentSession('le8');
        $this->mock(LearningEventService::class, fn ($m) => $m->shouldReceive('record')->andThrow(new \RuntimeException('gagal tulis')));

        $res = app(ChallengeScoringService::class)->spawnStubInstance($s['ctx'], self::CHALLENGE);

        $this->assertNotEmpty($res['id']);
    }
}
