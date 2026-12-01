<?php

return [
    'vapid' => [
        'subject' => env('VAPID_SUBJECT') ?: (str_starts_with((string) env('APP_URL', ''), 'https://') ? env('APP_URL') : 'mailto:admin@bonbonkw.com'),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
    ],
];
