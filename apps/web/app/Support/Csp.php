<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Content-Security-Policy builder. The nonce is generated once per request, lazily, so views can
 * print it on their inline tags and the header (built after the view) carries the same value.
 */
final class Csp
{
    private const NONCE_ATTRIBUTE = 'csp_nonce';

    public static function nonce(): string
    {
        if (! app()->bound('request')) {
            return '';
        }

        /** @var Request $request */
        $request = app('request');
        if (! $request->attributes->has(self::NONCE_ATTRIBUTE)) {
            $request->attributes->set(self::NONCE_ATTRIBUTE, rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='));
        }

        return (string) $request->attributes->get(self::NONCE_ATTRIBUTE);
    }

    /**
     * Admin dashboard: scripts and style blocks only with this request's nonce. Inline style
     * attributes stay allowed (style-src-attr) because the markup uses them widely; they cannot run code.
     */
    public static function admin(string $nonce): string
    {
        return self::join([
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}'",
            "style-src-attr 'unsafe-inline'",
            ...self::common(),
        ]);
    }

    /**
     * Everything else: origin-restricted (no third-party hosts, no plugins, no framing), but inline
     * script is still allowed until the public pages' inline handlers are moved to a script file.
     */
    public static function publicPages(): string
    {
        return self::join([
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline'",
            "style-src 'self' 'unsafe-inline'",
            ...self::common(),
        ]);
    }

    /** @return list<string> */
    private static function common(): array
    {
        return [
            "img-src 'self' data:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];
    }

    /** @param list<string> $directives */
    private static function join(array $directives): string
    {
        return implode('; ', $directives);
    }
}
