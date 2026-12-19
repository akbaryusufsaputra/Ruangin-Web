<?php

/*
 * CORS: the mobile app does not need it (no browser), so only the admin web origin may
 * call the API from a browser. Set CORS_ALLOWED_ORIGINS (comma-separated) for extra
 * admin domains; it defaults to APP_URL.
 */
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        fn (string $origin) => rtrim(trim($origin), '/'),
        // An empty CORS_ALLOWED_ORIGINS= line in .env also falls back to APP_URL.
        explode(',', (string) (env('CORS_ALLOWED_ORIGINS') ?: env('APP_URL', ''))),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
