<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ChallengeDescriptorService;
use App\Services\ChallengeScoringService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

/**
 * T-22: Analisis Kode points (A) are only for a patch that passed verification, line guesses are
 * rate limited, and the base points per level come from one place.
 */
class CodeAnalysisScoringTest extends IsolatedTestCase
{
    use CreatesStudentSession;
    use SyncsBundledChallenges;

    private const XSS = '02-pencarian-pantul-xss';

    private const IDOR = '03-dokumen-idor';

    private function solved(string $userId, string $challengeId, int $final = 90): void
    {
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'challenge_id' => $challengeId,
            'base_points' => 100, 'highest_hint_level' => 1, 'hint_deduction_ratio' => 0.10,
            'code_analysis_points' => 0, 'final_score' => $final, 'solved_at' => $now,
            'correlation_id' => (string) Str::uuid(), 'updated_at' => $now,
        ]);
    }

    /** @return array<string, mixed> */
    private function line(int $line, ?string $explanation = null): array
    {
        return [
            'submission_type' => 'line_explanation',
            'target_file' => 'src/cari.php',
            'vulnerable_line' => $line,
            'explanation' => $explanation ?? 'Baris ini mencetak masukan pengguna tanpa htmlspecialchars sehingga rentan XSS pantulan.',
        ];
    }

    private function refPatch(): string
    {
        return "--- a/src/dokumen.php\n+++ b/src/dokumen.php\n@@ -52,4 +52,4 @@\n // Baris 49: Celah IDOR\n-\$stmt = \$pdo->prepare('SELECT id, title, content, owner_user_id FROM evaluation_documents WHERE id = :id');\n+\$stmt = \$pdo->prepare('SELECT id, title, content, owner_user_id FROM evaluation_documents WHERE id = :id AND owner_user_id = :uid');\n";
    }

    public function test_a_correct_line_and_explanation_earns_no_points_and_no_badge(): void
    {
        $s = $this->createStudentSession('ca1');
        $this->solved($s['userId'], self::XSS);

        $out = app(ChallengeScoringService::class)->submitCodeAnalysis($s['ctx'], self::XSS, $this->line(15));

        $this->assertTrue($out['ok']);
        $this->assertTrue($out['passed']);
        $this->assertSame(0, $out['pointsAwarded']);
        $this->assertNull($out['badgeAwarded']);
        $this->assertSame(90, $out['finalScore']);

        $score = DB::table('user_scores')->where('user_id', $s['userId'])->first();
        $this->assertSame(0, (int) $score->code_analysis_points);
        $this->assertSame(90, (int) $score->final_score);
        $this->assertSame(0, DB::table('user_badges')->where('user_id', $s['userId'])->where('badge_code', 'like', 'mastery:%')->count());

        // The explanation is still kept for the Evaluator and the Jelaskan screen.
        $row = DB::table('challenge_patches')->where('user_id', $s['userId'])->first();
        $this->assertSame('line_explanation', $row->submission_type);
        $this->assertNotEmpty($row->explanation);
    }

    public function test_a_patch_that_passed_verification_earns_the_points_once(): void
    {
        $s = $this->createStudentSession('ca2');
        $this->solved($s['userId'], self::IDOR);
        $scoring = app(ChallengeScoringService::class);
        $submission = ['submission_type' => 'patch', 'target_file' => 'src/dokumen.php', 'patch_diff' => $this->refPatch()];

        $first = $scoring->submitCodeAnalysis($s['ctx'], self::IDOR, $submission);
        $this->assertTrue($first['passed']);
        $this->assertSame(50, $first['pointsAwarded']);
        $this->assertSame(140, $first['finalScore']); // 90 + 50
        $this->assertSame('mastery:'.self::IDOR, $first['badgeAwarded']);

        $again = $scoring->submitCodeAnalysis($s['ctx'], self::IDOR, $submission);
        $this->assertSame(140, $again['finalScore']);
        $this->assertSame(1, DB::table('user_badges')->where('user_id', $s['userId'])->where('badge_code', 'mastery:'.self::IDOR)->count());
        $this->assertSame(140, (int) DB::table('user_scores')->where('user_id', $s['userId'])->value('final_score'));
    }

    public function test_line_guesses_are_rate_limited_per_user_and_challenge(): void
    {
        $a = $this->createStudentSession('ca3a');
        $b = $this->createStudentSession('ca3b');
        $this->solved($a['userId'], self::XSS);
        $this->solved($b['userId'], self::XSS);
        $scoring = app(ChallengeScoringService::class);

        for ($i = 1; $i <= 5; $i++) {
            $out = $scoring->submitCodeAnalysis($a['ctx'], self::XSS, $this->line(100 + $i));
            $this->assertTrue($out['ok']);
            $this->assertFalse($out['passed']);
        }

        $blocked = $scoring->submitCodeAnalysis($a['ctx'], self::XSS, $this->line(15));
        $this->assertFalse($blocked['ok']);
        $this->assertSame(429, $blocked['statusCode']);
        $this->assertSame('CODE_ANALYSIS_RATE_LIMITED', $blocked['code']);
        $this->assertGreaterThan(0, $blocked['retryAfterSeconds']);
        // The blocked attempt was not verified and not stored.
        $this->assertSame(5, DB::table('challenge_patches')->where('user_id', $a['userId'])->count());

        // Another student is not affected.
        $other = $scoring->submitCodeAnalysis($b['ctx'], self::XSS, $this->line(15));
        $this->assertTrue($other['passed']);
    }

    public function test_the_http_response_carries_retry_after_when_throttled(): void
    {
        $s = $this->createStudentSession('ca4');
        $this->solved($s['userId'], self::XSS);

        for ($i = 1; $i <= 5; $i++) {
            $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
                ->postJson('/api/challenges/'.self::XSS.'/analysis/submit', $this->line(100 + $i))->assertOk();
        }
        $res = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])
            ->postJson('/api/challenges/'.self::XSS.'/analysis/submit', $this->line(15));

        $res->assertStatus(429)->assertJson(['code' => 'CODE_ANALYSIS_RATE_LIMITED']);
        $this->assertNotEmpty($res->headers->get('Retry-After'));
    }

    public function test_patch_submissions_are_not_counted_against_the_line_guess_limit(): void
    {
        $s = $this->createStudentSession('ca5');
        $this->solved($s['userId'], self::IDOR);
        $scoring = app(ChallengeScoringService::class);

        for ($i = 1; $i <= 6; $i++) {
            $out = $scoring->submitCodeAnalysis($s['ctx'], self::IDOR, ['submission_type' => 'patch', 'target_file' => 'src/dokumen.php', 'patch_diff' => $this->refPatch()]);
            $this->assertTrue($out['ok'], "kiriman patch ke-{$i}");
        }
    }

    public function test_patch_submissions_are_rate_limited_separately_from_line_guesses(): void
    {
        $s = $this->createStudentSession('ca6');
        $this->solved($s['userId'], self::IDOR);
        $scoring = app(ChallengeScoringService::class);
        $patch = ['submission_type' => 'patch', 'target_file' => 'src/dokumen.php', 'patch_diff' => $this->refPatch()];

        for ($i = 1; $i <= 10; $i++) {
            $this->assertTrue($scoring->submitCodeAnalysis($s['ctx'], self::IDOR, $patch)['ok'], "kiriman ke-{$i}");
        }

        $blocked = $scoring->submitCodeAnalysis($s['ctx'], self::IDOR, $patch);
        $this->assertFalse($blocked['ok']);
        $this->assertSame(429, $blocked['statusCode']);
        $this->assertSame('CODE_PATCH_RATE_LIMITED', $blocked['code']);
        $this->assertGreaterThan(0, $blocked['retryAfterSeconds']);
        // The blocked attempt was neither verified nor stored.
        $this->assertSame(10, DB::table('challenge_patches')->where('user_id', $s['userId'])->count());

        // Line guesses keep their own counter.
        $this->assertTrue($scoring->submitCodeAnalysis($s['ctx'], self::IDOR, [
            'submission_type' => 'line_explanation', 'target_file' => 'src/dokumen.php', 'vulnerable_line' => 5,
            'explanation' => 'Baris ini memeriksa pengguna tetapi tidak pemilik dokumen yang diminta.',
        ])['ok']);
    }

    public function test_the_patch_limit_is_documented_in_the_env_example(): void
    {
        $example = (string) file_get_contents(base_path('../../.env.example'));
        $this->assertStringContainsString('CODE_ANALYSIS_PATCH_MAX_PER_WINDOW=', $example);
        $this->assertStringContainsString('CODE_ANALYSIS_PATCH_WINDOW_SECONDS=', $example);
    }

    public function test_base_points_per_level_are_the_single_documented_scale(): void
    {
        $service = app(ChallengeDescriptorService::class);

        $this->assertSame(
            ['Pemula' => 50, 'Dasar' => 100, 'Menengah' => 200, 'Mahir' => 300, 'Ahli' => 400],
            [
                'Pemula' => $service->getBasePointsForSkillLevel('Pemula'),
                'Dasar' => $service->getBasePointsForSkillLevel('Dasar'),
                'Menengah' => $service->getBasePointsForSkillLevel('Menengah'),
                'Mahir' => $service->getBasePointsForSkillLevel('Mahir'),
                'Ahli' => $service->getBasePointsForSkillLevel('Ahli'),
            ]
        );

        $example = (string) file_get_contents(base_path('../../.env.example'));
        $this->assertStringContainsString("SCORE_BASE_AHLI=400\n", $example);
        $this->assertStringContainsString('CODE_ANALYSIS_LINE_MAX_PER_WINDOW=', $example);
        $this->assertStringContainsString('CODE_ANALYSIS_LINE_WINDOW_SECONDS=', $example);
    }

    public function test_the_php_fallback_stub_does_not_invent_points_or_badges(): void
    {
        $source = (string) file_get_contents(app_path('Services/OrchestratorClient.php'));

        $this->assertStringNotContainsString('pointsAwarded', $source);
        $this->assertStringNotContainsString('badgeAwarded', $source);
    }
}
