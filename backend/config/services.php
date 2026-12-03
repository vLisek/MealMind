<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    /*
    |--------------------------------------------------------------------------
    | Python Service
    |--------------------------------------------------------------------------
    |
    | Base URL and timeouts for the internal Python service's HTTP API,
    | used by App\Services\PythonServiceClient. Only ever called from the
    | backend / queue-worker, never exposed directly to the frontend.
    |
    */

    'python' => [
        'url' => rtrim((string) env('PYTHON_SERVICE_URL', 'http://python-service:8000'), '/'),

        // Total time allowed for the request (connecting + waiting for the
        // response), in seconds. Falls back to a sane default and is kept
        // at least 1s so a misconfigured value (0, negative, non-numeric)
        // cannot silently disable the timeout.
        'timeout' => max(1, (int) env('PYTHON_SERVICE_TIMEOUT', 5)),

        // Time allowed just to establish the TCP connection. Kept short and
        // fixed (not configurable via .env) since on an internal Docker
        // network a slow connect almost always means the service is down,
        // not that it needs more time.
        'connect_timeout' => 2,
    ],

];
