<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrustProxyService
{
    private array $trustedProxies;

    public function __construct(?array $trustedProxies = null)
    {
        if ($trustedProxies !== null) {
            $this->trustedProxies = $trustedProxies;
        } else {
            $raw = (string) env('TRUSTED_PROXIES', '127.0.0.1,::1');
            $parts = array_map('trim', explode(',', $raw));
            $this->trustedProxies = array_values(array_filter($parts, fn (string $item): bool => $item !== ''));
        }
    }

    /**
     * Resolves the real, verified client IP address.
     * If the direct connecting socket (REMOTE_ADDR) is NOT in the trusted proxy allowlist,
     * any X-Forwarded-For / X-Real-IP headers are STRICTLY IGNORED to prevent IP spoofing.
     */
    public function getVerifiedClientIp(Request $request): string
    {
        $remoteAddr = (string) ($request->server('REMOTE_ADDR') ?? '127.0.0.1');

        // If the direct connecting address is untrusted, never trust forward headers
        if (! $this->isTrustedProxy($remoteAddr)) {
            return $remoteAddr;
        }

        // Connecting peer is a trusted proxy: parse X-Forwarded-For chain backwards
        $forwarded = $request->header('x-forwarded-for');
        if (! is_string($forwarded) || trim($forwarded) === '') {
            $realIp = $request->header('x-real-ip');
            if (is_string($realIp) && filter_var(trim($realIp), FILTER_VALIDATE_IP)) {
                return trim($realIp);
            }

            return $remoteAddr;
        }

        $ips = array_map('trim', explode(',', $forwarded));
        $cleanIps = array_values(array_filter($ips, fn (string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false));

        if (empty($cleanIps)) {
            return $remoteAddr;
        }

        // Traverse backwards from the closest proxy upstream towards the client
        for ($i = count($cleanIps) - 1; $i >= 0; $i--) {
            $candidate = $cleanIps[$i];
            if (! $this->isTrustedProxy($candidate)) {
                return $candidate;
            }
        }

        // If all IPs in chain are trusted proxies, the origin is the first one
        return $cleanIps[0];
    }

    public function isTrustedProxy(string $ip): bool
    {
        foreach ($this->trustedProxies as $trusted) {
            if ($this->ipMatchesRange($ip, $trusted)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks if client IP is present in the admin-managed ip_allowlist table or env.
     */
    public function isIpAllowlisted(string $ip): bool
    {
        $adminAllowlist = (string) env('ADMIN_IP_ALLOWLIST', '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16');
        $staticRanges = array_map('trim', explode(',', $adminAllowlist));
        foreach ($staticRanges as $range) {
            if ($range !== '' && $this->ipMatchesRange($ip, $range)) {
                return true;
            }
        }

        try {
            $entries = DB::table('ip_allowlist')->select(['ip_or_cidr'])->get();
            foreach ($entries as $entry) {
                if ($this->ipMatchesRange($ip, (string) $entry->ip_or_cidr)) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // Table might not be ready in isolated tests
        }

        return false;
    }

    public function ipMatchesRange(string $ip, string $range): bool
    {
        if ($ip === $range) {
            return true;
        }

        if (! str_contains($range, '/')) {
            return false;
        }

        [$subnet, $bits] = explode('/', $range, 2);
        $bitsInt = (int) $bits;

        // IPv4 subnet matching
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            if ($ipLong === false || $subnetLong === false) {
                return false;
            }

            $mask = -1 << (32 - $bitsInt);
            $subnetLong &= $mask;

            return ($ipLong & $mask) === $subnetLong;
        }

        // IPv6 subnet matching
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ipBin = inet_pton($ip);
            $subnetBin = inet_pton($subnet);
            if ($ipBin === false || $subnetBin === false) {
                return false;
            }

            $bytes = (int) ($bitsInt / 8);
            $remainder = $bitsInt % 8;

            if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
                return false;
            }

            if ($remainder > 0) {
                $mask = chr(0xFF << (8 - $remainder));
                if ((ord($ipBin[$bytes]) & ord($mask)) !== (ord($subnetBin[$bytes]) & ord($mask))) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }
}
