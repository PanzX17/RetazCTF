<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssertsModulScreen;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-stage 4: the Pahami screen (Kartu Serangan, then a step-by-step attack animation).
 */
class ModulPahamiTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private string $challengeId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->challengeId = 'uji-pahami-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($this->challengeId))->assertRedirect('/pintu-uji-rahasia/tantangan');
    }

    private function page(string $token, ?string $id = null): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)
            ->get('/tantangan/'.($id ?? $this->challengeId).'/pahami');
    }

    private function finish(string $token, array $body, ?string $id = null): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)
            ->postJson('/api/challenges/'.($id ?? $this->challengeId).'/modul/pahami/animasi-selesai', $body);
    }

    public function test_the_screen_shows_the_five_slots_and_every_animation_step(): void
    {
        $s = $this->createStudentSession('pa1');
        $res = $this->page($s['token'])->assertOk();
        $html = $res->getContent();

        foreach (['target', 'celah', 'cara_kerja', 'keuntungan', 'pertahanan'] as $slot) {
            $this->assertStringContainsString('data-slot="'.$slot.'"', $html);
        }
        foreach ([
            'Portal Nilai Mahasiswa', 'String concatenation pada query SQL', 'Menyisipkan tanda kutip dan OR 1=1',
            'Akses bypass login tanpa kata sandi', 'Gunakan parameterized queries',
            'Pengguna berinteraksi dengan alur standar aplikasi.',
            'Aplikasi memproses muatan eksploitasi dan membocorkan data.',
        ] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame(3, preg_match_all('/data-langkah="\d+"/', $html));
    }

    public function test_the_screen_keeps_the_module_screen_rules(): void
    {
        $s = $this->createStudentSession('pa2');
        $html = $this->page($s['token'])->assertOk()->getContent();

        $this->assertModulScreenRules($html);
        $this->assertStringContainsString('/css/modul.css', $html);
        $this->assertStringContainsString('/js/modul-pahami.js', $html);
        $this->assertFileExists(public_path('css/modul.css'));
        $this->assertFileExists(public_path('js/modul-pahami.js'));
    }

    public function test_the_stepper_marks_pahami_as_the_current_of_five_steps(): void
    {
        $s = $this->createStudentSession('pa3');
        $html = $this->page($s['token'])->assertOk()->getContent();

        foreach (['Pahami', 'Briefing', 'Lab', 'Perbaiki', 'Jelaskan'] as $step) {
            $this->assertStringContainsString($step, $html);
        }
        $this->assertSame(1, preg_match_all('/aria-current="step"/', $html));
        $this->assertMatchesRegularExpression('/aria-current="step"[^>]*>\s*(?:<[^>]+>\s*)*Pahami/s', $html);
    }

    public function test_the_page_never_carries_answers_or_hint_text(): void
    {
        $s = $this->createStudentSession('pa4');
        $html = $this->page($s['token'])->assertOk()->getContent();

        foreach (['alpha', 'bravo', 'charlie', 'petunjuk satu', 'petunjuk dua', 'petunjuk tiga', hash('sha256', 'alpha'), 'expected_answer'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_guests_are_redirected_and_unknown_or_draft_challenges_are_404(): void
    {
        // The test client keeps the admin cookie used to store the challenge; a guest has no cookie.
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.$this->challengeId.'/pahami')->assertRedirect('/?masuk=1');

        $s = $this->createStudentSession('pa5');
        $this->page($s['token'], 'tidak-ada-ini')->assertStatus(404);
        $this->page($s['token'], 'Bukan Id Valid!')->assertStatus(404);

        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->page($s['token'], $draft)->assertStatus(404);
    }

    public function test_a_challenge_without_a_card_still_renders_within_the_rules(): void
    {
        $row = DB::table('challenges')->where('id', $this->challengeId)->first();
        $descriptor = json_decode((string) $row->descriptor_json, true);
        unset($descriptor['kartu_serangan'], $descriptor['animasi']);
        $json = json_encode($descriptor, JSON_UNESCAPED_UNICODE);
        DB::table('challenges')->where('id', $this->challengeId)->update(['descriptor_json' => $json, 'descriptor_hash' => hash('sha256', $json)]);

        $s = $this->createStudentSession('pa6');
        $html = $this->page($s['token'])->assertOk()->getContent();

        $this->assertStringContainsString('Kartu Serangan untuk tantangan ini belum tersedia', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_every_bundled_challenge_has_a_complete_card_and_animation(): void
    {
        $s = $this->createStudentSession('pa7');
        foreach (['00-pengenalan-http', '01-berkas-cadangan-terlupa', '02-pencarian-pantul-xss', '03-dokumen-idor', '04-masuk-tanpa-sandi-sqli', '07-kata-sandi-tersimpan-lemah'] as $id) {
            $html = $this->page($s['token'], $id)->assertOk()->getContent();

            foreach (['target', 'celah', 'cara_kerja', 'keuntungan', 'pertahanan'] as $slot) {
                $this->assertStringContainsString('data-slot="'.$slot.'"', $html, "{$id}: slot {$slot}");
            }
            $this->assertGreaterThanOrEqual(3, preg_match_all('/data-langkah="\d+"/', $html), "{$id}: langkah animasi");
            $this->assertStringNotContainsString('belum tersedia', $html, $id);
            $this->assertModulScreenRules($html);
        }
    }

    public function test_opening_the_screen_records_one_module_event_without_free_text(): void
    {
        $s = $this->createStudentSession('pa8');
        $this->page($s['token'])->assertOk();

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'modul_dibuka')->get();
        $this->assertCount(1, $events);
        $this->assertSame($this->challengeId, $events[0]->challenge_id);
        $this->assertSame('pahami', json_decode((string) $events[0]->payload_json, true)['tahap']);
    }

    public function test_finishing_the_animation_records_steps_and_duration_only(): void
    {
        $s = $this->createStudentSession('pa9');

        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 42])->assertOk()->assertJson(['ok' => true]);

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'langkah_animasi_selesai')->get();
        $this->assertCount(1, $events);
        $payload = json_decode((string) $events[0]->payload_json, true);
        $this->assertSame(['tahap' => 'pahami', 'steps' => 3, 'duration_seconds' => 42], $payload);
    }

    public function test_the_finish_endpoint_validates_and_is_owner_scoped(): void
    {
        $s = $this->createStudentSession('pa10');

        // "Finished" means every step was shown, and numbers must be sane.
        $this->finish($s['token'], ['steps' => 2, 'durationSeconds' => 10])->assertStatus(422);
        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => -1])->assertStatus(422);
        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 99999])->assertStatus(422);
        $this->finish($s['token'], ['steps' => 'tiga', 'durationSeconds' => 5])->assertStatus(422);
        $this->finish($s['token'], [])->assertStatus(422);
        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 5], 'tidak-ada-ini')->assertStatus(404);
        $this->assertSame(0, DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'langkah_animasi_selesai')->count());

        // A user id in the body is ignored: the event belongs to the session user.
        $other = $this->createStudentSession('pa10b');
        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 5, 'user_id' => $other['userId']])->assertOk();
        $this->assertSame(1, DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'langkah_animasi_selesai')->count());
        $this->assertSame(0, DB::table('learning_events')->where('user_id', $other['userId'])->where('event_type', 'langkah_animasi_selesai')->count());
    }

    public function test_the_finish_endpoint_needs_a_session_and_is_rate_limited(): void
    {
        $this->postJson('/api/challenges/'.$this->challengeId.'/modul/pahami/animasi-selesai', ['steps' => 3, 'durationSeconds' => 5])->assertStatus(401);

        $s = $this->createStudentSession('pa11');
        for ($i = 0; $i < 30; $i++) {
            $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 5])->assertOk();
        }
        $this->finish($s['token'], ['steps' => 3, 'durationSeconds' => 5])->assertStatus(429);
    }
}
