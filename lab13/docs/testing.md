# Реальные проверки через Docker Compose

Использованы Windows, PHP с curl, Redis и PDO, PostgreSQL 16, Redis 7, OpenSearch 2.17.1. Исходники извлечены в отдельный каталог из ZIP. PHP и воркеры запускаются на Windows, а базы и поисковик — в контейнерах на отдельных портах.

| Проверка | Доказательство |
| --- | --- |
| Три healthy контейнера, связь и индекс | [Compose](compose.txt), [search-check](search-check.txt), [кадр](../images/01-search-check.png) |
| Mapping и анализатор russian | [JSON mapping](mapping.json), [токены](analyze.json), [кадр](../images/02-mapping-analyzer.png) |
| API, кеш и журнал | [API](api-tests.txt), [кеш](cache-tests.txt), [журнал](events-tests.txt) |
| Поисковые тесты, очередь, экранирование | [протокол](search-tests.txt), [кадр](../images/03-search-tests.png) |
| Клиент и подсветка | [Chromium](../images/04-browser-search.png) |
| Физическая остановка и восстановление OpenSearch | [HTTP](fallback.txt), [кадр](../images/05-fallback.png) |
| Массовая индексация и измерения | [загрузка](load-searchdata.txt), [индексация](reindex-large.txt), [100006 документов](search-check-large.txt), [таблица](comparison.txt), [кадр](../images/06-comparison.png) |
| Поисковые события | [SQL-результат](search-events.txt) |
| Проверка исходного ZIP | [протокол](audit.txt) |

Кадры терминала сделаны в настоящем окне Windows Console на фактическом выводе команд; клиент снят в реальном Chromium. Синтетический архив перед тестами возвращён в исходное состояние.
