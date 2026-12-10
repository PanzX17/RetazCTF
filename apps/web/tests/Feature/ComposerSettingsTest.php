<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeScoringService;
use App\Support\PublicChallengeCard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesAdminChallenge;
use Tests\IsolatedTestCase;

/**
 * Sub-feature 2b: the creator's guide, the code skeleton draft and the settings panel (hint quota,
 * simulation video, who may change hints). The backend enforces every rule; the form only mirrors it.
 */
class ComposerSettingsTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;

    private const BASE = '/pintu-uji-rahasia/tantangan';

    private const GUIDE_MARK = 'PANDUAN-PEMBUAT-RAHASIA-77';

    private const CODE_MARK = 'KERANGKA-KODE-RENTAN-88';

    /** @return array<string, mixed> */
    private function payload(string $id, array $over = []): array
    {
        return array_replace($this->threeTaskPayload($id), [
            'skill_level' => 'Pemula',
            'creator_guide' => [
                ['alat' => 'curl', 'keluaran' => self::GUIDE_MARK.' keluaran yang diharapkan', 'hampir' => 'Respons mulai berbeda'],
            ],
            'code_skeleton' => '// '.self::CODE_MARK."\napp.get('/cari', (req, res) => res.send(req.query.q));",
        ], $over);
    }

    private function row(string $id): ?object
    {
        return DB::table('challenges')->where('id', $id)->first();
    }

    private function assignToClass(string $challengeId): void
    {
        $lecturer = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $lecturer, 'correlation_id' => (string) Str::uuid(), 'email' => 'dosen.token@kampus.ac.id',
            'full_name' => 'Dosen Token', 'role' => 'dosen', 'status' => 'active', 'google_sub' => 'sub-dosen-token',
        ]);
        $class = (string) Str::uuid();
        DB::table('classes')->insert(['id' => $class, 'name' => 'Kelas Ujian', 'period' => '2026', 'lecturer_id' => $lecturer, 'correlation_id' => (string) Str::uuid()]);
        DB::table('challenge_classes')->insert(['challenge_id' => $challengeId, 'class_id' => $class]);
    }

    public function test_the_settings_guide_and_skeleton_are_stored(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-ok', ['video_sim_enabled' => 1, 'hint_quota' => 4, 'hint_editor_scope' => 'admin_dosen']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $row = $this->row('uji-2b-ok');
        $this->assertSame(1, (int) $row->video_sim_enabled);
        $this->assertSame(4, (int) $row->hint_quota);
        $this->assertSame('admin_dosen', $row->hint_editor_scope);
        $guide = json_decode((string) $row->creator_guide_json, true);
        $this->assertSame('curl', $guide['langkah'][0]['alat']);
        $this->assertStringContainsString(self::CODE_MARK, (string) $row->code_skeleton);
    }

    public function test_the_fullscreen_record_setting_is_stored_and_off_by_default(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-fs0'))->assertRedirect();
        $this->storeAdminChallenge($this->payload('uji-2b-fs1', ['require_fullscreen' => 1]))->assertRedirect();

        $this->assertSame(0, (int) $this->row('uji-2b-fs0')->require_fullscreen);
        $this->assertSame(1, (int) $this->row('uji-2b-fs1')->require_fullscreen);
    }

    public function test_defaults_are_the_safe_ones(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-default'))->assertRedirect();

        $row = $this->row('uji-2b-default');
        $this->assertSame(0, (int) $row->video_sim_enabled);
        $this->assertNull($row->hint_quota);
        $this->assertSame('admin', $row->hint_editor_scope);
    }

    public function test_the_simulation_video_cannot_be_turned_on_above_dasar_even_with_a_direct_request(): void
    {
        foreach (['Menengah', 'Mahir', 'Ahli'] as $i => $level) {
            $this->storeAdminChallenge($this->payload("uji-2b-v$i", ['skill_level' => $level, 'video_sim_enabled' => 1]))->assertStatus(422);
            $this->assertNull($this->row("uji-2b-v$i"), "Tingkat $level lolos.");
        }
        foreach (['Pemula', 'Dasar'] as $i => $level) {
            $this->storeAdminChallenge($this->payload("uji-2b-w$i", ['skill_level' => $level, 'video_sim_enabled' => 1]))->assertRedirect();
        }
    }

    public function test_the_simulation_video_cannot_be_turned_on_for_a_class_token_challenge(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-token'))->assertRedirect();
        $this->assignToClass('uji-2b-token');

        $edit = $this->payload('uji-2b-token', ['video_sim_enabled' => 1]);
        unset($edit['id'], $edit['status']);
        foreach (array_keys($edit['tasks']) as $i) {
            $edit['tasks'][$i]['expected_answer'] = '';
        }

        $this->post(self::BASE.'/uji-2b-token/update', $edit)->assertStatus(422);
        $this->assertSame(0, (int) $this->row('uji-2b-token')->video_sim_enabled);

        $edit['video_sim_enabled'] = 0;
        $this->post(self::BASE.'/uji-2b-token/update', $edit)->assertRedirect();
    }

    public function test_hint_quota_and_editor_scope_are_validated(): void
    {
        foreach ([['hint_quota' => -1], ['hint_quota' => 51], ['hint_quota' => 'banyak'], ['hint_editor_scope' => 'semua']] as $i => $bad) {
            $this->storeAdminChallenge($this->payload("uji-2b-q$i", $bad))->assertStatus(422);
            $this->assertNull($this->row("uji-2b-q$i"));
        }
    }

    public function test_the_guide_and_skeleton_never_reach_students_or_the_public(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-bocor'))->assertRedirect();
        $scoring = app(ChallengeScoringService::class);
        $student = '00000000-0000-4000-8000-000000000001';

        $seen = [
            json_encode($scoring->getChallengeDetailForUser($student, 'uji-2b-bocor')),
            json_encode($scoring->listPublishedChallengesForUser($student)),
            json_encode($scoring->listAllDescriptors()),
            json_encode(PublicChallengeCard::fromDescriptors($scoring->listAllDescriptors())),
            (string) DB::table('challenges')->where('id', 'uji-2b-bocor')->value('descriptor_json'),
        ];
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $seen[] = $this->get('/')->getContent();

        foreach ($seen as $i => $blob) {
            $this->assertStringNotContainsString(self::GUIDE_MARK, (string) $blob, "Bocor di #$i");
            $this->assertStringNotContainsString(self::CODE_MARK, (string) $blob, "Bocor di #$i");
        }
    }

    public function test_the_owner_sees_the_guide_and_a_review_warning_on_the_edit_page(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-edit'))->assertRedirect();

        $this->get(self::BASE.'/uji-2b-edit/edit')->assertOk()
            ->assertSee(self::GUIDE_MARK)
            ->assertSee(self::CODE_MARK)
            ->assertSee('Tinjau sebelum publish')
            ->assertSee('name="video_sim_enabled"', false);
    }

    public function test_the_ai_draft_carries_a_guide_and_a_skeleton_for_the_form(): void
    {
        $this->storeAdminChallenge($this->payload('uji-2b-draf'))->assertRedirect();

        $res = $this->withCredentials()->postJson(self::BASE.'/generate-ai', [
            'owaspCategory' => 'A03:2021-Injection', 'skillLevel' => 'Dasar', 'systemTarget' => 'Node.js',
            'technique' => 'SQL Injection', 'whatToGet' => 'Flag', 'taskCount' => 2,
        ])->assertOk();

        $this->assertNotEmpty($res->json('draft.creator_guide.langkah'));
        $this->assertIsString($res->json('draft.code_skeleton'));
    }
}
