<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The secret address of the admin sign-in page, taken only from ADMIN_LOGIN_PATH.
 *
 * It merely hides the door; the owner email, Google and TOTP are what protect it.
 * A missing or weak value means there is no sign-in page at all.
 */
final class AdminLoginPath
{
    /** Also used as the route constraint. Eight characters minimum to resist casual guessing. */
    public const PATTERN = '[A-Za-z0-9_-]{8,64}';

    public static function path(): ?string
    {
        $raw = config('admin.login_path');
        if (! is_string($raw)) {
            return null;
        }

        $path = trim($raw, " \t/");

        return preg_match('/^'.self::PATTERN.'$/D', $path) === 1 ? $path : null;
    }

    public static function matches(string $candidate): bool
    {
        $path = self::path();

        return $path !== null && hash_equals($path, $candidate);
    }

    /** Only call this for someone already known to be allowed to learn the address. */
    public static function url(?string $error = null): string
    {
        $path = self::path();
        if ($path === null) {
            return '/';
        }

        return '/'.$path.($error === null ? '' : '?error='.rawurlencode($error));
    }
}
