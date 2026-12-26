# Подготовка к ЛР №16

Проверки каждого компонента удобно выполнять из src. Для полного запуска доступны все пять сервисов Compose. PHP-сервер и воркеры запускаются отдельно. Демоданные предназначены для учебного стенда.

| Компонент | Проверка |
| --- | --- |
| Клиент | /client/ и вход четырьмя учебными ролями, расписание, запись, резюме и помощник |
| REST API | php tests/api-tests.php после reset-db, контроль ответов и ролей |
| PostgreSQL | docker compose exec db pg_isready; php bin/reset-db.php |
| Redis | php bin/redis-check.php |
| Очередь | php bin/queue-check.php, php bin/worker.php --queue=default |
| Журнал | php bin/events-check.php, GET /api/events под администратором |
| OpenSearch | docker compose up -d opensearch; SEARCH_ENABLED=1; php bin/reindex.php; php bin/search-check.php |
| ClickHouse | docker compose up -d clickhouse; CLICKHOUSE_ENABLED=1; php bin/clickhouse-init.php; php bin/clickhouse-check.php; php bin/export-events.php --all |
| Grafana | docker compose up -d grafana; http://127.0.0.1:3000/d/events-overview |
| AI | php bin/ai-check.php, php bin/ai-check.php --stub, php tests/ai-tests.php, запросы AI в браузере |

В ЛР №15 основной стенд включает PostgreSQL и Redis. Поиск с PostgreSQL и mock работают локально, внешние AI-адаптеры исследуются на учебной заглушке. Для запуска прежних сервисов выбираются единые переменные портов и включаются их флаги. При чистом запуске аналитические демонстрационные данные можно создать скриптами bin/seed-events.php и bin/seed-search-events.php, затем выполнить выгрузку.
