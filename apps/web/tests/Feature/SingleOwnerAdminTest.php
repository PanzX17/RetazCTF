<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\AppErrorException;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\IsolatedTestCase;

/**
 * T-20: the owner is the only admin; admin can neither be granted nor mass-assigned.
 */
class SingleOwnerAdminTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    private function ownerCookie(): string
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $owner->id,
            'token_hash' => app(CryptoService::class)->sha256Hex($token),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);
        $this->withSession($this->adminMfaSession());

        return $token;
    }

    private function makeStudent(): User
    {
        return User::forceCreate([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'email' => 'mhs.t20.'.Str::random(8).'@mhs.kampus.ac.id',
            'full_name' => 'Mahasiswa T20',
            'role' => 'mahasiswa',
            'status' => 'active',
        ]);
    }

    public function test_second_admin_cannot_be_created(): void
    {
        $token = $this->ownerCookie();
        $email = 'admin.kedua.'.Str::random(6).'@kampus.ac.id';

        $res = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->post('/pintu-uji-rahasia/pengguna', [
            'full_name' => 'Admin Kedua',
            'email' => $email,
            'password' => 'KataSandiKuat123#',
            'role' => 'admin',
        ]);

        $res->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => $email]);
    }

    public function test_existing_user_cannot_be_promoted_to_admin(): void
    {
        $token = $this->ownerCookie();
        $student = $this->makeStudent();

        $res = $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->post("/pintu-uji-rahasia/pengguna/{$student->id}/update", ['full_name' => 'Mahasiswa T20', 'role' => 'admin']);

        $res->assertSessionHasErrors('role');
        $this->assertSame('mahasiswa', DB::table('users')->where('id', $student->id)->value('role'));
    }

    public function test_owner_profile_can_still_be_edited_and_stays_admin(): void
    {
        $token = $this->ownerCookie();
        $owner = User::where('email', self::OWNER)->first();

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->post("/pintu-uji-rahasia/pengguna/{$owner->id}/update", ['full_name' => 'Pemilik Sistem', 'role' => 'admin'])
            ->assertSessionHasNoErrors();

        $this->assertSame('admin', DB::table('users')->where('id', $owner->id)->value('role'));
        $this->assertSame('Pemilik Sistem', DB::table('users')->where('id', $owner->id)->value('full_name'));
    }

    public function test_csv_import_cannot_create_admins(): void
    {
        $token = $this->ownerCookie();
        $email = 'impor.admin.'.Str::random(6).'@kampus.ac.id';
        $file = UploadedFile::fake()->createWithContent(
            'pengguna.csv',
            "nama,email,role,password\nImpor Admin,{$email},admin,KataSandiKuat123#\n"
        );

        $this->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->post('/pintu-uji-rahasia/pengguna/import-csv', ['csv_file' => $file]);

        $this->assertNotSame('admin', DB::table('users')->where('email', $email)->value('role'));
    }

    public function test_require_role_rejects_an_admin_who_is_not_the_owner(): void
    {
        $auth = app(AuthService::class);
        $ctx = fn (string $email) => [
            'user' => ['id' => 'u1', 'email' => $email, 'role' => 'admin', 'status' => 'active', 'tosAcceptedAt' => '2026-01-01'],
            'mfaVerified' => true,
        ];

        $thrown = null;
        try {
            $auth->requireRole($ctx('bukan.pemilik@kampus.ac.id'), ['admin']);
        } catch (AppErrorException $e) {
            $thrown = $e;
        }
        $this->assertNotNull($thrown);
        $this->assertSame(403, $thrown->statusCode);

        $ok = $auth->requireRole($ctx(self::OWNER), ['admin']);
        $this->assertSame(self::OWNER, $ok['user']['email']);
    }

    public function test_privileged_columns_are_not_mass_assignable(): void
    {
        $fillable = (new User)->getFillable();
        foreach (['role', 'status', 'password_hash'] as $column) {
            $this->assertNotContains($column, $fillable, "{$column} tidak boleh mass-assignable");
        }

        $user = (new User)->fill([
            'full_name' => 'Uji Mass Assignment',
            'role' => 'admin',
            'status' => 'active',
            'password_hash' => 'x',
        ]);

        $this->assertSame(['full_name' => 'Uji Mass Assignment'], $user->getAttributes());
    }
}
