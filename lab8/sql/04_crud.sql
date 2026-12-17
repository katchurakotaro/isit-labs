\set ON_ERROR_STOP on
BEGIN;
SET LOCAL search_path = fitness_lab8, public;
\echo '=== READ | schedule, filters and related entities ==='
-- GET /api/classes and /api/schedule: optional filters and stable pagination.
SELECT id,title,trainer,room,status,free_seats FROM class_overview
WHERE status='active' AND trainer_id=2 AND title ILIKE '%тренировка%'
ORDER BY class_date DESC,id DESC LIMIT 2 OFFSET 0;
-- GET /api/classes/{id}; join trainer and slot through the view.
SELECT id,title,schedule_id,trainer,capacity,free_seats FROM class_overview WHERE id=2;
-- GET /api/trainers and /api/trainers/{id}
SELECT id,name,specialty FROM trainers ORDER BY id LIMIT 10 OFFSET 0;
SELECT id,name,specialty FROM trainers WHERE id=2;
-- GET /api/trainers/{id}/classes; validate the parent even if it has no classes.
SELECT id FROM trainers WHERE id=2;
SELECT id,title,status,free_seats FROM class_overview WHERE trainer_id=2 ORDER BY id LIMIT 10 OFFSET 0;
-- GET /api/clients and /api/clients/{id}
SELECT id,name,email,phone FROM clients ORDER BY id LIMIT 10 OFFSET 0;
SELECT id,name,email,phone FROM clients WHERE id=1;
-- LEFT JOIN сохраняет клиентов без профиля.
SELECT c.id,c.name,p.birth_date,p.note FROM clients c
LEFT JOIN client_profiles p ON p.client_id=c.id ORDER BY c.id;
-- N:M через составной ключ class_tags.
SELECT c.title,t.name AS tag FROM classes c
JOIN class_tags ct ON ct.class_id=c.id JOIN tags t ON t.id=ct.tag_id
WHERE t.name='Гибкость' ORDER BY c.id;
-- HOMEWORK: отчёт из представления по тренерам.
SELECT trainer,count(*) AS classes,sum(capacity-free_seats) AS confirmed
FROM class_overview GROUP BY trainer ORDER BY trainer;

\echo '=== CREATE | POST for all three resources ==='
INSERT INTO trainers(name,specialty) VALUES ('Виктор Белый','Мобилити')
RETURNING id AS demo_trainer \gset
INSERT INTO clients(name,email,phone) VALUES ('Демо клиент','sql-demo@example.test','+7 900 120-02-03')
RETURNING id AS demo_client \gset
INSERT INTO classes(trainer_id,title,type,capacity,description)
VALUES (:demo_trainer,'SQL стретчинг','group',12,'Учебная запись')
RETURNING id AS demo_class \gset
INSERT INTO schedule(class_id,class_date,start_time,end_time,room)
VALUES (:demo_class,CURRENT_DATE+7,'08:00','09:00','Зал 1');
INSERT INTO class_tags VALUES (:demo_class,1);
SELECT id,title,trainer,free_seats FROM class_overview WHERE id=:demo_class;

\echo '=== UPDATE | PUT and PATCH for all three resources ==='
-- PUT: все редактируемые поля в одной транзакции.
UPDATE classes SET title='Продвинутый стретчинг',trainer_id=:demo_trainer,type='group',
 capacity=10,description='Обновлённое описание' WHERE id=:demo_class;
UPDATE schedule SET class_date=CURRENT_DATE+8,start_time='10:00',end_time='11:00',
 room='Зал 2',status='active' WHERE class_id=:demo_class;
UPDATE trainers SET name='Виктор Белый',specialty='Стретчинг' WHERE id=:demo_trainer;
UPDATE clients SET name='Демо клиент',email='sql-updated@example.test',phone='+7 900 120-02-04' WHERE id=:demo_client;
-- PATCH: меняются переданные поля.
UPDATE classes SET capacity=9 WHERE id=:demo_class RETURNING id,title,capacity;
UPDATE trainers SET specialty='Йога' WHERE id=:demo_trainer RETURNING id,specialty;
UPDATE clients SET name='Демо клиент после PATCH' WHERE id=:demo_client RETURNING id,name;

\echo '=== DELETE | last read and removal of unlinked test records ==='
SELECT id,title FROM classes WHERE id=:demo_class;
DELETE FROM classes WHERE id=:demo_class RETURNING id;
DELETE FROM trainers WHERE id=:demo_trainer RETURNING id;
DELETE FROM clients WHERE id=:demo_client RETURNING id;
SELECT count(*) AS created_rows_remaining FROM classes WHERE id=:demo_class;
ROLLBACK;
