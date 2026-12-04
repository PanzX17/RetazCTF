<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Services\QuizReviewPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\TestCase;

class QuizReviewTest extends TestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use RefreshDatabase;

    private const OWNER = 'admin.tinjau@kampus.ac.id';

    private const ADMIN = '/pintu-uji-rahasia';

    /** @var array<string, mixed> */
    private array $who;

    protected function setUp(): void
    {
        parent::setUp();
        app(QuizReviewPolicy::class)->set(true);
        $this->who = $this->createStudentSession('tinjau');
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function as_(?string $token): static
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $token === null ? $this : $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
    }

    private function asOwner(): static
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 1,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);

        return $this->as_($token)->withSession($this->adminMfaSession());
    }

    private function submit(array $overrides = []): TestResponse
    {
        $payload = $this->threeTaskPayload('diabaikan');
        unset($payload['id'], $payload['status'], $payload['container_template']);

        return $this->as_($this->who['lecturerToken'])->post('/dosen/kuis', $overrides + $payload + ['classes' => [$this->who['classId']], 'aksi' => 'ajukan']);
    }

    private function quiz(): object
    {
        return DB::table('challenges')->whereNotNull('lecturer_id')->sole();
    }

    private function decide(string $decision, array $extra = []): TestResponse
    {
        $quiz = $this->quiz();

        return $this->asOwner()->post(self::ADMIN.'/tinjauan/'.$quiz->id, $extra + ['keputusan' => $decision, 'versi' => $quiz->updated_at]);
    }

    private function studentSees(): bool
    {
        return $this->as_($this->who['token'])->getJson('/api/challenges/'.$this->quiz()->id)->status() === 200;
    }

    public function test_the_owner_reads_and_approves_a_pending_quiz(): void
    {
        $this->submit();
        $id = $this->quiz()->id;
        $this->assertFalse($this->studentSees());

        $this->asOwner()->get(self::ADMIN.'/tinjauan')->assertOk()->assertSee('Tantangan Tiga Tugas Uji')->assertSee('Dosen Uji');
        $this->asOwner()->get(self::ADMIN.'/tinjauan/'.$id)->assertOk()
            ->assertSee('Pertanyaan tugas pertama?')->assertSee('Satu petunjuk tiga')->assertDontSee('alpha');

        $this->decide('setujui')->assertSessionHas('success');

        $this->assertSame('published', $this->quiz()->status);
        $this->assertTrue($this->studentSees());
        $this->assertNotNull(AdminAudit::on('mysql_audit')->where('action', 'approve_quiz')->where('target_id', $id)->first());
        $event = DB::table('learning_events')->where('event_type', 'kuis_ditinjau')->where('challenge_id', $id)->sole();
        $this->assertEquals(['keputusan' => 'disetujui'], json_decode($event->payload_json, true));
    }

    public function test_rejecting_needs_a_note_that_reaches_the_lecturer(): void
    {
        $this->submit();

        $this->decide('tolak')->assertSessionHasErrors('catatan');
        $this->assertSame('review', $this->quiz()->status);

        $this->decide('tolak', ['catatan' => 'Petunjuk ketiga membocorkan jawaban.'])->assertSessionHas('success');
        $this->assertSame('draft', $this->quiz()->status);
        $this->as_($this->who['lecturerToken'])->get('/dosen/kuis')->assertSee('Petunjuk ketiga membocorkan jawaban.');

        $this->as_($this->who['lecturerToken'])->post('/dosen/kuis/'.$this->quiz()->id.'/status', ['aksi' => 'ajukan']);
        $this->assertSame('review', $this->quiz()->status);
        $this->assertNull($this->quiz()->review_note);
    }

    public function test_a_quiz_changed_after_it_was_opened_is_not_approved(): void
    {
        $this->submit();
        $seen = $this->quiz()->updated_at;
        usleep(5000);
        $this->as_($this->who['lecturerToken'])->post('/dosen/kuis/'.$this->quiz()->id.'/status', ['aksi' => 'draf']);
        $this->as_($this->who['lecturerToken'])->post('/dosen/kuis/'.$this->quiz()->id.'/status', ['aksi' => 'ajukan']);

        $this->decide('setujui', ['versi' => $seen])->assertSessionHas('error');
        $this->assertSame('review', $this->quiz()->status);
    }

    public function test_only_the_owner_reaches_the_review_pages(): void
    {
        $this->submit();
        $id = $this->quiz()->id;

        foreach ([null, $this->who['lecturerToken'], $this->who['token']] as $token) {
            $this->as_($token)->get(self::ADMIN.'/tinjauan')->assertNotFound();
            $this->as_($token)->get(self::ADMIN.'/tinjauan/'.$id)->assertNotFound();
            $this->as_($token)->post(self::ADMIN.'/tinjauan/'.$id, ['keputusan' => 'setujui', 'versi' => $this->quiz()->updated_at])->assertNotFound();
            $this->as_($token)->post(self::ADMIN.'/tinjauan/kewajiban', ['wajib' => '0'])->assertNotFound();
        }
        $this->assertSame('review', $this->quiz()->status);
        $this->assertTrue(app(QuizReviewPolicy::class)->isRequired());
    }

    public function test_the_catalogue_cannot_edit_publish_or_delete_a_lecturer_quiz(): void
    {
        $this->submit();
        $id = $this->quiz()->id;
        $url = self::ADMIN.'/tantangan/'.$id;

        $this->asOwner()->get(self::ADMIN.'/tantangan')->assertOk()->assertSee('Kuis dosen')->assertDontSee($url.'/edit', false);
        $this->asOwner()->get($url.'/edit')->assertNotFound();
        $this->asOwner()->post($url.'/update', $this->threeTaskPayload($id))->assertNotFound();
        $this->asOwner()->post($url.'/status', ['status' => 'published'])->assertNotFound();
        $this->asOwner()->post($url.'/status', ['status' => 'draft'])->assertNotFound();
        $this->asOwner()->post($url.'/delete')->assertNotFound();
        $this->assertSame('review', $this->quiz()->status);

        $this->asOwner()->post($url.'/status', ['status' => 'archived'])->assertSessionHas('success');
        $this->assertSame('archived', $this->quiz()->status);
    }

    public function test_switching_the_requirement_needs_a_code_and_is_audited(): void
    {
        $url = self::ADMIN.'/tinjauan/kewajiban';
        $policy = app(QuizReviewPolicy::class);

        $this->asOwner()->post($url, ['wajib' => '0'])->assertSessionHas('error');
        $this->asOwner()->post($url, ['wajib' => '0', 'totp_code' => '000000'])->assertSessionHas('error');
        $this->assertTrue($policy->isRequired());

        $code = app(CryptoService::class)->generateTotpCode(self::TEST_TOTP_SECRET);
        $this->asOwner()->post($url, ['wajib' => '0', 'totp_code' => $code])->assertSessionHas('success');
        $this->assertFalse($policy->isRequired());
        $this->assertNotNull(AdminAudit::on('mysql_audit')->where('action', 'quiz_review_disabled')->first());
    }

    public function test_without_the_requirement_a_submitted_quiz_is_published(): void
    {
        app(QuizReviewPolicy::class)->set(false);

        $this->as_($this->who['lecturerToken'])->get('/dosen/kuis/baru')->assertSee('Simpan dan terbitkan');
        $this->submit()->assertSessionHas('success');

        $this->assertSame('published', $this->quiz()->status);
        $this->assertTrue($this->studentSees());
        $event = DB::table('learning_events')->where('event_type', 'kuis_diajukan')->where('challenge_id', $this->quiz()->id)->sole();
        $this->assertTrue(json_decode($event->payload_json, true)['tanpa_tinjauan']);
    }

    public function test_publishing_directly_still_requires_complete_tasks(): void
    {
        app(QuizReviewPolicy::class)->set(false);
        $payload = $this->threeTaskPayload('diabaikan');
        $payload['tasks'][0]['expected_answer'] = '';

        $this->submit(['tasks' => $payload['tasks']])->assertStatus(422)->assertSee('kunci jawaban');
        $this->assertSame(0, DB::table('challenges')->whereNotNull('lecturer_id')->count());
    }
}
