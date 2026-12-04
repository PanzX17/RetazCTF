<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A browser that passed the authenticator code may skip it for a while. The framework encrypts the
 * cookie; it names the account and a fingerprint of its TOTP secret, so `admin:recover` revokes
 * every trusted browser at once.
 */
class AdminTrustedDevice
{
    public const COOKIE = 'retaz_perangkat';

    public function __construct(private readonly AuthService $auth) {}

    public function days(): int
    {
        return max(0, (int) config('admin.trusted_device_days', 30));
    }

    public function issue(string $userId): Cookie
    {
        $seconds = $this->days() * 86400;
        $value = implode('|', [$userId, now()->timestamp + $seconds, $this->fingerprint($userId)]);

        return $this->auth->makeCookie(self::COOKIE, $value, $seconds);
    }

    public function isTrusted(Request $request, string $userId): bool
    {
        $parts = explode('|', (string) $request->cookie(self::COOKIE));
        if ($this->days() === 0 || count($parts) !== 3 || $parts[0] !== $userId || (int) $parts[1] < now()->timestamp) {
            return false;
        }

        $current = $this->fingerprint($userId);

        return $current !== '' && hash_equals($current, $parts[2]);
    }

    private function fingerprint(string $userId): string
    {
        $secret = (string) DB::table('users')->where('id', $userId)->value('mfa_secret_encrypted');

        return $secret === '' ? '' : hash('sha256', $secret);
    }
}
