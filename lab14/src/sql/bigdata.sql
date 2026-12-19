-- Добавить 120 000 архивных занятий. Повторный запуск делается после reset-db.php.
WITH inserted AS (
  INSERT INTO classes(trainer_id,title,type,capacity,description)
  SELECT 1 + (n - 1) % 3, 'Архивная тренировка №' || n,
         CASE WHEN n % 5 = 0 THEN 'individual' ELSE 'group' END,
         CASE WHEN n % 5 = 0 THEN 1 ELSE 8 + n % 17 END,
         'Синтетическая запись для измерения производительности.'
  FROM generate_series(1,120000) AS series(n)
  RETURNING id, title, trainer_id
), numbered AS (
  SELECT id, trainer_id, split_part(title, '№', 2)::int - 1 AS n FROM inserted
)
INSERT INTO schedule(class_id,class_date,start_time,end_time,room,status)
SELECT id, DATE '2025-01-01' - n / 36,
       TIME '08:00' + ((n / 3) % 12) * INTERVAL '1 hour',
       TIME '08:45' + ((n / 3) % 12) * INTERVAL '1 hour',
       'Зал ' || trainer_id, 'done'
FROM numbered;
ANALYZE classes;
ANALYZE schedule;
ANALYZE bookings;
