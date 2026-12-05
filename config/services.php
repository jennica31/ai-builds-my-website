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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'vision_model' => env('GEMINI_VISION_MODEL', 'gemini-3.5-flash-lite'),
        'search_model' => env('GEMINI_SEARCH_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 60),
    ],

    'web_research' => [
        'provider' => env('WEB_SEARCH_PROVIDER', 'tavily'),
        'timeout' => (int) env('WEB_RESEARCH_TIMEOUT', 15),
    ],

    'tavily' => [
        'api_key' => env('TAVILY_API_KEY'),
        'base_url' => env('TAVILY_BASE_URL', 'https://api.tavily.com'),
        'search_depth' => env('TAVILY_SEARCH_DEPTH', 'basic'),
        'max_results' => (int) env('TAVILY_MAX_RESULTS', 5),
        'timeout' => (int) env('TAVILY_TIMEOUT', 20),
    ],

    'stock_images' => [
        'enabled' => filter_var(env('STOCK_IMAGES_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'pexels_api_key' => env('PEXELS_API_KEY'),
        'unsplash_access_key' => env('UNSPLASH_ACCESS_KEY'),
        'timeout' => (int) env('STOCK_IMAGES_TIMEOUT', 12),
    ],

];
