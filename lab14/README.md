# Лабораторная работа №14. Анализ пользовательских данных

ИСИТ · вариант 20 · фитнес-центр «Ритм»

## Цель

Перенести события приложения из PostgreSQL в аналитическую базу ClickHouse, проанализировать активность пользователей и поисковые запросы, визуализировать результаты в Grafana и сравнить производительность на больших данных.

## Запуск

Нужны PHP 8.2+ с расширениями pdo_pgsql, redis, curl и mbstring, Docker Compose. Команды из `src`:

```sh
docker compose up -d --wait db redis clickhouse grafana
php bin/reset-db.php
php bin/clickhouse-init.php
php bin/clickhouse-check.php
php -S 127.0.0.1:8000 -t public
```

При работе без OpenSearch задайте для PHP-сервера, скриптов и воркеров `SEARCH_ENABLED=0` (PowerShell: `$env:SEARCH_ENABLED='0'`). Поиск останется доступен через PostgreSQL. Для полного режима запустите также `docker compose up -d opensearch`, включите поиск и выполните `php bin/reindex.php`. Для проверки текущей работы достаточно четырёх сервисов, как указано в методичке.

В другом терминале запустите `php bin/worker.php --queue=analytics`. Для уведомлений, отчётов и поискового индекса из прошлых работ предусмотрены отдельные очереди. Демонстрационные аккаунты приложения: `admin@ritm.test`, `trainer@ritm.test`, `client@ritm.test` и `expired@ritm.test`, пароль `123456`. [Клиент](http://127.0.0.1:8000/client/). [Grafana](http://127.0.0.1:3000/d/events-overview), учебный вход admin/admin, просмотр также разрешён локально без входа.

При занятых портах используйте одинаковые значения `DB_PORT`, `REDIS_PORT`, `CLICKHOUSE_PORT`, `GRAFANA_PORT` для Compose и соответствующих PHP-процессов. Сервисы привязаны к локальному адресу. Перед сбросом остановите воркеры. Скрипты сброса и генерации предназначены для учебной базы.

## Структура и перенос

ClickHouse `analytics.events` — копия журнала с именем и ролью участника. Движок MergeTree, месячные разделы, ключ (день, тип, id), UTC DateTime64(3), LowCardinality для категорий и повторяющихся строк. PHP посылает SQL и JSONEachRow через HTTP с параметрами вместо склейки SQL.

В PostgreSQL событие записывается в собственной транзакции, затем Redis SET NX EX объединяет запросы выгрузки. Воркер analytics читает max(id) из ClickHouse и отправляет недостающие строки пакетами по 5000. Блокировки защищают от параллельного экспорта. При отказе ClickHouse пользовательский запрос продолжает работать.

[Структура, гарантии и ограничения](docs/architecture.md) · [SQL-схема](sql/clickhouse-schema.sql)

## Аналитика и Grafana

Четыре обязательные визуализации: столбцы по типам, линия по дням, круговая диаграмма категорий и таблица участников. Дополнительно — доля ошибок по дням и таблица запросов без результатов. Каждая использует ClickHouse и макрос периода. JSON панели и источник данных подключаются автоматически.

```sh
php bin/seed-events.php
php bin/seed-search-events.php
php bin/export-events.php --all
php bin/analytics-ch.php
```

После ручной очистки синтетики в PostgreSQL перестройте аналитическую копию командой `php bin/export-events.php --reset`. В обычном режиме журнал добавляется, старые факты не изменяются.

Перенесено 22 000 событий без дубликатов, семь аналитических запросов совпали с PostgreSQL. Все десять панелей Grafana вернули данные. При физической остановке ClickHouse запрос пользователя получил HTTP 200, после запуска отставшее событие доставлено.

![Панель Grafana](images/05-grafana-dashboard.png)

На пяти миллионах строк ClickHouse показал ускорение от 15,3 до 78,2 раза по шести сравниваемым запросам. Место на диске: 524 МБ PostgreSQL и 51 МБ ClickHouse. [Числа и объяснение](docs/analysis.md).

![Сравнение скорости](images/08-benchmark-chart.png)

[Аналитические SQL](sql/clickhouse-analytics.sql) · [Анализ результатов](docs/analysis.md) · [Протоколы и скриншоты](docs/testing.md) · [18 контрольных вопросов](docs/control-questions.md)

## Проверки

Остановите постоянные воркеры. Для теста учебного маршрута ошибки перед запуском PHP-сервера установите APP_DEBUG=1. В режиме SEARCH_ENABLED=0:

```sh
php bin/reset-db.php
php tests/api-tests.php
php bin/reset-db.php
php tests/cache-tests.php
php bin/reset-db.php
php tests/events-tests.php
php bin/reset-db.php
php tests/analytics-tests.php http://127.0.0.1:8000 live
php bin/reset-db.php
php bin/seed-events.php
php bin/seed-search-events.php
php bin/export-events.php --all
php tests/analytics-tests.php http://127.0.0.1:8000 compare
```

Фактический результат: 165 проверок PHP (55 API, 22 кеш, 65 события, 13 живой перенос, 10 сверка аналитики), все успешно. Также проверены 10 панелей Grafana.

Раздел поиска из ЛР №13 в этой конфигурации пропускается по предусмотренному методичкой режиму. Для полной проверки поиска запустите OpenSearch. В живой проверке Grafana используются её собственные API и браузер.

## Сравнение скорости

```sh
php bin/seed-clickhouse.php
php bin/load-bigevents.php
php bin/benchmark-ch.php
```

Пять миллионов одинаковых по значениям строк в обеих базах, шесть запросов, один прогрев и три измерения каждого. Размер включает индексы PostgreSQL и активные части ClickHouse. Используется фиксированная дата UTC для одинаковых временных границ. После эксперимента обычный журнал остаётся отдельной таблицей events.

[Официальный starter](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab14/starter) · [Пример курса](https://github.com/vasilevIT/isit-labs/tree/main/lab14)
