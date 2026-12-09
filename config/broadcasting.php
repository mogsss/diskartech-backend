<?php

return [
    'default' => env('BROADCAST_CONNECTION', 'null'),
    // Opt in only after the local trial has been verified.
    'application_updates' => env('APPLICATION_REALTIME_ENABLED', false),
    'connections' => [
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY', 'diskartech'),
            'secret' => env('REVERB_APP_SECRET') ?: (env('APP_KEY') ? hash_hmac('sha256', 'diskartech/reverb/v1', env('APP_KEY')) : null),
            'app_id' => env('REVERB_APP_ID', 'diskartech'),
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            'client_options' => ['connect_timeout' => 1, 'timeout' => 2],
        ],
        'null' => ['driver' => 'null'],
        'log' => ['driver' => 'log'],
    ],
];
