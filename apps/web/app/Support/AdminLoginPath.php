<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The secret address of the whole admin area, taken only from ADMIN_LOGIN_PATH.
 *
 * It merely hides the door; the owner email, Google and TOTP are what protect it.
 * A missing or weak value means there is no admin area at all.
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

    /** Link to a page of the admin area. Only render it for the owner. */
    public static function to(string $page = 'dasbor'): string
    {
        $path = self::path();

        return $path === null ? '/' : '/'.$path.'/'.$page;
    }

    public static function base(): string
    {
        return '/'.(self::path() ?? '');
    }

    /** Pattern for request()->is(). */
    public static function pattern(string $page): string
    {
        return (self::path() ?? 'admin').'/'.$page;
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
