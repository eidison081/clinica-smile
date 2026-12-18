<?php

declare(strict_types=1);

return [
    'driver' => env('DB_DRIVER', 'sqlite'),
    'sqlite' => [
        'path' => BASE_PATH . '/' . ltrim((string) env('DB_SQLITE_PATH', 'database/smile.sqlite'), '/'),
    ],
    'mysql' => [
        'host' => env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', 3306),
        'database' => env('DB_DATABASE', 'clinica_smile'),
        'username' => env('DB_USERNAME', 'root'),
        'password' => env('DB_PASSWORD', ''),
        'charset' => env('DB_CHARSET', 'utf8mb4'),
    ],
];
