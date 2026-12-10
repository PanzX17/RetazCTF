<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Services\AuthService;
use App\Services\ChallengeDescriptorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class AdminChallengeEditingTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use SyncsBundledChallenges;

    private const ID = 'soal-uji-ubah';

    private const BASE = '/pintu-uji-rahasia/tantangan';

    private function create(string $status): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload(self::ID, $status))->assertRedirect()->assertSessionHasNoErrors();
    }

    /** The payload of the edit form: no id, no status, blank keys. */
    private function edit(array $changes = []): array
    {
        $payload = $this->threeTaskPayload(self::ID);
        unset($payload['id'], $payload['status']);
        foreach (array_keys($payload['tasks']) as $i) {
            $payload['tasks'][$i]['expected_answer'] = '';
        }

        return array_replace_recursive($payload, $changes);
    }

    private function keyHashes(): array
    {
        return DB::table('tasks')->where('challenge_id', self::ID)->orderBy('task_number')->pluck('expected_answer_hash')->all();
    }

    private function studentOpensHint(): void
    {
        $studentId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $studentId, 'correlation_id' => (string) Str::uuid(), 'email' => 'mhs.ubah@kampus.ac.id',
            'full_name' => 'Mahasiswa Ubah', 'role' => 'mahasiswa', 'status' => 'active', 'google_sub' => 'sub-ubah',
        ]);
        DB::table('task_progress')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $studentId, 'task_id' => self::ID.'-t1', 'challenge_id' => self::ID,
            'status' => 'pending', 'attempts_count' => 1, 'awarded_points' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_draft_can_be_edited_and_then_published(): void
    {
        $this->create('draft');
        $keys = $this->keyHashes();

        $this->get(self::BASE.'/'.self::ID.'/edit')->assertOk()
            ->assertSee('value="Tantangan Tiga Tugas Uji"', false)
            ->assertSee('Sudah tersimpan')
            ->assertDontSee('alpha');

        $this->post(self::BASE.'/'.self::ID.'/update', $this->edit([
            'title' => 'Judul Setelah Diubah',
            'tasks' => [1 => ['expected_answer' => 'Delta']],
        ]))->assertSessionHasNoErrors();

        $row = DB::table('challenges')->where('id', self::ID)->first();
        $this->assertSame('Judul Setelah Diubah', $row->title);
        $this->assertSame('draft', $row->status);
        $this->assertSame(hash('sha256', $row->descriptor_json), $row->descriptor_hash);
        $this->assertStringNotContainsString('Delta', $row->descriptor_json);
        // Blank keys are kept, the typed one is replaced.
        $this->assertSame([$keys[0], hash('sha256', 'delta'), $keys[2]], $this->keyHashes());
        $this->assertTrue(AdminAudit::on('mysql_audit')->where('action', 'update_challenge')->exists());

        $this->post(self::BASE.'/'.self::ID.'/status', ['status' => 'published'])->assertSessionHas('success');
        $this->assertSame('Judul Setelah Diubah', app(ChallengeDescriptorService::class)->getDescriptorById(self::ID)['title']);

        foreach (['draft', 'archived'] as $hidden) {
            $this->post(self::BASE.'/'.self::ID.'/status', ['status' => $hidden])->assertSessionHas('success');
            $this->assertSame(0, DB::table('challenges')->where('id', self::ID)->where('status', 'published')->count());
        }
    }

    public function test_publishing_needs_a_key_for_every_text_task(): void
    {
        $payload = $this->threeTaskPayload(self::ID, 'draft');
        unset($payload['tasks'][2]['expected_answer']);
        $this->storeAdminChallenge($payload)->assertSessionHasNoErrors();

        $this->post(self::BASE.'/'.self::ID.'/status', ['status' => 'published'])->assertSessionHas('error');
        $this->assertSame('draft', DB::table('challenges')->where('id', self::ID)->value('status'));

        $this->post(self::BASE.'/'.self::ID.'/update', $this->edit(['tasks' => [2 => ['expected_answer' => 'charlie']]]));
        $this->post(self::BASE.'/'.self::ID.'/status', ['status' => 'published'])->assertSessionHas('success');
    }

    public function test_scoring_is_locked_and_deletion_refused_once_students_have_worked_on_it(): void
    {
        $this->create('published');
        $this->studentOpensHint();

        $this->post(self::BASE.'/'.self::ID.'/update', $this->edit(['tasks' => [0 => ['base_points' => 90]]]))
            ->assertStatus(422)->assertSee('jumlah tugas, tipe, dan poin tidak bisa diubah');
        $shorter = $this->edit();
        array_pop($shorter['tasks']);
        $this->post(self::BASE.'/'.self::ID.'/update', $shorter)->assertStatus(422);

        $this->post(self::BASE.'/'.self::ID.'/update', $this->edit([
            'tasks' => [0 => ['question' => 'Pertanyaan yang diperjelas?', 'expected_answer' => 'baru']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Pertanyaan yang diperjelas?', DB::table('tasks')->where('id', self::ID.'-t1')->value('question'));
        $this->assertSame(1, DB::table('task_progress')->where('challenge_id', self::ID)->count());

        $this->post(self::BASE.'/'.self::ID.'/delete')->assertSessionHas('error');
        $this->assertDatabaseHas('challenges', ['id' => self::ID]);
        $this->assertSame(1, DB::table('task_progress')->where('challenge_id', self::ID)->count());
    }

    public function test_built_in_challenges_cannot_be_changed_from_the_panel(): void
    {
        $this->create('draft');
        $this->get(self::BASE)->assertOk();
        $builtIn = '00-pengenalan-http';

        $this->get(self::BASE."/{$builtIn}/edit")->assertStatus(404);
        $this->post(self::BASE."/{$builtIn}/update", $this->edit())->assertStatus(404);
        $this->post(self::BASE."/{$builtIn}/status", ['status' => 'archived'])->assertStatus(404);
        $this->post(self::BASE."/{$builtIn}/delete")->assertRedirect();
        $this->assertTrue(app(ChallengeDescriptorService::class)->isRepositoryChallengeId($builtIn));
    }

    public function test_visitors_cannot_reach_the_editing_routes(): void
    {
        $this->create('draft');
        $this->flushSession();
        $this->unencryptedCookies = [];
        $this->defaultCookies = [AuthService::SESSION_COOKIE_NAME => 'tidak-ada'];

        $this->get(self::BASE.'/'.self::ID.'/edit')->assertStatus(404);
        $this->post(self::BASE.'/'.self::ID.'/status', ['status' => 'published'])->assertStatus(404);
        $this->assertSame('draft', DB::table('challenges')->where('id', self::ID)->value('status'));
    }

    public function test_a_refused_save_shows_the_form_again_with_what_was_typed(): void
    {
        $this->create('published');
        $typed = str_repeat('Cerita yang sangat panjang dan tidak boleh hilang. ', 200);

        $this->post(self::BASE.'/'.self::ID.'/update', $this->edit(['title' => '', 'story' => $typed]))
            ->assertStatus(422)
            ->assertSee('Belum tersimpan')
            ->assertSee(trim($typed));
        $this->assertNull(session('_old_input'));
    }

    public function test_the_create_form_has_a_field_for_the_answer_key(): void
    {
        $this->create('draft');
        $this->get(self::BASE.'/buat')->assertOk()
            ->assertSee('name="tasks[0][expected_answer]"', false)
            ->assertSee('name="tasks[1][expected_answer]"', false)
            ->assertSee('id="task2H3"', false);
    }
}
