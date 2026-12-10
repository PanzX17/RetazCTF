<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * L1b: a lecturer may rewrite the text of a published challenge's hints only when the admin set
 * hint_editor_scope to admin_dosen, and only for a challenge assigned to a class that lecturer owns.
 */
class LecturerHintEditTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;

    private const ID = 'uji-edit-petunjuk';

    /** @var array<string, mixed> */
    private array $owner;

    /** @var array<string, mixed> */
    private array $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createStudentSession('pengampu');
        $this->other = $this->createStudentSession('lain');

        $this->storeAdminChallenge($this->threeTaskPayload(self::ID))->assertSessionHasNoErrors();
        DB::table('challenges')->where('id', self::ID)->update(['hint_editor_scope' => 'admin_dosen']);
        DB::table('challenge_classes')->insert(['challenge_id' => self::ID, 'class_id' => $this->owner['classId']]);
    }

    private function as_(?string $token): static
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $token === null ? $this : $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token);
    }

    private function edit(?string $token, array $body = [], string $quiz = self::ID): TestResponse
    {
        $body += ['task_id' => self::ID.'-t1', 'level' => 2, 'content' => 'Teks petunjuk baru dari dosen pengampu.'];

        return $this->as_($token)->post("/dosen/kuis/{$quiz}/petunjuk", $body);
    }

    private function hint(string $task = self::ID.'-t1', int $level = 2): object
    {
        return DB::table('hints')->where('task_id', $task)->where('hint_level', $level)->first();
    }

    public function test_the_lecturer_of_the_class_can_rewrite_a_hint_text_when_the_scope_allows(): void
    {
        $before = $this->hint();
        $this->edit($this->owner['lecturerToken'])->assertRedirect()->assertSessionHasNoErrors();

        $after = $this->hint();
        $this->assertSame('Teks petunjuk baru dari dosen pengampu.', $after->content);
        $this->assertSame($before->deduction_percent, $after->deduction_percent);
        $this->assertSame($before->id, $after->id);
        $this->assertSame(3, DB::table('hints')->where('task_id', self::ID.'-t1')->count());
    }

    public function test_the_default_scope_admin_refuses_the_lecturer(): void
    {
        DB::table('challenges')->where('id', self::ID)->update(['hint_editor_scope' => 'admin']);
        $before = $this->hint()->content;

        $this->edit($this->owner['lecturerToken'])->assertForbidden();
        $this->assertSame($before, $this->hint()->content);
    }

    public function test_a_lecturer_of_another_class_is_refused(): void
    {
        $before = $this->hint()->content;

        $this->edit($this->other['lecturerToken'])->assertNotFound();
        $this->assertSame($before, $this->hint()->content);
    }

    public function test_a_challenge_without_a_class_cannot_be_edited_by_any_lecturer(): void
    {
        DB::table('challenge_classes')->where('challenge_id', self::ID)->delete();
        $before = $this->hint()->content;

        $this->edit($this->owner['lecturerToken'])->assertNotFound();
        $this->assertSame($before, $this->hint()->content);
    }

    public function test_students_and_guests_cannot_edit(): void
    {
        $before = $this->hint()->content;

        $this->edit($this->owner['token'])->assertNotFound();
        $this->edit(null)->assertRedirect('/dosen/masuk');
        $this->assertSame($before, $this->hint()->content);
    }

    public function test_a_task_of_another_challenge_is_refused(): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('uji-edit-lain'))->assertSessionHasNoErrors();
        $before = $this->hint('uji-edit-lain-t1')->content;

        $this->edit($this->owner['lecturerToken'], ['task_id' => 'uji-edit-lain-t1'])->assertNotFound();
        $this->assertSame($before, $this->hint('uji-edit-lain-t1')->content);
    }

    public function test_invalid_input_changes_nothing(): void
    {
        $before = $this->hint()->content;

        foreach ([['level' => 4], ['level' => 'x'], ['content' => ''], ['content' => str_repeat('a', 1001)], ['content' => ['a']]] as $bad) {
            $this->edit($this->owner['lecturerToken'], $bad)->assertSessionHasErrors();
        }
        $this->assertSame($before, $this->hint()->content);
    }

    public function test_the_edit_is_logged_without_the_hint_text(): void
    {
        $this->edit($this->owner['lecturerToken'])->assertRedirect();

        $event = DB::table('security_events')->where('event_type', 'lecturer_hint_edited')->first();
        $this->assertNotNull($event);
        $this->assertSame($this->owner['lecturerId'], $event->user_id);
        $this->assertStringContainsString(self::ID, (string) $event->metadata_sanitized);
        $this->assertStringNotContainsString('Teks petunjuk baru', (string) $event->metadata_sanitized);
    }
}
