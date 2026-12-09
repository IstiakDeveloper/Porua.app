<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mobile API Configuration
    |--------------------------------------------------------------------------
    */

    'api_version' => 'v1',

    'token_expiration_minutes' => env('MOBILE_TOKEN_EXPIRATION_MINUTES') !== null
        ? (int) env('MOBILE_TOKEN_EXPIRATION_MINUTES')
        : null, // null = stay logged in until sign-out, password reset, or deactivation

    'activation_token_ttl_minutes' => (int) env('MOBILE_ACTIVATION_TTL_MINUTES', 60 * 24), // 24 hours

    'min_supported_version' => [
        'android' => env('MOBILE_MIN_ANDROID_VERSION', '1.0.0'),
        'ios' => env('MOBILE_MIN_IOS_VERSION', '1.0.0'),
    ],

    'latest_version' => [
        'android' => env('MOBILE_LATEST_ANDROID_VERSION', '1.0.0'),
        'ios' => env('MOBILE_LATEST_IOS_VERSION', '1.0.0'),
    ],

    'maintenance_mode' => (bool) env('MOBILE_MAINTENANCE_MODE', false),

    'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka'),

    'currency_code' => env('MOBILE_CURRENCY_CODE', 'BDT'),

    'attachments' => [
        'max_size_bytes' => 10 * 1024 * 1024, // 10 MB
        'allowed_mime_types' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
    ],
];
