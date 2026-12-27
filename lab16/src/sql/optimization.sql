CREATE OR REPLACE VIEW class_overview AS
SELECT c.id, c.trainer_id, t.name AS trainer, c.title, c.type, c.capacity, c.description,
       s.id AS schedule_id, s.class_date, s.start_time, s.end_time, s.room, s.status,
       c.capacity - (SELECT count(*) FROM bookings b WHERE b.class_id=c.id AND b.status='confirmed') AS free_seats
FROM classes c
JOIN trainers t ON t.id = c.trainer_id
JOIN schedule s ON s.class_id = c.id;


CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;
CREATE INDEX classes_title_trgm ON classes USING gin (title COLLATE "und-x-icu" gin_trgm_ops);
CREATE INDEX classes_trainer_id ON classes(trainer_id,id);
CREATE INDEX schedule_date_time ON schedule(class_date,start_time,class_id);
CREATE INDEX auth_tokens_user_expiry ON auth_tokens(user_id,expires_at);
CREATE INDEX report_requests_user ON report_requests(user_id);
CREATE INDEX ai_jobs_user ON ai_jobs(user_id);
CREATE INDEX bookings_client_status ON bookings(client_id,status,class_id);

ANALYZE classes;
ANALYZE schedule;
ANALYZE bookings;
