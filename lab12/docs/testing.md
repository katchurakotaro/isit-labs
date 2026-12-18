# Испытания

Проверка проводилась на Windows с WSL 2, Docker Desktop, образами PostgreSQL 16 и Redis 7. PHP-сервер и воркеры работают на Windows. Исходники извлечены из отдельного ZIP перед тестами; итоговый архив содержит тот же проверенный код.

| Проверка | Материал |
| --- | --- |
| Здоровье контейнеров и проверка журнала | [Compose](compose.txt), [events-check](events-check.txt), [скриншот](../images/01-events-check.png) |
| Вход, изменения, ошибки | [events-tail](events-tail.txt), [скриншот](../images/02-event-tail.png) |
| Просмотр и фильтрация | [фильтры API](events-tests.txt), [скриншот](../images/03-filter-api.png) |
| Автотесты | [API](api-tests.txt), [кеш](cache-tests.txt), [журнал](events-tests.txt), [скриншот](../images/04-tests.png) |
| Браузерный вход и совпадение request_id | [реальный результат Chromium](browser-login.txt) |
| Генерация и аналитика | [генератор](seed-events.txt), [таблицы](analytics.txt), [данные JSON](analytics.json), [скриншот](../images/05-analytics.png) |
| Проверка исходников из ZIP | [протокол](audit.txt) |

Скриншоты сняты в настоящем окне Windows Console при выполнении команд. Bearer-токены в протоколы не включены. Контрольные измерения времени отклика в ЛР №12 методичкой не требуются.
