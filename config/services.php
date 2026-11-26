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

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        // Google Search grounding needs quota many free keys don't have. Off: we search ourselves.
        'grounding' => (bool) env('GEMINI_GROUNDING', false),
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-flash-latest,gemini-3.5-flash'),
    ],

    // Web search API. Recommended on servers: search engines often block or
    // mislead plain scraping from data-centre IPs. Without a key we fall back
    // to DuckDuckGo/Bing HTML, which works from home connections.
    // Parse uploaded PDFs, spreadsheets and photos in a child process with its own limits.
    'files' => [
        'isolate' => (bool) env('FILES_ISOLATE', true),
    ],

    'search' => [
        'provider' => env('SEARCH_PROVIDER', 'tavily'), // tavily | serper | brave
        'key' => env('SEARCH_API_KEY'),
        'country' => env('SEARCH_COUNTRY', 'in'),
    ],

];
