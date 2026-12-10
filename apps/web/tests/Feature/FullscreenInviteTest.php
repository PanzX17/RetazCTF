<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * L5: a class-token challenge that requires fullscreen offers the student a way in. The offer is a thin
 * note with two buttons, never a layer over the page, and nothing here records the screen or the camera.
 */
class FullscreenInviteTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const EXAM = '03-dokumen-idor';

    /** @var array<string, mixed> */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->createStudentSession('layar');
        app(ChallengeScoringService::class)->listAllDescriptors();
    }

    private function page(?string $token = null, string $id = self::EXAM): TestResponse
    {
        $this->flushSession();
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token ?? $this->s['token'])->get("/tantangan/{$id}/pahami");
    }

    private function exam(bool $fullscreen): void
    {
        DB::table('challenge_classes')->insert(['challenge_id' => self::EXAM, 'class_id' => $this->s['classId']]);
        DB::table('challenges')->where('id', self::EXAM)->update(['require_fullscreen' => $fullscreen ? 1 : 0]);
    }

    private function template(string $html): string
    {
        $this->assertMatchesRegularExpression('/<template id="ajakan-layar-penuh">(.*?)<\/template>/s', $html);
        preg_match('/<template id="ajakan-layar-penuh">(.*?)<\/template>/s', $html, $m);

        return $m[1];
    }

    public function test_an_exam_that_requires_fullscreen_carries_the_invite_with_two_buttons(): void
    {
        $this->exam(true);

        $tpl = $this->template((string) $this->page()->assertOk()->getContent());

        $this->assertStringContainsString('data-ajakan-masuk', $tpl);
        $this->assertStringContainsString('data-ajakan-nanti', $tpl);
        $this->assertStringContainsString('Masuk layar penuh', $tpl);
        $this->assertStringContainsString('dicatat untuk ditinjau dosen', $tpl);
    }

    public function test_no_invite_without_the_requirement_or_outside_an_exam(): void
    {
        $this->exam(false);
        $this->page()->assertOk()->assertDontSee('ajakan-layar-penuh', false);

        DB::table('challenge_classes')->delete();
        DB::table('challenges')->where('id', self::EXAM)->update(['require_fullscreen' => 1]);
        $this->page()->assertOk()->assertDontSee('ajakan-layar-penuh', false);
    }

    public function test_the_invite_is_a_plain_note_not_a_layer_and_has_a_calm_tone(): void
    {
        $this->exam(true);

        $tpl = $this->template((string) $this->page()->getContent());

        foreach (['role="dialog"', 'aria-modal', 'autofocus', 'overlay', 'fixed', 'tabindex="-1"'] as $blocking) {
            $this->assertStringNotContainsString($blocking, $tpl);
        }
        $this->assertStringNotContainsString('!', strip_tags($tpl));
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $tpl);
    }

    public function test_the_script_never_blocks_the_student_or_watches_the_screen_or_camera(): void
    {
        $js = (string) file_get_contents(public_path('js/integritas-ujian.js'));
        $code = (string) preg_replace('#/\*.*?\*/#s', '', $js); // the header comment names what is NOT done

        foreach (['contextmenu', 'getUserMedia', 'getDisplayMedia', 'keydown', 'keyup', 'beforeunload', 'preventDefault', 'MediaRecorder'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $code, $forbidden);
        }
        $this->assertStringContainsString('requestFullscreen', $code);
    }
}
