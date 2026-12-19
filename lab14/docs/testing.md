# Реальные проверки

Стенд: Windows, WSL 2, Docker Compose, PostgreSQL 16, Redis 7, ClickHouse 25.8.4, Grafana 11.3.0. PHP и воркеры на Windows. Тесты поиска пропущены в режиме SEARCH_ENABLED=0 согласно методичке; сервис OpenSearch сохранён в проекте. Снимки терминала сделаны в Windows Console, панель Grafana — в реальном Chromium.

| Проверка | Материал |
| --- | --- |
| Compose, MergeTree, HTTP и пробная вставка | [Compose](compose.txt), [check](clickhouse-check.txt), [кадр](../images/01-clickhouse-check.png) |
| Автоматическая выгрузка, склейка и отказ ClickHouse | [тесты](analytics-live-tests.txt), [протокол отказа](outage.txt), [кадр](../images/02-export-worker.png) |
| Перенос 22 000 событий по 5000 и повтор | [выгрузка](export.txt), [кадр](../images/03-batch-export.png) |
| Аналитика и сравнение с PostgreSQL | [таблицы](analytics-ch.txt), [JSON](analytics-ch.json), [тесты](analytics-compare-tests.txt), [кадр](../images/04-analytics.png) |
| Grafana | [запросы панелей](grafana-tests.txt), [Dashboard](../images/05-grafana-dashboard.png) |
| Регрессия | [API](api-tests.txt), [кеш](cache-tests.txt), [журнал](events-tests.txt), [снимок](../images/06-tests.png) |
| 5 млн строк | [CH генератор](seed-clickhouse.txt), [PG генератор](load-bigevents.txt), [сравнение](benchmark-ch.txt), [кадр](../images/07-benchmark.png) · [диаграмма](../images/08-benchmark-chart.png) |
| Запуск исходников из ZIP | [протокол](audit.txt) |
