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

    // How long a module web service token stays valid, in seconds (see App\Services\ServiceToken).
    'token_lifetime_seconds' => (int) env('SERVICE_TOKEN_LIFETIME', 300),

    'booking' => [
        'confirmed_slots_url' => env('BOOKING_CONFIRMED_SLOTS_URL'),
        'token' => env('BOOKING_SERVICE_TOKEN'),
        'attendance_token' => env('BOOKING_ATTENDANCE_TOKEN'),
        'no_show_url' => env('BOOKING_NO_SHOW_URL'),
        'completed_url' => env('BOOKING_COMPLETED_URL'),
        'closure_cancellations_url' => env('BOOKING_CLOSURE_CANCELLATIONS_URL'),
    ],

    'attendance' => [
        'reports_token' => env('ATTENDANCE_REPORTS_TOKEN'),
        'records_url' => env('ATTENDANCE_RECORDS_URL'),
    ],

    'reports' => [
        'token' => env('BOOKING_REPORTS_TOKEN'),
    ],

    'facility' => [
        'availability_url' => env('FACILITY_AVAILABILITY_URL'),
        'token' => env('FACILITY_SERVICE_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
