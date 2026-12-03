<?php

return [
    'instagram' => [
        'provider' => env('SOCIAL_MEDIA_PROVIDER', 'apify'),
    ],
    'apify' => [
        'token' => env('APIFY_API_TOKEN'),
        'actor' => env('APIFY_INSTAGRAM_ACTOR_ID', 'apify/instagram-scraper'),
    ],
    'meta_instagram' => [
        'token' => env('META_INSTAGRAM_ACCESS_TOKEN'),
        'version' => env('META_INSTAGRAM_API_VERSION', 'v25.0'),
        'insights' => env('META_INSTAGRAM_INSIGHTS', false),
    ],
    'ai' => ['provider' => env('AI_PROVIDER', 'gemini')],
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),
    ],
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
    ],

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

];
