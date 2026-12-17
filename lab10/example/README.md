# Учебный пример курса «Задачи команды»

Шаги 0–5 методички выполнены отдельно от проекта «Ритм». В папке официальный starter, завершённые участки сверены с примером курса. Добавлены два сценария бенчмарка, а поиск использует ICU-коллацию PostgreSQL для кириллицы. База примера `taskapp10` и ключи `taskapp:` отделены от данных «Ритма». Нужны расширения PHP `pdo_pgsql`, `redis`, `mbstring` и `curl`.

Из текущей папки:

```sh
docker compose up -d
php bin/reset-db.php
php bin/redis-check.php
php bin/cache-demo.php
php -S 127.0.0.1:8000 -t public
```

Клиент в `/client/`. Учётная запись `anna@example.com`, пароль `123456`. Команды в соседнем терминале:

```sh
php tests/api-tests.php
php bin/load-bigdata.php
php bin/benchmark.php --url=http://127.0.0.1:8000 --n=16 --c=4 --d=2
```

Для корректного воспроизведения RPS запустите минимум четыре PHP-процесса. На Linux или macOS используйте `PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8000 -t public`. Одновременно с «Ритмом» используйте отдельные порты и передавайте их PHP и скриптам.

[Результаты автотестов](../docs/example-tests.txt) · [Загрузка 500 007 задач](../docs/example-data.txt) · [Прогон 1](../docs/example-benchmark-1.txt) · [Прогон 2](../docs/example-benchmark-2.txt)

[Официальный starter](https://github.com/vasilevIT/isit-labs/tree/main/labs_src/lab10/starter) · [Пример выполнения курса](https://github.com/vasilevIT/isit-labs/tree/main/lab10)
