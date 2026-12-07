-- Migration 018: fix sign-in names made from HTML-escaped names
--
-- Before migration 016, the public form saved "O'Brien" as
-- "O&#039;Brien", so enrolling made usernames like "jo039brien". Remove
-- the "039" for learners enrolled from an application whose name has an
-- apostrophe: "jo039brien" -> "jobrien". If that is taken (students or
-- staff), add the smallest free number, as enrollment does.
--
-- Passwords are unchanged. Each rename is kept in username_renames so the
-- school can tell learners their new sign-in (and undo it if needed):
--   SELECT * FROM kerrfairtex.username_renames;
-- Runs once (recorded in data_fixes): migrate.php re-runs every migration.
-- Only touches schema kerrfairtex.

CREATE TABLE IF NOT EXISTS kerrfairtex.username_renames (
    student_id INTEGER PRIMARY KEY,
    old_username TEXT NOT NULL,
    new_username TEXT NOT NULL,
    renamed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

DO $$
DECLARE
    learner RECORD;
    base TEXT;
    candidate TEXT;
    n INTEGER;
BEGIN
    IF EXISTS (SELECT 1 FROM kerrfairtex.data_fixes WHERE name = '018_rename_escaped_usernames') THEN
        RETURN;
    END IF;

    FOR learner IN
        SELECT s.student_id, s.username
        FROM kerrfairtex.students s
        WHERE s.username LIKE '%039%'
        AND concat(s.first_name, s.last_name) LIKE '%''%'
        AND s.student_id IN (
            SELECT student_id FROM kerrfairtex.enrollment_applications WHERE student_id IS NOT NULL
        )
        ORDER BY s.student_id
    LOOP
        base := replace(learner.username, '039', '');
        IF base = '' THEN
            base := 'student';
        END IF;

        candidate := base;
        n := 0;
        WHILE EXISTS (
            SELECT 1 FROM kerrfairtex.students
            WHERE lower(username) = candidate AND student_id <> learner.student_id
            UNION ALL
            SELECT 1 FROM kerrfairtex.staff WHERE lower(username) = candidate
        ) LOOP
            n := n + 1;
            candidate := base || n;
        END LOOP;

        UPDATE kerrfairtex.students SET username = candidate WHERE student_id = learner.student_id;
        INSERT INTO kerrfairtex.username_renames (student_id, old_username, new_username)
        VALUES (learner.student_id, learner.username, candidate)
        ON CONFLICT (student_id) DO NOTHING;
    END LOOP;

    INSERT INTO kerrfairtex.data_fixes (name) VALUES ('018_rename_escaped_usernames');
END
$$;
