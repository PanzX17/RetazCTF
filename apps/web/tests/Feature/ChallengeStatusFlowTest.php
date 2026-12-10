<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesAdminChallenge;
use Tests\IsolatedTestCase;

/**
 * Sub-feature 2c: draft -> reviewed by an admin -> live. A class-token (exam) challenge never goes live
 * without the review step; a plain challenge made by an admin may.
 */
class ChallengeStatusFlowTest extends IsolatedTestCase
{
    use CreatesAdminChallenge;

    private const BASE = '/pintu-uji-rahasia/tantangan';

    private function statusOf(string $id): string
    {
        return (string) DB::table('challenges')->where('id', $id)->value('status');
    }

    private function makeTokenChallenge(string $id): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload($id, 'draft'))->assertRedirect();
        $lecturer = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $lecturer, 'correlation_id' => (string) Str::uuid(), 'email' => "dosen.$id@kampus.ac.id",
            'full_name' => 'Dosen Status', 'role' => 'dosen', 'status' => 'active', 'google_sub' => "sub-$id",
        ]);
        $class = (string) Str::uuid();
        DB::table('classes')->insert(['id' => $class, 'name' => 'Kelas Status', 'period' => '2026', 'lecturer_id' => $lecturer, 'correlation_id' => (string) Str::uuid()]);
        DB::table('challenge_classes')->insert(['challenge_id' => $id, 'class_id' => $class]);
    }

    public function test_an_admin_challenge_without_a_class_can_go_live_directly(): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('uji-2c-bebas'))->assertRedirect();
        $this->assertSame('published', $this->statusOf('uji-2c-bebas'));

        $this->storeAdminChallenge($this->threeTaskPayload('uji-2c-draf', 'draft'))->assertRedirect();
        $this->post(self::BASE.'/uji-2c-draf/status', ['status' => 'published'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('published', $this->statusOf('uji-2c-draf'));
    }

    public function test_a_new_challenge_can_be_submitted_for_review(): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('uji-2c-ajukan', 'review'))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('review', $this->statusOf('uji-2c-ajukan'));
    }

    public function test_an_unknown_status_is_refused_by_the_server(): void
    {
        $this->storeAdminChallenge($this->threeTaskPayload('uji-2c-aneh', 'live'))->assertStatus(422);
        $this->assertSame('', $this->statusOf('uji-2c-aneh'));
    }

    public function test_a_class_token_challenge_cannot_be_published_directly(): void
    {
        $this->makeTokenChallenge('uji-2c-token');

        $this->post(self::BASE.'/uji-2c-token/status', ['status' => 'published'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('draft', $this->statusOf('uji-2c-token'));
    }

    public function test_a_class_token_challenge_in_review_still_cannot_be_published_from_the_catalogue(): void
    {
        $this->makeTokenChallenge('uji-2c-ulang');
        $this->post(self::BASE.'/uji-2c-ulang/status', ['status' => 'review'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('review', $this->statusOf('uji-2c-ulang'));

        $this->post(self::BASE.'/uji-2c-ulang/status', ['status' => 'published'])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('review', $this->statusOf('uji-2c-ulang'));
    }

    public function test_the_review_page_lists_and_approves_a_class_token_challenge(): void
    {
        $this->makeTokenChallenge('uji-2c-setuju');
        $this->post(self::BASE.'/uji-2c-setuju/status', ['status' => 'review'])->assertRedirect();

        $this->get('/pintu-uji-rahasia/tinjauan')->assertOk()->assertSee('Tantangan Tiga Tugas Uji');
        $this->get('/pintu-uji-rahasia/tinjauan/uji-2c-setuju')->assertOk();

        $versi = (string) DB::table('challenges')->where('id', 'uji-2c-setuju')->value('updated_at');
        $this->post('/pintu-uji-rahasia/tinjauan/uji-2c-setuju', ['keputusan' => 'setujui', 'versi' => $versi])->assertRedirect();

        $this->assertSame('published', $this->statusOf('uji-2c-setuju'));
    }

    public function test_rejecting_sends_it_back_to_draft(): void
    {
        $this->makeTokenChallenge('uji-2c-tolak');
        $this->post(self::BASE.'/uji-2c-tolak/status', ['status' => 'review'])->assertRedirect();
        $this->assertSame('review', $this->statusOf('uji-2c-tolak'));
        $versi = (string) DB::table('challenges')->where('id', 'uji-2c-tolak')->value('updated_at');

        $this->post('/pintu-uji-rahasia/tinjauan/uji-2c-tolak', ['keputusan' => 'tolak', 'versi' => $versi, 'catatan' => 'Perlu diperjelas.'])->assertRedirect();

        $this->assertSame('draft', $this->statusOf('uji-2c-tolak'));
        $this->assertSame('Perlu diperjelas.', DB::table('challenges')->where('id', 'uji-2c-tolak')->value('review_note'));
    }
}
