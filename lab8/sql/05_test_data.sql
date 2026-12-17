\set ON_ERROR_STOP on
BEGIN;
SET LOCAL search_path = fitness_lab8, public;
-- Маркер гарантирует, что набор создаётся один раз на чистых демонстрационных данных.
DO $$
BEGIN
    IF EXISTS (SELECT FROM classes WHERE title LIKE 'Bench token-%') THEN
        RAISE EXCEPTION 'The benchmark dataset already exists. Run on a fresh lab schema.';
    END IF;
END;
$$;
CREATE TEMP TABLE benchmark_trainers ON COMMIT DROP AS
WITH added AS (
    INSERT INTO trainers(name,specialty)
    SELECT 'Тренер теста '||n, 'Групповые занятия' FROM generate_series(1,500) n
    RETURNING id,name
)
SELECT id, substring(name FROM '[0-9]+$')::integer AS bucket FROM added;

WITH added AS (
    INSERT INTO classes(trainer_id,title,type,capacity,description)
    SELECT t.id, 'Bench token-'||lpad(n::text,6,'0'), 'group', 12, 'Тест производительности'
    FROM generate_series(1,120000) n
    JOIN benchmark_trainers t ON t.bucket=(n-1)%500+1
    RETURNING id,title
), numbered AS (
    SELECT id, right(title,6)::integer AS n FROM added
)
INSERT INTO schedule(class_id,class_date,start_time,end_time,room,status)
SELECT id, DATE '2030-01-01'+(n-1)/12,
       TIME '08:00'+((n-1)%12)*INTERVAL '1 hour',
       TIME '08:45'+((n-1)%12)*INTERVAL '1 hour',
       'Зал '||((n-1)%3+1), CASE WHEN (n-1)%7=0 THEN 'done' ELSE 'active' END
FROM numbered;
ANALYZE;
SELECT (SELECT count(*) FROM classes) AS classes, (SELECT count(*) FROM schedule) AS slots,
       (SELECT count(*) FROM trainers) AS trainers;
COMMIT;
