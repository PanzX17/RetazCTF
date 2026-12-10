<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AppealService;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\AutoBanService;
use App\Services\ClassService;
use App\Services\LecturerReportingService;
use App\Services\TrustProxyService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class LecturerDashboardAndSocTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    public function test_stored_xss_payload_in_security_logs_is_escaped_in_soc_dashboard(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $adminEmail = "admin.soc.{$suffix}@kampus.ac.id";

        config(['admin.owner_email' => $adminEmail]);

        $auth = app(AuthService::class);
        $adminLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $adminEmail,
            'emailVerified' => true,
            'fullName' => 'Admin SOC',
            'googleSub' => "sub-{$adminEmail}",
        ]);
        $this->assertTrue($adminLogin['ok']);

        // Mark MFA verified in session
        DB::table('sessions')
            ->where('token_hash', hash('sha256', (string) $adminLogin['sessionToken']))
            ->update(['mfa_verified' => 1]);

        // Earlier runs leave rows dated 2099; the page shows only the 25 newest, so clear them first.
        DB::table('security_events')->where('created_at', '>', '2090-01-01')->delete();

        // Insert malicious security event with Stored XSS payload
        $xssPayload = '<script>alert("stored-xss-pwned")</script><img src=x onerror=alert(1)>';
        DB::table('security_events')->insert([
            'id' => Str::uuid()->toString(),
            'correlation_id' => Str::uuid()->toString(),
            'event_type' => 'malicious_injection_test',
            'source' => 'soc_test',
            'severity' => 'critical',
            'user_id' => null,
            'ip_hash' => hash('sha256', '127.0.0.1'),
            'metadata_sanitized' => $xssPayload,
            'created_at' => '2099-01-01 00:00:00.000',
        ]);

        // The legacy /soc page is gone (T-21); the same escaping is checked on /admin/soc.
        $response = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, (string) $adminLogin['sessionToken'])
            ->withSession($this->adminMfaSession())
            ->get('/pintu-uji-rahasia/soc');

        $response->assertStatus(200);
        $content = $response->getContent();

        // Must NOT contain unescaped raw script tag
        $this->assertStringNotContainsString('<script>alert("stored-xss-pwned")</script>', $content);
        // Must contain escaped HTML entities
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;stored-xss-pwned&quot;)&lt;/script&gt;', $content);
    }

    public function test_spoofed_x_forwarded_for_header_is_ignored_when_source_is_untrusted(): void
    {
        // Default trusted proxies is 127.0.0.1,::1
        $trustProxy = new TrustProxyService(['127.0.0.1', '::1']);

        // Untrusted client (198.51.100.25) sends forged X-Forwarded-For
        $untrustedRequest = Request::create(
            '/api/auth/register-token',
            'POST',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '198.51.100.25',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.199',
            ]
        );

        $clientIp = $trustProxy->getVerifiedClientIp($untrustedRequest);
        // Must ignore the header and use REMOTE_ADDR directly
        $this->assertSame('198.51.100.25', $clientIp);
        $this->assertNotSame('203.0.113.199', $clientIp);

        // Trusted proxy (127.0.0.1) forwards legitimate client header
        $trustedProxyRequest = Request::create(
            '/api/auth/register-token',
            'POST',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.199',
            ]
        );

        $trustedClientIp = $trustProxy->getVerifiedClientIp($trustedProxyRequest);
        $this->assertSame('203.0.113.199', $trustedClientIp);
    }

    public function test_temporary_account_ban_and_appeals_workflow(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $studentEmail = "mhs.ban.{$suffix}@mhs.kampus.ac.id";
        $lecturerEmail = "dosen.ban.{$suffix}@kampus.ac.id";
        $adminEmail = "admin.ban.{$suffix}@kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        config(['admin.owner_email' => $adminEmail]);
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $autoBan = app(AutoBanService::class);
        $appeals = app(AppealService::class);

        // Lecturer setup class & token
        $lecLogin = $auth->authenticateWithGoogleIdentity(['email' => $lecturerEmail, 'emailVerified' => true, 'fullName' => 'Dosen Peninjau', 'googleSub' => "sub-{$lecturerEmail}"]);
        $lecCtx = $auth->validateSessionToken((string) $lecLogin['sessionToken']);
        $auth->saveOnboardingConsent($lecCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecCtx = $auth->validateSessionToken((string) $lecLogin['sessionToken']);

        $cls = $classes->createClassForLecturer($lecCtx, ['name' => 'Kelas Peninjauan Banding', 'period' => 'Genap 2026/2027']);
        $tok = $classes->createJoinTokenForClass($lecCtx, ['classId' => $cls['id'], 'expiresInHours' => 24, 'maxUses' => 5]);

        // Student registers and gets active session
        $stuLogin = $auth->authenticateWithGoogleIdentity([
            'email' => $studentEmail,
            'emailVerified' => true,
            'fullName' => 'Mahasiswa Terblokir',
            'googleSub' => "sub-{$studentEmail}",
            'pendingJoinTokenId' => $tok['token']['id'],
        ]);
        $stuCtx = $auth->validateSessionToken((string) $stuLogin['sessionToken']);
        $auth->saveOnboardingConsent($stuCtx, ['tosAccepted' => true, 'researchConsent' => true]);
        $stuId = (string) $stuCtx['user']['id'];

        // Trigger suspension on the student
        $autoBan->suspendUser($stuId, 'Percobaan injeksi berulang pada portal', 15, Str::uuid()->toString());

        // Refresh session context: should be recognized as suspended
        $suspendedCtx = $auth->validateSessionToken((string) $stuLogin['sessionToken']);
        $this->assertNotNull($suspendedCtx);
        $this->assertSame('suspended', $suspendedCtx['user']['status']);

        // Student submits appeal
        $appealRes = $appeals->submitAppeal($stuId, 'Saya hanya menguji respons endpoint sesuai materi kuliah.', Str::uuid()->toString());
        $this->assertSame('pending', $appealRes['status']);
        $appealId = $appealRes['id'];

        // Lecturer sees pending appeal in class appeals list
        $pendingList = $appeals->listAppeals($cls['id'], 'pending');
        $this->assertCount(1, $pendingList);
        $this->assertSame($appealId, $pendingList[0]['id']);

        // Lecturer approves the appeal
        $reviewRes = $appeals->reviewAppeal(
            $appealId,
            (string) $lecCtx['user']['id'],
            'approved',
            'Disetujui setelah konfirmasi mahasiswa.',
            Str::uuid()->toString()
        );
        $this->assertSame('approved', $reviewRes['status']);

        // Student account status is now restored to active
        $userRow = DB::table('users')->where('id', $stuId)->first();
        $this->assertSame('active', $userRow->status);
        $this->assertNull($userRow->suspension_reason);
        $this->assertNull($userRow->suspended_until);
    }

    public function test_lecturer_idor_isolation(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerAEmail = "dosen.idor.a.{$suffix}@kampus.ac.id";
        $lecturerBEmail = "dosen.idor.b.{$suffix}@kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerAEmail},{$lecturerBEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = "{$lecturerAEmail},{$lecturerBEmail}";

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $reporting = app(LecturerReportingService::class);

        $lecA = $auth->authenticateWithGoogleIdentity(['email' => $lecturerAEmail, 'emailVerified' => true, 'fullName' => 'Dosen A', 'googleSub' => "sub-{$lecturerAEmail}"]);
        $lecACtx = $auth->validateSessionToken((string) $lecA['sessionToken']);
        $auth->saveOnboardingConsent($lecACtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecACtx = $auth->validateSessionToken((string) $lecA['sessionToken']);

        $lecB = $auth->authenticateWithGoogleIdentity(['email' => $lecturerBEmail, 'emailVerified' => true, 'fullName' => 'Dosen B', 'googleSub' => "sub-{$lecturerBEmail}"]);
        $lecBCtx = $auth->validateSessionToken((string) $lecB['sessionToken']);
        $auth->saveOnboardingConsent($lecBCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecBCtx = $auth->validateSessionToken((string) $lecB['sessionToken']);

        $clsA = $classes->createClassForLecturer($lecACtx, ['name' => 'Kelas Dosen A', 'period' => 'Genap 2026/2027']);

        // Lecturer A accessing Class A is allowed
        $overviewA = $reporting->getClassOverview($clsA['id'], (string) $lecACtx['user']['id'], 'dosen');
        $this->assertNotEmpty($overviewA);

        // Lecturer B attempting to access Class A must be rejected with 403
        $this->expectException(AppErrorException::class);
        $reporting->getClassOverview($clsA['id'], (string) $lecBCtx['user']['id'], 'dosen');
    }

    public function test_assistant_role_never_sees_student_pii(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.asst.{$suffix}@kampus.ac.id";
        $assistantEmail = "asisten.lab.{$suffix}@kampus.ac.id";
        $studentEmail = "mhs.asst.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $reporting = app(LecturerReportingService::class);

        // Lecturer setup
        $lec = $auth->authenticateWithGoogleIdentity(['email' => $lecturerEmail, 'emailVerified' => true, 'fullName' => 'Dosen Pengampu', 'googleSub' => "sub-{$lecturerEmail}"]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);
        $auth->saveOnboardingConsent($lecCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);

        $cls = $classes->createClassForLecturer($lecCtx, ['name' => 'Kelas Pengujian Asisten', 'period' => 'Genap 2026/2027']);
        $tok = $classes->createJoinTokenForClass($lecCtx, ['classId' => $cls['id'], 'expiresInHours' => 24, 'maxUses' => 5]);

        // Student joins
        $stu = $auth->authenticateWithGoogleIdentity(['email' => $studentEmail, 'emailVerified' => true, 'fullName' => 'Mahasiswa Nyata Rahasia', 'googleSub' => "sub-{$studentEmail}", 'pendingJoinTokenId' => $tok['token']['id']]);
        $stuCtx = $auth->validateSessionToken((string) $stu['sessionToken']);
        $auth->saveOnboardingConsent($stuCtx, ['tosAccepted' => true, 'researchConsent' => false]);

        // Create Assistant user and assign membership
        $asstId = Str::uuid()->toString();
        DB::table('users')->insert([
            'id' => $asstId,
            'email' => $assistantEmail,
            'full_name' => 'Asisten Lab',
            'role' => 'asisten',
            'status' => 'active',
            'skill_level' => 'Dasar',
            'tos_accepted_at' => CarbonImmutable::now()->format('Y-m-d H:i:s.v'),
            'correlation_id' => Str::uuid()->toString(),
        ]);
        DB::table('class_memberships')->insert([
            'id' => Str::uuid()->toString(),
            'user_id' => $asstId,
            'class_id' => $cls['id'],
            'role_in_class' => 'asisten',
            'correlation_id' => Str::uuid()->toString(),
        ]);

        $overview = $reporting->getClassOverview($cls['id'], $asstId, 'asisten');
        $this->assertNotEmpty($overview['students']);

        $firstStudent = $overview['students'][0];
        // Real name and email must be masked for assistants
        $this->assertStringNotContainsString('Mahasiswa Nyata Rahasia', $firstStudent['name']);
        $this->assertStringNotContainsString($studentEmail, $firstStudent['email']);
        $this->assertStringContainsString('Mahasiswa #', $firstStudent['name']);
        $this->assertStringContainsString('@anon.kancil', $firstStudent['email']);
    }

    public function test_research_csv_export_excludes_non_consented_users_and_uses_pseudonyms(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.csv.{$suffix}@kampus.ac.id";
        $consentedStuEmail = "mhs.consent.{$suffix}@mhs.kampus.ac.id";
        $nonConsentedStuEmail = "mhs.no.consent.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $reporting = app(LecturerReportingService::class);

        $lec = $auth->authenticateWithGoogleIdentity(['email' => $lecturerEmail, 'emailVerified' => true, 'fullName' => 'Dosen Peneliti', 'googleSub' => "sub-{$lecturerEmail}"]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);
        $auth->saveOnboardingConsent($lecCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);

        $cls = $classes->createClassForLecturer($lecCtx, ['name' => 'Kelas Ekspor Riset', 'period' => 'Genap 2026/2027']);
        $tok = $classes->createJoinTokenForClass($lecCtx, ['classId' => $cls['id'], 'expiresInHours' => 24, 'maxUses' => 10]);

        // Student 1 (Consent = true)
        $stu1 = $auth->authenticateWithGoogleIdentity(['email' => $consentedStuEmail, 'emailVerified' => true, 'fullName' => 'Mahasiswa Setuju Riset', 'googleSub' => "sub-{$consentedStuEmail}", 'pendingJoinTokenId' => $tok['token']['id']]);
        $stu1Ctx = $auth->validateSessionToken((string) $stu1['sessionToken']);
        $auth->saveOnboardingConsent($stu1Ctx, ['tosAccepted' => true, 'researchConsent' => true]);

        // Student 2 (Consent = false)
        $stu2 = $auth->authenticateWithGoogleIdentity(['email' => $nonConsentedStuEmail, 'emailVerified' => true, 'fullName' => 'Mahasiswa Tolak Riset', 'googleSub' => "sub-{$nonConsentedStuEmail}", 'pendingJoinTokenId' => $tok['token']['id']]);
        $stu2Ctx = $auth->validateSessionToken((string) $stu2['sessionToken']);
        $auth->saveOnboardingConsent($stu2Ctx, ['tosAccepted' => true, 'researchConsent' => false]);

        $csv = $reporting->exportResearchCsv($cls['id'], (string) $lecCtx['user']['id'], 'dosen');

        // Verify CSV header
        $this->assertStringContainsString('pseudonim,id_tantangan,status_selesai,skor,tingkat_hint_tertinggi,status_patch,durasi_detik,jumlah_percobaan', $csv);

        // Real names and emails must NEVER be in the export
        $this->assertStringNotContainsString('Mahasiswa Setuju Riset', $csv);
        $this->assertStringNotContainsString('Mahasiswa Tolak Riset', $csv);
        $this->assertStringNotContainsString($consentedStuEmail, $csv);
        $this->assertStringNotContainsString($nonConsentedStuEmail, $csv);

        // Pseudonym of consented student should be present
        $user1Row = DB::table('users')->where('email', $consentedStuEmail)->first();
        $this->assertNotEmpty($user1Row->research_pseudonym);
        $this->assertStringContainsString((string) $user1Row->research_pseudonym, $csv);

        // Pseudonym of non-consented student must NOT be present
        $user2Row = DB::table('users')->where('email', $nonConsentedStuEmail)->first();
        if ($user2Row->research_pseudonym !== null) {
            $this->assertStringNotContainsString((string) $user2Row->research_pseudonym, $csv);
        }
    }

    public function test_class_leaderboard_visibility_toggle(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $lecturerEmail = "dosen.lb.{$suffix}@kampus.ac.id";
        $studentEmail = "mhs.lb.{$suffix}@mhs.kampus.ac.id";

        putenv("BOOTSTRAP_LECTURER_EMAILS={$lecturerEmail}");
        $_ENV['BOOTSTRAP_LECTURER_EMAILS'] = $lecturerEmail;

        $auth = app(AuthService::class);
        $classes = app(ClassService::class);
        $reporting = app(LecturerReportingService::class);

        $lec = $auth->authenticateWithGoogleIdentity(['email' => $lecturerEmail, 'emailVerified' => true, 'fullName' => 'Dosen Leaderboard', 'googleSub' => "sub-{$lecturerEmail}"]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);
        $auth->saveOnboardingConsent($lecCtx, ['tosAccepted' => true, 'researchConsent' => false]);
        $lecCtx = $auth->validateSessionToken((string) $lec['sessionToken']);

        $cls = $classes->createClassForLecturer($lecCtx, ['name' => 'Kelas Leaderboard', 'period' => 'Genap 2026/2027']);
        $tok = $classes->createJoinTokenForClass($lecCtx, ['classId' => $cls['id'], 'expiresInHours' => 24, 'maxUses' => 5]);

        $stu = $auth->authenticateWithGoogleIdentity(['email' => $studentEmail, 'emailVerified' => true, 'fullName' => 'Mahasiswa Peringkat', 'googleSub' => "sub-{$studentEmail}", 'pendingJoinTokenId' => $tok['token']['id']]);
        $stuCtx = $auth->validateSessionToken((string) $stu['sessionToken']);
        $auth->saveOnboardingConsent($stuCtx, ['tosAccepted' => true, 'researchConsent' => true]);

        // Leaderboard is enabled by default
        $lbInitial = $reporting->getClassLeaderboard($cls['id'], (string) $stuCtx['user']['id'], 'mahasiswa');
        $this->assertTrue($lbInitial['enabled']);
        $this->assertNotEmpty($lbInitial['students']);

        // Lecturer toggles off leaderboard
        $newStatus = $reporting->toggleLeaderboard($cls['id'], (string) $lecCtx['user']['id']);
        $this->assertFalse($newStatus);

        // Student now receives disabled response
        $lbDisabled = $reporting->getClassLeaderboard($cls['id'], (string) $stuCtx['user']['id'], 'mahasiswa');
        $this->assertFalse($lbDisabled['enabled']);
        $this->assertEmpty($lbDisabled['students']);
        $this->assertStringContainsString('dinonaktifkan oleh dosen', $lbDisabled['message']);
    }
}
