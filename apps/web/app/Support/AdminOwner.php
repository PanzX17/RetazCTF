<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Single source of truth for the one account allowed to administer the platform.
 *
 * The address comes only from ADMIN_OWNER_EMAIL. When it is missing or invalid
 * nothing matches, so every admin entry point fails closed.
 */
final class AdminOwner
{
    public static function email(): ?string
    {
        $raw = config('admin.owner_email');
        if (! is_string($raw)) {
            return null;
        }

        $email = strtolower(trim($raw));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public static function isOwner(?string $email): bool
    {
        $owner = self::email();
        if ($owner === null || $email === null) {
            return false;
        }

        return strtolower(trim($email)) === $owner;
    }
}
