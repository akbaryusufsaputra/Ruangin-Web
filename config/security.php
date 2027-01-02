<?php

/*
 * Pentest hardening for the mobile API (handover "SECURITY_BACKEND_HANDOVER.md").
 *
 *   entitlement  Ed25519-signed Pro status (user.entitlement_token)
 *   integrity    Play Integrity proof (genuine app, genuine phone)
 *   tokens       Sanctum token lifetime
 */
return [

    'entitlement' => [
        // base64 of the 64-byte libsodium secret key. Generate with: php artisan security:entitlement-keygen
        // Never commit it, log it or return it from the API.
        'signing_key' => env('ENTITLEMENT_SIGNING_KEY'),
        // How long the app may use the signed status offline.
        'ttl_days' => (int) env('ENTITLEMENT_TTL_DAYS', 37),
        // For time-limited packages: exp = min(iat + ttl_days, expires_at + grace_days).
        'grace_days' => (int) env('ENTITLEMENT_GRACE_DAYS', 7),
    ],

    // Play Integrity at a sign-up with an invitation code: off, log or enforce.
    'integrity' => [
        'mode' => env('PLAY_INTEGRITY_MODE', 'off'),
        'service_account_json' => env('PLAY_INTEGRITY_SERVICE_ACCOUNT_JSON') ?: env('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON'),
    ],

    'tokens' => [
        // Mobile Sanctum tokens expire after this many days without a /auth/me (sliding).
        'ttl_days' => (int) env('API_TOKEN_TTL_DAYS', 60),
    ],

];
