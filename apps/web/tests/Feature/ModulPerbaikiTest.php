<?php

declare(strict_types=1);

namespace Tests\Feature;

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
 * Sub-stage 7: the Perbaiki screen (edit the code, the browser builds the diff, the sandbox verifies it).
 */
class ModulPerbaikiTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const IDOR = '03-dokumen-idor';

    /**
     * Challenges whose patch the sandbox can verify (JSON test specs and PHP code).
     *
     * @return list<array{string, string}>
     */
    public static function bundled(): array
    {
        return [
            ['02-pencarian-pantul-xss', 'src/cari.php'],
            ['03-dokumen-idor', 'src/dokumen.php'],
            ['04-masuk-tanpa-sandi-sqli', 'src/login.php'],
            ['07-kata-sandi-tersimpan-lemah', 'src/auth.php'],
        ];
    }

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
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan/'.$id.'/perbaiki');
    }

    private function source(string $id, string $file): string
    {
        return (string) file_get_contents(base_path('../../challenges/'.$id.'/'.$file));
    }

    public function test_the_screen_serves_the_redacted_source_in_an_editable_field(): void
    {
        $s = $this->createStudentSession('pb1');
        $this->solved($s['userId'], self::IDOR);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        $this->assertStringContainsString('data-kode', $html);
        $this->assertStringContainsString('data-path="src/dokumen.php"', $html);
        $this->assertStringContainsString(e('$stmt = $pdo->prepare('), $html);
        // The annotation line is blanked, but the line count stays the same as the real file.
        $this->assertStringNotContainsString('Celah IDOR', $html);
        $this->assertDoesNotMatchRegularExpression('/Baris\s+\d+\s*:/i', $html);
        preg_match('/<textarea[^>]*data-kode[^>]*>(.*?)<\/textarea>/s', $html, $m);
        $this->assertSame(
            substr_count($this->source(self::IDOR, 'src/dokumen.php'), "\n"),
            // A textarea drops its first newline, so the page writes one extra; strip it like the browser.
            substr_count((string) preg_replace('/^\R/', '', html_entity_decode($m[1])), "\n")
        );
    }

    public function test_the_screen_keeps_the_module_screen_rules(): void
    {
        $s = $this->createStudentSession('pb2');
        $this->solved($s['userId'], self::IDOR);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        foreach (['kode', 'perubahan', 'hasil'] as $block) {
            $this->assertStringContainsString('data-blok="'.$block.'"', $html);
        }
        $this->assertStringContainsString('data-aksi="verifikasi"', $html);
        $this->assertStringContainsString('Verifikasi perbaikan', $html);
        $this->assertSame(1, preg_match_all('/aria-current="step"/', $html));
        $this->assertMatchesRegularExpression('/aria-current="step"[^>]*>\s*(?:<[^>]+>\s*)*Perbaiki/s', $html);
        $this->assertModulScreenRules($html, 3, true);
    }

    /**
     * @dataProvider bundled
     */
    public function test_no_page_carries_the_answer_key_or_the_reference_patch_and_every_flag_shaped_text_comes_from_the_source(string $id, string $file): void
    {
        $s = $this->createStudentSession('pb3');
        $this->solved($s['userId'], $id);
        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertStringNotContainsString('vulnerableLines', $html);
        $this->assertStringNotContainsString('vulnerable_lines', $html);
        $this->assertDoesNotMatchRegularExpression('/Baris\s+\d+(\s*-\s*\d+)?\s*:/i', $html);

        $source = $this->source($id, $file);
        preg_match_all('/KANCIL\{[^}]*\}/', $html, $found);
        foreach ($found[0] as $flagShaped) {
            $this->assertStringContainsString($flagShaped, $source, "Pola flag di halaman tidak berasal dari {$file}.");
        }

        // The reference solution's added lines must not appear.
        $patch = (string) file_get_contents(base_path('../../challenges/'.$id.'/tests/reference.patch'));
        $this->assertNotSame('', $patch, 'Setiap tantangan yang bisa diperbaiki punya patch referensi untuk dibandingkan.');
        foreach (preg_split('/\R/', $patch) ?: [] as $line) {
            if (str_starts_with($line, '+') && ! str_starts_with($line, '+++') && strlen(trim($line)) > 12) {
                $this->assertStringNotContainsString(e(substr($line, 1)), $html, 'Baris solusi referensi muncul di halaman.');
            }
        }
    }

    public function test_the_screen_needs_the_flag_first_and_a_challenge_with_source_code(): void
    {
        $s = $this->createStudentSession('pb4');

        $this->page($s['token'], self::IDOR)->assertRedirect('/tantangan/'.self::IDOR.'/lab');

        $content = 'uji-perbaiki-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($content))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->page($s['token'], $content)->assertStatus(404);
        $this->page($s['token'], 'tidak-ada-ini')->assertStatus(404);

        $draft = 'uji-draf-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($draft, 'draft'))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $this->page($s['token'], $draft)->assertStatus(404);

        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->get('/tantangan/'.self::IDOR.'/perbaiki')->assertRedirect('/?masuk=1');
    }

    public function test_the_last_patch_result_is_shown_and_a_passed_patch_moves_on(): void
    {
        $s = $this->createStudentSession('pb5');
        $this->solved($s['userId'], self::IDOR);
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('challenge_patches')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $s['userId'], 'challenge_id' => self::IDOR, 'submission_type' => 'patch',
            'target_file' => 'src/dokumen.php', 'vulnerable_line' => null, 'explanation' => null, 'patch_diff' => "--- a/x\n+++ b/x\n",
            'exploit_passed' => 0, 'functional_passed' => 1, 'status' => 'failed', 'feedback' => 'Celah masih terbuka pada kueri.',
            'correlation_id' => (string) Str::uuid(), 'created_at' => $now,
        ]);

        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-uji="eksploit"[^>]*data-hasil="gagal"/', $html);
        $this->assertMatchesRegularExpression('/data-uji="fungsi"[^>]*data-hasil="lulus"/', $html);
        $this->assertStringContainsString('Celah masih terbuka pada kueri.', $html);
        $this->assertStringContainsString('data-aksi="verifikasi"', $html);

        DB::table('challenge_patches')->where('user_id', $s['userId'])->update(['exploit_passed' => 1, 'status' => 'passed', 'feedback' => 'Patch menutup celah.']);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();
        $this->assertStringContainsString('data-aksi="lanjut"', $html);
        $this->assertStringContainsString('Lanjut ke Jelaskan', $html);
        $this->assertStringNotContainsString('data-aksi="verifikasi"', $html);
    }

    public function test_opening_the_screen_records_one_module_event(): void
    {
        $s = $this->createStudentSession('pb6');
        $this->solved($s['userId'], self::IDOR);
        $this->page($s['token'], self::IDOR)->assertOk();

        $events = DB::table('learning_events')->where('user_id', $s['userId'])->where('event_type', 'modul_dibuka')->get();
        $this->assertCount(1, $events);
        $this->assertSame(['tahap' => 'perbaiki'], json_decode((string) $events[0]->payload_json, true));
    }

    public function test_the_scripts_are_local_and_the_screen_has_no_old_decorative_parts(): void
    {
        $s = $this->createStudentSession('pb7');
        $this->solved($s['userId'], self::IDOR);
        $html = $this->page($s['token'], self::IDOR)->assertOk()->getContent();

        foreach (['/css/perbaiki.css', '/js/diff.js', '/js/perbaiki.js'] as $asset) {
            $this->assertStringContainsString($asset, $html);
            $this->assertFileExists(public_path(ltrim($asset, '/')));
        }
        preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $m);
        foreach (['thought-line', 'lattice-loader', 'prompt-bar', 'confirm('] as $old) {
            $this->assertStringNotContainsString($old, $m[1]);
        }
        foreach (['js/perbaiki.js', 'js/diff.js'] as $js) {
            $code = (string) file_get_contents(public_path($js));
            $this->assertStringNotContainsString('innerHTML', $code);
            $this->assertStringNotContainsString('confirm(', $code);
        }
    }

    public function test_the_analysis_files_api_no_longer_hands_out_the_answer_key(): void
    {
        $s = $this->createStudentSession('pb8');
        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->getJson('/api/challenges/'.self::IDOR.'/analysis/files')->assertOk();

        $this->assertStringNotContainsString('vulnerableLines', (string) $res->getContent());
        $this->assertSame(['ok', 'challengeId', 'files'], array_values(array_intersect(['ok', 'challengeId', 'files'], array_keys($res->json()))));
        foreach ($res->json('files') as $file) {
            $keys = array_keys($file);
            sort($keys);
            $this->assertSame(['content', 'language', 'path'], $keys);
            $this->assertDoesNotMatchRegularExpression('/Baris\s+\d+\s*:/i', (string) $file['content']);
            $this->assertNotSame('', (string) $file['content']);
        }
    }

    public function test_the_lab_leads_to_perbaiki_for_a_challenge_with_source_code_only(): void
    {
        $s = $this->createStudentSession('pb9');
        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.self::IDOR.'/lab')->assertOk()->getContent();
        $this->assertStringContainsString('data-next="/tantangan/'.self::IDOR.'/perbaiki"', $html);

        $content = 'uji-perbaiki-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($content))->assertRedirect('/pintu-uji-rahasia/tantangan');
        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.$content.'/lab')->assertOk()->getContent();
        $this->assertStringNotContainsString('/perbaiki"', $html);
    }

    /**
     * @return list<array{string}>
     */
    public static function notVerifiable(): array
    {
        return [['00-pengenalan-http'], ['01-berkas-cadangan-terlupa']];
    }

    /**
     * @dataProvider notVerifiable
     */
    public function test_a_challenge_whose_patch_cannot_be_verified_has_no_perbaiki_step(string $id): void
    {
        $s = $this->createStudentSession('pb10');
        $this->solved($s['userId'], $id);

        // Its test specs are placeholder .txt files, so the runner could only ever answer "rejected".
        $this->page($s['token'], $id)->assertStatus(404);

        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->get('/tantangan/'.$id.'/lab')->assertOk()->getContent();
        // With no Perbaiki step the Lab leads straight to Jelaskan.
        $this->assertStringContainsString('data-next="/tantangan/'.$id.'/jelaskan"', $html);
        $this->assertStringNotContainsString('/perbaiki"', $html);
    }
}
