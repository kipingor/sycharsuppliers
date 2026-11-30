<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [
        'https://sycharsuppliers.com',
        'https://www.sycharsuppliers.com',
        'capacitor://localhost',
        'http://localhost',
        'https://localhost',
        'http://localhost:5174',
        'http://127.0.0.1:5174',
    ],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
