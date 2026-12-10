<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class AdminUserManagementTest extends IsolatedTestCase
{
    protected string $ownerEmail = 'admin.users@kampus.ac.id';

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
     * Helper untuk membuat mahasiswa uji.
     */
    protected function createStudent(): User
    {
        return User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'mhs.user.'.Str::random(8).'@mhs.kampus.ac.id',
            'full_name' => 'Mahasiswa Penguji',
            'role' => 'mahasiswa',
            'status' => 'active',
            'profession' => 'Mahasiswa',
        ]);
    }

    /**
     * 1. Tamu dan pengguna biasa tidak dapat mengakses rute manajemen pengguna (endpoint cloaking 404).
     */
    public function test_guest_or_regular_user_cannot_access_user_management(): void
    {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
        $this->flushSession();

        $resUnauth = $this->get('/pintu-uji-rahasia/pengguna');
        $resUnauth->assertStatus(404);

        $student = $this->createStudent();
        $resStudent = $this->actingAs($student)->get('/pintu-uji-rahasia/pengguna');
        $resStudent->assertStatus(404);
    }

    /**
     * 2. Admin pemilik dengan verifikasi TOTP dapat membuka halaman manajemen pengguna.
     */
    public function test_admin_owner_with_totp_can_view_user_management_page(): void
    {
        $auth = $this->authenticateAdminOwner();

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/pengguna');

        $response->assertStatus(200);
        $response->assertViewIs('admin.users.index');
        $response->assertSee('Manajemen Pengguna &amp; Dosen', false);
        $response->assertSee('Tambah Pengguna Baru');
        $response->assertSee('Impor Massal CSV');
    }

    /**
     * 3. Admin dapat menyaring dan mencari pengguna berdasarkan kata kunci, role, dan status.
     */
    public function test_admin_can_filter_and_search_users(): void
    {
        $auth = $this->authenticateAdminOwner();

        $uniqueKeyword = 'Unik_'.Str::random(6);
        $targetUser = User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => strtolower($uniqueKeyword).'@kampus.ac.id',
            'full_name' => 'Dosen '.$uniqueKeyword,
            'role' => 'dosen',
            'status' => 'active',
        ]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/pengguna?q='.$uniqueKeyword.'&role=dosen&status=active');

        $response->assertStatus(200);
        $response->assertSee($targetUser->email);
        $response->assertSee($targetUser->full_name);
    }

    /**
     * 4. Admin dapat menambahkan akun pengguna baru secara manual dengan password ter-hash.
     */
    public function test_admin_can_create_new_user_with_hashed_password(): void
    {
        $auth = $this->authenticateAdminOwner();
        $testEmail = 'dosen.baru.'.Str::random(6).'@univ.ac.id';

        $payload = [
            'full_name' => 'Dr. Andi Santoso, M.Kom',
            'email' => $testEmail,
            'role' => 'dosen',
            'status' => 'active',
            'profession' => 'Dosen Keamanan Informasi',
            'student_id' => '198501012010121001',
            'password' => 'KancilSecure2026!',
            'password_confirmation' => 'KancilSecure2026!',
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/pengguna', $payload);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $user = User::where('email', $testEmail)->first();
        $this->assertNotNull($user);
        $this->assertEquals('Dr. Andi Santoso, M.Kom', $user->full_name);
        $this->assertEquals('dosen', $user->role);
        $this->assertEquals('active', $user->status);
        $this->assertTrue(Hash::check('KancilSecure2026!', $user->password_hash));
    }

    /**
     * 5. Admin dapat melakukan impor pengguna massal melalui berkas CSV.
     */
    public function test_admin_can_bulk_import_users_via_csv(): void
    {
        $auth = $this->authenticateAdminOwner();
        $rnd = Str::random(6);
        $csvEmail1 = 'import1.'.$rnd.'@kampus.ac.id';
        $csvEmail2 = 'import2.'.$rnd.'@kampus.ac.id';

        $csvContent = "full_name,email,role,institution,student_id,password\n".
            "Mahasiswa Import Satu,{$csvEmail1},mahasiswa,ITB,13520001,PassWord123!\n".
            "Dosen Import Dua,{$csvEmail2},dosen,UI,,PassWord456!\n";

        $file = UploadedFile::fake()->createWithContent('import_pengguna.csv', $csvContent);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/pengguna/import-csv', [
                'csv_file' => $file,
            ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $user1 = User::where('email', $csvEmail1)->first();
        $this->assertNotNull($user1);
        $this->assertEquals('mahasiswa', $user1->role);
        $this->assertTrue(Hash::check('PassWord123!', $user1->password_hash));

        $user2 = User::where('email', $csvEmail2)->first();
        $this->assertNotNull($user2);
        $this->assertEquals('dosen', $user2->role);
        $this->assertTrue(Hash::check('PassWord456!', $user2->password_hash));
    }

    /**
     * 6. Admin dapat memperbarui profil dan peran (role) pengguna.
     */
    public function test_admin_can_update_user_profile_and_role(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();

        $payload = [
            'full_name' => 'Nama Mahasiswa Diperbarui',
            'role' => 'dosen',
            'profession' => 'Peneliti',
            'student_id' => 'NIP-998877',
        ];

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$student->id}/update", $payload);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $updated = $student->fresh();
        $this->assertEquals('Nama Mahasiswa Diperbarui', $updated->full_name);
        $this->assertEquals('dosen', $updated->role);
        $this->assertEquals('Peneliti', $updated->profession);
    }

    /**
     * 7. Admin dapat mengubah status pengguna dan memutus sesi aktif secara instan saat dibekukan/blokir.
     */
    public function test_admin_can_update_user_status_and_revoke_active_sessions(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();

        // Buat sesi aktif dummy untuk mahasiswa ini
        $crypto = app(CryptoService::class);
        $dummyToken = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $student->id,
            'token_hash' => $crypto->sha256Hex($dummyToken),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        $this->assertDatabaseHas('sessions', ['user_id' => $student->id]);

        // Bekukan akun mahasiswa
        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$student->id}/status", [
                'status' => 'suspended',
                'reason' => 'Terindikasi melakukan serangan brute force pada bilik',
            ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        // Pastikan status akun di database telah suspended
        $this->assertEquals('suspended', $student->fresh()->status);

        // Pastikan seluruh sesi aktif user telah dicabut (dihapus dari tabel sessions)
        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);
    }

    /**
     * 8. Admin pemilik sistem terlindungi dari demosi atau pembekuan (Self-Lockout Prevention).
     */
    public function test_admin_cannot_demote_or_suspend_owner_admin(): void
    {
        $auth = $this->authenticateAdminOwner();
        $ownerAdmin = $auth['user'];

        // Coba demosi akun admin pemilik menjadi mahasiswa
        $resDemote = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$ownerAdmin->id}/update", [
                'full_name' => 'Owner Hacked',
                'role' => 'mahasiswa',
            ]);

        $resDemote->assertRedirect(route('admin.users.index'));
        $resDemote->assertSessionHas('error');
        $this->assertEquals('admin', $ownerAdmin->fresh()->role);

        // Coba bekukan akun admin pemilik
        $resSuspend = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$ownerAdmin->id}/status", [
                'status' => 'banned',
            ]);

        $resSuspend->assertRedirect(route('admin.users.index'));
        $resSuspend->assertSessionHas('error');
        $this->assertEquals('active', $ownerAdmin->fresh()->status);
    }

    /**
     * 9. Admin dapat mereset kata sandi sementara untuk pengguna.
     */
    public function test_admin_can_reset_user_temporary_password(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();
        $newPass = 'PassBaruKancil2026!';

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$student->id}/reset-password", [
                'new_password' => $newPass,
                'new_password_confirmation' => $newPass,
            ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');

        $this->assertTrue(Hash::check($newPass, $student->fresh()->password_hash));
    }

    /**
     * 10. Masukan pengguna terlindungi dari Stored XSS pada tabel dan modal.
     */
    public function test_user_inputs_are_protected_against_stored_xss(): void
    {
        $auth = $this->authenticateAdminOwner();
        $xssName = '<script>alert("xss")</script>';

        $user = User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'xss.'.Str::random(6).'@kampus.ac.id',
            'full_name' => $xssName,
            'role' => 'mahasiswa',
            'status' => 'active',
        ]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->get('/pintu-uji-rahasia/pengguna?q='.urlencode($user->email));

        $response->assertStatus(200);
        $response->assertDontSee($xssName, false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    /**
     * 11. Setiap aktivitas manajemen pengguna dicatat ke log audit dengan rantai hash SHA-256 yang valid.
     */
    public function test_user_management_actions_are_recorded_in_admin_audit_chain(): void
    {
        $auth = $this->authenticateAdminOwner();
        $student = $this->createStudent();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post("/pintu-uji-rahasia/pengguna/{$student->id}/update", [
                'full_name' => 'Audit Test User',
                'role' => 'mahasiswa',
            ]);

        $latestAudit = AdminAudit::where('action', 'update_user')->latest('id')->first();
        $this->assertNotNull($latestAudit);
        $this->assertEquals($auth['user']->id, $latestAudit->actor_id);
        $this->assertEquals($auth['user']->email, $latestAudit->actor_email);

        /** @var AdminAuditService $auditService */
        $auditService = app(AdminAuditService::class);
        $chainResult = $auditService->verifyChain();
        $this->assertTrue($chainResult['valid'], 'Integritas rantai hash audit harus valid.');
    }

    /**
     * 12. Admin pemilik dapat membersihkan seluruh akun pengguna dummy dengan aman.
     */
    public function test_admin_owner_can_purge_dummy_users(): void
    {
        $auth = $this->authenticateAdminOwner();

        // Buat beberapa akun dummy
        $dummy1 = User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'dummy.'.Str::random(8).'@example.test',
            'full_name' => 'Peserta Uji Coba 1',
            'role' => 'mahasiswa',
            'status' => 'active',
        ]);

        $dummy2 = User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'dummy.'.Str::random(8).'@example.test',
            'full_name' => 'Peserta Uji Coba 2',
            'role' => 'mahasiswa',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('users', ['id' => $dummy1->id]);
        $this->assertDatabaseHas('users', ['id' => $dummy2->id]);

        // Menghapus data butuh kode TOTP yang sah dari pemilik (T-29)
        $crypto = app(CryptoService::class);
        $totp = $crypto->generateTotpCode($crypto->decryptMfaSecret($auth['user']->mfa_secret_encrypted));

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $auth['token'])
            ->post('/pintu-uji-rahasia/pengguna/purge-dummy', ['totp_code' => $totp]);

        $response->assertRedirect('/pintu-uji-rahasia/pengguna');
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $dummy1->id]);
        $this->assertDatabaseMissing('users', ['id' => $dummy2->id]);
        $this->assertDatabaseHas('users', ['id' => $auth['user']->id]);

        $audit = AdminAudit::where('action', 'purge_dummy_users')->latest('id')->first();
        $this->assertNotNull($audit);
    }
}
