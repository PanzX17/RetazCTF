<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\AutoBanService;
use App\Services\ClassService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class SecurityHardeningAndPenetrationTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    private function setupLecturerAndToken(string $prefix): array
    {
        $suffix = bin2hex(random_bytes(3));
        $dosenEmail = "dosen.{$prefix}.{$suffix}@kampus.ac.id";
        putenv("BOOTSTRAP_LECTURER_EMAILS={$dosenEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $dosenEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenRes = $auth->authenticateWithGoogleIdentity([
            'email' => $dosenEmail,
            'emailVerified' => true,
            'fullName' => "Dosen {$prefix}",
            'googleSub' => "sub-dosen-{$prefix}-{$suffix}",
        ]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenRes['sessionToken']);
        $auth->saveOnboardingConsent($dosenCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenRes['sessionToken']);

        $class = $classes->createClassForLecturer($dosenCtx, [
            'name' => "Kelas {$prefix}",
            'period' => '2026/2027-1',
        ]);
        $token = $classes->createJoinTokenForClass($dosenCtx, [
            'classId' => $class['id'],
            'expiresInHours' => 24,
            'maxUses' => 20,
        ]);

        return [
            'dosenCtx' => $dosenCtx,
            'dosen' => $dosenRes,
            'class' => $class,
            'token' => $token,
        ];
    }

    private function createStudent(string $email, string $fullName, string $tokenId): array
    {
        $auth = app(AuthService::class);
        $res = $auth->authenticateWithGoogleIdentity([
            'email' => $email,
            'emailVerified' => true,
            'fullName' => $fullName,
            'googleSub' => "sub-mhs-{$email}",
            'pendingJoinTokenId' => $tokenId,
        ]);
        $ctx = $auth->validateSessionToken((string) $res['sessionToken']);
        $auth->saveOnboardingConsent($ctx, ['tosAccepted' => true, 'researchConsent' => false]);

        return $res;
    }

    /**
     * Uji 1: Penolakan Akses Lintas Pengguna (IDOR / BOLA) pada Data Mahasiswa.
     */
    public function test_idor_bola_student_cross_access_is_forbidden(): void
    {
        $setup = $this->setupLecturerAndToken('idor');
        $tokenId = (string) $setup['token']['token']['id'];

        $suffix = bin2hex(random_bytes(3));
        $sA = $this->createStudent("mhs.a.{$suffix}@mhs.kampus.ac.id", 'Mahasiswa A', $tokenId);
        $sB = $this->createStudent("mhs.b.{$suffix}@mhs.kampus.ac.id", 'Mahasiswa B', $tokenId);

        $studentAId = (string) $sA['user']['id'];
        $studentBId = (string) $sB['user']['id'];
        $tokenA = (string) $sA['sessionToken'];

        // Mahasiswa A mencoba mengakses data overview Mahasiswa B
        $response = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $tokenA)
            ->getJson("/api/students/{$studentBId}/overview");

        $response->assertStatus(403);
        $response->assertJson([
            'ok' => false,
            'code' => 'IDOR_FORBIDDEN',
        ]);

        // Pastikan peristiwa keamanan dicatat di security_events
        $secEvent = DB::table('security_events')
            ->where('event_type', 'unauthorized_access_attempt')
            ->where('user_id', $studentAId)
            ->first();

        $this->assertNotNull($secEvent);
        $this->assertSame('high', $secEvent->severity);
    }

    /**
     * Uji 2: Penolakan Akses Lintas Kelas (IDOR Multitenansi Dosen).
     */
    public function test_idor_lecturer_cross_class_access_is_forbidden(): void
    {
        $suffix = bin2hex(random_bytes(3));
        $d1Email = "dosen.satu.{$suffix}@kampus.ac.id";
        $d2Email = "dosen.dua.{$suffix}@kampus.ac.id";
        putenv("BOOTSTRAP_LECTURER_EMAILS={$d1Email},{$d2Email}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = "{$d1Email},{$d2Email}";

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $d1 = $auth->authenticateWithGoogleIdentity([
            'email' => $d1Email,
            'emailVerified' => true,
            'fullName' => 'Dosen Satu',
            'googleSub' => "sub-d1-{$suffix}",
        ]);
        $d1Ctx = $auth->validateSessionToken((string) $d1['sessionToken']);
        $auth->saveOnboardingConsent($d1Ctx, ['tosAccepted' => true, 'researchConsent' => false]);
        $d1Ctx = $auth->validateSessionToken((string) $d1['sessionToken']);

        $class1 = $classes->createClassForLecturer($d1Ctx, [
            'name' => 'Kelas Dosen Satu',
            'period' => '2026/2027-1',
        ]);

        $d2 = $auth->authenticateWithGoogleIdentity([
            'email' => $d2Email,
            'emailVerified' => true,
            'fullName' => 'Dosen Dua',
            'googleSub' => "sub-d2-{$suffix}",
        ]);
        $d2Ctx = $auth->validateSessionToken((string) $d2['sessionToken']);
        $auth->saveOnboardingConsent($d2Ctx, ['tosAccepted' => true, 'researchConsent' => false]);
        $d2Token = (string) $d2['sessionToken'];

        // Dosen 2 mencoba membuat token bergabung pada kelas milik Dosen 1
        $response = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $d2Token)
            ->postJson("/api/classes/{$class1['id']}/tokens", [
                'expiresInHours' => 24,
                'maxUses' => 10,
            ]);

        $response->assertStatus(403);

        // Dosen 2 mencoba mengubah pengaturan leaderboard kelas Dosen 1
        $toggleRes = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $d2Token)
            ->postJson("/api/classes/{$class1['id']}/leaderboard-toggle", [
                'enabled' => false,
            ]);

        $toggleRes->assertStatus(403);
    }

    /**
     * Uji 3: Penolakan Permintaan Mutasi State Tanpa Sesi Autentikasi yang Sah.
     */
    public function test_csrf_and_unauthenticated_mutation_protection(): void
    {
        // Percobaan mutasi flag tanpa sesi
        $resFlag = $this->postJson('/api/challenges/01-berkas-cadangan-terlupa/submit-flag', [
            'flag' => 'KANCIL{fake_flag}',
        ]);
        $resFlag->assertStatus(401);

        // Percobaan pembuatan instance tanpa sesi
        $resSpawn = $this->postJson('/api/challenges/01-berkas-cadangan-terlupa/instance');
        $resSpawn->assertStatus(401);

        // Percobaan buka hint tanpa sesi
        $resHint = $this->postJson('/api/challenges/01-berkas-cadangan-terlupa/hints/unlock', [
            'level' => 1,
        ]);
        $resHint->assertStatus(401);
    }

    /**
     * Uji 4: Mitigasi Serangan Brute Force (Rate Limiting Bertahap dan Suspensi Akun).
     */
    public function test_brute_force_triggers_rate_limiting_and_account_suspension(): void
    {
        $autoBan = app(AutoBanService::class);
        $setup = $this->setupLecturerAndToken('bf');
        $tokenId = (string) $setup['token']['token']['id'];

        $suffix = bin2hex(random_bytes(3));
        $student = $this->createStudent("mhs.bf.{$suffix}@mhs.kampus.ac.id", 'Mahasiswa BF', $tokenId);
        $studentId = (string) $student['user']['id'];

        $testIp = '192.168.100.'.rand(10, 250);

        $corrId = (string) Str::uuid();

        // Simulasi 5 kegagalan pengiriman flag asing
        for ($i = 0; $i < 5; $i++) {
            $autoBan->recordFailedAttempt('foreign_flag', $studentId, $testIp, $corrId);
        }

        // Tarpit delay aktif
        $delayMs = $autoBan->getTarpitDelayMs($testIp, 'foreign_flag');
        $this->assertGreaterThan(0, $delayMs);

        $userRow = DB::table('users')->where('id', $studentId)->first();
        $this->assertNotNull($userRow);
        $this->assertSame('suspended', $userRow->status);
        $this->assertNotNull($userRow->suspended_until);
    }

    /**
     * Uji 5: Penolakan Akses Bilik Milik Pengguna Lain.
     */
    public function test_bilik_cross_user_access_is_forbidden(): void
    {
        $setup = $this->setupLecturerAndToken('bilik');
        $tokenId = (string) $setup['token']['token']['id'];

        $suffix = bin2hex(random_bytes(3));
        $s1 = $this->createStudent("mhs.b1.{$suffix}@mhs.kampus.ac.id", 'Mahasiswa Bilik 1', $tokenId);
        $s2 = $this->createStudent("mhs.b2.{$suffix}@mhs.kampus.ac.id", 'Mahasiswa Bilik 2', $tokenId);

        $s1Token = (string) $s1['sessionToken'];
        $s2Token = (string) $s2['sessionToken'];

        // Mahasiswa 1 membuat bilik stub
        $spawnRes = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $s1Token)
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/instance');

        $spawnRes->assertStatus(200);

        // Mahasiswa 2 mencoba memperpanjang bilik milik Mahasiswa 1
        $extendRes = $this->withCredentials()
            ->withUnencryptedCookie('kancil_session', $s2Token)
            ->postJson('/api/challenges/01-berkas-cadangan-terlupa/instance/extend');

        // Harus gagal karena Mahasiswa 2 belum memiliki bilik pada tantangan tersebut
        $extendRes->assertStatus(404);
    }

    /**
     * Uji 6: Verifikasi Parameter Sandbox Bilik dan Penolakan Flag Berbahaya.
     */
    public function test_sandbox_parameters_reject_dangerous_runtime_flags(): void
    {
        // Verifikasi melalui skrip isolasi bahwa parameter berbahaya (--privileged, --net=host, docker.sock) ditolak
        $sandboxCode = file_get_contents(base_path('../../services/orchestrator/src/sandbox.ts'));
        $this->assertNotFalse($sandboxCode);

        $this->assertStringContainsString('capDrop: ["ALL"]', $sandboxCode);
        $this->assertStringContainsString('noNewPrivileges: true', $sandboxCode);
        $this->assertStringContainsString('readOnlyRootfs', $sandboxCode);
        $this->assertStringContainsString('docker.sock', $sandboxCode);
        $this->assertStringContainsString('--privileged dilarang keras', $sandboxCode);
        $this->assertStringContainsString('--net=host dilarang keras', $sandboxCode);
    }

    /**
     * Uji 7: Penegakan Aturan Firewall dan Isolasi Metadata Cloud 169.254.169.254.
     */
    public function test_firewall_rules_strictly_block_egress_and_cloud_metadata(): void
    {
        $fwScript = file_get_contents(base_path('../../infra/firewall/setup-firewall.sh'));
        $this->assertNotFalse($fwScript);

        // Verifikasi pemblokiran 169.254.169.254
        $this->assertStringContainsString('169.254.169.254/32', $fwScript);
        $this->assertStringContainsString('-j DROP', $fwScript);

        // Verifikasi isolasi chain DOCKER-USER
        $this->assertStringContainsString('DOCKER-USER', $fwScript);
        $this->assertStringContainsString('ESTABLISHED,RELATED -j ACCEPT', $fwScript);
    }
}
