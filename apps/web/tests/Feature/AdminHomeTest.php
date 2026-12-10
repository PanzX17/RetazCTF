<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * The admin sidebar link "Ke Beranda Platform" points at "/". An admin used to be redirected
 * straight back to /admin, so the home page could never be reached.
 */
class AdminHomeTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private string $ownerEmail = 'admin.beranda@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => $this->ownerEmail]);
        config(['admin.session_ttl_minutes' => 30]);
    }

    private function adminToken(): string
    {
        $admin = $this->ensureOwnerAdmin($this->ownerEmail);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return $token;
    }

    public function test_an_admin_can_open_the_home_page_and_go_back_to_the_dashboard(): void
    {
        $html = $this->withCredentials()->withUnencryptedCookie('kancil_session', $this->adminToken())
            ->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('href="/pintu-uji-rahasia/dasbor"', $html);
        $this->assertStringContainsString('Dashboard Admin', $html);
        $this->assertStringNotContainsString('data-testid="nav-login-btn"', $html);
    }

    public function test_visitors_and_students_keep_their_own_home(): void
    {
        $guest = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="nav-login-btn"', $guest);
        $this->assertStringNotContainsString('data-testid="nav-admin-btn"', $guest);

        $s = $this->createStudentSession('home1');
        $student = $this->withCredentials()->withUnencryptedCookie('kancil_session', $s['token'])->get('/');
        $this->assertStringNotContainsString('data-testid="nav-admin-btn"', (string) $student->getContent());
    }
}
