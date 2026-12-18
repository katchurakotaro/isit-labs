SET LOCAL TIME ZONE 'Europe/Moscow';
SET LOCAL search_path = fitness_lab11, public;

INSERT INTO trainers (name, specialty) VALUES
 ('Анна Смирнова','Йога'), ('Илья Орлов','Функциональные и силовые тренировки'),
 ('Мария Котова','Пилатес и стретчинг');

INSERT INTO clients (name,email,phone) VALUES
 ('Алексей Соколов','alex@example.test','+7 900 000-00-01'),
 ('Вера Петрова','vera@example.test','+7 900 000-00-02'),
 ('Ольга Лебедева','olga@example.test','+7 900 000-00-03'),
 ('Денис Крылов','denis@example.test','+7 900 000-00-04');

INSERT INTO client_profiles VALUES
 (1,'1997-05-01',NULL), (2,NULL,'Уведомления по email'), (3,NULL,NULL);

INSERT INTO classes (trainer_id,title,type,capacity,description) VALUES
 (1,'Йога','group',6,'Мягкая практика дыхания, баланса и подвижности.'),
 (2,'Функциональная тренировка','group',2,'Групповая тренировка на развитие силы и выносливости.'),
 (3,'Пилатес','group',10,'Упражнения для укрепления мышц корпуса и улучшения осанки.'),
 (2,'Силовая тренировка','group',2,'Базовые силовые упражнения под руководством тренера.'),
 (3,'Здоровая спина','individual',1,'Индивидуальная работа над подвижностью и осанкой.'),
 (3,'Стретчинг','group',8,'Занятие на гибкость и спокойное восстановление.');

INSERT INTO schedule (class_id,class_date,start_time,end_time,room,status) VALUES
 (1,CURRENT_DATE,'09:00','10:00','Зал 2','active'),
 (2,CURRENT_DATE+1,'11:30','12:30','Зал 1','active'),
 (3,CURRENT_DATE,'15:00','16:00','Зал 3','active'),
 (4,CURRENT_DATE+1,'18:30','19:30','Зал 1','active'),
 (5,CURRENT_DATE+1,'12:00','13:00','Зал 3','active'),
 (6,CURRENT_DATE-1,'17:00','18:00','Зал 3','done');

INSERT INTO memberships (client_id,type,status,price,start_date,end_date) VALUES
 (1,'Безлимитный','active',3500,CURRENT_DATE-20,CURRENT_DATE+20),
 (2,'Групповые тренировки','expired',2400,CURRENT_DATE-31,CURRENT_DATE-1),
 (3,'Групповые тренировки','active',2400,CURRENT_DATE-10,CURRENT_DATE+20);

INSERT INTO bookings (client_id,class_id,membership_id,created_at) VALUES
 (3,2,3,CURRENT_DATE-2), (3,4,3,CURRENT_DATE-2),
 (4,4,NULL,CURRENT_DATE-2), (1,6,1,CURRENT_DATE-3);

INSERT INTO tags (name) VALUES ('Гибкость'), ('Сила'), ('Баланс');
INSERT INTO class_tags VALUES (1,1), (1,3), (2,2), (4,2), (6,1);
-- Password 123456 for these local demonstration accounts.
INSERT INTO users(name,email,password_hash,role,trainer_id,client_id) VALUES
 ('Администратор Ритма','admin@ritm.test','$2y$12$HSWhvqV345WsliSjZHE7xO2p8SbStm713nXN9bd/sQzpPc0B1jL1W','admin',NULL,NULL),
 ('Илья Орлов','trainer@ritm.test','$2y$12$HSWhvqV345WsliSjZHE7xO2p8SbStm713nXN9bd/sQzpPc0B1jL1W','trainer',2,NULL),
 ('Алексей Соколов','client@ritm.test','$2y$12$HSWhvqV345WsliSjZHE7xO2p8SbStm713nXN9bd/sQzpPc0B1jL1W','client',NULL,1),
 ('Вера Петрова','expired@ritm.test','$2y$12$HSWhvqV345WsliSjZHE7xO2p8SbStm713nXN9bd/sQzpPc0B1jL1W','client',NULL,2);
