<?php

$frontendOrigin = env('FRONTEND_URL', 'http://localhost:5173');
$allowedOrigins = [$frontendOrigin];

if (env('APP_ENV', 'production') === 'local') {
    $allowedOrigins = array_merge($allowedOrigins, [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ]);
}

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_unique($allowedOrigins)),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
