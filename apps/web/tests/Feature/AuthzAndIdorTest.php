<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ClassService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class AuthzAndIdorTest extends IsolatedTestCase
{
    public function test_forbids_student_a_from_reading_student_b_data_and_logs_security_event(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerAEmail = "dosen.a.{$suffix}@kampus.ac.id";
        $studentAEmail = "mhs.a.{$suffix}@mhs.kampus.ac.id";
        $studentBEmail = "mhs.b.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerAEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerAEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerAEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen A',
            'googleSub' => "sub-{$lecturerAEmail}",
        ]);
        $this->assertTrue($dosenLogin['ok']);

        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);
        $this->assertNotNull($dosenCtx);
        $auth->saveOnboardingConsent($dosenCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $dosenCtx = $auth->validateSessionToken((string) $dosenLogin['sessionToken']);

        $createdClass = $classes->createClassForLecturer($dosenCtx, [
            'name' => 'Kelas Uji Otorisasi Laravel',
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
            'fullName' => 'Mahasiswa A',
            'googleSub' => "sub-{$studentAEmail}",
            'pendingJoinTokenId' => $createdToken['token']['id'],
        ]);
        $mhsBLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentBEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa B',
            'googleSub' => "sub-{$studentBEmail}",
            'pendingJoinTokenId' => $createdToken['token']['id'],
        ]);
        $this->assertTrue($mhsALogin['ok']);
        $this->assertTrue($mhsBLogin['ok']);

        $mhsACtx = $auth->validateSessionToken((string) $mhsALogin['sessionToken']);
        $mhsBCtx = $auth->validateSessionToken((string) $mhsBLogin['sessionToken']);
        $auth->saveOnboardingConsent($mhsACtx, ['tosAccepted' => true, 'researchConsent' => true]);
        $auth->saveOnboardingConsent($mhsBCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $mhsACtx = $auth->validateSessionToken((string) $mhsALogin['sessionToken']);
        $mhsBCtx = $auth->validateSessionToken((string) $mhsBLogin['sessionToken']);

        $ownData = $classes->getStudentOverviewForUser($mhsACtx, (string) $mhsACtx['user']['id']);
        $this->assertSame($mhsACtx['user']['id'], $ownData['userId']);

        $idorCorrelationId = (string) Str::uuid();
        try {
            $classes->getStudentOverviewForUser($mhsACtx, (string) $mhsBCtx['user']['id'], $idorCorrelationId);
            $this->fail('Seharusnya menolak akses IDOR Mahasiswa A ke Mahasiswa B.');
        } catch (AppErrorException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('IDOR_FORBIDDEN', $e->errorCode);
        }

        $secEvent = DB::table('security_events')->where('correlation_id', $idorCorrelationId)->first();
        $this->assertNotNull($secEvent);
        $this->assertSame('unauthorized_access_attempt', $secEvent->event_type);
        $this->assertSame($mhsACtx['user']['id'], $secEvent->user_id);
    }

    public function test_forbids_lecturer_b_from_creating_tokens_on_lecturer_a_class(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerAEmail = "dosen.1.{$suffix}@kampus.ac.id";
        $lecturerBEmail = "dosen.2.{$suffix}@kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerAEmail},{$lecturerBEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = "{$lecturerAEmail},{$lecturerBEmail}";

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $dosenA = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerAEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen 1',
            'googleSub' => "sub-{$lecturerAEmail}",
        ]);
        $dosenB = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerBEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen 2',
            'googleSub' => "sub-{$lecturerBEmail}",
        ]);

        $ctxA = $auth->validateSessionToken((string) $dosenA['sessionToken']);
        $ctxB = $auth->validateSessionToken((string) $dosenB['sessionToken']);
        $auth->saveOnboardingConsent($ctxA, ['tosAccepted' => true, 'researchConsent' => false]);
        $auth->saveOnboardingConsent($ctxB, ['tosAccepted' => true, 'researchConsent' => false]);
        $ctxA = $auth->validateSessionToken((string) $dosenA['sessionToken']);
        $ctxB = $auth->validateSessionToken((string) $dosenB['sessionToken']);

        $classA = $classes->createClassForLecturer($ctxA, [
            'name' => 'Kelas Milik Dosen 1',
            'period' => 'Genap 2026/2027',
        ]);

        $this->expectException(AppErrorException::class);
        $classes->createJoinTokenForClass($ctxB, [
            'classId' => $classA['id'],
            'expiresInHours' => 24,
        ]);
    }

    public function test_requires_mfa_verification_for_admin_role(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $adminEmail = "admin.mfa.{$suffix}@kampus.ac.id";
        $totpSecret = 'JBSWY3DPEHPK3PXP';

        config(['admin.owner_email' => $adminEmail]);

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $crypto = app(CryptoService::class);

        $adminLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $adminEmail,
            'emailVerified' => true,
            'fullName' => 'Admin Uji MFA',
            'googleSub' => "sub-{$adminEmail}",
        ]);
        $this->assertTrue($adminLogin['ok']);

        DB::table('users')
            ->where('id', $adminLogin['user']['id'])
            ->update([
                'mfa_secret_encrypted' => $crypto->encryptMfaSecret($totpSecret),
                'status' => 'active',
                'tos_accepted_at' => now()->utc()->format('Y-m-d H:i:s.v'),
            ]);

        $unverifiedSession = $auth->createSession([
            'userId' => (string) $adminLogin['user']['id'],
            'mfaVerified' => false,
        ]);
        $unverifiedCtx = $auth->validateSessionToken($unverifiedSession['rawToken']);

        try {
            $classes->listAdminAuditLogs($unverifiedCtx);
            $this->fail('Admin tanpa verifikasi MFA seharusnya ditolak.');
        } catch (AppErrorException $e) {
            $this->assertSame(403, $e->statusCode);
            $this->assertSame('MFA_REQUIRED', $e->errorCode);
        }

        $validCode = $crypto->generateTotpCode($totpSecret);
        $verified = $auth->verifyAdminMfaForSession($unverifiedCtx, ['code' => $validCode]);
        $this->assertTrue($verified);

        $verifiedCtx = $auth->validateSessionToken($unverifiedSession['rawToken']);
        $this->assertTrue($verifiedCtx['mfaVerified']);

        $logs = $classes->listAdminAuditLogs($verifiedCtx);
        $this->assertNotEmpty($logs);
    }
}
