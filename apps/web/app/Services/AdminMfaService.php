<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Second factor for the admin: the primary TOTP secret, one extra TOTP device and
 * single-use recovery codes. All enrolment and recovery happens through artisan on
 * the server. There is deliberately no web or email based reset for the admin.
 */
class AdminMfaService
{
    public const RECOVERY_CODE_COUNT = 10;

    public const MAX_EXTRA_DEVICES = 1;

    public function __construct(
        private readonly CryptoService $crypto,
        private readonly AdminAuditService $audit,
        private readonly TotpService $totp,
    ) {}

    /**
     * Check a code typed on the MFA page. Six digits are tried as TOTP on every
     * enrolled device; anything else is tried as a recovery code.
     *
     * @return 'totp'|'device'|'recovery'|null
     */
    public function verify(string $userId, string $input): ?string
    {
        $input = trim($input);

        if (preg_match('/^\d{6}$/', $input) === 1) {
            return $this->verifyTotp($userId, $input);
        }

        return $this->consumeRecoveryCode($userId, $input) ? 'recovery' : null;
    }

    /**
     * @return 'totp'|'device'|null
     */
    public function verifyTotp(string $userId, string $code): ?string
    {
        $primary = DB::table('users')->where('id', $userId)->value('mfa_secret_encrypted');
        if (is_string($primary) && $primary !== '') {
            if ($this->totp->verifyOnce($userId, $this->crypto->decryptMfaSecret($primary), $code)) {
                return 'totp';
            }
        }

        $devices = DB::table('admin_totp_devices')->where('user_id', $userId)->get(['id', 'secret_encrypted']);
        foreach ($devices as $device) {
            if ($this->totp->verifyOnce($userId, $this->crypto->decryptMfaSecret((string) $device->secret_encrypted), $code)) {
                DB::table('admin_totp_devices')->where('id', $device->id)->update(['last_used_at' => $this->now()]);

                return 'device';
            }
        }

        return null;
    }

    public function consumeRecoveryCode(string $userId, string $input): bool
    {
        $normalized = $this->crypto->normalizeRecoveryCode($input);
        if (strlen($normalized) !== 16) {
            return false;
        }

        // The conditional UPDATE makes a code usable exactly once, even under concurrent requests.
        $affected = DB::update(
            'UPDATE admin_recovery_codes SET used_at = ? WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
            [$this->now(), $userId, $this->crypto->sha256Hex($normalized)]
        );

        return $affected === 1;
    }

    public function remainingRecoveryCodes(string $userId): int
    {
        return (int) DB::table('admin_recovery_codes')->where('user_id', $userId)->whereNull('used_at')->count();
    }

    /**
     * Replace every credential with a fresh TOTP secret and new recovery codes.
     * Existing sessions are revoked.
     *
     * @return array{secret: string, uri: string, codes: list<string>}
     */
    public function recover(string $userId): array
    {
        $secret = $this->crypto->generateMfaSecret();

        $codes = DB::transaction(function () use ($userId, $secret): array {
            DB::table('sessions')->where('user_id', $userId)->delete();
            DB::table('admin_totp_devices')->where('user_id', $userId)->delete();
            DB::table('users')->where('id', $userId)->update([
                'mfa_secret_encrypted' => $this->crypto->encryptMfaSecret($secret),
                'mfa_enabled' => 1,
            ]);

            return $this->issueRecoveryCodes($userId);
        });

        $this->record($userId, 'admin_recovered', ['sessions_revoked' => true, 'codes_issued' => count($codes)]);

        return ['secret' => $secret, 'uri' => $this->provisioningUri($userId, $secret), 'codes' => $codes];
    }

    /**
     * @return list<string> plain codes, shown once and never stored
     */
    public function issueRecoveryCodes(string $userId): array
    {
        DB::table('admin_recovery_codes')->where('user_id', $userId)->delete();

        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $code = $this->crypto->generateRecoveryCode();
            $codes[] = $code;
            DB::table('admin_recovery_codes')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'code_hash' => $this->crypto->sha256Hex($this->crypto->normalizeRecoveryCode($code)),
                'created_at' => $this->now(),
            ]);
        }

        return $codes;
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(string $userId): array
    {
        $codes = $this->issueRecoveryCodes($userId);
        $this->record($userId, 'admin_recovery_codes_regenerated', ['codes_issued' => count($codes)]);

        return $codes;
    }

    /**
     * @return array{secret: string, uri: string}
     */
    public function addDevice(string $userId, string $label, bool $replace = false): array
    {
        $label = trim(strip_tags($label));
        if ($label === '' || mb_strlen($label) > 60) {
            throw new RuntimeException('Label perangkat wajib diisi, maksimal 60 karakter.');
        }

        if ($replace) {
            DB::table('admin_totp_devices')->where('user_id', $userId)->delete();
        }

        $count = (int) DB::table('admin_totp_devices')->where('user_id', $userId)->count();
        if ($count >= self::MAX_EXTRA_DEVICES) {
            throw new RuntimeException('Perangkat TOTP kedua sudah terdaftar. Pakai --replace untuk menggantinya.');
        }

        $secret = $this->crypto->generateMfaSecret();
        DB::table('admin_totp_devices')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'label' => $label,
            'secret_encrypted' => $this->crypto->encryptMfaSecret($secret),
            'created_at' => $this->now(),
        ]);

        $this->record($userId, 'admin_totp_device_added', ['label' => $label, 'replaced' => $replace]);

        return ['secret' => $secret, 'uri' => $this->provisioningUri($userId, $secret)];
    }

    public function provisioningUri(string $userId, string $secret): string
    {
        $email = (string) DB::table('users')->where('id', $userId)->value('email');

        return 'otpauth://totp/'.rawurlencode(config('identitas.nama').':'.$email)
            .'?secret='.$secret.'&issuer='.rawurlencode((string) config('identitas.nama')).'&digits=6&period=30';
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(string $userId, string $action, array $details): void
    {
        $this->audit->record([
            'actor_id' => 'system',
            'actor_email' => 'artisan@server.local',
            'operational_mode' => 'harian',
            'action' => $action,
            'target_type' => 'user',
            'target_id' => $userId,
            'details' => $details,
        ]);
    }

    private function now(): string
    {
        return now()->utc()->format('Y-m-d H:i:s.v');
    }
}
