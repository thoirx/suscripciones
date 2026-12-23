<?php

return [
    'schedule' => env('SUBSCRIPTION_ALERTS_SCHEDULE', false),
    'telegram' => [
        'enabled' => env('TELEGRAM_ALERTS_ENABLED', false),
        'username' => env('TELEGRAM_BOT_USERNAME'),
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],
];
