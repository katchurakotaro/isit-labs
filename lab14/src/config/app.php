<?php
return [
    'token_ttl' => 7200,
    'debug' => getenv('APP_DEBUG') === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET',
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix' => 'ritm14cache:',
        'timeout' => 0.3,
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 5432),
        'name' => getenv('DB_NAME') ?: 'fitnessapp14',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'fitness_lab_local',
    ],
    'queue_debug' => getenv('APP_DEBUG') === '1',
    'queue' => [
        'mode'           => getenv('QUEUE_MODE') ?: 'async',            // async — через очередь; sync — выполнить сразу в запросе (для сравнения)
        'host'           => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port'           => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix'         => 'ritm14q:',                                 // ключи очереди: ritm14q:queue:default и т. д.
        'timeout'        => 0.5,                                        // секунд на подключение
        'read_timeout'   => 10,                                         // секунд ожидания ответа Redis (должно быть больше времени ожидания задачи в reserve)
        'max_attempts'   => (int) (getenv('QUEUE_MAX_ATTEMPTS') ?: 3),  // сколько раз пробовать выполнить задачу, прежде чем отказаться
        'backoff'        => (int) (getenv('QUEUE_BACKOFF') === false ? 2 : getenv('QUEUE_BACKOFF')),       // пауза перед повтором: 2 с, 4 с, 8 с... (0 — повторять сразу)
        'notify_seconds' => (int) (getenv('NOTIFY_SECONDS') ?: 2),      // «отправка письма» занимает столько секунд (имитация медленной операции)
        'report_seconds' => (int) (getenv('REPORT_SECONDS') ?: 2),      // «построение отчёта» занимает столько секунд
    ],
    'search' => [
        'enabled' => getenv('SEARCH_ENABLED') !== '0',
        'url' => 'http://127.0.0.1:' . (getenv('OPENSEARCH_PORT') ?: 9200),
        'index' => 'ritm14_classes',
        'connect_timeout' => 1,
        'timeout' => 30,
    ],
    'clickhouse' => [
        'enabled' => getenv('CLICKHOUSE_ENABLED') !== '0',
        'url' => 'http://127.0.0.1:' . (getenv('CLICKHOUSE_PORT') ?: 8123),
        'database'=>'analytics',
        'user'=>getenv('CLICKHOUSE_USER') ?: 'app',
        'password'=>getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'connect_timeout'=>1, 'timeout'=>120, 'export_batch'=>5000,
    ],
];
