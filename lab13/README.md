# Лабораторная работа №13. Реализация полнотекстового поиска

ИСИТ · вариант 20 · фитнес-центр «Ритм»

## Цель

Подключить OpenSearch 2.17.1 к приложению ЛР №12, создать поисковую копию расписания и оценить полноценный поиск по сравнению с ILIKE. PostgreSQL остаётся источником данных, Redis обеспечивает асинхронную синхронизацию.

## Запуск

PHP 8.2+ с pdo_pgsql, redis, curl, mbstring, Docker Compose. Из каталога `src`:

```sh
docker compose up -d --wait
php bin/reset-db.php
php bin/search-check.php
php bin/reindex.php
php -S 127.0.0.1:8000 -t public
```

В отдельном терминале `php bin/worker.php --queue=search`. Для операций прошлых лабораторных — воркеры `php bin/worker.php` и `php bin/worker.php --queue=reports`. Остановите постоянные воркеры перед сбросом базы, загрузкой большого набора и тестами.

[Клиент «Ритма»](http://127.0.0.1:8000/client/). Учебные аккаунты `admin@ritm.test`, `trainer@ritm.test`, `client@ritm.test`, пароль `123456`. При занятых портах задайте `DB_PORT`, `REDIS_PORT` и `OPENSEARCH_PORT` для Compose и всех PHP-процессов. OpenSearch работает в учебном режиме без аутентификации, порт привязан к 127.0.0.1.

## Реализация

Индекс содержит занятия, название и описание, имя тренера, поля status/type, trainer_id, capacity, date и room. Поля текста имеют анализатор russian. Псевдоним `ritm13_classes` переключается атомарно при полной индексации. Создание/редактирование/удаление занятия и правка тренера ставят задачу в очередь search; воркер читает актуальные строки из PostgreSQL.

API `GET /api/search?q=тренировка&status=active&limit=10&offset=0` возвращает `total`, `results`, `engine`, `took_ms` и сообщение при пустом результате. Multi_match использует веса title^3, trainer^2, description, fuzziness AUTO и HTML-экранирование подсветки. Поиск тренера ограничен назначенными занятиями. При сетевом отказе OpenSearch используется ILIKE по названию, заголовок X-Search-Engine и поле engine обозначают режим.

[Подробности поиска, структура индекса и анализ](docs/search.md) · [Контрольные вопросы](docs/control-questions.md)

## Проверка

Для тестового аварийного режима установите APP_DEBUG=1 перед запуском PHP-сервера (PowerShell: `$env:APP_DEBUG='1'`). Из `src`:

```sh
php bin/reset-db.php
php tests/api-tests.php
php bin/reset-db.php
php tests/cache-tests.php
php bin/reset-db.php
php tests/events-tests.php
php bin/reset-db.php
php tests/search-tests.php
php bin/search-compare.php
php bin/load-searchdata.php
php bin/reindex.php
php bin/search-compare.php
php bin/reset-db.php
```

Замеры сравнивают одинаковые запросы с одинаковым размером первой страницы, один прогрев и пять измерений каждого режима. Генератор добавляет 100 000 архивных занятий к шести исходным. В отчёте фиксируются реальные результаты, включая запросы, для которых подстрока быстрее.

Прошли 55 проверок API, 22 проверки кеша, 65 проверок журнала и 42 проверки поиска. Три контейнера получили healthy. Физическая остановка OpenSearch подтверждена запасным HTTP 200; после перезапуска вернулся основной поиск.

На 100 006 занятиях перестроение индекса заняло 14,025 с (около 7 131 документа/с). Для «Пилатес» с одинаковым числом совпадений среднее время составило 318,49 мс ILIKE и 34,91 мс OpenSearch. На малом наборе ILIKE был быстрее. [Сравнение восьми запросов и выводы](docs/search.md).

![Полнотекстовый поиск в клиенте](images/04-browser-search.png)

[Протоколы проверок и скриншоты](docs/testing.md) · [Поисковая аналитика](src/sql/search-analytics.sql)

## Домашняя доработка и вывод

Реализован анализ журнала поисковых запросов: популярные запросы и запросы с нулевым результатом. В ClickHouse в дальнейшем можно анализировать поля occurred_at, type, query, found, took_ms, engine, user_id и request_id, отслеживая динамику поисковой нагрузки, частоту нулевых ответов и переключений на запасной режим.

[Официальный starter](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab13/starter) · [Пример курса](https://github.com/vasilevIT/isit-labs/tree/main/lab13)
