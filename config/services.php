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

    'anthropic' => [
        // No default: an unset key must read as null, never as a committed
        // placeholder that looks like a working credential.
        'key' => env('ANTHROPIC_API_KEY'),
        // Haiku by default: this call blocks a page load, and the task is
        // structured extraction from short text with every field validated
        // downstream, so latency matters more than capability here.
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-4-5'),
        // Seconds. The call is made inside a web request, so the timeout is
        // also the worst case the user waits before the fallback renders.
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 30),
        'connect_timeout' => (int) env('ANTHROPIC_CONNECT_TIMEOUT', 10),
        // On a model that thinks (the Opus family), thinking tokens count
        // against this ceiling too, so a tight value truncates the JSON
        // rather than saving money. Haiku does not think unless asked.
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 4096),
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
