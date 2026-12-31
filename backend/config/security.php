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

    'password_reset' => [
        'frontend_path' => '/reset-password',
    ],

    // TOTP second factor (#26). RFC 6238, compatible with standard
    // authenticator apps (SHA1, 6 digits, 30-second period).
    'two_factor' => [
        'issuer' => 'MealMind',
        'digits' => 6,
        'period_seconds' => 30,
        // Accepted time steps around the current one: N-1, N, N+1.
        'window_steps' => 1,
        // 20 random bytes = 160 bits of entropy (32 Base32 characters).
        'secret_bytes' => 20,
        'setup_ttl_seconds' => 600,
        'challenge_ttl_seconds' => 300,
        'challenge_token_bytes' => 32,
        'recovery_codes_count' => 10,
        // 16 random bytes = 128 bits of entropy (26 Base32 characters).
        'recovery_code_bytes' => 16,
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
        'forgot_password' => [
            'attempts' => 3,
            'decay_seconds' => 3600,
        ],
        'forgot_password_ip' => [
            'attempts' => 10,
            'decay_seconds' => 3600,
        ],
        'reset_password' => [
            'attempts' => 5,
            'decay_seconds' => 900,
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
        // GET /api/themealdb/meals and POST /api/recipe-imports - per
        // authenticated user (#52).
        'themealdb_search' => [
            'attempts' => 30,
            'decay_seconds' => 60,
        ],
        'recipe_imports' => [
            'attempts' => 10,
            'decay_seconds' => 60,
        ],
        // POST /api/auth/2fa/verify - per user across all of the user's
        // challenges; unknown challenges fall back to the client IP (#26).
        'two_factor_verify' => [
            'attempts' => 10,
            'decay_seconds' => 60,
        ],
        // 2fa/setup, 2fa/confirm, DELETE 2fa, 2fa/recovery-codes - one
        // shared budget per authenticated user (#26).
        'two_factor_manage' => [
            'attempts' => 5,
            'decay_seconds' => 60,
        ],
    ],
];
