<?php

return [
    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'algorithm' => 'HS256',
        'issuer' => 'mealmind',
        'audience' => 'mealmind-api',
        'type' => 'at+jwt',
        'access_ttl_seconds' => (int) env('JWT_ACCESS_TTL_SECONDS', 900),
    ],

    'session' => [
        'ttl_seconds' => (int) env('AUTH_SESSION_TTL_SECONDS', 604800),
    ],

    'refresh_token' => [
        'bytes' => 32,
        'hash_algorithm' => 'sha256',
    ],

    'password' => [
        'min_length' => 15,
        'max_length' => 128,
    ],

    'cookie' => [
        'name' => 'mealmind_refresh',
        'path' => '/api/auth',
        'http_only' => true,
        'same_site' => 'lax',
    ],

    'rate_limits' => [
        'login' => [
            'attempts' => 5,
            'decay_seconds' => 60,
        ],
        'login_ip' => [
            'attempts' => 30,
            'decay_seconds' => 60,
        ],
        'register' => [
            'attempts' => 5,
            'decay_seconds' => 900,
        ],
        'refresh' => [
            'attempts' => 30,
            'decay_seconds' => 60,
        ],
        'logout' => [
            'attempts' => 30,
            'decay_seconds' => 60,
        ],
        'authenticated' => [
            'attempts' => 60,
            'decay_seconds' => 60,
        ],
        // POST /api/tasks - per authenticated user (#24).
        'tasks_create' => [
            'attempts' => 10,
            'decay_seconds' => 60,
        ],
    ],
];
