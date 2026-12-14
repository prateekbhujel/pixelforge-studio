<?php

return [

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

    'pixelforge' => [
        'base_url' => rtrim((string) env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'), '/'),
        'api_key' => (string) env('PIXELFORGE_API_KEY', ''),
        'webhook_secret' => (string) env('PIXELFORGE_WEBHOOK_SECRET', ''),
        'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),
        'pricing_cache_ttl_seconds' => (int) env('PIXELFORGE_PRICING_CACHE_TTL', 300),
        'timeout_seconds' => (int) env('PIXELFORGE_TIMEOUT_SECONDS', 15),
        'webhook_replay_window_seconds' => (int) env('PIXELFORGE_WEBHOOK_REPLAY_WINDOW', 300),
        'stale_generation_seconds' => (int) env('PIXELFORGE_STALE_SECONDS', 90),
        'stale_poll_cron' => env('PIXELFORGE_STALE_POLL_CRON', '* * * * *'),
    ],

];
