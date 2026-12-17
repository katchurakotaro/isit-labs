\set ON_ERROR_STOP on
BEGIN;
SET LOCAL search_path = fitness_lab8, public;

-- Ловим только ожидаемый SQLSTATE. Любой другой сбой останавливает прогон.
CREATE FUNCTION pg_temp.expect_rejection(label text, command text, expected text)
RETURNS void LANGUAGE plpgsql AS $$
DECLARE observed text; detail text;
BEGIN
    BEGIN
        EXECUTE command;
    EXCEPTION WHEN OTHERS THEN
        GET STACKED DIAGNOSTICS observed = RETURNED_SQLSTATE, detail = MESSAGE_TEXT;
        IF NOT (observed = ANY(string_to_array(expected, '/'))) THEN RAISE; END IF;
        RAISE NOTICE 'PASS % [%] %', label, observed, detail;
        RETURN;
    END;
    RAISE EXCEPTION 'FAIL %: SQLSTATE % expected', label, expected;
END;
$$;

DO $checks$
BEGIN
    PERFORM pg_temp.expect_rejection('FK trainer', 'UPDATE classes SET trainer_id=999999 WHERE id=1', '23503');
    PERFORM pg_temp.expect_rejection('CHECK capacity', 'UPDATE classes SET capacity=0 WHERE id=1', '23514');
    PERFORM pg_temp.expect_rejection('CHECK times', 'UPDATE schedule SET end_time=start_time WHERE id=1', '23514');
    PERFORM pg_temp.expect_rejection('NOT NULL', 'UPDATE classes SET title=NULL WHERE id=1', '23502');
    PERFORM pg_temp.expect_rejection('UNIQUE email', $$UPDATE clients SET email='ALEX@example.test' WHERE id=2$$, '23505');
    PERFORM pg_temp.expect_rejection('1:1 profile PK', 'INSERT INTO client_profiles (client_id) VALUES (1)', '23505');
    PERFORM pg_temp.expect_rejection('N:M compound PK', 'INSERT INTO class_tags VALUES (1,1)', '23505');
    PERFORM pg_temp.expect_rejection('Duplicate booking', 'INSERT INTO bookings(client_id,class_id) VALUES (3,2)', '23505');
    PERFORM pg_temp.expect_rejection('RESTRICT trainer', 'DELETE FROM trainers WHERE id=2', '23503/23001');
    PERFORM pg_temp.expect_rejection('RESTRICT class', 'DELETE FROM classes WHERE id=2', '23503/23001');
    PERFORM pg_temp.expect_rejection('RESTRICT client', 'DELETE FROM clients WHERE id=1', '23503/23001');
END;
$checks$;

DELETE FROM classes WHERE id=1;
DELETE FROM memberships WHERE id=1;
DO $$
BEGIN
    IF EXISTS (SELECT FROM schedule WHERE class_id=1) OR EXISTS (SELECT FROM class_tags WHERE class_id=1) THEN
        RAISE EXCEPTION 'FAIL CASCADE class';
    END IF;
    RAISE NOTICE 'PASS CASCADE: schedule and class_tags removed';
    IF NOT EXISTS (SELECT FROM bookings WHERE id=4 AND membership_id IS NULL) THEN
        RAISE EXCEPTION 'FAIL SET NULL';
    END IF;
    RAISE NOTICE 'PASS SET NULL: booking remains without membership_id';
END;
$$;
DELETE FROM memberships WHERE id=2;
DELETE FROM clients WHERE id=2;
DO $$
BEGIN
    IF EXISTS (SELECT FROM client_profiles WHERE client_id=2) THEN RAISE EXCEPTION 'FAIL CASCADE profile'; END IF;
    RAISE NOTICE 'PASS CASCADE: client profile removed';
END;
$$;
ROLLBACK;
