<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ChallengeDescriptorService;
use App\Services\ChallengeScoringService;
use App\Services\ClassService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeOrchestrator;
use Tests\Support\FlagHelper;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class ChallengeAndScoringTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    /**
     * @return array{lecturerCtx: array<string, mixed>, studentACtx: array<string, mixed>, studentBCtx: array<string, mixed>}
     */
    private function createAuthenticatedUsers(): array
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.f2.{$suffix}@kampus.ac.id";
        $studentAEmail = "mhs.a.f2.{$suffix}@mhs.kampus.ac.id";
        $studentBEmail = "mhs.b.f2.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen Pengampu Fase 2',
            'googleSub' => "sub-{$lecturerEmail}",
        ]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);
        $auth->saveOnboardingConsent($dosenCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);

        $createdClass = $classes->createClassForLecturer($dosenCtx, [
            'name' => 'Kelas Praktikum Fase 2',
            'period' => 'Genap 2026/2027',
        ]);
        $createdToken = $classes->createJoinTokenForClass($dosenCtx, [
            'classId' => $createdClass['id'],
            'expiresInHours' => 24,
            'maxUses' => 10,
        ]);

        $mhsALogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentAEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Uji A',
            'googleSub' => "sub-{$studentAEmail}",
            'pendingJoinTokenId' => $createdToken['token']['id'],
        ]);
        $mhsBLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentBEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Uji B',
            'googleSub' => "sub-{$studentBEmail}",
            'pendingJoinTokenId' => $createdToken['token']['id'],
        ]);

        $studentACtx = $auth->validateSessionToken((string) $mhsALogin['sessionToken']);
        $studentBCtx = $auth->validateSessionToken((string) $mhsBLogin['sessionToken']);
        $auth->saveOnboardingConsent($studentACtx, ['tosAccepted' => true, 'researchConsent' => true]);
        $auth->saveOnboardingConsent($studentBCtx, ['tosAccepted' => true, 'researchConsent' => false]);

        return [
            'lecturerCtx' => $dosenCtx,
            'studentACtx' => $auth->validateSessionToken((string) $mhsALogin['sessionToken']),
            'studentBCtx' => $auth->validateSessionToken((string) $mhsBLogin['sessionToken']),
        ];
    }

    public function test_loader_validates_real_descriptors_and_rejects_corrupted_descriptors_with_clear_errors(): void
    {
        $descriptorService = app(ChallengeDescriptorService::class);

        $all = $descriptorService->loadAllDescriptors();
        $this->assertGreaterThanOrEqual(4, count($all));

        // 1. Tolak deskriptor tanpa solusi referensi
        $missingRefYaml = <<<'YAML'
id: "99-rusak-tanpa-solusi"
version: "1.0.0"
title: "Tantangan Rusak Tanpa Solusi"
summary: "Ringkasan tantangan yang sengaja dirusak untuk pengujian loader."
description: "Deskripsi lengkap tantangan yang sengaja tidak memiliki referenceSolution agar ditolak oleh validator."
owaspCategory: "A01:2021 - Broken Access Control"
skillLevel: "Dasar"
learningObjectives:
  - code: "CPL-1"
    description: "Memahami pentingnya validasi skema deskriptor tantangan."
prerequisites:
  - "00-pengenalan-http"
image:
  repository: "ghcr.io/kancil-lab/99-rusak"
  tag: "1.0.0"
  digest: "sha256:0000000000000000000000000000000000000000000000000000000000000099"
resources:
  memoryMb: 128
  cpuCores: 0.5
  pidsLimit: 64
  ttlMinutes: 30
  readOnlyRootfs: true
flag:
  type: "dynamic_hmac"
  prefix: "KANCIL"
hints:
  - level: 1
    tier: "konsep"
    text: "Petunjuk konsep tingkat pertama yang cukup panjang untuk lolos batas karakter minimum."
  - level: 2
    tier: "arah"
    text: "Petunjuk arah tingkat kedua yang cukup panjang untuk lolos batas karakter minimum."
  - level: 3
    tier: "langkah"
    text: "Petunjuk langkah tingkat ketiga yang cukup panjang untuk lolos batas karakter minimum."
codeAnalysis:
  files:
    - path: "src/index.php"
      language: "php"
      description: "Berkas utama aplikasi tantangan"
  exploitTestPath: "tests/exploit.spec.txt"
  functionalTestPath: "tests/functional.spec.txt"
YAML;

        $resMissingSol = $descriptorService->validateDescriptorYaml($missingRefYaml, null, false);
        $this->assertFalse($resMissingSol['ok']);
        $this->assertStringContainsString('referenceSolution', implode(' | ', $resMissingSol['errors']));

        // 2. Tolak deskriptor dengan kurang dari 3 hint
        $validRefBlock = <<<'YAML'

referenceSolution:
  summary: "Ringkasan perbaikan referensi yang memadai untuk pengujian skema deskriptor."
  reproductionSteps:
    - "Langkah reproduksi pertama yang cukup jelas."
    - "Langkah reproduksi kedua yang cukup jelas."
  patchSummary: "Tambahkan pemeriksaan otorisasi pemilik objek di sisi server."
YAML;
        $twoHintsYaml = str_replace(
            "  - level: 3\n    tier: \"langkah\"\n    text: \"Petunjuk langkah tingkat ketiga yang cukup panjang untuk lolos batas karakter minimum.\"\n",
            '',
            $missingRefYaml.$validRefBlock
        );

        $resTwoHints = $descriptorService->validateDescriptorYaml($twoHintsYaml, null, false);
        $this->assertFalse($resTwoHints['ok']);
        $this->assertStringContainsString('3 tingkat petunjuk', implode(' | ', $resTwoHints['errors']));

        // 3. Tolak deskriptor dengan digest image tidak valid
        $badDigestYaml = str_replace(
            'sha256:0000000000000000000000000000000000000000000000000000000000000099',
            'latest-mutable-tag',
            $missingRefYaml.$validRefBlock
        );
        $resBadDigest = $descriptorService->validateDescriptorYaml($badDigestYaml, null, false);
        $this->assertFalse($resBadDigest['ok']);
        $this->assertStringContainsString('image:', implode(' | ', $resBadDigest['errors']));
    }

    public function test_rejects_another_users_flag_and_logs_security_event(): void
    {
        FakeOrchestrator::fakeSpawn();
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx, 'studentBCtx' => $studentBCtx] = $this->createAuthenticatedUsers();
        $challengeId = '01-berkas-cadangan-terlupa';

        $instanceA = $scoring->spawnStubInstance($studentACtx, $challengeId);
        $instanceB = $scoring->spawnStubInstance($studentBCtx, $challengeId);

        $this->assertArrayNotHasKey('stubSimulatedFlag', $instanceA);
        $flagA = FlagHelper::flagFor((string) $studentACtx['user']['id'], $challengeId, (string) $instanceA['id']);
        $flagB = FlagHelper::flagFor((string) $studentBCtx['user']['id'], $challengeId, (string) $instanceB['id']);
        $this->assertNotSame($flagA, $flagB);

        // Pastikan di DB hanya tersimpan flag_hash SHA-256 (64 hex), bukan flag mentah
        $dbInstanceA = DB::table('lab_instances')->where('id', $instanceA['id'])->first();
        $this->assertNotNull($dbInstanceA);
        $this->assertSame(64, strlen((string) $dbInstanceA->flag_hash));
        $this->assertNotSame($flagA, $dbInstanceA->flag_hash);
        $this->assertSame(hash('sha256', $flagA), $dbInstanceA->flag_hash);

        // Mahasiswa A mencoba mengirim flag dinamis milik Mahasiswa B -> harus ditolak 403 FOREIGN_FLAG_REJECTED
        $foreignCorrelationId = (string) Str::uuid();
        $res = $scoring->submitFlag(
            $studentACtx,
            $challengeId,
            $flagB,
            'ip-hash-test',
            $foreignCorrelationId
        );

        $this->assertFalse($res['ok']);
        $this->assertSame(403, $res['statusCode']);
        $this->assertSame('FOREIGN_FLAG_REJECTED', $res['code']);
        $this->assertSame('foreign_flag', $res['verdict']);

        $secEvent = DB::table('security_events')->where('correlation_id', $foreignCorrelationId)->first();
        $this->assertNotNull($secEvent);
        $this->assertSame('foreign_flag_submission', $secEvent->event_type);
        $this->assertSame($studentACtx['user']['id'], $secEvent->user_id);
    }

    public function test_enforces_sequential_hint_unlock_and_never_sends_unopened_hints(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx] = $this->createAuthenticatedUsers();
        $userId = (string) $studentACtx['user']['id'];
        $challengeId = '02-pencarian-pantul-xss';

        $initialDetail = $scoring->getChallengeDetailForUser($userId, $challengeId);
        $this->assertCount(3, $initialDetail['hints']);
        $this->assertNull($initialDetail['hints'][0]['text']);
        $this->assertNull($initialDetail['hints'][1]['text']);
        $this->assertNull($initialDetail['hints'][2]['text']);

        // Coba buka hint tingkat 3 sebelum tingkat 1 dan 2 -> ditolak
        try {
            $scoring->unlockHint($studentACtx, $challengeId, 3);
            $this->fail('Hint tingkat 3 tidak boleh dibuka sebelum tingkat 1 dan 2.');
        } catch (AppErrorException $e) {
            $this->assertSame(400, $e->statusCode);
            $this->assertSame('HINT_PREREQUISITE_REQUIRED', $e->errorCode);
        }

        // Coba buka hint tingkat 2 sebelum tingkat 1 -> ditolak
        try {
            $scoring->unlockHint($studentACtx, $challengeId, 2);
            $this->fail('Hint tingkat 2 tidak boleh dibuka sebelum tingkat 1.');
        } catch (AppErrorException $e) {
            $this->assertSame(400, $e->statusCode);
            $this->assertSame('HINT_PREREQUISITE_REQUIRED', $e->errorCode);
        }

        // Buka tingkat 1 -> berhasil dan hanya teks tingkat 1 yang dikirim
        $h1 = $scoring->unlockHint($studentACtx, $challengeId, 1);
        $this->assertSame(1, $h1['level']);
        $this->assertNotEmpty($h1['text']);

        $afterH1Detail = $scoring->getChallengeDetailForUser($userId, $challengeId);
        $this->assertNotNull($afterH1Detail['hints'][0]['text']);
        $this->assertNull($afterH1Detail['hints'][1]['text']);
        $this->assertNull($afterH1Detail['hints'][2]['text']);

        // Buka tingkat 2 lalu tingkat 3 secara berurutan -> berhasil
        $h2 = $scoring->unlockHint($studentACtx, $challengeId, 2);
        $this->assertSame(2, $h2['level']);
        $this->assertNotEmpty($h2['text']);

        $h3 = $scoring->unlockHint($studentACtx, $challengeId, 3);
        $this->assertSame(3, $h3['level']);
        $this->assertNotEmpty($h3['text']);
    }

    public function test_enforces_flag_submission_rate_limit_and_progressive_delay(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx] = $this->createAuthenticatedUsers();
        $challengeId = '03-dokumen-idor';

        $scoring->spawnStubInstance($studentACtx, $challengeId);

        for ($i = 1; $i <= 5; $i++) {
            $res = $scoring->submitFlag(
                $studentACtx,
                $challengeId,
                "KANCIL{flag_salah_percobaan_{$i}}"
            );
            $this->assertFalse($res['ok']);
            $this->assertSame('incorrect', $res['verdict']);
            $this->assertSame(($i - 1) * 500, $res['delayMs']);
        }

        $rateLimitCorrelationId = (string) Str::uuid();
        $res6 = $scoring->submitFlag(
            $studentACtx,
            $challengeId,
            'KANCIL{flag_salah_percobaan_6}',
            'ip-hash-test',
            $rateLimitCorrelationId
        );

        $this->assertFalse($res6['ok']);
        $this->assertSame(429, $res6['statusCode']);
        $this->assertSame('FLAG_RATE_LIMIT_EXCEEDED', $res6['code']);
        $this->assertSame('rate_limited', $res6['verdict']);

        $secEvent = DB::table('security_events')->where('correlation_id', $rateLimitCorrelationId)->first();
        $this->assertNotNull($secEvent);
        $this->assertSame('flag_rate_limit_exceeded', $secEvent->event_type);
    }

    public function test_calculates_score_strictly_matching_formula(): void
    {
        FakeOrchestrator::fakeSpawn();
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        // Uji rumus murni S = P * (1 - d_hint) + A untuk tingkat Dasar (P = 100)
        $s0 = $scoring->calculateScore(100, 0, false);
        $this->assertSame(100, $s0['basePoints']);
        $this->assertSame(0.0, $s0['hintDeductionRatio']);
        $this->assertSame(100, $s0['finalScore']);

        $s1 = $scoring->calculateScore(100, 1, false);
        $this->assertSame(0.10, $s1['hintDeductionRatio']);
        $this->assertSame(90, $s1['finalScore']);

        $s2 = $scoring->calculateScore(100, 2, false);
        $this->assertSame(0.25, $s2['hintDeductionRatio']);
        $this->assertSame(75, $s2['finalScore']);

        $s3 = $scoring->calculateScore(100, 3, false);
        $this->assertSame(0.40, $s3['hintDeductionRatio']);
        $this->assertSame(60, $s3['finalScore']);

        // Uji alur penuh end-to-end dengan pembukaan hint tingkat 1 & 2 pada tantangan Dasar (P = 100 -> S = 75)
        ['studentACtx' => $studentACtx] = $this->createAuthenticatedUsers();
        $challengeId = '01-berkas-cadangan-terlupa';

        $instance = $scoring->spawnStubInstance($studentACtx, $challengeId);
        $scoring->unlockHint($studentACtx, $challengeId, 1);
        $scoring->unlockHint($studentACtx, $challengeId, 2);

        $submitRes = $scoring->submitFlag(
            $studentACtx,
            $challengeId,
            FlagHelper::flagFor((string) $studentACtx['user']['id'], $challengeId, (string) $instance['id'])
        );

        $this->assertTrue($submitRes['ok']);
        $this->assertSame(100, $submitRes['score']['basePoints']);
        $this->assertSame(2, $submitRes['score']['highestHintLevel']);
        $this->assertSame(0.25, $submitRes['score']['hintDeductionRatio']);
        $this->assertSame(0, $submitRes['score']['codeAnalysisPoints']);
        $this->assertSame(75, $submitRes['score']['finalScore']);
    }
}
