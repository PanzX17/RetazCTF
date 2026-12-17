<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

class UserProfileAndUnifiedFlowTest extends IsolatedTestCase
{
    /**
     * Helper untuk membuat mahasiswa dengan sesi valid.
     */
    protected function authenticateStudent(): array
    {
        $userId = (string) Str::uuid();
        $email = 'mahasiswa.profil.'.substr($userId, 0, 8).'@kampus.ac.id';
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        DB::table('users')->insert([
            'id' => $userId,
            'email' => $email,
            'full_name' => 'Ahmad Praktikan',
            'role' => 'mahasiswa',
            'profession' => 'Mahasiswa',
            'status' => 'active',
            'skill_level' => 'Pemula',
            'tos_accepted_at' => $nowStr,
            'research_consent' => 1,
            'research_consent_at' => $nowStr,
            'research_pseudonym' => 'MHS-'.strtoupper(substr(hash('sha256', $userId), 0, 8)),
            'mfa_enabled' => 0,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ]);

        $sessionToken = Str::random(40);
        $hashedToken = hash('sha256', $sessionToken);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'token_hash' => $hashedToken,
            'correlation_id' => (string) Str::uuid(),
            'mfa_verified' => 0,
            'expires_at' => CarbonImmutable::now('UTC')->addHours(8)->format('Y-m-d H:i:s.v'),
            'created_at' => $nowStr,
        ]);

        return [
            'id' => $userId,
            'email' => $email,
            'name' => 'Ahmad Praktikan',
            'token' => $sessionToken,
        ];
    }

    /**
     * 1. Mahasiswa yang login mengakses / melihat beranda utama (bukan diisolasi ke /beranda).
     */
    public function test_authenticated_student_views_unified_home_page(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/');

        $response->assertStatus(200);
        $response->assertViewIs('landing');
        $response->assertSee('Selamat Datang Kembali, Ahmad Praktikan');
        $response->assertSee('Masuk token kelas');
        $response->assertSee('/profil');
    }

    /**
     * 2. Rute /beranda mengalihkan pengguna terotentikasi langsung ke / (halaman utama).
     */
    public function test_beranda_redirects_to_home(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/beranda');

        $response->assertRedirect('/');
    }

    /**
     * 3. Pengunjung anonim yang membuka /profil diarahkan ke modal login.
     */
    public function test_guest_access_to_profile_is_redirected_to_login(): void
    {
        $response = $this->get('/profil');
        $response->assertRedirect('/?masuk=1');
    }

    /**
     * 4. Mahasiswa terotentikasi dapat membuka /profil dan melihat tab identitas, kartu reflektif, dan rekam belajar.
     */
    public function test_authenticated_student_can_view_profile_page(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/profil');

        $response->assertStatus(200);
        $response->assertViewIs('profil');
        $response->assertSee('Profil &amp; Rekam Pembelajaran', false);
        $response->assertSee('Identitas &amp; Edit Profil', false);
        $response->assertSee('Progres Belajar Pribadi');
        $response->assertSee('Papan Peringkat Kelas');
        $response->assertSee('reflective-card');
        $response->assertSee($student['email']);
    }

    /**
     * 5. Mahasiswa dapat memperbarui nama lengkap dan status consent lewat endpoint /api/profile/update.
     */
    public function test_student_can_update_profile(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->postJson('/api/profile/update', [
                'fullName' => 'Ahmad Cyber Specialist',
                'profession' => 'Mahasiswa',
                'researchConsent' => true,
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'ok' => true,
            'message' => 'Profil berhasil diperbarui.',
            'user' => [
                'id' => $student['id'],
                'fullName' => 'Ahmad Cyber Specialist',
            ],
        ]);

        $updatedUser = DB::table('users')->where('id', $student['id'])->first();
        $this->assertSame('Ahmad Cyber Specialist', $updatedUser->full_name);
    }

    /**
     * 6. Validasi nama pada pembaruan profil (wajib diisi dan minimal 2 karakter).
     */
    public function test_profile_update_validates_full_name(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->postJson('/api/profile/update', [
                'fullName' => 'A',
            ]);

        $response->assertStatus(400);
        $response->assertJson([
            'ok' => false,
            'code' => 'INVALID_NAME',
        ]);
    }

    /**
     * Peran pengguna di luar daftar putih ditolak dan nilai tersimpan tidak berubah.
     */
    public function test_profile_update_rejects_unknown_profession(): void
    {
        $student = $this->authenticateStudent();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->postJson('/api/profile/update', [
                'fullName' => 'Ahmad Praktikan',
                'profession' => 'Administrator',
            ]);

        $response->assertStatus(400);
        $response->assertJson(['ok' => false, 'code' => 'INVALID_PROFESSION']);
        $this->assertSame('Mahasiswa', DB::table('users')->where('id', $student['id'])->value('profession'));
    }

    /**
     * Nilai tersimpan di luar daftar tidak dipilih diam-diam sebagai "Mahasiswa" di dropdown.
     */
    public function test_profile_dropdown_shows_unset_for_unknown_stored_profession(): void
    {
        $student = $this->authenticateStudent();
        DB::table('users')->where('id', $student['id'])->update(['profession' => 'Admin lama']);

        $html = $this->withCredentials()
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/profil')->assertStatus(200)->getContent();

        $this->assertMatchesRegularExpression('/<option value="" selected>Belum diatur<\/option>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="Mahasiswa"\s+selected/', $html);
    }

    /**
     * 7. Rute lama /progres dan /leaderboard mengalihkan ke tab yang sesuai di /profil.
     */
    public function test_legacy_routes_redirect_to_profile_tabs(): void
    {
        $student = $this->authenticateStudent();

        $resProgres = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/progres');
        $resProgres->assertRedirect('/profil?tab=progres');

        $resLeaderboard = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/leaderboard');
        $resLeaderboard->assertRedirect('/profil?tab=leaderboard');
    }

    /**
     * 8. Aturan main tidak tampil di navbar beranda dan mahasiswa aktif dialihkan ke / bila membuka /aturan-main.
     */
    public function test_aturan_main_is_not_in_navbar_and_redirects_active_student_to_home(): void
    {
        $student = $this->authenticateStudent();

        // Di navbar beranda tidak ada tautan nav Aturan Main
        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/');
        $response->assertStatus(200);
        $response->assertDontSee('class="launch-nav-link" href="/aturan-main"', false);
        $response->assertDontSee('>Aturan Main</a>', false);

        // Mahasiswa aktif yang membuka /aturan-main dialihkan langsung ke beranda
        $responseAturan = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $student['token'])
            ->get('/aturan-main');
        $responseAturan->assertRedirect('/');
    }

    /**
     * 9. Pengguna admin melihat tombol pintas Dashboard Admin di bilah navigasi utama.
     */
    public function test_admin_user_sees_admin_dashboard_link_in_navbar(): void
    {
        $userId = (string) Str::uuid();
        $email = 'admin.nav.'.substr($userId, 0, 8).'@kampus.ac.id';
        $nowStr = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.v');

        DB::table('users')->insert([
            'id' => $userId,
            'email' => $email,
            'full_name' => 'Budi Administrator',
            'role' => 'admin',
            'profession' => 'Staff IT & Lab',
            'status' => 'active',
            'skill_level' => 'Pemula',
            'tos_accepted_at' => $nowStr,
            'research_consent' => 1,
            'research_consent_at' => $nowStr,
            'research_pseudonym' => 'ADM-'.strtoupper(substr(hash('sha256', $userId), 0, 8)),
            'mfa_enabled' => 1,
            'correlation_id' => (string) Str::uuid(),
            'created_at' => $nowStr,
            'updated_at' => $nowStr,
        ]);

        $sessionToken = Str::random(40);
        $hashedToken = hash('sha256', $sessionToken);

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'token_hash' => $hashedToken,
            'correlation_id' => (string) Str::uuid(),
            'mfa_verified' => 1,
            'expires_at' => CarbonImmutable::now('UTC')->addHours(8)->format('Y-m-d H:i:s.v'),
            'created_at' => $nowStr,
        ]);

        $response = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $sessionToken)
            ->get('/belajar');

        $response->assertStatus(200);
        $response->assertSee('href="/pintu-uji-rahasia/dasbor"', false);
        $response->assertSee('Dashboard Admin');
    }
}
