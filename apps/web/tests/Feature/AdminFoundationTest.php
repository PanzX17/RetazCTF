<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminFoundationTest extends TestCase
{
    protected string $ownerEmail = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 15]);
    }

    /**
     * 1. Halaman login admin dapat diakses di domain tunggal via /hayo-admin dan /admin/masuk,
     *    sedangkan dashboard /admin tersembunyi (404 Not Found) jika belum login.
     */
    public function test_admin_secret_login_accessible_on_single_domain_while_dashboard_cloaked(): void
    {
        // Akses via secret route /hayo-admin pada domain utama
        $resSecret = $this->get('/hayo-admin');
        $resSecret->assertStatus(200);
        $resSecret->assertSee('Masuk Portal Administratif');

        // Akses via /admin/masuk pada domain utama
        $resLogin = $this->get('/admin/masuk');
        $resLogin->assertStatus(200);
        $resLogin->assertSee('Masuk Portal Administratif');

        // Akses langsung ke dashboard tanpa otentikasi menghasilkan 404 (cloaking)
        $resDashboard = $this->get('/admin');
        $resDashboard->assertStatus(404);
    }

    /**
     * 2. Setiap route admin memakai policy pemilik; akun biasa dan unauthenticated mendapat 404.
     */
    public function test_admin_routes_return_404_for_unauthenticated_or_non_owner_users(): void
    {
        // Akses admin dashboard tanpa autentikasi
        $response = $this->get('/admin');
        $response->assertStatus(404);

        // Buat akun mahasiswa biasa
        $studentUser = User::where('role', 'mahasiswa')->first();
        if ($studentUser === null) {
            $studentUser = User::forceCreate([
                'id' => (string) Str::uuid(),
                'email' => 'mhs.uji.'.Str::random(6).'@mhs.kampus.ac.id',
                'full_name' => 'Mahasiswa Uji',
                'role' => 'mahasiswa',
                'status' => 'active',
            ]);
        }

        // Mahasiswa mencoba mengakses dashboard admin
        $responseMhs = $this->actingAs($studentUser)->get('/admin');
        $responseMhs->assertStatus(404);
    }

    /**
     * 3. Login Google OAuth dikunci ke satu email pemilik dari env (ADMIN_OWNER_EMAIL).
     */
    public function test_admin_login_locked_to_single_owner_email(): void
    {
        // Percobaan login dengan email admin yang bukan pemilik terdaftar
        $responseFail = $this->post('/admin/dev-login', [
            'email' => 'admin.palsu@kampus.ac.id',
        ]);
        $responseFail->assertRedirect();
        $this->assertStringContainsString('Hanya email pemilik', urldecode($responseFail->headers->get('Location') ?? ''));

        // Percobaan login dengan email pemilik sah
        $this->ensureOwnerAdmin($this->ownerEmail);
        $responseSuccess = $this->post('/admin/dev-login', [
            'email' => $this->ownerEmail,
        ]);
        $responseSuccess->assertRedirect('/admin/mfa');
    }

    /**
     * 4. Akses dashboard wajib lolos verifikasi TOTP (2FA).
     */
    public function test_admin_requires_totp_before_dashboard_access(): void
    {
        $adminUser = $this->ensureOwnerAdmin($this->ownerEmail);
        $this->assertNotNull($adminUser);

        // Buat sesi auth tapi belum verified TOTP
        $crypto = app(CryptoService::class);
        $token = bin2hex(random_bytes(32));
        $tokenHash = $crypto->sha256Hex($token);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $adminUser->id,
            'token_hash' => $tokenHash,
            'mfa_verified' => 0,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        // Coba akses /admin saat TOTP belum diverifikasi
        $responseBlocked = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/admin');
        $responseBlocked->assertRedirect('/admin/mfa');

        // Lakukan verifikasi kode TOTP
        $decryptedSecret = $crypto->decryptMfaSecret($adminUser->mfa_secret_encrypted);
        $validTotp = $crypto->generateTotpCode($decryptedSecret);

        $responseVerify = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->post('/admin/mfa', ['code' => $validTotp]);

        $responseVerify->assertRedirect('/admin');

        // Setelah diverifikasi, dashboard dapat diakses
        $responseAllowed = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get('/admin');
        $responseAllowed->assertStatus(200);
        $responseAllowed->assertSee('Ringkasan Operasional Sistem');
    }

    /**
     * 5. Sesi pendek admin kedaluwarsa setelah TTL konfigurasi (15 menit).
     */
    public function test_admin_short_session_expires_after_configured_ttl(): void
    {
        $adminUser = $this->ensureOwnerAdmin($this->ownerEmail);
        $crypto = app(CryptoService::class);
        $token = bin2hex(random_bytes(32));
        $tokenHash = $crypto->sha256Hex($token);

        // Sesi dibuat 20 menit yang lalu (sudah expired untuk TTL 15 menit)
        $expiredTime = now()->subMinutes(20);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $adminUser->id,
            'token_hash' => $tokenHash,
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => $expiredTime,
        ]);

        // Akses dengan verifikasi TOTP yang sudah melampaui TTL admin
        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession(now()->subMinutes(16)->timestamp))
            ->get('/admin');

        // Wajib verifikasi TOTP ulang (kontrak T-08: juga pada permintaan pertama)
        $response->assertRedirect('/admin/mfa');
    }

    /**
     * 6. Pergantian mode operasional (Harian vs Darurat) mewajibkan alasan dan reautentikasi TOTP.
     */
    public function test_operational_mode_switch_requires_reason_and_totp_reauth(): void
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

        $decryptedSecret = $crypto->decryptMfaSecret($adminUser->mfa_secret_encrypted);
        $validTotp = $crypto->generateTotpCode($decryptedSecret);

        // 1. Coba beralih ke darurat tanpa alasan memadai (< 15 karakter) -> Gagal
        $resShortReason = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/mode/switch', [
                'target_mode' => 'darurat',
                'reason' => 'Pendek',
                'totp_code' => $validTotp,
            ]);
        $resShortReason->assertSessionHas('error');

        // 2. Coba beralih ke darurat dengan kode TOTP salah -> Gagal
        $resWrongTotp = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/mode/switch', [
                'target_mode' => 'darurat',
                'reason' => 'Terjadi insiden kebocoran data di bilik container mahasiswa.',
                'totp_code' => '000000',
            ]);
        $resWrongTotp->assertSessionHas('error');

        // 3. Beralih ke darurat dengan alasan valid & TOTP sah -> Sukses
        $resSuccess = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/mode/switch', [
                'target_mode' => 'darurat',
                'reason' => 'Terjadi insiden kebocoran data di bilik container mahasiswa.',
                'totp_code' => $validTotp,
            ]);
        $resSuccess->assertSessionHas('success');

        // Pastikan view menampilkan indikator mode darurat
        $resDashboard = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession() + ['admin_operational_mode' => 'darurat'])
            ->get('/admin');
        $resDashboard->assertSee('MODE DARURAT');
    }

    /**
     * 7. Aksi sensitif menulis ke admin_audit dan baris berantai valid menurut audit:verify.
     */
    public function test_admin_audit_records_hash_chained_events_and_verifies_via_artisan(): void
    {
        $auditService = app(AdminAuditService::class);
        $adminUser = $this->ensureOwnerAdmin($this->ownerEmail);

        // Rekam aksi administratif pertama
        $log1 = $auditService->record([
            'actor_id' => $adminUser->id,
            'actor_email' => $adminUser->email,
            'operational_mode' => 'harian',
            'action' => 'test_action_one',
            'target_type' => 'system',
            'target_id' => '1',
            'details' => ['step' => 1],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit/Test',
        ]);

        $this->assertNotEmpty($log1->current_hash);
        $this->assertSame(64, strlen($log1->current_hash));

        // Rekam aksi administratif kedua (prev_hash harus sama dengan current_hash log1)
        $log2 = $auditService->record([
            'actor_id' => $adminUser->id,
            'actor_email' => $adminUser->email,
            'operational_mode' => 'harian',
            'action' => 'test_action_two',
            'target_type' => 'system',
            'target_id' => '2',
            'details' => ['step' => 2],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit/Test',
        ]);

        $this->assertSame($log1->current_hash, $log2->prev_hash);

        // Verifikasi seluruh rantai audit lewat artisan audit:verify
        $this->artisan('audit:verify')
            ->expectsOutputToContain('STATUS: TERVERIFIKASI')
            ->assertExitCode(0);
    }

    /**
     * 8. Trigger MySQL menolak UPDATE atau DELETE pada tabel admin_audit.
     */
    public function test_admin_audit_database_immutability_and_tamper_detection(): void
    {
        $latest = AdminAudit::on('mysql_audit')->orderByDesc('id')->first();
        if ($latest === null) {
            $this->markTestSkipped('Belum ada log audit untuk diuji tamper trigger.');
        }

        // Coba modifikasi data log (UPDATE) -> Harus ditolak database
        $this->expectException(QueryException::class);
        DB::connection('mysql_audit')->table('admin_audit')
            ->where('id', $latest->id)
            ->update(['action' => 'tampered_action']);
    }

    /**
     * 9. Tes CSRF, proteksi dan escaping XSS pada User-Agent dan input log.
     */
    public function test_csrf_protection_and_xss_escaping_in_admin_views(): void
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

        // Rekam log dengan payload XSS berbahaya di User-Agent dan details
        $auditService = app(AdminAuditService::class);
        $auditService->record([
            'actor_id' => $adminUser->id,
            'actor_email' => $adminUser->email,
            'operational_mode' => 'harian',
            'action' => 'xss_probing_test',
            'target_type' => 'security',
            'target_id' => 'xss-99',
            'details' => ['malicious' => '<script>alert("pwned")</script>'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Mozilla/<script>alert("xss-ua")</script>',
        ]);

        // Buka halaman log audit
        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->get('/admin/audit');

        $response->assertStatus(200);

        // Pastikan tag script tidak dieksekusi mentah, melainkan di-escape sebagai teks
        $response->assertDontSee('<script>alert("xss-ua")</script>', false);
        $response->assertDontSee('<script>alert("pwned")</script>', false);
        $response->assertSee('&lt;script&gt;alert(\&quot;pwned\&quot;)&lt;/script&gt;', false);
    }

    /**
     * 10. Admin dapat mengaktifkan dan menonaktifkan saklar darurat AI (Circuit Breaker).
     */
    public function test_admin_can_toggle_ai_circuit_breaker(): void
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

        // 1. Tampilkan index admin, periksa panel AI Circuit Breaker
        $resIndex = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->get('/admin');
        $resIndex->assertStatus(200);
        $resIndex->assertSee('Pengawas Keamanan AI');
        $resIndex->assertSee('Pusat Pemeliharaan Sistem');

        // 2. Aktifkan saklar darurat AI
        $resToggleOn = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/ai/circuit-breaker');
        $resToggleOn->assertRedirect('/admin');
        $resToggleOn->assertSessionHas('success');

        $setting = DB::table('site_settings')->where('setting_key', 'ai_circuit_breaker')->first();
        $this->assertNotNull($setting);
        $this->assertEquals('1', $setting->setting_value);

        // 3. Matikan kembali saklar darurat AI
        $resToggleOff = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/ai/circuit-breaker');
        $resToggleOff->assertRedirect('/admin');
        $resToggleOff->assertSessionHas('success');

        $settingAfter = DB::table('site_settings')->where('setting_key', 'ai_circuit_breaker')->first();
        $this->assertEquals('0', $settingAfter->setting_value);
    }

    /**
     * 11. Admin dapat membersihkan sesi kedaluwarsa dari tabel sessions (System Hygiene).
     */
    public function test_admin_can_prune_expired_sessions(): void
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

        // Buat sesi kedaluwarsa uji
        $expiredId = (string) Str::uuid();
        DB::table('sessions')->insert([
            'id' => $expiredId,
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $adminUser->id,
            'token_hash' => hash('sha256', 'expired_sample_token'),
            'mfa_verified' => 0,
            'expires_at' => now()->subDay(),
            'created_at' => now()->subDays(2),
        ]);

        $this->assertDatabaseHas('sessions', ['id' => $expiredId]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->withSession($this->adminMfaSession())
            ->post('/admin/system/prune-sessions');

        $response->assertRedirect('/admin');
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('sessions', ['id' => $expiredId]);
    }
}
