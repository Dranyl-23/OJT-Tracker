<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED') !== null
            ? filter_var(env('TURNSTILE_ENABLED'), FILTER_VALIDATE_BOOLEAN)
            : (filled(env('TURNSTILE_SITE_KEY')) && filled(env('TURNSTILE_SECRET_KEY'))),
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
        'allowed_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_ALLOWED_HOSTNAMES', '')),
        ))),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_CLIENT_SECRET', ''),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/api/auth/google/callback',
    ],

    'monitoring' => [
        'sentry_dsn' => env('SENTRY_DSN', env('SENTRY_LARAVEL_DSN', '')),
        'alert_email' => env('ERROR_ALERT_EMAIL', ''),
        'webhook_url' => env('ERROR_ALERT_WEBHOOK_URL', ''),
        'client_errors_enabled' => filter_var(env('CLIENT_ERROR_REPORTING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'environment' => env('APP_ENV', 'production'),
    ],

    'reviews' => [
        'moderation_email' => env('REVIEW_MODERATION_EMAIL') ?: env('ERROR_ALERT_EMAIL', ''),
    ],

];
