<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ModulService;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * L1c: the student side honours challenges.video_sim_enabled. The marker appears only when the switch
 * is on, the level is Pemula or Dasar, and the challenge has no class (not an exam). The rule is
 * re-checked here because the stored switch could be set by another path than the admin form.
 */
class VideoSimulationStudentTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;
    use CreatesStudentSession;

    private const ID = 'uji-video-sim';

    /** @var array<string, mixed> */
    private array $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->student = $this->createStudentSession('vid');
        $this->storeAdminChallenge($this->threeTaskPayload(self::ID))->assertSessionHasNoErrors();
    }

    private function configure(array $columns, bool $classToken = false): void
    {
        DB::table('challenges')->where('id', self::ID)->update($columns);
        if ($classToken) {
            DB::table('challenge_classes')->insert(['challenge_id' => self::ID, 'class_id' => $this->student['classId']]);
        }
    }

    private function html(): string
    {
        return (string) $this->withCredentials()->withUnencryptedCookie('kancil_session', $this->student['token'])
            ->get('/tantangan/'.self::ID.'/pahami')->assertOk()->getContent();
    }

    private function flag(): bool
    {
        return (bool) app(ModulService::class)->pahami($this->student['userId'], self::ID)['videoSimulation'];
    }

    public function test_a_dasar_challenge_with_the_switch_on_and_no_class_shows_the_marker(): void
    {
        $this->configure(['video_sim_enabled' => 1, 'skill_level' => 'Dasar']);

        $this->assertTrue($this->flag());
        $this->assertMatchesRegularExpression('/ data-video-simulasi[ >\n]/', $this->html());
    }

    public function test_a_pemula_challenge_also_qualifies(): void
    {
        $this->configure(['video_sim_enabled' => 1, 'skill_level' => 'Pemula']);

        $this->assertTrue($this->flag());
    }

    public function test_the_marker_is_absent_when_the_switch_is_off(): void
    {
        $this->configure(['video_sim_enabled' => 0, 'skill_level' => 'Dasar']);

        $this->assertFalse($this->flag());
        $this->assertStringNotContainsString('data-video-simulasi', $this->html());
    }

    public function test_the_marker_is_absent_for_a_class_token_challenge_even_with_the_switch_on(): void
    {
        $this->configure(['video_sim_enabled' => 1, 'skill_level' => 'Dasar'], classToken: true);

        $this->assertFalse($this->flag());
        $this->assertStringNotContainsString('data-video-simulasi', $this->html());
    }

    public function test_the_marker_is_absent_above_the_dasar_level_even_with_the_switch_on(): void
    {
        foreach (['Menengah', 'Mahir', 'Ahli'] as $level) {
            $this->configure(['video_sim_enabled' => 1, 'skill_level' => $level]);

            $this->assertFalse($this->flag(), $level);
            $this->assertStringNotContainsString('data-video-simulasi', $this->html());
        }
    }
}
