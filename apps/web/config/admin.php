<?php

declare(strict_types=1);

return [
    'domain' => env('ADMIN_DOMAIN', 'localhost'),
    // No default on purpose: an unset owner disables every admin route.
    'owner_email' => env('ADMIN_OWNER_EMAIL', ''),
    // Secret address of the admin sign-in page. No default: empty means there is no such page.
    'login_path' => env('ADMIN_LOGIN_PATH', ''),
    // How long a browser that passed the authenticator code may skip it. 0 turns this off.
    'trusted_device_days' => (int) env('ADMIN_TRUSTED_DEVICE_DAYS', 30),
    'session_ttl_minutes' => (int) env('ADMIN_SESSION_TTL_MINUTES', 30),
    // Key of the audit hash chain. Platform only; no default, an empty value fails closed.
    'audit_hmac_key' => env('AUDIT_HMAC_KEY', ''),
];
