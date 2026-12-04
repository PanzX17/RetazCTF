<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\TestCase;

class LecturerQuizFormTest extends TestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use RefreshDatabase;

    /** @var array<string, mixed> */
    private array $mine;

    /** @var array<string, mixed> */
    private array $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = $this->createStudentSession('kuisA');
        $this->other = $this->createStudentSession('kuisB');
    }

    private function as_(?string $token): static
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $token === null ? $this : $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        $base = $this->threeTaskPayload('diabaikan');
        unset($base['id'], $base['status'], $base['container_template']);
        $base['owasp_category'] = 'A03:2021-Injection';

        return $overrides + $base + ['classes' => [$this->mine['classId']], 'aksi' => 'draf'];
    }

    private function send(array $payload, string $url = '/dosen/kuis'): TestResponse
    {
        return $this->as_($this->mine['lecturerToken'])->post($url, $payload);
    }

    private function quiz(): object
    {
        return DB::table('challenges')->whereNotNull('lecturer_id')->sole();
    }

    private function keys(): array
    {
        return DB::table('tasks')->where('challenge_id', $this->quiz()->id)->orderBy('task_number')->pluck('expected_answer_hash')->all();
    }

    public function test_a_lecturer_opens_the_pages(): void
    {
        $this->as_($this->mine['lecturerToken'])->get('/dosen/kuis')->assertOk()->assertSee('Belum ada kuis.');
        $this->as_($this->mine['lecturerToken'])->get('/dosen/kuis/baru')->assertOk()
            ->assertDontSee('nav-login-btn', false)->assertSee('data-task-add', false)->assertSee('/js/task-rows.js', false);

        $this->send($this->payload())->assertRedirect('/dosen/kuis');
        $id = $this->quiz()->id;
        $this->as_($this->mine['lecturerToken'])->get("/dosen/kuis/{$id}/ubah")->assertOk()
            ->assertSee('Tantangan Tiga Tugas Uji')->assertDontSee('alpha');
    }

    public function test_the_server_decides_id_owner_and_status(): void
    {
        $this->send($this->payload(['id' => 'pilihan-sendiri', 'status' => 'published', 'lecturer_id' => $this->other['lecturerId']]))
            ->assertRedirect('/dosen/kuis');

        $quiz = $this->quiz();
        $this->assertStringStartsWith('kuis-', $quiz->id);
        $this->assertSame($this->mine['lecturerId'], $quiz->lecturer_id);
        $this->assertSame('draft', $quiz->status);
    }

    public function test_submitting_waits_for_review_and_records_an_event(): void
    {
        $this->send($this->payload(['aksi' => 'ajukan']))->assertRedirect('/dosen/kuis');

        $this->assertSame('review', $this->quiz()->status);
        $this->as_($this->mine['token'])->getJson('/api/challenges/'.$this->quiz()->id)->assertNotFound();
        $event = DB::table('learning_events')->where('event_type', 'kuis_diajukan')->sole();
        $this->assertSame($this->quiz()->id, $event->challenge_id);
        $this->assertEquals(['jumlah_tugas' => 3, 'jumlah_kelas' => 1, 'tanpa_tinjauan' => false], json_decode($event->payload_json, true));
    }

    public function test_only_a_lecturer_gets_in(): void
    {
        $this->as_(null)->get('/dosen/kuis')->assertRedirect('/dosen/masuk');
        $this->as_($this->mine['token'])->get('/dosen/kuis')->assertNotFound();
        $this->as_($this->mine['token'])->post('/dosen/kuis', $this->payload())->assertNotFound();
        $this->assertSame(0, DB::table('challenges')->whereNotNull('lecturer_id')->count());
    }

    public function test_another_lecturer_cannot_read_or_change_the_quiz(): void
    {
        $this->send($this->payload());
        $id = $this->quiz()->id;
        $other = $this->other['lecturerToken'];

        $this->as_($other)->get("/dosen/kuis/{$id}/ubah")->assertNotFound();
        $this->as_($other)->post("/dosen/kuis/{$id}", $this->payload(['classes' => [$this->other['classId']]]))->assertNotFound();
        $this->as_($other)->post("/dosen/kuis/{$id}/status", ['aksi' => 'arsip'])->assertNotFound();
        $this->as_($other)->get('/dosen/kuis')->assertDontSee($id);
        $this->assertSame('draft', $this->quiz()->status);
    }

    public function test_a_panel_challenge_cannot_be_taken_over(): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('soal-panel'));

        $this->send($this->payload(), '/dosen/kuis/soal-panel')->assertNotFound();
        $this->assertNull(DB::table('challenges')->where('id', 'soal-panel')->value('lecturer_id'));
    }

    public function test_classes_of_another_lecturer_are_refused(): void
    {
        $this->send($this->payload(['classes' => [$this->mine['classId'], $this->other['classId']]]))->assertStatus(422);
        $this->send($this->payload(['classes' => []]))->assertStatus(422);

        $this->assertSame(0, DB::table('challenges')->whereNotNull('lecturer_id')->count());
    }

    public function test_only_complete_text_tasks_are_accepted(): void
    {
        $flag = $this->payload();
        $flag['tasks'][0]['type'] = 'flag';
        $this->send($flag)->assertStatus(422);

        $noHints = $this->payload();
        unset($noHints['tasks'][0]['hints']);
        $this->send($noHints)->assertStatus(422);

        $tooMany = $this->payload();
        $tooMany['tasks'] = array_fill(0, 11, $tooMany['tasks'][0]);
        $this->send($tooMany)->assertStatus(422);

        $noKey = $this->payload(['aksi' => 'ajukan']);
        $noKey['tasks'][1]['expected_answer'] = '';
        $this->send($noKey)->assertStatus(422)->assertSee('kunci jawaban');

        $this->assertSame(0, DB::table('challenges')->whereNotNull('lecturer_id')->count());
    }

    public function test_a_draft_without_keys_cannot_be_submitted_from_the_list(): void
    {
        $payload = $this->payload();
        $payload['tasks'][2]['expected_answer'] = '';
        $this->send($payload)->assertRedirect('/dosen/kuis');

        $this->send(['aksi' => 'ajukan'], '/dosen/kuis/'.$this->quiz()->id.'/status')->assertSessionHas('error');
        $this->assertSame('draft', $this->quiz()->status);
    }

    public function test_status_actions_never_publish(): void
    {
        $this->send($this->payload());
        $url = '/dosen/kuis/'.$this->quiz()->id.'/status';

        $this->send(['aksi' => 'published'], $url)->assertSessionHasErrors('aksi');
        foreach (['ajukan' => 'review', 'draf' => 'draft', 'arsip' => 'archived'] as $aksi => $status) {
            $this->send(['aksi' => $aksi], $url)->assertSessionHas('success');
            $this->assertSame($status, $this->quiz()->status);
        }
    }

    public function test_removing_a_task_keeps_each_answer_with_its_question(): void
    {
        $this->send($this->payload());
        [, $second, $third] = $this->keys();

        $edit = $this->payload();
        foreach ($edit['tasks'] as $i => $task) {
            $edit['tasks'][$i] = ['origin' => $i + 1, 'expected_answer' => ''] + $task;
        }
        array_shift($edit['tasks']);
        $edit['tasks'][] = ['origin' => 0, 'expected_answer' => 'delta'] + $edit['tasks'][0];
        $this->send($edit, '/dosen/kuis/'.$this->quiz()->id)->assertRedirect('/dosen/kuis');

        $this->assertSame([$second, $third, hash('sha256', 'delta')], $this->keys());
    }

    public function test_a_new_row_never_inherits_an_old_answer(): void
    {
        $this->send($this->payload());
        $edit = $this->payload(['aksi' => 'ajukan']);
        $edit['tasks'] = [['origin' => 0, 'expected_answer' => ''] + $edit['tasks'][0]];

        $this->send($edit, '/dosen/kuis/'.$this->quiz()->id)->assertStatus(422);
        $this->assertCount(3, $this->keys());
    }

    public function test_a_class_with_graded_students_cannot_be_removed(): void
    {
        $second = DB::table('classes')->where('id', $this->mine['classId'])->first();
        $secondId = (string) Str::uuid();
        DB::table('classes')->insert(['id' => $secondId, 'name' => 'Kelas Kedua', 'period' => $second->period, 'lecturer_id' => $this->mine['lecturerId'], 'correlation_id' => $second->correlation_id]);

        $this->send($this->payload(['classes' => [$this->mine['classId'], $secondId]]));
        $id = $this->quiz()->id;
        DB::table('challenges')->where('id', $id)->update(['status' => 'published']);
        $this->as_($this->mine['token'])->postJson("/api/challenges/{$id}/tasks/{$id}-t1/answer", ['answer' => 'alpha'])->assertOk();

        $this->send($this->payload(['classes' => [$secondId]]), "/dosen/kuis/{$id}")->assertStatus(422)->assertSee('tidak bisa dilepas');
        $this->assertSame(2, DB::table('challenge_classes')->where('challenge_id', $id)->count());
        $this->send($this->payload(['classes' => [$this->mine['classId']]]), "/dosen/kuis/{$id}")->assertRedirect('/dosen/kuis');
    }

    public function test_the_admin_form_takes_more_than_two_tasks_and_caps_them(): void
    {
        $payload = $this->threeTaskPayload('soal-banyak');
        $payload['tasks'] = array_fill(0, 11, $payload['tasks'][0]);
        $this->storeAdminChallenge($payload)->assertStatus(422);

        $payload['tasks'] = array_slice($payload['tasks'], 0, 4);
        $this->storeAdminChallenge($payload)->assertRedirect();
        $this->assertSame(4, DB::table('tasks')->where('challenge_id', 'soal-banyak')->count());
        $this->get('/pintu-uji-rahasia/tantangan/soal-banyak/edit')->assertOk()->assertSee('tasks[3][origin]', false);
    }
}
