<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ai\AiGatewayService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssertsModulScreen;
use Tests\Support\CreatesAdminChallenge;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * Sub-stage 8: the Jelaskan screen (replay, three summary cards, and the student's own 3 to 5 sentence
 * explanation, kept as append-only versions).
 */
class ModulJelaskanTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';

    private const GOOD = 'Celah ini terjadi karena kueri disusun dari masukan pengguna tanpa pemeriksaan. '
        .'Penyerang dapat membaca data orang lain dan masuk sebagai administrator. '
        .'Perbaikannya memakai kueri berparameter dan memeriksa pemilik data di server.';

    private function solved(string $userId, string $challengeId): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId,
            'base_points' => 100, 'highest_hint_level' => 0, 'hint_deduction_ratio' => 0, 'code_analysis_points' => 0,
            'final_score' => 100, 'solved_at' => $now, 'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    private function page(string $token, string $id): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan/'.$id.'/jelaskan');
    }

    private function save(string $token, string $id, array $body): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/challenges/'.$id.'/jelaskan', $body);
    }

    private function contentChallenge(): string
    {
        $id = 'uji-jelas-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($id))->assertRedirect('/pintu-uji-rahasia/tantangan');

        return $id;
    }

    public function test_the_screen_has_the_replay_the_summary_cards_and_the_form(): void
    {
        $s = $this->createStudentSession('jl1');
        $this->solved($s['userId'], self::IDOR);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        foreach (['replay', 'rangkuman', 'penjelasan'] as $block) {
            $this->assertStringContainsString('data-blok="'.$block.'"', $html);
        }
        foreach (['konsep', 'dampak', 'mitigasi'] as $card) {
            $this->assertStringContainsString('data-kartu="'.$card.'"', $html);
        }
        $this->assertStringContainsString('data-animasi', $html);
        $this->assertStringContainsString('/modul/jelaskan/animasi-selesai', $html);
        $this->assertStringContainsString('data-aksi="kirim"', $html);
        $this->assertStringContainsString('Kirim penjelasan', $html);
        $this->assertSame(1, preg_match_all('/aria-current="step"/', $html));
        $this->assertMatchesRegularExpression('/aria-current="step"[^>]*>\s*(?:<[^>]+>\s*)*Jelaskan/s', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_the_three_cards_come_from_the_attack_card_of_the_challenge(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('jl2');
        foreach ([[1, 'alpha'], [2, 'bravo'], [3, 'charlie']] as [$n, $a]) {
            $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
                ->postJson("/api/challenges/{$id}/tasks/{$id}-t{$n}/answer", ['answer' => $a])->assertOk();
        }
        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $card = static function (string $html, string $name): string {
            preg_match('/data-kartu="'.$name.'".*?<\/(?:article|div|section)>/s', $html, $m);

            return (string) ($m[0] ?? '');
        };
        $this->assertStringContainsString('String concatenation pada query SQL', $card($html, 'konsep'));
        $this->assertStringContainsString('Menyisipkan tanda kutip dan OR 1=1', $card($html, 'konsep'));
        $this->assertStringContainsString('Akses bypass login tanpa kata sandi', $card($html, 'dampak'));
        $this->assertStringContainsString('Gunakan parameterized queries', $card($html, 'mitigasi'));
        $this->assertModulScreenRules($html);
    }

    public function test_the_screen_needs_the_challenge_to_be_finished_first(): void
    {
        $s = $this->createStudentSession('jl3');
        $this->page($s['token'], self::IDOR)->assertRedirect('/tantangan/'.self::IDOR.'/lab');

        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertStatus(409)->assertJson(['code' => 'NOT_FINISHED']);
        $this->assertSame(0, DB::table('module_explanations')->where('user_id', $s['userId'])->count());

        $this->page($s['token'], 'tidak-ada-ini')->assertStatus(404);
        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->page($s['token'], $draft)->assertStatus(404);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.self::IDOR.'/jelaskan')->assertRedirect('/?masuk=1');
        $this->postJson('/api/challenges/'.self::IDOR.'/jelaskan', ['explanation' => self::GOOD])->assertStatus(401);
    }

    public function test_a_valid_explanation_is_stored_as_the_first_version_without_leaking_its_text(): void
    {
        $s = $this->createStudentSession('jl4');
        $this->solved($s['userId'], self::IDOR);

        $res = $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertOk();
        $res->assertJson(['ok' => true, 'version' => 1, 'sentences' => 3, 'warning' => false]);

        $row = DB::table('module_explanations')->where('user_id', $s['userId'])->first();
        $this->assertSame(self::GOOD, $row->explanation);
        $this->assertSame(1, (int) $row->version);
        $this->assertSame(mb_strlen(self::GOOD), (int) $row->char_count);
        $this->assertSame(3, (int) $row->sentence_count);

        // The text lives only in this table: events carry counts, never the words.
        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'penjelasan_dikirim')->get();
        $this->assertCount(1, $events);
        $this->assertSame(
            ['tahap' => 'jelaskan', 'sentences' => 3, 'explanation_chars' => mb_strlen(self::GOOD), 'version' => 1],
            json_decode((string) $events[0]->payload_json, true)
        );
        foreach (DB::table('learning_events')->where('user_id', $s['userId'])->pluck('payload_json') as $payload) {
            $this->assertStringNotContainsString('Celah ini terjadi', (string) $payload);
        }
    }

    public function test_versions_only_grow_and_stop_at_five(): void
    {
        $s = $this->createStudentSession('jl5');
        $this->solved($s['userId'], self::IDOR);

        for ($v = 1; $v <= 5; $v++) {
            $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD." Revisi ke-{$v} ditambahkan di sini."])->assertOk()->assertJson(['version' => $v]);
        }
        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertStatus(409)->assertJson(['code' => 'EXPLANATION_VERSION_LIMIT']);

        $this->assertSame(5, DB::table('module_explanations')->where('user_id', $s['userId'])->count());
        // Earlier versions are never overwritten.
        $this->assertStringContainsString('Revisi ke-1', (string) DB::table('module_explanations')->where('user_id', $s['userId'])->where('version', 1)->value('explanation'));
    }

    public function test_the_latest_version_is_shown_when_the_page_is_opened_again(): void
    {
        $s = $this->createStudentSession('jl6');
        $this->solved($s['userId'], self::IDOR);
        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertOk();
        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD.' Tambahan terakhir yang lebih lengkap.'])->assertOk();

        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        $this->assertStringContainsString('Tambahan terakhir yang lebih lengkap.', $html);
        $this->assertStringContainsString('data-aksi="lanjut"', $html);
        $this->assertStringContainsString('Selesai, kembali ke Tantangan', $html);
        $this->assertStringNotContainsString('data-aksi="kirim"', $html);
        $this->assertStringContainsString('data-ubah', $html);
        $this->assertMatchesRegularExpression('/data-versi="2"/', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_the_validation_rules(): void
    {
        $s = $this->createStudentSession('jl7');
        $this->solved($s['userId'], self::IDOR);
        $check = fn (array $body) => $this->save($s['token'], self::IDOR, $body);

        $check([])->assertStatus(422);
        $check(['explanation' => ''])->assertStatus(422);
        $check(['explanation' => ['bukan', 'teks']])->assertStatus(422);
        $check(['explanation' => 'Hanya satu kalimat yang cukup panjang untuk melewati batas karakter minimum saja.'])
            ->assertStatus(422)->assertJson(['code' => 'EXPLANATION_TOO_SHORT']);
        $check(['explanation' => 'Satu kalimat. Dua kalimat. Tiga kalimat.'])->assertStatus(422);
        $check(['explanation' => str_repeat('Kalimat yang cukup panjang untuk dihitung. ', 40)])->assertStatus(422);
        $this->assertSame(0, DB::table('module_explanations')->where('user_id', $s['userId'])->count());

        // More than five sentences is allowed, with a warning.
        $long = 'Satu kalimat yang cukup. Dua kalimat yang cukup. Tiga kalimat yang cukup. Empat kalimat yang cukup. Lima kalimat yang cukup. Enam kalimat yang cukup.';
        $check(['explanation' => $long])->assertOk()->assertJson(['sentences' => 6, 'warning' => true]);
    }

    public function test_control_characters_are_removed_and_the_text_is_trimmed(): void
    {
        $s = $this->createStudentSession('jl8');
        $this->solved($s['userId'], self::IDOR);

        $this->save($s['token'], self::IDOR, ['explanation' => "  \x00".self::GOOD."\x07  "])->assertOk();

        $this->assertSame(self::GOOD, DB::table('module_explanations')->where('user_id', $s['userId'])->value('explanation'));
    }

    public function test_an_explanation_belongs_to_its_author_and_is_shown_escaped(): void
    {
        $a = $this->createStudentSession('jl9a');
        $b = $this->createStudentSession('jl9b');
        $this->solved($a['userId'], self::IDOR);
        $this->solved($b['userId'], self::IDOR);

        $xss = '<script>alert(1)</script> Celah ini terjadi karena kueri tidak memeriksa pemilik. Penyerang dapat membaca data orang lain. Perbaikannya memeriksa pemilik di server.';
        $this->save($a['token'], self::IDOR, ['explanation' => $xss, 'user_id' => $b['userId']])->assertOk();

        $this->assertSame(1, DB::table('module_explanations')->where('user_id', $a['userId'])->count());
        $this->assertSame(0, DB::table('module_explanations')->where('user_id', $b['userId'])->count());

        $mine = $this->page($a['token'], self::IDOR)->assertOk()->getContent();
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $mine);
        $this->assertStringNotContainsString('<script>alert(1)', $mine);

        $theirs = $this->page($b['token'], self::IDOR)->assertOk()->getContent();
        $this->assertStringNotContainsString('alert(1)', $theirs);
        $this->assertStringContainsString('data-aksi="kirim"', $theirs);
    }

    public function test_saving_is_rate_limited_per_hour(): void
    {
        putenv('JELASKAN_MAX_PER_HOUR=2');
        try {
            $s = $this->createStudentSession('jl10');
            $this->solved($s['userId'], self::IDOR);
            $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertOk();
            $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD.' Dua.'])->assertOk();
            $res = $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD.' Tiga.'])->assertStatus(429);
            $this->assertNotEmpty($res->headers->get('Retry-After'));
            $this->assertSame(2, DB::table('module_explanations')->where('user_id', $s['userId'])->count());
        } finally {
            putenv('JELASKAN_MAX_PER_HOUR');
        }
    }

    public function test_no_ai_is_called_while_opening_or_saving(): void
    {
        $this->mock(AiGatewayService::class, function ($mock): void {
            $mock->shouldNotReceive('sendMessage');
            $mock->shouldNotReceive('composeChallenge');
            $mock->shouldNotReceive('requestHintGuidance');
        });
        $s = $this->createStudentSession('jl11');
        $this->solved($s['userId'], self::IDOR);
        $queriesBefore = DB::table('ai_queries')->count();

        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();
        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertOk();

        $this->assertSame($queriesBefore, DB::table('ai_queries')->count());
        $this->assertSame(0, DB::table('ai_conversations')->where('user_id', $s['userId'])->count());
        // The page promises nothing automatic: it only says a lecturer can read it.
        $this->assertStringContainsString('dosen', mb_strtolower($html));
        $this->assertDoesNotMatchRegularExpression('/\b(dinilai oleh ai|penilaian otomatis|skor ai)\b/i', $html);
    }

    public function test_opening_records_one_module_event_and_the_replay_has_its_own_endpoint(): void
    {
        $s = $this->createStudentSession('jl12');
        $this->solved($s['userId'], self::IDOR);
        $this->page($s['token'], self::IDOR)->assertOk();

        $opened = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'modul_dibuka')->get();
        $this->assertCount(1, $opened);
        $this->assertSame(['tahap' => 'jelaskan'], json_decode((string) $opened[0]->payload_json, true));

        $steps = substr_count($this->page($s['token'], self::IDOR)->getContent(), 'data-langkah="');
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::IDOR.'/modul/jelaskan/animasi-selesai', ['steps' => $steps, 'durationSeconds' => 12])
            ->assertOk();
        $done = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'langkah_animasi_selesai')->first();
        $this->assertSame(['tahap' => 'jelaskan', 'steps' => $steps, 'duration_seconds' => 12], json_decode((string) $done->payload_json, true));

        // Only the known stages are accepted.
        $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::IDOR.'/modul/apa-saja/animasi-selesai', ['steps' => $steps, 'durationSeconds' => 1])
            ->assertStatus(404);
    }

    public function test_the_next_steps_lead_here_and_perbaiki_can_be_skipped(): void
    {
        $s = $this->createStudentSession('jl13');
        $this->solved($s['userId'], self::IDOR);
        $this->solved($s['userId'], '00-pengenalan-http');
        $cookie = fn (string $path) => $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get($path)->assertOk()->getContent();

        // Perbaiki: a skip link (no Analisis Kode points) and "next" now points to Jelaskan.
        $perbaiki = $cookie('/tantangan/'.self::IDOR.'/perbaiki');
        $this->assertStringContainsString('data-lewati', $perbaiki);
        $this->assertStringContainsString('href="/tantangan/'.self::IDOR.'/jelaskan"', $perbaiki);
        $this->assertStringContainsString('data-next="/tantangan/'.self::IDOR.'/jelaskan"', $perbaiki);

        // Lab: a challenge without a Perbaiki step goes straight to Jelaskan.
        $this->assertStringContainsString('data-next="/tantangan/00-pengenalan-http/jelaskan"', $cookie('/tantangan/00-pengenalan-http/lab'));
        $this->assertStringContainsString('data-next="/tantangan/'.self::IDOR.'/perbaiki"', $cookie('/tantangan/'.self::IDOR.'/lab'));
    }

    public function test_the_scripts_are_local_and_safe(): void
    {
        $s = $this->createStudentSession('jl14');
        $this->solved($s['userId'], self::IDOR);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        foreach (['/js/kalimat.js', '/js/jelaskan.js', '/js/modul-pahami.js'] as $asset) {
            $this->assertStringContainsString($asset, $html);
            $this->assertFileExists(public_path(ltrim($asset, '/')));
        }
        $this->assertStringContainsString('maxlength="1200"', $html);
        foreach (['js/jelaskan.js', 'js/kalimat.js'] as $js) {
            $this->assertStringNotContainsString('innerHTML', (string) file_get_contents(public_path($js)));
        }
    }

    public function test_deleting_a_user_removes_their_explanations(): void
    {
        $s = $this->createStudentSession('jl15');
        $this->solved($s['userId'], self::IDOR);
        $this->save($s['token'], self::IDOR, ['explanation' => self::GOOD])->assertOk();

        DB::table('users')->where('id', $s['userId'])->delete();

        $this->assertSame(0, DB::table('module_explanations')->where('user_id', $s['userId'])->count());
    }
}
