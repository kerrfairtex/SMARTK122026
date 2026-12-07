-- Migration 016: enrollment applications fixes
--
-- 1. Approve failed on the live table: the app's UPDATE sets updated_at,
--    and the live table predates 004 (CREATE TABLE IF NOT EXISTS was a
--    no-op there), so it can lack columns the app reads or writes.
--    ADD COLUMN IF NOT EXISTS is a no-op where a column already exists.
--
-- 2. The public form used to HTML-escape text before saving it, so
--    "O'Brien" was stored as "O&#039;Brien" and shown to staff as
--    "O&amp;#039;Brien". Decode the five htmlspecialchars entities in the
--    applications, and in the student, address and guardian rows made
--    from them. Usernames are left alone: they are sign-in names.
--    migrate.php runs every migration on every start, so the repair is
--    recorded in data_fixes and runs once; a second run would decode text
--    a parent really typed (e.g. "&amp;").
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT NOW(),
    ADD COLUMN IF NOT EXISTS parent_relationship TEXT,
    ADD COLUMN IF NOT EXISTS parent_address TEXT,
    ADD COLUMN IF NOT EXISTS prev_school_address TEXT,
    ADD COLUMN IF NOT EXISTS prev_sy TEXT;

CREATE TABLE IF NOT EXISTS kerrfairtex.data_fixes (
    name TEXT PRIMARY KEY,
    applied_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Session-only helper: dropped automatically when the connection ends.
CREATE OR REPLACE FUNCTION pg_temp.sc_unescape(t TEXT) RETURNS TEXT
LANGUAGE sql IMMUTABLE AS $fn$
    SELECT replace(replace(replace(replace(replace(t,
        '&#039;', ''''), '&quot;', '"'), '&lt;', '<'), '&gt;', '>'), '&amp;', '&')
$fn$;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM kerrfairtex.data_fixes WHERE name = '016_unescape_enrollment_text') THEN
        RETURN;
    END IF;

    -- Guardians and addresses first: they are found through the students
    -- linked to applications.
    UPDATE kerrfairtex.people p SET
        first_name = pg_temp.sc_unescape(p.first_name),
        last_name = pg_temp.sc_unescape(p.last_name)
    WHERE (p.first_name LIKE '%&%' OR p.last_name LIKE '%&%')
    AND p.person_id IN (
        SELECT sjp.person_id FROM kerrfairtex.students_join_people sjp
        JOIN kerrfairtex.enrollment_applications ea ON ea.student_id = sjp.student_id
    );

    UPDATE kerrfairtex.address a SET
        address = pg_temp.sc_unescape(a.address)
    WHERE a.address LIKE '%&%'
    AND a.address_id IN (
        SELECT sja.address_id FROM kerrfairtex.students_join_address sja
        JOIN kerrfairtex.enrollment_applications ea ON ea.student_id = sja.student_id
        UNION
        SELECT sjp.address_id FROM kerrfairtex.students_join_people sjp
        JOIN kerrfairtex.enrollment_applications ea ON ea.student_id = sjp.student_id
    );

    UPDATE kerrfairtex.students s SET
        first_name = pg_temp.sc_unescape(s.first_name),
        last_name = pg_temp.sc_unescape(s.last_name),
        middle_name = pg_temp.sc_unescape(s.middle_name),
        name_suffix = pg_temp.sc_unescape(s.name_suffix)
    WHERE (s.first_name LIKE '%&%' OR s.last_name LIKE '%&%'
        OR s.middle_name LIKE '%&%' OR s.name_suffix LIKE '%&%')
    AND s.student_id IN (
        SELECT student_id FROM kerrfairtex.enrollment_applications WHERE student_id IS NOT NULL
    );

    UPDATE kerrfairtex.enrollment_applications SET
        learner_name = pg_temp.sc_unescape(learner_name),
        first_name = pg_temp.sc_unescape(first_name),
        middle_name = pg_temp.sc_unescape(middle_name),
        last_name = pg_temp.sc_unescape(last_name),
        name_suffix = pg_temp.sc_unescape(name_suffix),
        address = pg_temp.sc_unescape(address),
        sex = pg_temp.sc_unescape(sex),
        birthplace = pg_temp.sc_unescape(birthplace),
        parent_name = pg_temp.sc_unescape(parent_name),
        prev_school = pg_temp.sc_unescape(prev_school),
        last_grade = pg_temp.sc_unescape(last_grade)
    WHERE concat_ws(' ', learner_name, first_name, middle_name, last_name, name_suffix,
        address, sex, birthplace, parent_name, prev_school, last_grade) LIKE '%&%';

    INSERT INTO kerrfairtex.data_fixes (name) VALUES ('016_unescape_enrollment_text');
END
$$;
