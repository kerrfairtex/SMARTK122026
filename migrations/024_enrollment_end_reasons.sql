-- Migration 024: plain reasons for ending a learner's enrollment
--
-- Admins end an enrollment (Students -> a learner -> End enrollment) with one
-- of three reasons. RosarioSIS keeps these as 'Drop' enrollment codes, one
-- set per school year; starting the next school year copies them. Adds the
-- three codes to every school year that has codes and lacks them.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

INSERT INTO kerrfairtex.student_enrollment_codes (syear, title, short_name, type, sort_order)
SELECT y.syear, r.title, r.short_name, 'Drop', r.sort_order
FROM (SELECT DISTINCT syear FROM kerrfairtex.student_enrollment_codes) y
CROSS JOIN (VALUES
    ('Transferred out', 'SC-TOUT', 91),
    ('Dropped out', 'SC-DROP', 92),
    ('Enrolled by mistake', 'SC-ERR', 93)
) AS r (title, short_name, sort_order)
WHERE NOT EXISTS (
    SELECT 1 FROM kerrfairtex.student_enrollment_codes c
    WHERE c.syear = y.syear AND c.short_name = r.short_name
);
