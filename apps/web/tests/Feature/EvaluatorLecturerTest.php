<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * P5 sub-stage 5.1, lecturer side: the AI suggestions of one's own class, the lecturer's decision (the only
 * score that counts), and the agreement between the two (weighted kappa). AI proposes, the human decides.
 */
class EvaluatorLecturerTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';

    /** @return array{s: array<string, mixed>, evaluationId: string, explanationId: string} */
    private function studentWithSuggestion(string $prefix, array $ai = [2, 1, 2], string $text = 'Penjelasan mahasiswa tentang celah IDOR yang cukup panjang untuk dibaca dosen.'): array
    {
        $s = $this->createStudentSession($prefix);
        $explanationId = (string) Str::uuid();
        $evaluationId = (string) Str::uuid();
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('module_explanations')->insert([
            'id' => $explanationId, 'user_id' => $s['userId'], 'challenge_id' => self::IDOR, 'version' => 1, 'explanation' => $text,
            'char_count' => mb_strlen($text), 'sentence_count' => 3, 'correlation_id' => (string) Str::uuid(), 'created_at' => $now,
        ]);
        DB::table('explanation_evaluations')->insert([
            'id' => $evaluationId, 'explanation_id' => $explanationId, 'ai_konsep' => $ai[0], 'ai_dampak' => $ai[1], 'ai_mitigasi' => $ai[2],
            'ai_feedback' => 'Umpan balik singkat.', 'provider' => 'fake', 'prompt_version' => 'evaluator-v1',
            'correlation_id' => (string) Str::uuid(), 'created_at' => $now,
        ]);

        return ['s' => $s, 'evaluationId' => $evaluationId, 'explanationId' => $explanationId];
    }

    private function as(string $token): static
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token);
    }

    public function test_the_lecturer_sees_the_text_and_the_ai_suggestion_of_their_own_class(): void
    {
        $x = $this->studentWithSuggestion('el1');

        $res = $this->as($x['s']['lecturerToken'])->getJson('/api/classes/'.$x['s']['classId'].'/penjelasan')->assertOk();

        $row = $res->json('items.0');
        $this->assertSame($x['evaluationId'], $row['evaluationId']);
        $this->assertStringContainsString('Penjelasan mahasiswa tentang celah IDOR', $row['explanation']);
        $this->assertSame(['konsep' => 2, 'dampak' => 1, 'mitigasi' => 2], $row['ai']);
        $this->assertSame('Umpan balik singkat.', $row['aiFeedback']);
        $this->assertNull($row['lecturer']);
    }

    public function test_reading_the_explanations_is_logged_as_access_to_personal_data(): void
    {
        $x = $this->studentWithSuggestion('el2');

        $this->as($x['s']['lecturerToken'])->getJson('/api/classes/'.$x['s']['classId'].'/penjelasan')->assertOk();

        $event = DB::table('security_events')->where('user_id', $x['s']['lecturerId'])->where('event_type', 'lecturer_read_explanations')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('Penjelasan mahasiswa', (string) $event->metadata_sanitized);
    }

    public function test_another_lecturer_and_students_cannot_read_or_decide(): void
    {
        $x = $this->studentWithSuggestion('el3');
        $other = $this->createStudentSession('el3b');
        $body = ['konsep' => 1, 'dampak' => 1, 'mitigasi' => 1];

        $this->as($other['lecturerToken'])->getJson('/api/classes/'.$x['s']['classId'].'/penjelasan')->assertStatus(403)->assertJson(['code' => 'FORBIDDEN_CLASS_ACCESS']);
        $this->as($other['lecturerToken'])->postJson('/api/penjelasan/'.$x['evaluationId'].'/keputusan', $body)->assertStatus(403);
        $this->as($x['s']['token'])->getJson('/api/classes/'.$x['s']['classId'].'/penjelasan')->assertStatus(403);
        $this->as($x['s']['token'])->postJson('/api/penjelasan/'.$x['evaluationId'].'/keputusan', $body)->assertStatus(403);

        $this->assertNull(DB::table('explanation_evaluations')->where('id', $x['evaluationId'])->value('lecturer_decided_at'));
    }

    public function test_the_lecturer_decision_is_stored_and_changeable_and_never_touches_the_ai_columns(): void
    {
        $x = $this->studentWithSuggestion('el4');
        $url = '/api/penjelasan/'.$x['evaluationId'].'/keputusan';

        $this->as($x['s']['lecturerToken'])->postJson($url, ['konsep' => 1, 'dampak' => 0, 'mitigasi' => 2])->assertOk()->assertJson(['ok' => true]);
        $row = DB::table('explanation_evaluations')->where('id', $x['evaluationId'])->first();
        $this->assertSame([1, 0, 2], [(int) $row->lecturer_konsep, (int) $row->lecturer_dampak, (int) $row->lecturer_mitigasi]);
        $this->assertSame($x['s']['lecturerId'], $row->lecturer_id);
        $this->assertNotNull($row->lecturer_decided_at);
        $this->assertSame([2, 1, 2], [(int) $row->ai_konsep, (int) $row->ai_dampak, (int) $row->ai_mitigasi]);

        $this->as($x['s']['lecturerToken'])->postJson($url, ['konsep' => 2, 'dampak' => 2, 'mitigasi' => 2])->assertOk();
        $this->assertSame(2, (int) DB::table('explanation_evaluations')->where('id', $x['evaluationId'])->value('lecturer_konsep'));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badDecisions(): array
    {
        return [
            'above the scale' => [['konsep' => 3, 'dampak' => 1, 'mitigasi' => 1]],
            'negative' => [['konsep' => -1, 'dampak' => 1, 'mitigasi' => 1]],
            'missing item' => [['konsep' => 1, 'dampak' => 1]],
            'text' => [['konsep' => 'dua', 'dampak' => 1, 'mitigasi' => 1]],
            'fractional' => [['konsep' => 1.5, 'dampak' => 1, 'mitigasi' => 1]],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('badDecisions')]
    public function test_a_bad_decision_is_refused(array $body): void
    {
        $x = $this->studentWithSuggestion('el5');

        $this->as($x['s']['lecturerToken'])->postJson('/api/penjelasan/'.$x['evaluationId'].'/keputusan', $body)->assertStatus(422);

        $this->assertNull(DB::table('explanation_evaluations')->where('id', $x['evaluationId'])->value('lecturer_decided_at'));
    }

    public function test_an_unknown_evaluation_is_404(): void
    {
        $x = $this->studentWithSuggestion('el6');

        $this->as($x['s']['lecturerToken'])->postJson('/api/penjelasan/'.Str::uuid().'/keputusan', ['konsep' => 1, 'dampak' => 1, 'mitigasi' => 1])->assertStatus(404);
    }

    public function test_kappa_compares_only_decided_pairs_and_warns_when_there_are_few(): void
    {
        // AI and lecturer scores of 4 students, each as [konsep, dampak, mitigasi].
        $pairs = [[[2, 2, 2], [2, 2, 2]], [[1, 1, 1], [1, 1, 1]], [[0, 1, 2], [1, 1, 2]], [[2, 0, 0], [2, 0, 1]]];
        $classId = null;
        $lecturer = null;
        foreach ($pairs as $i => [$ai, $human]) {
            $x = $this->studentWithSuggestion('el7'.$i, $ai);
            if ($classId === null) {
                $classId = $x['s']['classId'];
                $lecturer = $x['s']['lecturerToken'];
                $firstStudent = $x['s'];
            } else {
                // Put every student in the first lecturer's class.
                DB::table('class_memberships')->where('user_id', $x['s']['userId'])->update(['class_id' => $classId]);
            }
            DB::table('explanation_evaluations')->where('id', $x['evaluationId'])->update([
                'lecturer_konsep' => $human[0], 'lecturer_dampak' => $human[1], 'lecturer_mitigasi' => $human[2],
                'lecturer_id' => $firstStudent['lecturerId'], 'lecturer_decided_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
            ]);
        }
        // One more suggestion without a decision: it must not count.
        $open = $this->studentWithSuggestion('el7z', [0, 0, 0]);
        DB::table('class_memberships')->where('user_id', $open['s']['userId'])->update(['class_id' => $classId]);

        $res = $this->as($lecturer)->getJson('/api/classes/'.$classId.'/penjelasan/kappa')->assertOk();

        $this->assertSame(4, $res->json('pairs'));
        $this->assertTrue((bool) $res->json('tooFewForConclusion'));
        // Reference values from a separate implementation: 10 of 12 item scores are equal.
        $this->assertEqualsWithDelta(10 / 12, (float) $res->json('exactAgreement'), 1e-9);
        $this->assertEqualsWithDelta(0.75, (float) $res->json('kappa.konsep'), 1e-9);
        $this->assertEqualsWithDelta(1.0, (float) $res->json('kappa.dampak'), 1e-9);
        $this->assertEqualsWithDelta(0.75, (float) $res->json('kappa.mitigasi'), 1e-9);
        $this->assertEqualsWithDelta(0.8421052631578947, (float) $res->json('kappa.overall'), 1e-9);
        $this->assertStringContainsString('belum cukup', mb_strtolower((string) $res->json('note')));
    }

    public function test_kappa_is_null_and_the_page_still_answers_without_decisions(): void
    {
        $x = $this->studentWithSuggestion('el8');

        $res = $this->as($x['s']['lecturerToken'])->getJson('/api/classes/'.$x['s']['classId'].'/penjelasan/kappa')->assertOk();

        $this->assertSame(0, $res->json('pairs'));
        $this->assertNull($res->json('kappa.overall'));
    }
}
