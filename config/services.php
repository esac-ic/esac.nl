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

    'mailman' => [
        'url' => env('MAIL_MAN_URL'),
        'domain' => env('MAIL_MAN_DOMAIN', '@esac.nl'),
        'username' => env('MAIL_MAN_USERNAME'),
        'password' => env('MAIL_MAN_PASSWORD'),
        // Whether `php artisan db:seed` (ClearSeeder) empties all mail lists. Only for the local Mailman
        // container, it is also refused outside the local and testing environments.
        'clear_on_seed' => (bool) env('MAIL_MAN_CLEAR_ON_SEED', false),
    ],

    'recaptcha' => [
        'key' => env('GOOGLE_RECAPTCHA_KEY'),
        'secret' => env('GOOGLE_RECAPTCHA_SECRET'),
    ],

];
