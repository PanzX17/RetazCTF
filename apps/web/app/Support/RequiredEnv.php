<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Fail-closed check for secrets the platform cannot run without.
 * Messages carry variable names only, never values.
 */
final class RequiredEnv
{
    /** @var list<string> */
    public const PLATFORM = [
        'IP_HASH_SECRET',
        'RESEARCH_PSEUDONYM_SECRET',
        'MFA_ENCRYPTION_KEY',
        'ORCHESTRATOR_API_SECRET',
        'AUDIT_HMAC_KEY', // platform only: the lab node must never hold the key that signs the audit chain
    ];

    /** Also required outside local development and tests: the separate audit DB account (INSERT, SELECT only). */
    public const NON_LOCAL = ['DB_AUDIT_USERNAME', 'DB_AUDIT_PASSWORD'];

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function missing(array $names): array
    {
        return array_values(array_filter($names, static function (string $name): bool {
            $value = env($name);

            return ! is_string($value) || trim($value) === '';
        }));
    }

    /**
     * @param  list<string>  $names
     */
    public static function assertPresent(array $names): void
    {
        $missing = self::missing($names);
        if ($missing !== []) {
            throw new RuntimeException('Variabel lingkungan wajib belum diisi: '.implode(', ', $missing));
        }
    }
}
