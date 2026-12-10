<?php

namespace Tests;

use App\Models\User;
use App\Services\CryptoService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Fixed secret used only by tests so they can compute valid TOTP codes. */
    protected const TEST_TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    /**
     * The guard runs before any trait boots. RefreshDatabase runs migrate:fresh while the traits boot, so a
     * check placed after parent::setUp() would come too late to stop it from wiping the wrong database.
     */
    protected function setUpTraits()
    {
        $database = (string) config('database.connections.mysql.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException(
                "Pengujian harus memakai basis data berakhiran _test, bukan '{$database}'."
            );
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Rate limit counters are stored in the database and must not leak between tests.
        DB::table('rate_limits')->delete();

        // Reset site settings between tests (circuit breaker must not leak)
        DB::table('site_settings')->where('setting_key', 'ai_circuit_breaker')->delete();

        // Only one admin may exist at a time. Audit rows reference users through a
        // foreign key and are immutable, so leftover admins are demoted and renamed
        // instead of deleted.
        DB::table('users')->where('role', 'admin')->update([
            'role' => 'mahasiswa',
            'email' => DB::raw("CONCAT('stale.', id, '@stale.invalid')"),
            // Free the Google identity too, or the next owner sign-in collides on the unique google_sub.
            'google_sub' => null,
        ]);
    }

    /**
     * Session state of an admin who has just passed the second factor.
     *
     * @return array<string, int>
     */
    protected function adminMfaSession(?int $verifiedAt = null): array
    {
        $verifiedAt ??= now()->timestamp;

        return ['admin_totp_verified_at' => $verifiedAt, 'admin_last_activity' => max($verifiedAt, now()->timestamp)];
    }

    /**
     * Return the single owner admin, creating it with the test TOTP secret when missing.
     */
    protected function ensureOwnerAdmin(string $email): User
    {
        $user = User::where('email', $email)->first();
        if ($user !== null) {
            return $user;
        }

        $id = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $id,
            'correlation_id' => (string) Str::uuid(),
            'email' => $email,
            'full_name' => 'Admin Uji',
            'role' => 'admin',
            'status' => 'active',
            'mfa_enabled' => 1,
            'mfa_secret_encrypted' => app(CryptoService::class)->encryptMfaSecret(self::TEST_TOTP_SECRET),
        ]);

        return User::findOrFail($id);
    }
}
