-- Домашняя доработка: популярные запросы и запросы без результатов.
SELECT details->>'query' AS query, COUNT(*) AS total,
       COUNT(*) FILTER (WHERE (details->>'found')::integer=0) AS without_results
FROM events WHERE type='search' AND details->>'query' IS NOT NULL
GROUP BY query ORDER BY total DESC, query;
