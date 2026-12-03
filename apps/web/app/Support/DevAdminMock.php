<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Gate for the local-only admin login shortcut and the on-screen TOTP hint.
 *
 * It requires a local or testing environment, an explicit opt-in flag, and a
 * loopback client address. Any other combination keeps it off.
 */
final class DevAdminMock
{
    public static function enabled(Request $request): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        if (! filter_var(env('ALLOW_DEV_OAUTH_MOCK', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }
}
