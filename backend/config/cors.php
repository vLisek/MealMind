<?php

$origin = env('FRONTEND_URL', 'http://localhost:5173');

$parts = is_string($origin)
    ? parse_url($origin)
    : false;

$validOrigin = is_string($origin)
    && filter_var($origin, FILTER_VALIDATE_URL) !== false
    && is_array($parts)
    && in_array($parts['scheme'] ?? null, ['http', 'https'], true)
    && isset($parts['host'])
    && ! isset($parts['path'])
    && ! isset($parts['query'])
    && ! isset($parts['fragment'])
    && ! isset($parts['user'])
    && ! isset($parts['pass'])
    && ! str_contains($origin, '*');

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $validOrigin ? [$origin] : [],

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Content-Type',
        'Authorization',
        'X-MealMind-CSRF',
    ],

    'exposed_headers' => [
        'Retry-After',
        'WWW-Authenticate',
    ],

    'max_age' => 0,

    'supports_credentials' => true,

];
