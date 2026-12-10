<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AdminAudit;
use App\Models\User;
use App\Services\AdminAuditService;
use App\Services\AuthService;
use App\Support\AdminOwner;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\IsolatedTestCase;

class AdminOwnerConfigTest extends IsolatedTestCase
{
    public function test_admin_area_is_cloaked_when_owner_email_is_not_configured(): void
    {
        config(['admin.owner_email' => '']);

        $this->get('/pintu-uji-rahasia')->assertStatus(404);
        $this->get('/pintu-uji-rahasia/mfa')->assertStatus(404);
        $this->get('/pintu-uji-rahasia/dasbor')->assertStatus(404);
        $this->post('/pintu-uji-rahasia/dev-login', ['email' => ''])->assertStatus(404);
    }

    public function test_owner_email_is_normalised_and_invalid_values_are_ignored(): void
    {
        config(['admin.owner_email' => '  Pemilik.Saya@Example.COM ']);
        $this->assertSame('pemilik.saya@example.com', AdminOwner::email());
        $this->assertTrue(AdminOwner::isOwner('PEMILIK.saya@example.com'));
        $this->assertFalse(AdminOwner::isOwner('lain@example.com'));
        $this->assertFalse(AdminOwner::isOwner(null));

        config(['admin.owner_email' => 'bukan-email']);
        $this->assertNull(AdminOwner::email());
        $this->assertFalse(AdminOwner::isOwner('bukan-email'));
    }

    public function test_owner_outside_campus_domain_can_bootstrap_but_other_outsiders_cannot(): void
    {
        config(['admin.owner_email' => 'pemilik.pribadi@gmail.com']);
        $auth = app(AuthService::class);

        $other = $auth->authenticateWithGoogleIdentity([
            'email' => 'orang.lain@gmail.com',
            'emailVerified' => true,
            'fullName' => 'Orang Lain',
            'googleSub' => 'sub-'.Str::random(12),
        ]);
        $this->assertFalse($other['ok']);

        $owner = $auth->authenticateWithGoogleIdentity([
            'email' => 'pemilik.pribadi@gmail.com',
            'emailVerified' => true,
            'fullName' => 'Pemilik',
            'googleSub' => 'sub-'.Str::random(12),
        ]);
        $this->assertTrue($owner['ok']);
        $this->assertSame('admin', $owner['user']['role']);
    }

    public function test_bootstrap_admin_is_created_without_any_totp_secret(): void
    {
        config(['admin.owner_email' => 'pemilik.baru@kampus.ac.id']);

        $result = app(AuthService::class)->authenticateWithGoogleIdentity([
            'email' => 'pemilik.baru@kampus.ac.id',
            'emailVerified' => true,
            'fullName' => 'Pemilik Baru',
            'googleSub' => 'sub-'.Str::random(12),
        ]);
        $this->assertTrue($result['ok']);

        $row = DB::table('users')->where('id', $result['user']['id'])->first();
        $this->assertNull($row->mfa_secret_encrypted);
        $this->assertSame(0, (int) $row->mfa_enabled);
    }

    public function test_only_the_owner_email_can_become_admin_through_bootstrap(): void
    {
        config(['admin.owner_email' => 'pemilik.sah@kampus.ac.id']);
        putenv('BOOTSTRAP_ADMIN_EMAILS=penyusup@kampus.ac.id');

        try {
            $result = app(AuthService::class)->authenticateWithGoogleIdentity([
                'email' => 'penyusup@kampus.ac.id',
                'emailVerified' => true,
                'fullName' => 'Penyusup',
                'googleSub' => 'sub-'.Str::random(12),
            ]);
        } finally {
            putenv('BOOTSTRAP_ADMIN_EMAILS');
        }

        $this->assertNull(User::where('email', 'penyusup@kampus.ac.id')->where('role', 'admin')->first());
        $this->assertNotSame('admin', $result['user']['role'] ?? null);
    }

    public function test_dev_login_is_unavailable_outside_local_environments(): void
    {
        config(['admin.owner_email' => 'pemilik.dev@kampus.ac.id']);
        $this->ensureOwnerAdmin('pemilik.dev@kampus.ac.id');

        $this->app['env'] = 'staging';
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->post('/pintu-uji-rahasia/dev-login', ['email' => 'pemilik.dev@kampus.ac.id'])->assertStatus(404);
    }

    public function test_dev_login_is_unavailable_from_non_loopback_addresses(): void
    {
        config(['admin.owner_email' => 'pemilik.dev@kampus.ac.id']);
        $this->ensureOwnerAdmin('pemilik.dev@kampus.ac.id');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post('/pintu-uji-rahasia/dev-login', ['email' => 'pemilik.dev@kampus.ac.id'])
            ->assertStatus(404);
    }

    public function test_no_totp_secret_is_hardcoded_in_application_code(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
        $offenders = [];

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                if (str_contains((string) file_get_contents($file->getPathname()), 'JBSWY3DPEHPK3PXP')) {
                    $offenders[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_set_owner_command_leaves_exactly_one_admin_and_revokes_old_credentials(): void
    {
        $suffix = strtolower(Str::random(8));
        $old = $this->ensureOwnerAdmin('pemilik.lama.'.Str::random(8).'@kampus.ac.id');
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'correlation_id' => (string) Str::uuid(),
            'user_id' => $old->id,
            'token_hash' => hash('sha256', Str::random(40)),
            'mfa_verified' => 1,
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
        ]);

        $this->artisan('admin:set-owner', ['email' => 'Pemilik.Baru.'.$suffix.'@Example.com', '--force' => true])
            ->assertSuccessful();

        $admins = DB::table('users')->where('role', 'admin')->get();
        $this->assertCount(1, $admins);
        $this->assertSame('pemilik.baru.'.$suffix.'@example.com', $admins[0]->email);
        $this->assertNull($admins[0]->mfa_secret_encrypted);

        $oldFresh = DB::table('users')->where('id', $old->id)->first();
        $this->assertSame('mahasiswa', $oldFresh->role);
        $this->assertNull($oldFresh->mfa_secret_encrypted);
        $this->assertDatabaseMissing('sessions', ['user_id' => $old->id]);

        $audit = AdminAudit::where('action', 'admin_owner_changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertTrue(app(AdminAuditService::class)->verifyChain()['valid']);
    }

    public function test_set_owner_command_rejects_invalid_address(): void
    {
        $this->artisan('admin:set-owner', ['email' => 'bukan-email', '--force' => true])
            ->assertFailed();
    }
}
