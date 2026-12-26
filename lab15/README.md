# Лабораторная работа №15. Интеграция AI-сервиса

ИСИТ · вариант 20 · информационная система фитнес-центра «Ритм»

## Цель

Интегрировать API языковой модели в приложение ЛР №14, реализовать интеллектуальные функции, безопасную обработку данных, устойчивость к сбоям внешнего API, кеширование и управление частотой запросов.

## Запуск

Требуются Docker Compose, PHP 8.2+ с pdo_pgsql, redis, curl и mbstring. Команды выполняются из каталога `src`.

```powershell
docker compose up -d --wait db redis
$env:SEARCH_ENABLED='0'
$env:CLICKHOUSE_ENABLED='0'
$env:AI_MODE='mock'
$env:APP_DEBUG='1'
php bin/reset-db.php
php bin/ai-check.php
php bin/ai-check.php --stub
php -S 127.0.0.1:8000 -t public
```

Для рабочего запуска отключите APP_DEBUG. В отдельном окне с теми же переменными среды выполните `php bin/worker.php --queue=default`. При занятых портах задайте DB_PORT и REDIS_PORT одинаково во всех процессах и Compose. [Клиент](http://127.0.0.1:8000/client/).

Учебные аккаунты: admin@ritm.test, trainer@ritm.test, client@ritm.test, expired@ritm.test. Пароль 123456.

Для полного состава ЛР №14 запустите также OpenSearch, ClickHouse и Grafana, установите SEARCH_ENABLED=1 и CLICKHOUSE_ENABLED=1, выполните `php bin/reindex.php`, `php bin/clickhouse-init.php`, запустите отдельные воркеры search, analytics и reports. [Grafana](http://127.0.0.1:3000/d/events-overview). Проверка этих компонентов описана в [инструкции к ЛР №16](docs/components.md).

## Подключение AI

AiClient и HTTP-адаптеры AnthropicClient, OpenAiClient нормализуют различающиеся форматы ответов и токенов. MockClient возвращает детерминированные учебные ответы. Настройки хранятся в config/app.php, ключи задаются только через ANTHROPIC_API_KEY и OPENAI_API_KEY. Поддерживаются AI_MODE=mock/anthropic/openai, ANTHROPIC_MODEL, OPENAI_MODEL и OPENAI_BASE_URL (для Ollama — локальный адрес с /v1). Ключи отсутствуют в архиве.

Заглушка bin/ai-stub.php воспроизводит форматы двух провайдеров по HTTP, в том числе 400, 401, 429, 500, таймаут и неверный JSON. Она запускается командой ai-check.php --stub.

## Модуль взаимодействия

AiGuard скрывает email, телефоны, Bearer-токены, ключи, секретные значения и длинные hex-строки, ограничивает длину и заменяет символ «<» внутри данных. AiService применяет таймаут, максимум три попытки, растущую паузу и Retry-After. Ошибки 400/401 и неверный формат не повторяются. Redis хранит готовый ответ по SHA-256 от адаптера, модели, инструкции, полного текста и параметров. Счётчик пользователя по минутам ограничивает обращения к модели, HIT в счётчик не входит. Недоступность Redis блокирует внешние платные обращения. Журнал содержит метаданные, статусы и числовые показатели, ключи и содержание запросов/ответов отсутствуют.

## Реализованные функции

| Функция | API | Результат |
| --- | --- | --- |
| Резюме занятия | POST /api/classes/{id}/ai/summary | Краткий текст, кнопка в расписании |
| Описание по названию | POST /api/ai/describe | Текст для администратора |
| Классификация | POST /api/classes/{id}/ai/classify | Интенсивность low/medium/high, 1–3 тега, причина |
| Помощник RAG | POST /api/ai/ask | Ответ по найденным занятиям и источники |
| Резюме расписания тренера | POST /api/trainers/{id}/ai/summary | 202, Location; вычисление воркером |
| Статус фоновой задачи | GET /api/ai/jobs/{id} | queued / processing / done / failed |
| Настройки AI | GET /api/ai/status | Модель, режим, наличие ключа, только администратор |
| План подготовки (повышенная сложность) | POST /api/classes/{id}/ai/preparation | Проверенный JSON со списком 1–5 шагов |

В предметной области отсутствуют проекты и приоритеты задач. Их учебные аналоги — расписание конкретного тренера и рекомендуемая интенсивность тренировок. Классификация и подготовка являются советами, изменение карточки остаётся отдельной операцией администратора. В AI-запросах используются общедоступные данные занятия без сведений о клиентах. Тренер видит собственные занятия. В интерфейсе ответы выводятся через textContent.

[Подробности устройства AI](docs/ai.md) · [Контрольные вопросы](docs/control-questions.md)

## Проверки и скриншоты

Автотесты предметной области ЛР №14 находятся в отдельных PHP-файлах. Проверки AI дополняют их отдельным набором tests/ai-tests.php. Запускайте без постоянно работающих воркеров, тест создаёт воркер сам. Выполняйте reset-db перед каждым набором. Используйте переменные из раздела запуска, включая APP_DEBUG=1.

```powershell
php bin/reset-db.php
php tests/api-tests.php
php bin/reset-db.php
php tests/cache-tests.php
php bin/reset-db.php
php tests/events-tests.php
php bin/reset-db.php
php tests/ai-tests.php
php bin/ai-check.php --stub
```

Итог — 55 проверок REST API, 22 кеширования, 65 журналирования, 40 AI-функций и 20 адаптеров на заглушке. Всего 202 успешные проверки. Браузер отдельно проверил вход, резюме, помощника, источники и сообщение о недоступности сервера.

[Протокол адаптеров](docs/stub-tests.txt) · [Протокол AI](docs/ai-tests.txt) · [API](docs/api-tests.txt) · [Кеш](docs/cache-tests.txt) · [События](docs/events-tests.txt) · [Браузер](docs/browser-tests.txt) · [Compose](docs/compose.txt).

![Проверка адаптеров](images/01-adapters.png)

![Успешные API-запросы и кеш](images/02-ai-api-cache.png)

![Защита данных](images/03-prompt-guard.png)

![Лимит](images/04-rate-limit.png)

![Фоновое резюме](images/05-background.png)

![Журнал событий](images/06-events.png)

![Интерфейс](images/07-client-ai.png)

![Ошибка при остановке сервера](images/08-client-error.png)

## Вывод

Mock подтвердил поведение приложения, адаптеры проверены настоящими HTTP-запросами к учебной заглушке. Реальные платные модели не вызывались. Выходные тексты mock предсказуемы, качество ответов настоящей модели, стоимость и точность требуют независимой проверки при наличии ключа. Docker Compose использовался для PostgreSQL и Redis, как допускает методичка. Поиск помощника проверен в режиме PostgreSQL. Регрессия OpenSearch, ClickHouse и Grafana в этой работе не выполнялась.

Официальная [заготовка](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab15/starter) и [пример](https://github.com/vasilevIT/isit-labs/tree/main/lab15/) использованы для адаптеров, транспорта, инфраструктуры AI и локальной заглушки. Приложение продолжает собственную предметную область из итоговой ЛР №14.
