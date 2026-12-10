<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use App\Services\CryptoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\Support\FakeAiProvider;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * P5 sub-stage 5.3: the Asisten dosen (role 4). It sees pseudonymised class aggregates only, every reference in its
 * reply is checked against that data, and nothing reaches a student until the lecturer approves the draft.
 */
class ClassAssistantTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';

    private function pseudonym(string $userId): string
    {
        return (string) DB::table('users')->where('id', $userId)->value('research_pseudonym')
            ?: app(CryptoService::class)->deriveResearchPseudonym($userId);
    }

    private function reply(string $pseudonym, array $override = []): string
    {
        return (string) json_encode($override + [
            'ringkasan' => 'Sebagian besar mahasiswa masih tertahan pada pemeriksaan kepemilikan objek.',
            'tertinggal' => [['pseudonim' => $pseudonym, 'alasan' => 'Beberapa jawaban salah berturut-turut.']],
            'tersulit' => [['tantangan' => self::IDOR, 'alasan' => 'Banyak jawaban salah.']],
            'kesalahpahaman' => ['Mengira nomor dokumen yang sulit ditebak sudah cukup.'],
            'umpan_balik' => [['pseudonim' => $pseudonym, 'draf' => 'Kerja Anda sudah mengarah benar. Coba periksa siapa pemilik objek.']],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function useProvider(FakeAiProvider $p): void
    {
        $gw = app(AiGatewayService::class);
        $gw->setProviders($p, new FakeAiProvider('{}', name: 'fake-fallback'));
        $this->app->instance(AiGatewayService::class, $gw);
    }

    private function wrongAnswers(string $userId, int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            DB::table('learning_events')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $userId, 'research_pseudonym' => $this->pseudonym($userId),
                'event_type' => 'jawaban_dikirim', 'challenge_id' => self::IDOR,
                'payload_json' => json_encode(['verdict' => 'incorrect', 'attempt' => $i]),
                'correlation_id' => (string) Str::uuid(), 'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v'),
            ]);
        }
    }

    private function api(string $method, string $token, string $url, array $body = []): TestResponse
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->json($method, $url, $body);
    }

    public function test_the_prompt_has_pseudonyms_and_numbers_but_no_name_email_flag_or_answer(): void
    {
        $s = $this->createStudentSession('ca1');
        $this->wrongAnswers($s['userId'], 3);
        $p = new FakeAiProvider($this->reply($this->pseudonym($s['userId'])));
        $this->useProvider($p);

        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()->assertJsonPath('ok', true);

        $this->assertCount(1, $p->payloads);
        $prompt = json_encode($p->payloads[0], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($this->pseudonym($s['userId']), $prompt);
        $this->assertStringNotContainsString('Mahasiswa Uji', $prompt);
        $this->assertStringNotContainsString('@mhs.kampus.ac.id', $prompt);
        $this->assertStringNotContainsString($s['userId'], $prompt);
        $this->assertDoesNotMatchRegularExpression('/KANCIL\{/', $prompt);
        foreach (DB::table('tasks')->whereNotNull('expected_answer_hash')->limit(20)->pluck('expected_answer_hash') as $hash) {
            $this->assertStringNotContainsString((string) $hash, $prompt);
        }
    }

    public function test_summary_is_stored_with_drafts_the_student_cannot_see_and_events_are_logged(): void
    {
        $s = $this->createStudentSession('ca2');
        $this->wrongAnswers($s['userId'], 4);
        $this->useProvider(new FakeAiProvider($this->reply($this->pseudonym($s['userId']))));

        $r = $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk();
        $r->assertJsonPath('summary.drafts.0.status', 'draf');
        $r->assertJsonPath('summary.tertinggal.0.student', 'Mahasiswa Uji');
        $r->assertJsonPath('rule.students.0.reasons.0', fn ($v) => is_string($v));

        $this->assertSame(1, DB::table('feedback_drafts')->where('class_id', $s['classId'])->where('status', 'draf')->count());
        $this->assertSame(1, DB::table('learning_events')->where('user_id', $s['lecturerId'])->where('event_type', 'ringkasan_kelas_dibuat')->count());
        $q = DB::table('ai_queries')->where('role', 'asisten_dosen')->where('user_id', $s['lecturerId'])->first();
        $this->assertSame('clean', $q->guard_result);

        // Students are refused on every new endpoint.
        $this->api('GET', $s['token'], '/api/classes/'.$s['classId'].'/ringkasan')->assertStatus(403);
        $this->api('POST', $s['token'], '/api/classes/'.$s['classId'].'/ringkasan')->assertStatus(403);
    }

    public function test_another_lecturer_cannot_read_generate_or_decide(): void
    {
        $s = $this->createStudentSession('ca3');
        $other = $this->createStudentSession('ca3b');
        $this->wrongAnswers($s['userId'], 3);
        $this->useProvider(new FakeAiProvider($this->reply($this->pseudonym($s['userId']))));
        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk();
        $draftId = (string) DB::table('feedback_drafts')->where('class_id', $s['classId'])->value('id');

        $this->api('GET', $other['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertStatus(403);
        $this->api('POST', $other['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertStatus(403);
        $this->api('POST', $other['lecturerToken'], '/api/umpan-balik/'.$draftId.'/keputusan', ['keputusan' => 'setuju'])->assertStatus(403);
        $this->assertSame('draf', DB::table('feedback_drafts')->where('id', $draftId)->value('status'));
    }

    public function test_the_lecturer_decides_a_draft_once(): void
    {
        $s = $this->createStudentSession('ca4');
        $this->wrongAnswers($s['userId'], 3);
        $this->useProvider(new FakeAiProvider($this->reply($this->pseudonym($s['userId']))));
        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk();
        $draftId = (string) DB::table('feedback_drafts')->where('class_id', $s['classId'])->value('id');
        $url = '/api/umpan-balik/'.$draftId.'/keputusan';

        $this->api('POST', $s['lecturerToken'], $url, ['keputusan' => 'bebas'])->assertStatus(422);
        $this->api('POST', $s['lecturerToken'], $url, ['keputusan' => 'setuju'])->assertOk();
        $this->assertSame('disetujui', DB::table('feedback_drafts')->where('id', $draftId)->value('status'));
        $this->api('POST', $s['lecturerToken'], $url, ['keputusan' => 'tolak'])->assertStatus(409);
        $this->assertSame('disetujui', DB::table('feedback_drafts')->where('id', $draftId)->value('status'));
        $this->assertSame(1, DB::table('learning_events')->where('user_id', $s['lecturerId'])->where('event_type', 'umpan_balik_disetujui')->count());
    }

    public function test_unknown_pseudonyms_and_challenges_in_the_reply_are_dropped(): void
    {
        $s = $this->createStudentSession('ca5');
        $this->wrongAnswers($s['userId'], 3);
        $mine = $this->pseudonym($s['userId']);
        $this->useProvider(new FakeAiProvider($this->reply($mine, [
            'tertinggal' => [['pseudonim' => 'R-bukan-anggota', 'alasan' => 'x'], ['pseudonim' => $mine, 'alasan' => 'Perlu bantuan.']],
            'tersulit' => [['tantangan' => '99-tidak-ada', 'alasan' => 'x']],
            'umpan_balik' => [['pseudonim' => 'R-bukan-anggota', 'draf' => 'x']],
        ])));

        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()
            ->assertJsonCount(1, 'summary.tertinggal')->assertJsonCount(0, 'summary.tersulit')->assertJsonCount(0, 'summary.drafts');
        $this->assertSame(0, DB::table('feedback_drafts')->where('class_id', $s['classId'])->count());
    }

    public function test_invalid_output_and_a_leaked_flag_are_rejected_and_nothing_is_stored(): void
    {
        $s = $this->createStudentSession('ca6');
        $this->wrongAnswers($s['userId'], 3);

        $this->useProvider(new FakeAiProvider('bukan json'));
        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()->assertJsonPath('ok', false)->assertJsonPath('reason', 'invalid_output');

        $this->useProvider(new FakeAiProvider($this->reply($this->pseudonym($s['userId']), ['ringkasan' => 'Flag contohnya KANCIL{abcdef1234567890abcdef}.'])));
        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()->assertJsonPath('reason', 'intercepted');

        $this->assertSame(0, DB::table('class_ai_summaries')->where('class_id', $s['classId'])->count());
        $this->assertSame(['invalid_output', 'intercepted'], DB::table('ai_queries')->where('role', 'asisten_dosen')->where('user_id', $s['lecturerId'])->orderBy('created_at')->pluck('guard_result')->all());
    }

    public function test_the_emergency_switch_and_the_daily_limit_stop_the_call(): void
    {
        $s = $this->createStudentSession('ca7');
        $this->wrongAnswers($s['userId'], 3);
        $p = new FakeAiProvider($this->reply($this->pseudonym($s['userId'])));
        $this->useProvider($p);

        app(AiGatewayService::class)->setCircuitBreaker(true);
        $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()->assertJsonPath('reason', 'circuit_breaker_active');
        $this->assertCount(0, $p->payloads);
        app(AiGatewayService::class)->setCircuitBreaker(false);

        putenv('ASISTEN_DAILY_MAX=1');
        try {
            $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertOk()->assertJsonPath('ok', true);
            $this->api('POST', $s['lecturerToken'], '/api/classes/'.$s['classId'].'/ringkasan')->assertStatus(429);
        } finally {
            putenv('ASISTEN_DAILY_MAX');
        }
    }

    public function test_the_page_is_for_the_owner_only_and_uses_safe_rendering(): void
    {
        $s = $this->createStudentSession('ca8');
        $other = $this->createStudentSession('ca8b');
        $url = '/dosen/kelas/'.$s['classId'].'/ringkasan';
        $get = function (string $token) use ($url) {
            $this->defaultCookies = [];
            $this->unencryptedCookies = [];

            return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get($url);
        };

        $html = $get($s['lecturerToken'])->assertOk()->getContent();
        $this->assertStringContainsString('/js/dosen-ringkasan.js', $html);
        $this->assertStringContainsString('hanya usulan', $html);
        $this->assertStringNotContainsString('innerHTML', (string) file_get_contents(public_path('js/dosen-ringkasan.js')));
        $get($other['lecturerToken'])->assertStatus(403);
        $get($s['token'])->assertRedirect('/');
    }
}
