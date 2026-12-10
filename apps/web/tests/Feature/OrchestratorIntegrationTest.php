<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\ChallengeDescriptorService;
use App\Services\ChallengeScoringService;
use App\Services\ClassService;
use App\Services\CryptoService;
use App\Services\OrchestratorClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class OrchestratorIntegrationTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    /**
     * @return array{studentACtx: array<string, mixed>, studentBCtx: array<string, mixed>}
     */
    private function createStudents(): array
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.orch.{$suffix}@kampus.ac.id";
        $studentAEmail = "mhs.orch.a.{$suffix}@mhs.kampus.ac.id";
        $studentBEmail = "mhs.orch.b.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen Orchestrator Test',
            'googleSub' => "sub-{$lecturerEmail}",
        ]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);
        $auth->saveOnboardingConsent($dosenCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);

        $createdClass = $classes->createClassForLecturer($dosenCtx, [
            'name' => 'Kelas Lab Orchestrator',
            'period' => 'Genap 2026/2027',
        ]);
        $token = $classes->createJoinTokenForClass($dosenCtx, [
            'classId' => $createdClass['id'],
            'expiresInHours' => 24,
            'maxUses' => 10,
        ]);

        $mhsALogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentAEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Orch A',
            'googleSub' => "sub-{$studentAEmail}",
            'pendingJoinTokenId' => $token['token']['id'],
        ]);
        $mhsBLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentBEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Orch B',
            'googleSub' => "sub-{$studentBEmail}",
            'pendingJoinTokenId' => $token['token']['id'],
        ]);

        $studentACtx = $auth->validateSessionToken((string) $mhsALogin['sessionToken']);
        $studentBCtx = $auth->validateSessionToken((string) $mhsBLogin['sessionToken']);
        $auth->saveOnboardingConsent($studentACtx, ['tosAccepted' => true, 'researchConsent' => true]);
        $auth->saveOnboardingConsent($studentBCtx, ['tosAccepted' => true, 'researchConsent' => true]);

        return [
            'studentACtx' => $auth->validateSessionToken((string) $mhsALogin['sessionToken']),
            'studentBCtx' => $auth->validateSessionToken((string) $mhsBLogin['sessionToken']),
            'studentAToken' => (string) $mhsALogin['sessionToken'],
            'studentBToken' => (string) $mhsBLogin['sessionToken'],
        ];
    }

    public function test_orchestrator_client_signs_requests_with_hmac_and_headers(): void
    {
        $client = app(OrchestratorClient::class);
        $crypto = app(CryptoService::class);
        $secret = $client->getApiSecret();

        $intercepted = null;

        Http::fake([
            $client->getOrchestratorUrl().'/*' => function ($request) use (&$intercepted) {
                $intercepted = $request;

                return Http::response([
                    'ok' => true,
                    'instance' => [
                        'id' => (string) Str::uuid(),
                        'userId' => 'user-123',
                        'challengeId' => '01-berkas-cadangan-terlupa',
                        'state' => 'running',
                        'flagHash' => hash('sha256', 'KANCIL{flag_mock}'),
                        'ttlMinutes' => 60,
                        'expiresAt' => CarbonImmutable::now('UTC')->addMinutes(60)->toISOString(),
                    ],
                    'labUrl' => 'http://127.0.0.1:4200/lab/mock-id?ticket=mock-ticket',
                    'remainingMinutes' => 60,
                    'estimatedSpawnSeconds' => 4,
                ], 200);
            },
        ]);

        $correlationId = '11111111-2222-4333-8444-555555555555';
        $client->spawn('01-berkas-cadangan-terlupa', 'user-123', $correlationId);

        $this->assertNotNull($intercepted);
        $this->assertSame($correlationId, $intercepted->header('x-correlation-id')[0] ?? null);

        $timestamp = $intercepted->header('x-kancil-timestamp')[0] ?? '';
        $this->assertNotEmpty($timestamp);

        $signature = $intercepted->header('x-kancil-signature')[0] ?? '';
        $this->assertNotEmpty($signature);

        // Verifikasi tanda tangan HMAC-SHA256
        $body = $intercepted->body();
        $bodyHash = hash('sha256', $body);
        $expectedPayload = "POST:/api/v1/instances/spawn:{$timestamp}:{$correlationId}:{$bodyHash}";
        $expectedSignature = hash_hmac('sha256', $expectedPayload, $secret);

        $this->assertTrue(hash_equals($expectedSignature, $signature));
    }

    public function test_spawn_instance_stores_only_flag_hash_in_database(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $crypto = app(CryptoService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx] = $this->createStudents();
        $challengeId = '01-berkas-cadangan-terlupa';
        $userId = (string) $studentACtx['user']['id'];

        $instance = $scoring->spawnInstance($studentACtx, $challengeId);

        $this->assertNotEmpty($instance['id']);
        $this->assertSame('running', $instance['state']);
        $this->assertStringContainsString('/lab/', $instance['labUrl']);

        // Verifikasi di basis data lab_instances
        $row = DB::table('lab_instances')->where('id', $instance['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame($userId, $row->user_id);
        $this->assertSame($challengeId, $row->challenge_id);
        $this->assertSame('running', $row->state);

        // flag_hash harus berupa hash sha256 64 karakter heksadesimal
        $this->assertNotEmpty($row->flag_hash);
        $this->assertSame(64, strlen($row->flag_hash));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $row->flag_hash);

        // Pastikan tidak ada flag mentah yang disimpan
        $this->assertStringStartsNotWith('KANCIL{', $row->flag_hash);
    }

    public function test_double_spawn_is_idempotent_and_does_not_create_duplicates(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx] = $this->createStudents();
        $challengeId = '01-berkas-cadangan-terlupa';
        $userId = (string) $studentACtx['user']['id'];

        $spawn1 = $scoring->spawnInstance($studentACtx, $challengeId);
        $spawn2 = $scoring->spawnInstance($studentACtx, $challengeId);

        $this->assertSame($spawn1['id'], $spawn2['id']);

        $count = DB::table('lab_instances')
            ->where('user_id', $userId)
            ->where('challenge_id', $challengeId)
            ->where('state', 'running')
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_extend_and_kill_instance_lifecycle(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $scoring = app(ChallengeScoringService::class);
        $descriptors->syncDescriptorsToDatabase();

        ['studentACtx' => $studentACtx] = $this->createStudents();
        $challengeId = '01-berkas-cadangan-terlupa';

        $spawn = $scoring->spawnInstance($studentACtx, $challengeId);
        $instanceId = $spawn['id'];

        // Perpanjang bilik
        $extendRes = $scoring->extendInstance($studentACtx, $challengeId);
        $this->assertTrue($extendRes['ok']);

        $rowExtended = DB::table('lab_instances')->where('id', $instanceId)->first();
        $this->assertNotNull($rowExtended);
        $this->assertSame('running', $rowExtended->state);

        // Matikan / reset bilik
        $killRes = $scoring->killInstance($studentACtx, $challengeId, 'user_requested');
        $this->assertTrue($killRes['ok']);
        $this->assertSame('killed', $killRes['state']);

        $rowKilled = DB::table('lab_instances')->where('id', $instanceId)->first();
        $this->assertNotNull($rowKilled);
        $this->assertSame('killed', $rowKilled->state);
    }

    public function test_api_endpoints_for_instance_lifecycle_with_session(): void
    {
        $descriptors = app(ChallengeDescriptorService::class);
        $descriptors->syncDescriptorsToDatabase();

        $students = $this->createStudents();
        $challengeId = '01-berkas-cadangan-terlupa';
        $sessionToken = $students['studentAToken'];

        // 1. Unauthenticated request to spawn returns 401
        $resUnauthorized = $this->postJson("/api/challenges/{$challengeId}/instance");
        $resUnauthorized->assertStatus(401);

        // 2. Authenticated spawn
        $resSpawn = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $sessionToken)
            ->postJson("/api/challenges/{$challengeId}/instance");
        $resSpawn->assertStatus(200);
        $resSpawn->assertJsonPath('ok', true);
        $resSpawn->assertJsonPath('instance.state', 'running');

        // 3. Status
        $resStatus = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $sessionToken)
            ->getJson("/api/challenges/{$challengeId}/instance/status");
        $resStatus->assertStatus(200);
        $resStatus->assertJsonPath('ok', true);
        $resStatus->assertJsonPath('active', true);

        // 4. Extend
        $resExtend = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $sessionToken)
            ->postJson("/api/challenges/{$challengeId}/instance/extend");
        $resExtend->assertStatus(200);
        $resExtend->assertJsonPath('ok', true);

        // 5. Reset
        $resReset = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $sessionToken)
            ->postJson("/api/challenges/{$challengeId}/instance/reset");
        $resReset->assertStatus(200);
        $resReset->assertJsonPath('ok', true);
        $resReset->assertJsonPath('state', 'killed');
    }
}
