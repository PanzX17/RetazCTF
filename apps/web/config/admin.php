<?php

declare(strict_types=1);

return [
    'domain' => env('ADMIN_DOMAIN', 'localhost'),
    // No default on purpose: an unset owner disables every admin route.
    'owner_email' => env('ADMIN_OWNER_EMAIL', ''),
    // Secret address of the admin sign-in page. No default: empty means there is no such page.
    'login_path' => env('ADMIN_LOGIN_PATH', ''),
    'session_ttl_minutes' => (int) env('ADMIN_SESSION_TTL_MINUTES', 30),
    'operational_modes' => ['harian', 'darurat'],
    // Key of the audit hash chain. Platform only; no default, an empty value fails closed.
    'audit_hmac_key' => env('AUDIT_HMAC_KEY', ''),
];
