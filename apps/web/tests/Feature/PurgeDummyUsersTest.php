<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

/**
 * T-29: purging only removes accounts marked as dummy (@example.test), and the web action needs a TOTP.
 */
class PurgeDummyUsersTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    /** @return array{token: string, totp: string} */
    private function ownerSession(): array
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $crypto = app(CryptoService::class);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'token_hash' => $crypto->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return ['token' => $token, 'totp' => $crypto->generateTotpCode($crypto->decryptMfaSecret($owner->mfa_secret_encrypted))];
    }

    private function makeUser(string $domain, string $role = 'mahasiswa'): User
    {
        return User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'uji.'.Str::random(8).'@'.$domain,
            'full_name' => 'Akun Uji',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function purge(string $token, array $body = [])
    {
        return $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->post('/pintu-uji-rahasia/pengguna/purge-dummy', $body);
    }

    public function test_only_example_test_accounts_are_removed_and_real_users_survive(): void
    {
        $s = $this->ownerSession();
        $dummy = $this->makeUser('example.test');
        $student = $this->makeUser('mhs.kampus.ac.id');
        $lecturer = $this->makeUser('kampus.ac.id', 'dosen');

        $this->purge($s['token'], ['totp_code' => $s['totp']])->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $dummy->id]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $this->assertDatabaseHas('users', ['id' => $lecturer->id]);
        $this->assertDatabaseHas('users', ['email' => self::OWNER]);
    }

    public function test_without_a_valid_totp_nothing_is_deleted(): void
    {
        $s = $this->ownerSession();
        $dummy = $this->makeUser('example.test');

        $this->purge($s['token'])->assertSessionHas('error');
        $this->purge($s['token'], ['totp_code' => '000000'])->assertSessionHas('error');
        $this->purge($s['token'], ['totp_code' => 'abcdef'])->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $dummy->id]);
    }

    public function test_purge_is_audited_and_totp_attempts_are_rate_limited(): void
    {
        $s = $this->ownerSession();
        $this->makeUser('example.test');

        $this->purge($s['token'], ['totp_code' => $s['totp']])->assertSessionHas('success');
        $this->assertNotNull(AdminAudit::where('action', 'purge_dummy_users')->latest('id')->first());

        for ($i = 0; $i < 5; $i++) {
            $this->purge($s['token'], ['totp_code' => '000000']);
        }
        $this->assertSame(429, $this->purge($s['token'], ['totp_code' => '000000'])->getStatusCode());
    }

    public function test_artisan_purge_uses_the_same_dummy_rule(): void
    {
        $dummy = $this->makeUser('example.test');
        $student = $this->makeUser('mhs.kampus.ac.id');

        Artisan::call('admin:purge-dummy', ['--force' => true]);

        $this->assertDatabaseMissing('users', ['id' => $dummy->id]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
    }

    public function test_no_personal_email_address_is_written_in_application_code(): void
    {
        $hits = [];
        foreach (['app', 'routes', 'config', 'database/seeders', 'resources/views'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && preg_match('/\.(php|blade\.php)$/', $file->getFilename())
                    && preg_match('/[A-Za-z0-9._-]+@(gmail|yahoo|outlook|hotmail)\.com/i', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
