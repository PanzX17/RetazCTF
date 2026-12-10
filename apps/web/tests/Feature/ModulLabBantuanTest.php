<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeDescriptorService;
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
 * Sub-stage 6b: the Bantuan zone of the Lab (ordered hints for both hint systems, and a plain Pemandu panel).
 */
class ModulLabBantuanTest extends IsolatedTestCase
{
    use AssertsModulScreen;
    use CreatesAdminChallenge;
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const BUNDLED = '00-pengenalan-http';

    private function page(string $token, string $id): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->get('/tantangan/'.$id.'/lab');
    }

    private function postApi(string $token, string $path, array $body): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson($path, $body);
    }

    private function contentChallenge(): string
    {
        $id = 'uji-bantu-'.bin2hex(random_bytes(3));
        $this->storeAdminChallenge($this->threeTaskPayload($id))->assertRedirect('/pintu-uji-rahasia/tantangan');

        return $id;
    }

    /** @return list<string> */
    private function bundledHintTexts(): array
    {
        $descriptor = app(ChallengeDescriptorService::class)->getDescriptorById(self::BUNDLED);

        return array_map(static fn (array $h): string => (string) $h['text'], $descriptor['hints']);
    }

    public function test_the_lab_has_three_zones_and_a_tab_for_each(): void
    {
        $s = $this->createStudentSession('bt1');
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        foreach (['misi', 'bilik', 'bantuan'] as $zone) {
            $this->assertStringContainsString('data-zona="'.$zone.'"', $html);
            $this->assertStringContainsString('data-tab="'.$zone.'"', $html);
        }
        $this->assertModulScreenRules($html);
    }

    public function test_a_challenge_without_bilik_has_the_misi_and_bantuan_tabs_only(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('bt2');
        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertStringContainsString('data-tab="bantuan"', $html);
        $this->assertStringNotContainsString('data-tab="bilik"', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_bundled_hints_start_closed_with_their_cost_and_only_the_first_can_be_opened(): void
    {
        $s = $this->createStudentSession('bt3');
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/data-petunjuk="\d"/', $html));
        foreach (['10%', '25%', '40%'] as $cost) {
            $this->assertStringContainsString($cost, $html);
        }
        foreach ($this->bundledHintTexts() as $text) {
            $this->assertStringNotContainsString(e($text), $html);
        }
        $this->assertMatchesRegularExpression('/data-buka-petunjuk[^>]*data-level="1"(?![^>]*disabled)/', $html);
        $this->assertMatchesRegularExpression('/data-buka-petunjuk[^>]*data-level="2"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/data-buka-petunjuk[^>]*data-level="3"[^>]*disabled/', $html);
    }

    public function test_a_bundled_hint_text_appears_only_after_the_student_opens_it(): void
    {
        $s = $this->createStudentSession('bt4');
        [$one, $two] = $this->bundledHintTexts();

        $this->postApi($s['token'], '/api/challenges/'.self::BUNDLED.'/hints/unlock', ['level' => 1])->assertOk();
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString(e($one), $html);
        $this->assertStringNotContainsString(e($two), $html);
        $this->assertMatchesRegularExpression('/data-petunjuk="1"[^>]*data-terbuka="true"/', $html);
        $this->assertMatchesRegularExpression('/data-buka-petunjuk[^>]*data-level="2"(?![^>]*disabled)/', $html);
    }

    public function test_task_hints_follow_the_stored_costs_and_stay_closed_until_opened(): void
    {
        $id = $this->contentChallenge();
        DB::table('hints')->where('task_id', $id.'-t1')->where('hint_level', 1)->update(['deduction_percent' => 5]);
        $s = $this->createStudentSession('bt5');
        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertSame(3, preg_match_all('/data-petunjuk="\d"/', $html));
        $this->assertStringContainsString('5%', $html);
        $this->assertStringContainsString('25%', $html);
        foreach (['Satu petunjuk satu', 'Satu petunjuk dua', 'Satu petunjuk tiga'] as $closed) {
            $this->assertStringNotContainsString($closed, $html);
        }

        $this->postApi($s['token'], "/api/challenges/{$id}/tasks/{$id}-t1/hints/unlock", ['level' => 1])->assertOk();
        $html = $this->page($s['token'], $id)->assertOk()->getContent();
        $this->assertStringContainsString('Satu petunjuk satu', $html);
        $this->assertStringNotContainsString('Satu petunjuk dua', $html);
    }

    public function test_the_hints_switch_to_the_next_task_after_a_correct_answer(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('bt6');
        $this->page($s['token'], $id)->assertOk();
        $this->postApi($s['token'], "/api/challenges/{$id}/tasks/{$id}-t1/hints/unlock", ['level' => 1])->assertOk();
        $this->postApi($s['token'], "/api/challenges/{$id}/tasks/{$id}-t1/answer", ['answer' => 'alpha'])->assertOk();

        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertStringNotContainsString('Satu petunjuk satu', $html);
        $this->assertStringNotContainsString('Dua petunjuk', $html);
        $this->assertSame(3, preg_match_all('/data-petunjuk="\d"/', $html));
    }

    public function test_when_every_task_is_done_there_are_no_hint_rows(): void
    {
        $id = $this->contentChallenge();
        $s = $this->createStudentSession('bt7');
        $this->page($s['token'], $id)->assertOk();
        foreach ([[1, 'alpha'], [2, 'bravo'], [3, 'charlie']] as [$n, $answer]) {
            $this->postApi($s['token'], "/api/challenges/{$id}/tasks/{$id}-t{$n}/answer", ['answer' => $answer])->assertOk();
        }

        $html = $this->page($s['token'], $id)->assertOk()->getContent();

        $this->assertSame(0, preg_match_all('/data-petunjuk="\d"/', $html));
        $this->assertStringContainsString('Semua tugas selesai', $html);
    }

    public function test_the_pemandu_history_is_escaped_labelled_and_free_of_billing_fields(): void
    {
        $s = $this->createStudentSession('bt8');
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        $conv = (string) Str::uuid();
        DB::insert('INSERT INTO ai_conversations (id, user_id, challenge_id, mode, status, created_at, updated_at) VALUES (?, ?, ?, "tantangan", "active", ?, ?)', [$conv, $s['userId'], self::BUNDLED, $now, $now]);
        foreach ([['user', '<script>alert(1)</script> bagaimana mulai?'], ['assistant', 'Coba amati respons peladen dulu.']] as $i => [$role, $text]) {
            DB::insert(
                'INSERT INTO ai_messages (id, conversation_id, user_id, role, content, tokens_used, rejected_by_guardrail, rejection_reason, correlation_id, created_at) VALUES (?, ?, ?, ?, ?, 7, 0, NULL, ?, ?)',
                [(string) Str::uuid(), $conv, $s['userId'], $role, $text, (string) Str::uuid(), CarbonImmutable::now('UTC')->addSeconds($i)->format('Y-m-d H:i:s.v')]
            );
        }

        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; bagaimana mulai?', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('Coba amati respons peladen dulu.', $html);
        $this->assertStringContainsString('data-peran="user"', $html);
        $this->assertStringContainsString('data-peran="assistant"', $html);
        $this->assertStringNotContainsString('tokens_used', $html);
        $this->assertModulScreenRules($html);
    }

    public function test_the_page_does_not_write_a_conversation_just_by_being_opened(): void
    {
        $s = $this->createStudentSession('bt9');
        $this->page($s['token'], self::BUNDLED)->assertOk();

        $this->assertSame(0, DB::table('ai_conversations')->where('user_id', $s['userId'])->count());
    }

    public function test_the_pemandu_panel_is_plain_and_never_sends_bilik_content(): void
    {
        $s = $this->createStudentSession('bt10');
        $html = $this->page($s['token'], self::BUNDLED)->assertOk()->getContent();
        preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $m);
        $main = $m[1];

        $this->assertStringContainsString('Pemandu', $main);
        $this->assertStringContainsString('maxlength="2000"', $main);
        $this->assertStringNotContainsString('Sertakan status bilik', $main);
        $this->assertStringNotContainsString('Minta Petunjuk Tingkat', $main);
        foreach (['<svg', 'sparkle', 'thought-line', 'avatar'] as $decor) {
            $this->assertStringNotContainsString($decor, strtolower(preg_replace('/<svg[^>]*aria-hidden="true"[^>]*>.*?<\/svg>/s', '', $main) ?? $main));
        }

        $js = (string) file_get_contents(public_path('js/lab-bantuan.js')).(string) file_get_contents(public_path('js/lab.js'));
        $this->assertStringNotContainsString('untrustedBilikContent', $js);
        $this->assertStringNotContainsString('innerHTML', $js);
        $this->assertStringNotContainsString('hints/guidance', $js);
        $this->assertStringContainsString('/js/lab-bantuan.js', $html);
    }
}
