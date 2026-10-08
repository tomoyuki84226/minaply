<?php

return [
    'oauth_start' => [
        'browser' => [
            'short_window' => (int) env('LIMIT_OAUTH_START_BROWSER_PER_MINUTE', 6),
            'per_hour' => (int) env('LIMIT_OAUTH_START_BROWSER_PER_HOUR', 30),
        ],
        'ip' => [
            'short_window' => (int) env('LIMIT_OAUTH_START_IP_PER_MINUTE', 60),
            'per_hour' => (int) env('LIMIT_OAUTH_START_IP_PER_HOUR', 300),
        ],
    ],

    'oauth_callback' => [
        'browser' => [
            'short_window' => (int) env('LIMIT_OAUTH_CALLBACK_BROWSER_PER_FIVE_MINUTES', 10),
            'per_hour' => (int) env('LIMIT_OAUTH_CALLBACK_BROWSER_PER_HOUR', 40),
        ],
        'ip' => [
            'short_window' => (int) env('LIMIT_OAUTH_CALLBACK_IP_PER_FIVE_MINUTES', 120),
            'per_hour' => (int) env('LIMIT_OAUTH_CALLBACK_IP_PER_HOUR', 600),
        ],
    ],
];
