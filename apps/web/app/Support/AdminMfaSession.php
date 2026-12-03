<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Single place that knows how long an admin second-factor check stays valid.
 * The TTL comes only from config('admin.session_ttl_minutes'); the long-lived
 * login row in `sessions` (mfa_verified) never grants admin access by itself.
 */
final class AdminMfaSession
{
    public const VERIFIED_AT = 'admin_totp_verified_at';

    public const LAST_ACTIVITY = 'admin_last_activity';

    public const OPERATIONAL_MODE = 'admin_operational_mode';

    public static function ttlMinutes(): int
    {
        return max(1, (int) config('admin.session_ttl_minutes', 30));
    }

    public static function markVerified(Request $request): void
    {
        $now = now()->timestamp;
        $request->session()->put(self::VERIFIED_AT, $now);
        $request->session()->put(self::LAST_ACTIVITY, $now);
        $request->session()->put(self::OPERATIONAL_MODE, 'harian');
    }

    public static function isFresh(Request $request): bool
    {
        $verifiedAt = $request->session()->get(self::VERIFIED_AT);
        if (! is_numeric($verifiedAt)) {
            return false;
        }

        return (now()->timestamp - (int) $verifiedAt) <= self::ttlMinutes() * 60;
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget([self::VERIFIED_AT, self::LAST_ACTIVITY, self::OPERATIONAL_MODE]);
    }
}
