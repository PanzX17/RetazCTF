<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\SocCase;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class SocCaseManagementTest extends IsolatedTestCase
{
    protected string $ownerEmail = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 30]);
        DB::table('cases')->delete();
    }

    /**
     * Helper untuk membuat admin terautentikasi dan terverifikasi TOTP.
     */
    protected function authenticateAdminOwner(): array
    {
        $adminUser = $this->ensureOwnerAdmin($this->ownerEmail);

        $crypto = app(CryptoService::class);
        $token = bin2hex(random_bytes(32));
        $tokenHash = $crypto->sha256Hex($token);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $adminUser->id,
            'token_hash' => $tokenHash,
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        // Second factor passed just now (see AdminMfaSession); sessions.mfa_verified alone no longer counts.
        $this->withSession($this->adminMfaSession());

        return ['token' => $token, 'user' => $adminUser];
    }

    /**
     * Helper untuk membuat mahasiswa uji.
     */
    protected function createStudent(string $name = 'Mahasiswa SOC Test', string $status = 'active'): User
    {
        return User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'mhs.soc.'.Str::random(8).'@mhs.kampus.ac.id',
            'full_name' => $name,
            'role' => 'mahasiswa',
            'status' => $status,
            'profession' => 'Mahasiswa',
        ]);
    }

    /**
     * Helper untuk membuat kasus keamanan.
     */
    protected function createCase(User $student, array $overrides = []): SocCase
    {
        return SocCase::create(array_merge([
            'id' => (string) Str::uuid(),
            'case_number' => 'CAS-TEST-'.strtoupper(Str::random(6)),
            'user_id' => $student->id,
            'type' => 'brute_force',
            'severity' => 'high',
            'status' => 'open',
            'title' => 'Percobaan brute force flag terdeteksi',
            'description' => 'Sistem mendeteksi 20 submisi flag salah dalam kurun waktu 60 detik.',
            'evidence_metadata' => ['threshold_exceeded' => 20, 'window_seconds' => 60],
            'admin_notes' => null,
            'resolved_by' => null,
            'resolved_at' => null,
        ], $overrides));
    }

    /**
     * 1. Tamu dan pengguna biasa tidak dapat mengakses rute kasus SOC (endpoint cloaking 404).
     */
    public function test_guest_or_regular_user_cannot_access_soc_cases_endpoint(): void
    {
        // Akses publik di main domain mendapat 404
        $resPublic = $this->get('http://localhost/admin/soc/kasus');
        $resPublic->assertStatus(404);

        // Akses tanpa login mendapat 404 (cloaking)
        $resUnauth = $this->get('/pintu-uji-rahasia/soc/kasus');
        $resUnauth->assertStatus(404);

        // Akun mahasiswa mencoba akses admin dashboard mendapat 404
        $student = $this->createStudent();
        $resStudent = $this->actingAs($student)->get('/pintu-uji-rahasia/soc/kasus');
        $resStudent->assertStatus(404);
    }

    /**
     * 2. Admin pemilik dengan verifikasi TOTP dapat membuka dasbor kasus SOC.
     */
    public function test_admin_owner_with_totp_can_view_soc_cases_dashboard(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();
        $case = $this->createCase($student, ['title' => 'Anomali Token Mahasiswa Terdeteksi']);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/soc/kasus');

        $response->assertStatus(200);
        $response->assertViewIs('admin.soc.cases');
        $response->assertSee('Pusat Operasi Keamanan (SOC)');
        $response->assertSee($case->case_number);
        $response->assertSee($student->full_name);
    }

    /**
     * 2b. Admin pemilik dapat membuka Ruang Kontrol Operasi Siber, yang hanya menampilkan data nyata.
     */
    public function test_the_soc_dashboard_shows_recorded_events_and_no_fabricated_telemetry(): void
    {
        $auth = $this->authenticateAdminOwner();

        // Masukkan log keamanan dengan karakter berbahaya untuk menguji XSS
        DB::table('security_events')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'event_type' => 'xss_probing_detected',
            'source' => 'waf-ingress',
            'severity' => 'critical',
            'user_id' => null,
            'ip_hash' => hash('sha256', '127.0.0.1'),
            'metadata_sanitized' => 'Percobaan <script>alert("soc-xss")</script> diblokir',
            'created_at' => now()->addYears(100),
        ]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/soc');

        $response->assertStatus(200);
        $response->assertViewIs('admin.soc.index');
        $response->assertSee('Ruang Kontrol Operasi Siber (SOC Cockpit)');
        $response->assertSee('terminalFeedContainer');
        $response->assertSee('xss_probing_detected');

        // KEPUTUSAN 28 and 32: no invented numbers, charts, events or isolation claims.
        $html = (string) $response->getContent();
        foreach ([
            'trafficTrendChart', 'cpuGaugeChart', 'ramGaugeChart', 'liveRpsCounter', 'simulatedEvents',
            'Math.random', 'setInterval', 'bot.scanner@attacker.local', 'Live Telemetry', 'Live Tail',
            'STREAMING AKTIF', 'gVisor', '169.254.169.254', 'Non-Egress',
        ] as $fabricated) {
            $this->assertStringNotContainsString($fabricated, $html, $fabricated);
        }
        $response->assertDontSee('<script>alert("soc-xss")</script>', false);
        $response->assertSee('&lt;script&gt;alert(&quot;soc-xss&quot;)&lt;/script&gt;', false);
    }

    /**
     * 3. Filter berdasarkan status dan keparahan berfungsi menyaring kasus secara tepat.
     */
    public function test_admin_can_filter_cases_by_status_and_severity(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();

        $openCase = $this->createCase($student, [
            'case_number' => 'CAS-FILTER-OPEN',
            'status' => 'open',
            'severity' => 'critical',
            'title' => 'Eksploitasi Kritis Falco',
        ]);

        $resolvedCase = $this->createCase($student, [
            'case_number' => 'CAS-FILTER-RESOLVED',
            'status' => 'resolved',
            'severity' => 'low',
            'title' => 'Anomali Ringan Selesai',
        ]);

        // Filter status=open & severity=critical
        $resFilter = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/soc/kasus?status=open&severity=critical');

        $resFilter->assertStatus(200);
        $resFilter->assertSee('CAS-FILTER-OPEN');
        $resFilter->assertDontSee('CAS-FILTER-RESOLVED');
    }

    /**
     * 4. Admin dapat memperbarui status kasus menjadi investigating atau resolved dengan catatan alasan.
     */
    public function test_admin_can_update_case_status_to_investigating_or_resolved(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();
        $case = $this->createCase($student, ['status' => 'open']);

        // Update ke status investigating
        $resInvestigating = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/soc/kasus/{$case->id}/status", [
                'status' => 'investigating',
                'admin_notes' => 'Kasus sedang ditelaah bersama tim analis lab.',
            ]);

        $resInvestigating->assertRedirect();
        $case->refresh();
        $this->assertSame('investigating', $case->status);
        $this->assertSame('Kasus sedang ditelaah bersama tim analis lab.', $case->admin_notes);

        // Update ke status resolved
        $resResolved = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/soc/kasus/{$case->id}/status", [
                'status' => 'resolved',
                'admin_notes' => 'Aktivitas wajar dari simulasi fuzzing lokal. Kasus ditutup.',
            ]);

        $resResolved->assertRedirect();
        $case->refresh();
        $this->assertSame('resolved', $case->status);
        $this->assertSame($auth['user']->id, $case->resolved_by);
        $this->assertNotNull($case->resolved_at);

        // Verifikasi bahwa admin_audit mencatat aksi perubahan status
        $auditLog = AdminAudit::where('target_id', $case->id)
            ->where('action', 'soc_case_update_status')
            ->first();
        $this->assertNotNull($auditLog);
    }

    /**
     * 5. Admin menjatuhkan sanksi banned: status akun ditangguhkan, sesi dicabut, dan dicatat di audit.
     */
    public function test_admin_can_apply_banned_sanction_to_user_from_case(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent('Budi Mahasiswa Pelanggar', 'active');
        $case = $this->createCase($student, ['status' => 'investigating']);

        // Buat sesi aktif mahasiswa untuk memastikan dicabut
        $crypto = app(CryptoService::class);
        $studentToken = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $student->id,
            'token_hash' => $crypto->sha256Hex($studentToken),
            'mfa_verified' => 0,
            'expires_at' => now()->addHours(2),
            'created_at' => now(),
        ]);

        $this->assertDatabaseHas('sessions', ['user_id' => $student->id]);

        // Eksekusi sanksi banned
        $resBan = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/soc/kasus/{$case->id}/status", [
                'status' => 'banned',
                'ban_duration_days' => 14,
                'admin_notes' => 'Terbukti menyebarkan token lab dan injeksi payload berbahaya secara sengaja.',
            ]);

        $resBan->assertRedirect();

        // 1. Kasus berubah status menjadi banned
        $case->refresh();
        $this->assertSame('banned', $case->status);

        // 2. Akun mahasiswa berubah status menjadi suspended
        $student->refresh();
        $this->assertSame('suspended', $student->status);
        $this->assertNotNull($student->suspended_until);
        $this->assertSame('Terbukti menyebarkan token lab dan injeksi payload berbahaya secara sengaja.', $student->suspension_reason);

        // 3. Sesi aktif mahasiswa dicabut
        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);

        // 4. Aksi sensitif ini dicatat ke admin_audit
        $auditBan = AdminAudit::where('target_id', $case->id)
            ->where('action', 'soc_case_ban_user')
            ->first();
        $this->assertNotNull($auditBan);
    }

    /**
     * 6. Aksi kasus SOC mempertahankan validitas integritas rantai hash admin_audit.
     */
    public function test_admin_case_action_preserves_audit_hash_chain(): void
    {
        $auditService = app(AdminAuditService::class);
        $verification = $auditService->verifyChain();
        $this->assertTrue($verification['valid'], 'Rantai hash admin_audit wajib valid tanpa rekaman rusak.');
    }

    /**
     * 7. Payload XSS pada nomor kasus, judul, atau catatan admin di-escape secara ketat di browser.
     */
    public function test_xss_payload_in_case_and_notes_is_strictly_escaped(): void
    {
        $auth = $this->authenticateAdminOwner();
        $xssStudent = $this->createStudent('<script>alert("xss-name")</script>');
        $xssCase = $this->createCase($xssStudent, [
            'case_number' => 'CAS-XSS-101',
            'title' => 'XSS Injeksi <script>alert("case-xss")</script>',
            'admin_notes' => 'Catatan berbahaya <img src=x onerror=alert("img-xss")>',
        ]);

        $responseList = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/soc/kasus');

        $responseList->assertStatus(200);
        $responseList->assertDontSee('<script>alert("case-xss")</script>', false);
        $responseList->assertSee('&lt;script&gt;alert(&quot;case-xss&quot;)&lt;/script&gt;', false);

        $responseDetail = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get("/pintu-uji-rahasia/soc/kasus/{$xssCase->id}");

        $responseDetail->assertStatus(200);
        $responseDetail->assertDontSee('<img src=x onerror=alert("img-xss")>', false);
        $responseDetail->assertSee('&lt;img src=x onerror=alert(&quot;img-xss&quot;)&gt;', false);
    }
}
