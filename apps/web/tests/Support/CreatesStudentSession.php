<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\AuthService;
use App\Services\ClassService;

/**
 * Test-only helper: builds a lecturer, a class, a join token and one onboarded student.
 */
trait CreatesStudentSession
{
    /**
     * @return array{token: string, userId: string, ctx: array<string, mixed>, classId: string, lecturerToken: string, lecturerId: string}
     */
    protected function createStudentSession(string $prefix = 'p1'): array
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.{$prefix}.{$suffix}@kampus.ac.id";
        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);

        $lecturerLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $lecturerEmail,
            'emailVerified' => true,
            'fullName' => 'Dosen Uji',
            'googleSub' => "sub-dosen-{$prefix}-{$suffix}",
        ]);
        $lecturerCtx = $auth->validateSessionToken((string) $lecturerLogin['sessionToken']);
        $auth->saveOnboardingConsent($lecturerCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecturerCtx = $auth->validateSessionToken((string) $lecturerLogin['sessionToken']);

        $class = $classes->createClassForLecturer($lecturerCtx, ['name' => "Kelas {$prefix}", 'period' => '2026/2027-1']);
        $token = $classes->createJoinTokenForClass($lecturerCtx, [
            'classId' => $class['id'],
            'expiresInHours' => 24,
            'maxUses' => 20,
        ]);

        $email = "mhs.{$prefix}.{$suffix}@mhs.kampus.ac.id";
        $login = $auth->authenticateWithGoogleIdentity([
            'email' => $email,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Uji',
            'googleSub' => "sub-mhs-{$email}",
            'pendingJoinTokenId' => $token['token']['id'],
        ]);
        $ctx = $auth->validateSessionToken((string) $login['sessionToken']);
        $auth->saveOnboardingConsent($ctx, ['tosAccepted' => true, 'researchConsent' => false]);
        $ctx = $auth->validateSessionToken((string) $login['sessionToken']);

        return [
            'token' => (string) $login['sessionToken'],
            'userId' => (string) $login['user']['id'],
            'ctx' => $ctx,
            'classId' => (string) $class['id'],
            'lecturerToken' => (string) $lecturerLogin['sessionToken'],
            'lecturerId' => (string) $lecturerLogin['user']['id'],
        ];
    }
}
