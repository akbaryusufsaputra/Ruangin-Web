<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    /*
     * Google Play Billing (Android in-app purchases).
     *   package_name          applicationId of the SketYuk! app, e.g. id.sketyuk.app
     *   service_account_json  absolute path to the service-account key JSON that has
     *                         "View financial data" + "Manage orders and subscriptions"
     *                         in Play Console → Users and permissions
     *   rtdn_token            shared secret appended to the Pub/Sub push URL:
     *                         /api/v1/google-play/rtdn?token=...
     */
    'google_play' => [
        'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME'),
        'service_account_json' => env('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON'),
        'rtdn_token' => env('GOOGLE_PLAY_RTDN_TOKEN'),
        // Refuse a new purchase token without obfuscatedExternalAccountId (pentest: redeem binding).
        'require_account_id' => (bool) env('GOOGLE_PLAY_REQUIRE_ACCOUNT_ID', true),
    ],

    // Phone notifications (menu Pengumuman), sent through Firebase Cloud Messaging.
    // The service account needs the role "Firebase Cloud Messaging API Admin" in the Firebase
    // project. Empty values fall back to the Google Play key and the project named in the key file.
    'fcm' => [
        'service_account_json' => env('FCM_SERVICE_ACCOUNT_JSON') ?: env('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON'),
        'project_id' => env('FCM_PROJECT_ID'),
    ],

    // "Masuk dengan Google" (POST /api/v1/auth/google). Web OAuth client ID;
    // must equal GOOGLE_SERVER_CLIENT_ID in the app. Comma-separate to allow several.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
    ],

    // Minimum app version ("wajib update"), compared by build number (versionCode).
    // Defaults only: the admin panel (Versi Aplikasi) overrides them.
    'mobile_app' => [
        'min_build' => (int) env('APP_MIN_BUILD', 0),
        'latest_build' => (int) env('APP_LATEST_BUILD', 0),
        'sync_block' => (bool) env('APP_SYNC_BLOCK', false),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
