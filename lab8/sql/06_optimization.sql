\set ON_ERROR_STOP on
SET search_path = fitness_lab8, public;
CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;
DROP INDEX IF EXISTS opt_classes_trainer, opt_schedule_status_date, opt_classes_title_btree, opt_classes_title_trgm;
ANALYZE classes;
ANALYZE schedule;
SELECT id AS bench_trainer FROM trainers WHERE name='Тренер теста 42' \gset

\echo '=== Q1 BEFORE | classes of trainer ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT id,title,capacity FROM classes WHERE trainer_id=:bench_trainer ORDER BY id;
CREATE INDEX opt_classes_trainer ON classes(trainer_id,id);
\echo '=== Q1 AFTER | B-tree (trainer_id,id) ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT id,title,capacity FROM classes WHERE trainer_id=:bench_trainer ORDER BY id;

\echo '=== Q2 BEFORE | first page of active schedule ==='
EXPLAIN (ANALYZE, BUFFERS)
SELECT s.class_id,c.title,s.class_date FROM schedule s JOIN classes c ON c.id=s.class_id
WHERE s.status='active' ORDER BY s.class_date,s.class_id LIMIT 20;
CREATE INDEX opt_schedule_status_date ON schedule(status,class_date,class_id);
\echo '=== Q2 AFTER | B-tree (status,class_date,class_id) ==='
EXPLAIN (ANALYZE, BUFFERS)
SELECT s.class_id,c.title,s.class_date FROM schedule s JOIN classes c ON c.id=s.class_id
WHERE s.status='active' ORDER BY s.class_date,s.class_id LIMIT 20;

\echo '=== Q3 BEFORE | contains search without a title index ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT id,title FROM classes WHERE title ILIKE '%token-119999%';
CREATE INDEX opt_classes_title_btree ON classes(title);
\echo '=== Q3 BTREE | leading wildcard still requires a scan ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT id,title FROM classes WHERE title ILIKE '%token-119999%';
DROP INDEX opt_classes_title_btree;
CREATE INDEX opt_classes_title_trgm ON classes USING gin (title gin_trgm_ops);
\echo '=== Q3 AFTER | GIN pg_trgm ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT id,title FROM classes WHERE title ILIKE '%token-119999%';

\echo '=== FULL REPORT | AVG needs all rows ==='
EXPLAIN (ANALYZE, BUFFERS) SELECT avg(capacity) FROM classes;
\echo '=== index sizes ==='
SELECT indexrelname, pg_size_pretty(pg_relation_size(indexrelid)) AS size
FROM pg_stat_user_indexes WHERE indexrelname LIKE 'opt_%' ORDER BY indexrelname;
