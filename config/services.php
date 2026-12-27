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

    // Requests per day to Google (only with a key under Admin → Einstellungen → Dienste), counted by
    // App\Services\GoogleQuota; the defaults stay within Google's free monthly amounts (December 2026)
    'google' => [
        'daily' => [
            'geocoding' => (int) env('GOOGLE_GEOCODING_PER_DAY', 300),
            'autocomplete' => (int) env('GOOGLE_AUTOCOMPLETE_PER_DAY', 300),
            'details' => (int) env('GOOGLE_DETAILS_PER_DAY', 100),
        ],
    ],

];
