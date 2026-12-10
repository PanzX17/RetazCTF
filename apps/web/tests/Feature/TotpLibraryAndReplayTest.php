<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AdminMfaService;
use App\Services\AuthService;
use App\Services\CryptoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\IsolatedTestCase;

/**
 * T-30: TOTP and base32 come from an established library, and a code is accepted once per time step.
 */
class TotpLibraryAndReplayTest extends IsolatedTestCase
{
    private const OWNER = 'admin.soc@kampus.ac.id';

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.owner_email' => self::OWNER, 'admin.session_ttl_minutes' => 30]);
    }

    public function test_codes_match_the_rfc_6238_test_vectors(): void
    {
        $crypto = app(CryptoService::class);
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // base32 of the RFC 6238 SHA-1 key "12345678901234567890"

        // RFC 6238 Appendix B (8-digit values truncated to the 6 digits this app uses).
        $this->assertSame('287082', $crypto->generateTotpCode($secret, 59));
        $this->assertSame('081804', $crypto->generateTotpCode($secret, 1111111109));
        $this->assertSame('050471', $crypto->generateTotpCode($secret, 1111111111));
        $this->assertSame('005924', $crypto->generateTotpCode($secret, 1234567890));
    }

    public function test_totp_and_base32_are_not_hand_written_anymore(): void
    {
        $src = (string) file_get_contents(app_path('Services/CryptoService.php'));

        $this->assertStringNotContainsString("hash_hmac('sha1'", $src);
        $this->assertStringNotContainsString('function base32Decode', $src);
        $this->assertStringNotContainsString('function base32Encode', $src);
        $this->assertStringNotContainsString('BASE32_CHARS', $src);
        $this->assertStringContainsString('Google2FA', $src);
        $this->assertTrue(class_exists(Google2FA::class));
    }

    public function test_generated_secrets_and_recovery_codes_have_the_expected_shape(): void
    {
        $crypto = app(CryptoService::class);

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $crypto->generateMfaSecret());
        $this->assertNotSame($crypto->generateMfaSecret(), $crypto->generateMfaSecret());
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{4}(-[A-Z2-7]{4}){3}$/', $crypto->generateRecoveryCode());
    }

    /** @return array{id: string, secret: string} */
    private function adminWithSecret(): array
    {
        $owner = $this->ensureOwnerAdmin(self::OWNER);
        DB::table('users')->where('id', $owner->id)->update(['mfa_last_used_step' => null]);

        return ['id' => (string) $owner->id, 'secret' => app(CryptoService::class)->decryptMfaSecret($owner->mfa_secret_encrypted)];
    }

    public function test_the_same_code_is_accepted_once_per_time_step(): void
    {
        $a = $this->adminWithSecret();
        $crypto = app(CryptoService::class);
        $mfa = app(AdminMfaService::class);

        $now = $crypto->generateTotpCode($a['secret']);
        $this->assertSame('totp', $mfa->verifyTotp($a['id'], $now), 'first use');
        $this->assertNull($mfa->verifyTotp($a['id'], $now), 'second use of the same code in the same window');

        // A code from the next step is newer, so it is accepted once; the earlier one stays rejected.
        $next = $crypto->generateTotpCode($a['secret'], time() + 30);
        $this->assertSame('totp', $mfa->verifyTotp($a['id'], $next));
        $this->assertNull($mfa->verifyTotp($a['id'], $next));
        $this->assertNull($mfa->verifyTotp($a['id'], $now), 'an older step never comes back');
    }

    public function test_a_wrong_code_does_not_move_the_replay_marker(): void
    {
        $a = $this->adminWithSecret();
        $mfa = app(AdminMfaService::class);

        $this->assertNull($mfa->verifyTotp($a['id'], '000000'));
        $this->assertNull(DB::table('users')->where('id', $a['id'])->value('mfa_last_used_step'));

        $this->assertSame('totp', $mfa->verifyTotp($a['id'], app(CryptoService::class)->generateTotpCode($a['secret'])));
        $this->assertNotNull(DB::table('users')->where('id', $a['id'])->value('mfa_last_used_step'));
    }

    public function test_the_api_mfa_endpoint_rejects_a_replayed_code(): void
    {
        $a = $this->adminWithSecret();
        $token = bin2hex(random_bytes(32));
        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(), 'correlation_id' => (string) Str::uuid(), 'user_id' => $a['id'],
            'token_hash' => app(CryptoService::class)->sha256Hex($token), 'mfa_verified' => 0,
            'expires_at' => now()->addHours(8), 'created_at' => now(),
        ]);
        $code = app(CryptoService::class)->generateTotpCode($a['secret']);
        $post = fn (string $ip) => $this->withCredentials()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)->postJson('/api/auth/mfa', ['code' => $code]);

        $this->assertSame(200, $post('203.0.113.150')->getStatusCode());
        $this->assertSame(403, $post('203.0.113.151')->getStatusCode(), 'the same code must not work twice');
    }

    public function test_the_second_device_secret_is_also_replay_protected(): void
    {
        $a = $this->adminWithSecret();
        $crypto = app(CryptoService::class);
        $deviceSecret = $crypto->generateMfaSecret();
        DB::table('admin_totp_devices')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $a['id'], 'label' => 'Ponsel kedua',
            'secret_encrypted' => $crypto->encryptMfaSecret($deviceSecret),
        ]);
        $mfa = app(AdminMfaService::class);
        $code = $crypto->generateTotpCode($deviceSecret);

        $this->assertSame('device', $mfa->verifyTotp($a['id'], $code));
        $this->assertNull($mfa->verifyTotp($a['id'], $code));

        DB::table('admin_totp_devices')->where('user_id', $a['id'])->delete();
    }
}
