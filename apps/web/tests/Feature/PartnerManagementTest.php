<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\TechnologyPartner;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Services\CryptoService;
use App\Services\LandingPartnerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class PartnerManagementTest extends IsolatedTestCase
{
    protected string $ownerEmail = 'admin.partner@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 30]);
    }

    /**
     * Helper untuk membuat admin terautentikasi dan lolos verifikasi MFA TOTP.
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
     * Helper untuk memanggil rute sebagai tamu (guest) tanpa membawa cookie admin.
     */
    protected function getAsGuest(string $uri)
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->flushSession();

        return $this->get($uri);
    }

    /**
     * Helper untuk membuat mahasiswa uji.
     */
    protected function createStudent(): User
    {
        return User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'mhs.partner.'.Str::random(8).'@mhs.kampus.ac.id',
            'full_name' => 'Mahasiswa Penguji',
            'role' => 'mahasiswa',
            'status' => 'active',
            'profession' => 'Mahasiswa',
        ]);
    }

    /**
     * 1. Tamu dan pengguna biasa tidak dapat mengakses rute manajemen mitra (endpoint cloaking 404).
     */
    public function test_guest_or_regular_user_cannot_access_partner_management(): void
    {
        // Akses tanpa login menghasilkan 404 (cloaking)
        $resUnauth = $this->get('/pintu-uji-rahasia/tampilan/mitra');
        $resUnauth->assertStatus(404);

        // Mahasiswa yang login mencoba membuka rute admin menghasilkan 404
        $student = $this->createStudent();
        $resStudent = $this->actingAs($student)->get('/pintu-uji-rahasia/tampilan/mitra');
        $resStudent->assertStatus(404);
    }

    /**
     * 2. Admin pemilik dengan verifikasi TOTP dapat membuka halaman kelola mitra dan melihat daftar logo.
     */
    public function test_admin_owner_with_totp_can_view_partner_management_page(): void
    {
        $auth = $this->authenticateAdminOwner();

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/tampilan/mitra');

        $response->assertStatus(200);
        $response->assertViewIs('admin.partners.index');
        $response->assertSee('Kelola Mitra &amp; Standar Teknologi Landing Page', false);
        $response->assertSee('OWASP');
        $response->assertSee('Google');
        $response->assertSee('docker');
    }

    /**
     * 3. Admin dapat memperbarui teks header seksi (badge, judul, deskripsi) di site_settings.
     */
    public function test_admin_can_update_section_settings(): void
    {
        $auth = $this->authenticateAdminOwner();

        $payload = [
            'badge' => 'Standar Riset Keamanan Baru',
            'title' => 'Infrastruktur Pengujian Standar Internasional',
            'subtitle' => 'Platform Kancil mengadopsi standar kernel sandbox gVisor dan taksonomi OWASP Top 10.',
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra/section', $payload);

        $response->assertRedirect('/pintu-uji-rahasia/tampilan/mitra');
        $response->assertSessionHas('success');

        // Verifikasi bahwa pengaturan tersimpan di basis data
        $service = app(LandingPartnerService::class);
        $settings = $service->getSectionSettings();

        $this->assertEquals('Standar Riset Keamanan Baru', $settings['badge']);
        $this->assertEquals('Infrastruktur Pengujian Standar Internasional', $settings['title']);

        // Verifikasi landing page menampilkan teks baru untuk pengunjung (guest)
        $landingRes = $this->getAsGuest('/');
        $landingRes->assertStatus(200);
        $landingRes->assertSee('Standar Riset Keamanan Baru');
        $landingRes->assertSee('Infrastruktur Pengujian Standar Internasional');
    }

    /**
     * 4. Admin dapat menambahkan mitra baru dengan preset ikon aman.
     */
    public function test_admin_can_add_new_partner_with_safe_preset(): void
    {
        $auth = $this->authenticateAdminOwner();
        $uniqueName = 'Cloudflare Zero Trust '.Str::random(4);

        $payload = [
            'name' => $uniqueName,
            'badge_text' => 'Edge Security',
            'title_tooltip' => 'Cloudflare Zero Trust Protection Layer',
            'icon_key' => 'cloud',
            'sort_order' => 15,
            'is_active' => '1',
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra', $payload);

        $response->assertRedirect('/pintu-uji-rahasia/tampilan/mitra');
        $response->assertSessionHas('success');

        // Pastikan entitas ada di basis data
        $partner = TechnologyPartner::where('name', $uniqueName)->first();
        $this->assertNotNull($partner);
        $this->assertEquals('Edge Security', $partner->badge_text);
        $this->assertEquals('cloud', $partner->icon_key);
        $this->assertTrue((bool) $partner->is_active);

        // Verifikasi muncul di landing page marquee untuk pengunjung publik
        $landingRes = $this->getAsGuest('/');
        $landingRes->assertStatus(200);
        $landingRes->assertSee($uniqueName);
        $landingRes->assertSee('Edge Security');
    }

    /**
     * 5. Admin dapat mengubah (update) data mitra.
     */
    public function test_admin_can_update_existing_partner(): void
    {
        $auth = $this->authenticateAdminOwner();

        $partner = TechnologyPartner::firstOrCreate(
            ['id' => 'partner-test-update'],
            [
                'name' => 'Mitra Awal Uji',
                'badge_text' => 'Sub Awal',
                'title_tooltip' => 'Tooltip Awal',
                'icon_key' => 'owasp',
                'sort_order' => 10,
                'is_active' => 1,
            ]
        );

        $payload = [
            'name' => 'OWASP Security Lab Updated',
            'badge_text' => '2026 Edition',
            'title_tooltip' => 'Updated OWASP Standards for Cloud Security',
            'icon_key' => 'owasp',
            'sort_order' => 50,
            'is_active' => '1',
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra/'.$partner->id.'/update', $payload);

        $response->assertRedirect('/pintu-uji-rahasia/tampilan/mitra');

        $partner->refresh();
        $this->assertEquals('OWASP Security Lab Updated', $partner->name);
        $this->assertEquals('2026 Edition', $partner->badge_text);
        $this->assertEquals(50, $partner->sort_order);
    }

    /**
     * 6. Admin dapat menonaktifkan dan mengaktifkan kembali mitra (toggle status).
     */
    public function test_admin_can_toggle_partner_status(): void
    {
        $auth = $this->authenticateAdminOwner();

        $partner = TechnologyPartner::create([
            'id' => (string) Str::uuid(),
            'name' => 'Mitra Toggle Test '.Str::random(4),
            'badge_text' => 'Toggle',
            'title_tooltip' => 'Testing Toggle',
            'icon_key' => 'linux',
            'sort_order' => 88,
            'is_active' => 1,
        ]);
        $initialStatus = $partner->is_active;

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra/'.$partner->id.'/toggle');

        $response->assertRedirect('/pintu-uji-rahasia/tampilan/mitra');

        $partner->refresh();
        $this->assertNotEquals($initialStatus, (bool) $partner->is_active);

        // Jika nonaktif, pastikan tidak masuk ke list getActivePartners
        if (! $partner->is_active) {
            $activeList = app(LandingPartnerService::class)->getActivePartners();
            $names = array_column($activeList, 'name');
            $this->assertNotContains($partner->name, $names);
        }
    }

    /**
     * 7. Admin dapat menghapus mitra.
     */
    public function test_admin_can_delete_partner(): void
    {
        $auth = $this->authenticateAdminOwner();

        // Buat mitra uji sementara untuk dihapus
        $dummyPartner = TechnologyPartner::create([
            'id' => (string) Str::uuid(),
            'name' => 'Mitra Dihapus Segera',
            'title_tooltip' => 'Testing Partner Deletion',
            'icon_key' => 'terminal',
            'sort_order' => 99,
            'is_active' => 1,
        ]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra/'.$dummyPartner->id.'/delete');

        $response->assertRedirect('/pintu-uji-rahasia/tampilan/mitra');

        $this->assertDatabaseMissing('technology_partners', [
            'id' => $dummyPartner->id,
        ]);
    }

    /**
     * 8. Proteksi XSS: Masukan berbahaya pada teks mitra harus di-escape atau di-strip secara aman.
     */
    public function test_partner_fields_are_protected_against_stored_xss(): void
    {
        $auth = $this->authenticateAdminOwner();

        $xssName = 'Mitra <script>alert("xss-name")</script>';
        $xssBadge = '<img src=x onerror=alert("xss-badge")>';
        $xssTooltip = '"><svg/onload=alert("xss-tooltip")>';

        $payload = [
            'name' => $xssName,
            'badge_text' => $xssBadge,
            'title_tooltip' => $xssTooltip,
            'icon_key' => 'terminal',
            'sort_order' => 1,
            'is_active' => '1',
        ];

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra', $payload);

        // Buka landing page sebagai publik dan verifikasi tidak ada script mentah yang dieksekusi
        $landingRes = $this->getAsGuest('/');
        $landingRes->assertStatus(200);

        // Tag script dan event handlers berbahaya tidak boleh ada dalam respons mentah HTML
        $landingRes->assertDontSee('<script>alert("xss-name")</script>', false);
        $landingRes->assertDontSee('<img src=x onerror=alert("xss-badge")>', false);
        $landingRes->assertDontSee('<svg/onload=alert("xss-tooltip")>', false);
    }

    /**
     * 9. Seluruh mutasi data mitra tercatat dalam rantai log audit (admin_audit) secara kriptografis.
     */
    public function test_partner_mutations_are_recorded_in_admin_audit_chain(): void
    {
        $auth = $this->authenticateAdminOwner();

        // Rekam aksi update seksi
        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/tampilan/mitra/section', [
                'badge' => 'Audit Test Badge',
                'title' => 'Audit Test Title',
                'subtitle' => 'Audit Test Subtitle',
            ]);

        // Pastikan entri audit tercatat dengan hash valid
        $lastAudit = AdminAudit::orderBy('created_at', 'desc')->first();
        $this->assertNotNull($lastAudit);
        $this->assertContains($lastAudit->action, ['admin.partners.section', 'update_landing_partners_section']);
        $this->assertNotEmpty($lastAudit->current_hash);

        // Verifikasi integritas rantai audit
        $auditService = app(AdminAuditService::class);
        $verifyResult = $auditService->verifyChain();
        $this->assertTrue($verifyResult['valid'], 'Integritas rantai audit admin harus valid.');
    }
}
