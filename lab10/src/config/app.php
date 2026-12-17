<?php
return [
    'token_ttl' => 7200,
    'debug' => getenv('APP_DEBUG') === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET',
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix' => 'ritm10:',
        'timeout' => 0.3,
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 5432),
        'name' => getenv('DB_NAME') ?: 'fitnessapp10',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'fitness_lab_local',
    ],
];
