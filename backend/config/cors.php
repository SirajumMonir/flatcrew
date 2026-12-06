<?php

$rawOrigins = trim((string) env('FRONTEND_URL', '*'));

if ($rawOrigins === '' || $rawOrigins === '*') {
    $allowedOrigins = ['*'];
} else {
    $configured = array_values(array_filter(array_map(
        static fn (string $origin): string => rtrim(trim($origin), '/'),
        explode(',', $rawOrigins)
    )));

    $localOrigins = [
        'http://127.0.0.1:5500',
        'http://localhost:5500',
        'http://localhost:3000',
        'http://127.0.0.1:3000',
        'http://127.0.0.1:8000',
        'http://localhost:8000',
        'http://localhost',
    ];

    $allowedOrigins = array_values(array_unique(array_merge($configured, $localOrigins)));
}

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Set FRONTEND_URL in production to a comma-separated list of allowed
    | origins (e.g., https://flatcrew.vercel.app). Defaults to '*' if unset.
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
