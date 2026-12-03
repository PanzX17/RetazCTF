<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * Checks a TOTP code against one secret and accepts it at most once per time step.
 * The RFC 6238 maths is done by pragmarx/google2fa; this class only adds the replay rule.
 */
class TotpService
{
    private const WINDOW = 1; // accept the previous, current and next 30-second step

    private Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    /**
     * True when $code is valid for $base32Secret and newer than the last step this user used.
     * The step is claimed with one conditional UPDATE, so two parallel requests cannot both win.
     */
    public function verifyOnce(string $userId, string $base32Secret, string $code): bool
    {
        if (preg_match('/^\d{6}$/', trim($code)) !== 1) {
            return false;
        }

        // Pass 0 (not null) when nothing was used yet: with null the library answers `true` instead of the step.
        $last = (int) (DB::table('users')->where('id', $userId)->value('mfa_last_used_step') ?? 0);
        $step = $this->google2fa->verifyKeyNewer($base32Secret, trim($code), $last, self::WINDOW);
        if (! is_int($step)) {
            return false;
        }

        $claimed = DB::update(
            'UPDATE users SET mfa_last_used_step = ? WHERE id = ? AND (mfa_last_used_step IS NULL OR mfa_last_used_step < ?)',
            [(int) $step, $userId, (int) $step]
        );

        return $claimed === 1;
    }
}
