<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\EmailVerificationMail;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\ClassService;
use App\Services\SecurityLogService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class AuthAndRegistrationTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    public function test_rejects_login_or_registration_from_emails_outside_allowed_domains(): void
    {
        $auth = app(AuthService::class);
        $correlationId = (string) Str::uuid();

        $res = $auth->authenticateWithGoogleIdentity([
            'email' => 'mahasiswa.luar@gmail.com',
            'emailVerified' => true,
            'fullName' => 'Pengguna Luar',
            'googleSub' => 'google-sub-outside',
            'correlationId' => $correlationId,
        ]);

        $this->assertFalse($res['ok']);
        $this->assertSame('DOMAIN_NOT_ALLOWED', $res['code']);
        $this->assertSame(403, $res['statusCode']);

        $secEvent = DB::table('security_events')->where('correlation_id', $correlationId)->first();
        $this->assertNotNull($secEvent);
        $this->assertSame('login_failed_domain', $secEvent->event_type);
    }

    public function test_rejects_new_student_registration_without_class_join_token(): void
    {
        $auth = app(AuthService::class);
        $suffix = bin2hex(random_bytes(4));

        $res = $auth->authenticateWithGoogleIdentity([
            'email' => "tanpa.token.{$suffix}@mhs.kampus.ac.id",
            'emailVerified' => true,
            'fullName' => 'Calon Mahasiswa Tanpa Token',
            'googleSub' => "sub-notoken-{$suffix}",
            'pendingJoinTokenId' => null,
        ]);

        $this->assertFalse($res['ok']);
        $this->assertSame('TOKEN_REQUIRED', $res['code']);
        $this->assertSame(403, $res['statusCode']);
    }

    public function test_allows_new_user_registration_without_token_in_open_mode(): void
    {
        putenv('REQUIRE_CLASS_TOKEN_FOR_SIGNUP=false');
        try {
            $auth = app(AuthService::class);
            $suffix = bin2hex(random_bytes(4));

            $res = $auth->authenticateWithGoogleIdentity([
                'email' => "public.user.{$suffix}@mhs.kampus.ac.id",
                'emailVerified' => true,
                'fullName' => 'Pengguna Publik Terbuka',
                'googleSub' => "sub-open-{$suffix}",
                'pendingJoinTokenId' => null,
            ]);

            $this->assertTrue($res['ok']);
            $this->assertSame('mahasiswa', $res['user']['role']);
            $this->assertSame('pending_onboarding', $res['user']['status']);
            $this->assertTrue($res['requiresOnboarding']);
            $this->assertSame('/aturan-main', $res['redirectTo']);
            $this->assertNull($res['user']['tosAcceptedAt']);

            // Harus menyelesaikan onboarding Aturan Main sebelum aktif
            $ctx = $auth->validateSessionToken($res['sessionToken']);
            $this->assertNotNull($ctx);

            $onboardingRes = $auth->saveOnboardingConsent($ctx, [
                'tosAccepted' => true,
                'researchConsent' => true,
            ]);
            $this->assertSame('active', $onboardingRes['status']);
            $this->assertNotNull($onboardingRes['tosAcceptedAt']);
            $this->assertTrue((bool) $onboardingRes['researchConsent']);
        } finally {
            putenv('REQUIRE_CLASS_TOKEN_FOR_SIGNUP=true');
        }
    }

    public function test_rejects_unknown_class_join_tokens(): void
    {
        $classes = app(ClassService::class);
        $this->expectException(AppErrorException::class);
        $classes->validateJoinTokenForRegistration(['joinToken' => 'KCL-TIDAKVALID999']);
    }

    public function test_enforces_httponly_secure_and_samesite_lax_on_session_cookies(): void
    {
        $auth = app(AuthService::class);
        $cookieHeader = $auth->serializeSessionCookie('sample-session-token-value-123456', 28800, true);

        $this->assertStringContainsString('HttpOnly', $cookieHeader);
        $this->assertStringContainsString('Secure', $cookieHeader);
        $this->assertStringContainsString('SameSite=Lax', $cookieHeader);
        $this->assertStringContainsString('Path=/', $cookieHeader);
    }

    public function test_enforces_immutability_on_admin_audit_logs(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $adminEmail = "audit.admin.{$suffix}@kampus.ac.id";
        config(['admin.owner_email' => $adminEmail]);

        $auth = app(AuthService::class);
        $securityLog = app(SecurityLogService::class);

        $adminLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $adminEmail,
            'emailVerified' => true,
            'fullName' => 'Admin Audit',
            'googleSub' => "sub-{$adminEmail}",
        ]);
        $this->assertTrue($adminLogin['ok']);

        $logId = $securityLog->recordAdminAuditLog([
            'actorId' => (string) $adminLogin['user']['id'],
            'action' => 'test_immutable_action',
            'targetType' => 'system',
            'targetId' => 'cfg-1',
            'details' => ['secretToken' => 'harus-disensor', 'note' => 'aman'],
        ]);

        $stored = DB::table('admin_audit_logs')->where('id', $logId)->first();
        $this->assertNotNull($stored);
        $decoded = json_decode((string) $stored->details_sanitized, true);
        $this->assertSame('[REDACTED]', $decoded['secretToken']);
        $this->assertSame('aman', $decoded['note']);

        try {
            DB::table('admin_audit_logs')->where('id', $logId)->update(['action' => 'diubah']);
            $this->fail('UPDATE pada admin_audit_logs seharusnya ditolak oleh trigger MySQL.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            DB::table('admin_audit_logs')->where('id', $logId)->delete();
            $this->fail('DELETE pada admin_audit_logs seharusnya ditolak oleh trigger MySQL.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    /**
     * Opens the verification link mailed after sign-up, then signs in with the password through the
     * real login endpoint, and returns the session token a verified user would hold.
     */
    private function verifyFromMailAndOpenSession(string $email, string $password): string
    {
        $raw = '';
        Mail::assertSent(EmailVerificationMail::class, function (EmailVerificationMail $m) use ($email, &$raw): bool {
            if (! $m->hasTo($email)) {
                return false;
            }
            parse_str((string) parse_url($m->url, PHP_URL_QUERY), $q);
            $raw = (string) ($q['token'] ?? '');

            return $raw !== '';
        });

        // Until the link is used, the right password still does not open a session.
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password])->assertStatus(403);

        $this->postJson('/api/auth/verify-email', ['token' => $raw])->assertStatus(200);

        $login = $this->postJson('/api/auth/login', ['email' => $email, 'password' => $password]);
        $login->assertStatus(200);

        return (string) $login->headers->getCookies()[0]->getValue();
    }

    public function test_public_user_registration_and_authentication(): void
    {
        Mail::fake();
        $suffix = bin2hex(random_bytes(4));
        $email = "peserta.umum.{$suffix}@cyberlab.org";

        // 1. Registrasi akun umum: belum ada sesi sampai email diverifikasi
        $res = $this->postJson('/api/auth/register-public', [
            'fullName' => 'Peserta CTF Umum',
            'email' => $email,
            'profession' => 'Praktisi Keamanan Siber',
            'password' => 'RahasiaKuat123#',
        ]);

        $res->assertStatus(200);
        $res->assertJsonPath('ok', true);
        $res->assertJsonPath('requiresVerification', true);
        $res->assertJsonPath('user.email', $email);
        $res->assertJsonPath('user.profession', 'Praktisi Keamanan Siber');
        $res->assertJsonPath('user.status', 'pending_onboarding');
        $res->assertCookieMissing(AuthService::SESSION_COOKIE_NAME);

        // Setelah verifikasi email, pengguna melanjutkan seperti biasa
        $sessionToken = $this->verifyFromMailAndOpenSession($email, 'RahasiaKuat123#');

        // Akses ke halaman utama ditolak dan diarahkan ke /aturan-main
        $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->get('/')
            ->assertRedirect('/aturan-main');

        // Menyetujui aturan main
        $consentRes = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->postJson('/api/onboarding/consent', [
                'tosAccepted' => true,
                'researchConsent' => true,
            ]);
        $consentRes->assertStatus(200);
        $consentRes->assertJsonPath('ok', true);
        // A new student is invited to the placement test right after accepting the rules.
        $consentRes->assertJsonPath('redirectTo', '/placement-quiz');

        // Sekarang akses ke halaman utama berhasil
        $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->get('/')
            ->assertStatus(200);

        // 2. Email yang sama ditolak (duplikat)
        $resDup = $this->postJson('/api/auth/register-public', [
            'fullName' => 'Peserta Kloning',
            'email' => $email,
            'profession' => 'Umum',
            'password' => 'RahasiaKuat123#',
        ]);
        $resDup->assertStatus(409);
        $resDup->assertJsonPath('code', 'EMAIL_EXISTS');

        // 3. Login dengan kata sandi yang benar
        $loginOk = $this->postJson('/api/auth/dev-callback', [
            'email' => $email,
            'password' => 'RahasiaKuat123#',
        ]);
        $loginOk->assertStatus(200);
        $loginOk->assertJsonPath('ok', true);

        // 4. Login dengan kata sandi yang salah ditolak
        $loginFail = $this->postJson('/api/auth/dev-callback', [
            'email' => $email,
            'password' => 'SandiSalah999',
        ]);
        $loginFail->assertStatus(401);
        $loginFail->assertJsonPath('code', 'INVALID_PASSWORD');
    }

    public function test_join_class_via_token_kahoot_style(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $email = "siswa.join.{$suffix}@sekolah.id";

        // Buat user umum
        Mail::fake();
        $auth = app(AuthService::class);
        $reg = $auth->registerPublicAccount([
            'fullName' => 'Siswa Baru',
            'email' => $email,
            'password' => 'SiswaPassword123#',
            'profession' => 'Siswa SMA/SMK',
        ]);
        $this->assertTrue($reg['ok']);
        $this->assertArrayNotHasKey('sessionToken', $reg);
        $sessionToken = $this->verifyFromMailAndOpenSession($email, 'SiswaPassword123#');

        $this->seed(DemoSeeder::class);
        // The test database persists between runs and every run joins one new user, so the quota leaks.
        DB::table('class_join_tokens')
            ->where('token_hash', hash('sha256', DemoSeeder::DEMO_JOIN_TOKEN))
            ->update(['used_count' => 0]);

        // Coba gabung kelas demo dengan PIN token
        $res = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->postJson('/api/classes/join-by-token', [
                'joinToken' => 'KCL-CYBER2026',
            ]);

        $res->assertStatus(200);
        $res->assertJsonPath('ok', true);
        $res->assertJsonPath('alreadyJoined', false);

        // Coba gabung lagi -> idempotent
        $resAgain = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->postJson('/api/classes/join-by-token', [
                'joinToken' => 'KCL-CYBER2026',
            ]);

        $resAgain->assertStatus(200);
        $resAgain->assertJsonPath('alreadyJoined', true);
    }

    public function test_guest_navigation_redirects_to_modal_route(): void
    {
        // Akses langsung rute yang butuh auth tanpa sesi -> dialihkan ke /?masuk=1
        $resTantangan = $this->get('/tantangan');
        $resTantangan->assertRedirect('/?masuk=1');

        $resRuangTanya = $this->get('/ruang-tanya');
        $resRuangTanya->assertRedirect('/?masuk=1');

        $resBeranda = $this->get('/beranda');
        $resBeranda->assertRedirect('/?masuk=1');

        $resDosen = $this->get('/dosen');
        $resDosen->assertRedirect('/dosen/masuk');
    }
}
