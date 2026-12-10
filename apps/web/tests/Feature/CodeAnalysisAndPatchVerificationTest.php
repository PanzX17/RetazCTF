<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeScoringService;
use App\Services\ClassService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class CodeAnalysisAndPatchVerificationTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    /**
     * @return array{lecturerCtx: array<string, mixed>, studentCtx: array<string, mixed>, sessionToken: string}
     */
    private function createAuthenticatedStudent(): array
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.f5.{$suffix}@kampus.ac.id";
        $studentEmail = "mhs.f5.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen Pengampu Fase 5',
            'googleSub' => "sub-{$lecturerEmail}",
        ]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);
        $auth->saveOnboardingConsent($dosenCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);

        $createdClass = $classes->createClassForLecturer($dosenCtx, [
            'name' => 'Kelas Praktikum Analisis Kode',
            'period' => 'Genap 2026/2027',
        ]);
        $createdToken = $classes->createJoinTokenForClass($dosenCtx, [
            'classId' => $createdClass['id'],
            'expiresInHours' => 24,
            'maxUses' => 10,
        ]);

        $mhsLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Analisis Uji',
            'googleSub' => "sub-{$studentEmail}",
            'pendingJoinTokenId' => $createdToken['token']['id'],
        ]);
        $sessionToken = (string) $mhsLogin['sessionToken'];
        $studentCtx = $auth->validateSessionToken($sessionToken);
        $auth->saveOnboardingConsent($studentCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $studentCtx = $auth->validateSessionToken($sessionToken);

        $scoring = app(ChallengeScoringService::class);
        $scoring->listPublishedChallengesForUser((string) $studentCtx['user']['id']);

        return [
            'lecturerCtx' => $dosenCtx,
            'studentCtx' => $studentCtx,
            'sessionToken' => $sessionToken,
        ];
    }

    public function test_rejects_code_analysis_before_flag_is_solved(): void
    {
        $users = $this->createAuthenticatedStudent();
        $scoring = app(ChallengeScoringService::class);
        $challengeId = '02-pencarian-pantul-xss';

        $outcome = $scoring->submitCodeAnalysis(
            $users['studentCtx'],
            $challengeId,
            [
                'submission_type' => 'line_explanation',
                'target_file' => 'src/cari.php',
                'vulnerable_line' => 15,
                'explanation' => 'Baris ini mencetak masukan pengguna tanpa htmlspecialchars.',
            ]
        );

        $this->assertFalse($outcome['ok']);
        $this->assertSame(403, $outcome['statusCode']);
        $this->assertSame('PREREQUISITE_NOT_MET', $outcome['code']);
    }

    public function test_jalur1_line_explanation_is_verified_without_points_or_badge(): void
    {
        $users = $this->createAuthenticatedStudent();
        $scoring = app(ChallengeScoringService::class);
        $studentId = (string) $users['studentCtx']['user']['id'];
        $challengeId = '02-pencarian-pantul-xss';

        // Simulasikan penyelesaian flag terlebih dahulu
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $studentId,
            'challenge_id' => $challengeId,
            'base_points' => 100,
            'highest_hint_level' => 1,
            'hint_deduction_ratio' => 0.10,
            'code_analysis_points' => 0,
            'final_score' => 90,
            'solved_at' => $nowStr,
            'correlation_id' => (string) Str::uuid(),
            'updated_at' => $nowStr,
        ]);

        // Kirim analisis Jalur 1 yang valid
        $outcome = $scoring->submitCodeAnalysis(
            $users['studentCtx'],
            $challengeId,
            [
                'submission_type' => 'line_explanation',
                'target_file' => 'src/cari.php',
                'vulnerable_line' => 15,
                'explanation' => 'Baris 15 mencetak masukan query langsung ke peramban tanpa sanitasi htmlspecialchars sehingga rentan XSS pantulan.',
            ]
        );

        $this->assertTrue($outcome['ok']);
        $this->assertTrue($outcome['passed']);
        $this->assertSame('passed', $outcome['status']);
        // T-22: Jalur 1 menilai pemahaman tetapi tidak memberi poin A.
        $this->assertSame(0, $outcome['pointsAwarded']);
        $this->assertSame(90, $outcome['finalScore']);

        // Periksa rekaman pada tabel challenge_patches
        $patchRow = DB::table('challenge_patches')
            ->where('user_id', $studentId)
            ->where('challenge_id', $challengeId)
            ->first();
        $this->assertNotNull($patchRow);
        $this->assertSame('line_explanation', $patchRow->submission_type);
        $this->assertSame('passed', $patchRow->status);
        $this->assertSame(15, (int) $patchRow->vulnerable_line);

        // T-22: lencana penguasaan hanya untuk patch yang lulus verifikasi (Jalur 2).
        $this->assertSame(0, DB::table('user_badges')->where('user_id', $studentId)->where('badge_code', "mastery:{$challengeId}")->count());
    }

    public function test_jalur1_rejects_explanation_under_20_chars(): void
    {
        $users = $this->createAuthenticatedStudent();
        $scoring = app(ChallengeScoringService::class);
        $studentId = (string) $users['studentCtx']['user']['id'];
        $challengeId = '02-pencarian-pantul-xss';

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $studentId,
            'challenge_id' => $challengeId,
            'base_points' => 100,
            'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0.0,
            'code_analysis_points' => 0,
            'final_score' => 100,
            'solved_at' => $nowStr,
            'correlation_id' => (string) Str::uuid(),
            'updated_at' => $nowStr,
        ]);

        $this->expectException(AppErrorException::class);
        $this->expectExceptionMessage('minimal 20 karakter');

        $scoring->submitCodeAnalysis(
            $users['studentCtx'],
            $challengeId,
            [
                'submission_type' => 'line_explanation',
                'target_file' => 'src/cari.php',
                'vulnerable_line' => 15,
                'explanation' => 'Ini XSS.',
            ]
        );
    }

    public function test_jalur2_patch_diff_verification_and_security_limits(): void
    {
        $users = $this->createAuthenticatedStudent();
        $scoring = app(ChallengeScoringService::class);
        $studentId = (string) $users['studentCtx']['user']['id'];
        $challengeId = '03-dokumen-idor';

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $studentId,
            'challenge_id' => $challengeId,
            'base_points' => 100,
            'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0.0,
            'code_analysis_points' => 0,
            'final_score' => 100,
            'solved_at' => $nowStr,
            'correlation_id' => (string) Str::uuid(),
            'updated_at' => $nowStr,
        ]);

        // 1. Tolak diff yang melebihi 10 KB
        $largeDiff = str_repeat("# baris panjang\n", 800);
        try {
            $scoring->submitCodeAnalysis(
                $users['studentCtx'],
                $challengeId,
                [
                    'submission_type' => 'patch',
                    'target_file' => 'src/dokumen.php',
                    'patch_diff' => $largeDiff,
                ]
            );
            $this->fail('Seharusnya menolak patch melebihi 10 KB.');
        } catch (AppErrorException $e) {
            $this->assertSame('PATCH_TOO_LARGE', $e->errorCode);
        }

        // 2. Patch referensi yang valid
        $refPatch = "--- a/src/dokumen.php\n+++ b/src/dokumen.php\n@@ -52,4 +52,4 @@\n // Baris 49: Celah IDOR\n-\$stmt = \$pdo->prepare('SELECT id, title, content, owner_user_id FROM evaluation_documents WHERE id = :id');\n+\$stmt = \$pdo->prepare('SELECT id, title, content, owner_user_id FROM evaluation_documents WHERE id = :id AND owner_user_id = :uid');\n";
        $outcome = $scoring->submitCodeAnalysis(
            $users['studentCtx'],
            $challengeId,
            [
                'submission_type' => 'patch',
                'target_file' => 'src/dokumen.php',
                'patch_diff' => $refPatch,
            ]
        );

        $this->assertTrue($outcome['ok']);
        $this->assertTrue($outcome['passed']);
        $this->assertSame(50, $outcome['pointsAwarded']);
        $this->assertSame(150, $outcome['finalScore']); // 100 + 50 = 150
    }

    public function test_api_routes_for_analysis_files_and_submission(): void
    {
        $users = $this->createAuthenticatedStudent();
        $challengeId = '02-pencarian-pantul-xss';
        $studentId = (string) $users['studentCtx']['user']['id'];

        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');
        DB::table('user_scores')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $studentId,
            'challenge_id' => $challengeId,
            'base_points' => 100,
            'highest_hint_level' => 0,
            'hint_deduction_ratio' => 0.0,
            'code_analysis_points' => 0,
            'final_score' => 100,
            'solved_at' => $nowStr,
            'correlation_id' => (string) Str::uuid(),
            'updated_at' => $nowStr,
        ]);

        // GET /api/challenges/{challengeId}/analysis/files
        $resFiles = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $users['sessionToken'])
            ->getJson("/api/challenges/{$challengeId}/analysis/files");

        $resFiles->assertStatus(200);
        $resFiles->assertJsonPath('ok', true);
        $resFiles->assertJsonStructure(['ok', 'challengeId', 'files']);

        // POST /api/challenges/{challengeId}/analysis/submit
        $resSubmit = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $users['sessionToken'])
            ->postJson("/api/challenges/{$challengeId}/analysis/submit", [
                'submission_type' => 'line_explanation',
                'target_file' => 'src/cari.php',
                'vulnerable_line' => 15,
                'explanation' => 'Baris 15 mencetak query secara langsung tanpa pembersihan karakter khusus HTML.',
            ]);

        $resSubmit->assertStatus(200);
        $resSubmit->assertJsonPath('ok', true);
        $resSubmit->assertJsonPath('passed', true);
        $resSubmit->assertJsonPath('pointsAwarded', 0);
    }
}
