<?php

return [
    'orders' => [
        'enabled' => filter_var(env('TELEGRAM_ORDERS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'bot_token' => env('TELEGRAM_ORDERS_BOT_TOKEN'),
        'chat_ids' => array_values(array_filter(array_map(
            static fn (string $id): string => trim($id),
            explode(',', (string) env('TELEGRAM_ORDERS_CHAT_IDS', ''))
        ))),
        'locale' => env('TELEGRAM_ORDERS_LOCALE', 'ar'),
        'timezone' => env('TELEGRAM_ORDERS_TIMEZONE', 'Asia/Kuwait'),
        'timeout' => (int) env('TELEGRAM_ORDERS_TIMEOUT', 10),
    ],
];
