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

    'meta' => [
        'app_secret' => env('META_APP_SECRET'),
    ],

    'whatsapp_node' => [
        'url' => env('WHATSAPP_NODE_URL', 'http://127.0.0.1:3001'),
        'secret' => env('WHATSAPP_NODE_SECRET'),
        'system_device_id' => env('WHATSAPP_SYSTEM_DEVICE_ID'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'help_key' => env('GEMINI_HELP_API_KEY', env('GEMINI_API_KEY')),
        'model' => env('GEMINI_HELP_MODEL', 'gemini-2.5-flash'),
    ],

    'ai_help' => [
        'enabled' => (bool) env('AI_HELP_ENABLED', true),
        'daily_global_limit' => (int) env('AI_HELP_DAILY_LIMIT', 300),
        'guest_daily_limit' => (int) env('AI_HELP_GUEST_DAILY_LIMIT', 10),
        'user_daily_limit' => (int) env('AI_HELP_USER_DAILY_LIMIT', 30),
        'cache_ttl_seconds' => (int) env('AI_HELP_CACHE_TTL', 21600),
        'max_output_tokens' => (int) env('AI_HELP_MAX_OUTPUT_TOKENS', 320),
    ],

];
