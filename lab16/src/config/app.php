<?php
return [
    'token_ttl' => 7200,
    'debug' => getenv('APP_DEBUG') === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET',
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix' => 'ritm16cache:',
        'timeout' => 0.3,
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 5432),
        'name' => getenv('DB_NAME') ?: 'fitnessapp16',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'fitness_lab_local',
    ],
    'queue_debug' => getenv('APP_DEBUG') === '1',
    'queue' => [
        'mode'           => getenv('QUEUE_MODE') ?: 'async',            // async — через очередь; sync — выполнить сразу в запросе (для сравнения)
        'host'           => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port'           => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix'         => 'ritm16q:',                                 // ключи очереди: ritm16q:queue:default и т. д.
        'timeout'        => 0.5,                                        // секунд на подключение
        'read_timeout'   => 10,                                         // секунд ожидания ответа Redis (должно быть больше времени ожидания задачи в reserve)
        'max_attempts'   => (int) (getenv('QUEUE_MAX_ATTEMPTS') ?: 3),  // сколько раз пробовать выполнить задачу, прежде чем отказаться
        'backoff'        => (int) (getenv('QUEUE_BACKOFF') === false ? 2 : getenv('QUEUE_BACKOFF')),       // пауза перед повтором: 2 с, 4 с, 8 с... (0 — повторять сразу)
        'notify_seconds' => (int) (getenv('NOTIFY_SECONDS') ?: 2),      // «отправка письма» занимает столько секунд (имитация медленной операции)
        'report_seconds' => (int) (getenv('REPORT_SECONDS') ?: 2),      // «построение отчёта» занимает столько секунд
    ],
    'search' => [
        'enabled' => getenv('SEARCH_ENABLED') !== '0',
        'url' => getenv('OPENSEARCH_URL') ?: 'http://127.0.0.1:' . (getenv('OPENSEARCH_PORT') ?: 9200),
        'index' => 'ritm16_classes',
        'connect_timeout' => 1,
        'timeout' => 30,
    ],
    'clickhouse' => [
        'enabled' => getenv('CLICKHOUSE_ENABLED') !== '0',
        'url' => getenv('CLICKHOUSE_URL') ?: 'http://127.0.0.1:' . (getenv('CLICKHOUSE_PORT') ?: 8123),
        'database'=>'analytics',
        'user'=>getenv('CLICKHOUSE_USER') ?: 'app',
        'password'=>getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'connect_timeout'=>1, 'timeout'=>120, 'export_batch'=>5000,
    ],
    'ai' => [
        'mode'            => getenv('AI_MODE') ?: 'mock',
        'timeout'         => (int) (getenv('AI_TIMEOUT') ?: 20),           // секунд на ответ модели
        'connect_timeout' => 3,                                            // секунд на подключение
        'max_attempts'    => (int) (getenv('AI_MAX_ATTEMPTS') ?: 3),       // сколько раз пробовать, если сервис отвечает ошибкой, которую имеет смысл повторить
        'backoff_ms'      => (int) (getenv('AI_BACKOFF_MS') === false ? 500 : getenv('AI_BACKOFF_MS')),       // пауза перед повтором: 500 мс, 1000 мс, 2000 мс...
        'max_tokens'      => 400,                                          // верхняя граница длины ответа (токен — примерно 3–4 буквы)
        'max_text_chars'  => 2000,                                         // сколько символов текста пользователя отправляем модели (остальное отбрасывается)
        'cache_ttl'       => (int) (getenv('AI_CACHE_TTL') ?: 3600),       // сколько секунд хранить готовый ответ в Redis
        'rate_limit'      => (int) (getenv('AI_RATE_LIMIT') ?: 20),        // сколько AI-запросов в минуту разрешено одному участнику
        'rate_window'     => 60,                                           // длина «окна» подсчёта, секунд
        'anthropic' => [
            'url'     => rtrim(getenv('ANTHROPIC_URL') ?: 'https://api.anthropic.com', '/'),
            'key'     => getenv('ANTHROPIC_API_KEY') ?: '',
            'model'   => getenv('ANTHROPIC_MODEL') ?: 'claude-haiku-5-5',  // модель можно сменить без правки кода
            'version' => '2023-06-01',                                     // версия API: обязательный заголовок anthropic-version
        ],
        'openai' => [
            'url'   => rtrim(getenv('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1', '/'),   // для Ollama: http://localhost:11434/v1
            'key'   => getenv('OPENAI_API_KEY') ?: '',
            'model' => getenv('OPENAI_MODEL') ?: 'gpt-4o-mini',
        ],
    ],
];
