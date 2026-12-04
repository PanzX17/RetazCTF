<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\AuthService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Proof that a Google sign-in was started from the secret admin page. The cookie is encrypted by
 * the framework, so only that page can issue it, and it is tied to one OAuth state.
 */
final class AdminDoor
{
    public const COOKIE = 'retaz_pintu';

    private const TTL_SECONDS = 600;

    /** Issued by the secret page. */
    public static function open(AuthService $auth): Cookie
    {
        return $auth->makeCookie(self::COOKIE, 'buka|'.(now()->timestamp + self::TTL_SECONDS), self::TTL_SECONDS);
    }

    /** Called when the sign-in starts: returns the cookie bound to this state, or null without the door. */
    public static function bind(Request $request, AuthService $auth, string $state): ?Cookie
    {
        if (self::read($request, 'buka') === null) {
            return null;
        }

        return $auth->makeCookie(self::COOKIE, 'state|'.(now()->timestamp + self::TTL_SECONDS).'|'.$state, self::TTL_SECONDS);
    }

    public static function startedHere(Request $request, string $state): bool
    {
        $bound = self::read($request, 'state');

        return $bound !== null && hash_equals($bound, $state);
    }

    private static function read(Request $request, string $kind): ?string
    {
        $parts = explode('|', (string) $request->cookie(self::COOKIE), 3);
        if (count($parts) < 2 || $parts[0] !== $kind || (int) $parts[1] < now()->timestamp) {
            return null;
        }

        return $parts[2] ?? '';
    }
}
