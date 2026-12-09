-- Migration 019: give learning-area classes the DepEd grading scale
--
-- Enter Grades only lists classes with a grading scale
-- (course_periods.grade_scale_id), but Sections & Schedules created the
-- learning-area classes without one, so teachers could not grade them.
-- New setups now assign the scale (SmartCampusSetupGradeScale()); this
-- fixes classes created before that.
--
-- For each school year with an ungraded learning-area class (the subjects
-- in SMARTCAMPUS_JHS_LEARNING_AREAS), create a 'DepEd' scale with the
-- DepEd descriptors, then set it on those classes. Advisory classes stay
-- ungraded, and classes that already have a scale are left alone.
--
-- Runs ONCE (marker row), so a class later marked "not graded" stays so.
-- Only touches schema kerrfairtex.

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM kerrfairtex.config
        WHERE school_id = 0 AND title = 'MIGRATION_019_APPLIED'
    ) THEN
        RETURN;
    END IF;

    CREATE TEMP TABLE migration_019_classes ON COMMIT DROP AS
    SELECT cp.course_period_id, cp.syear, cp.school_id
    FROM kerrfairtex.course_periods cp
    JOIN kerrfairtex.courses c ON c.course_id = cp.course_id
    JOIN kerrfairtex.course_subjects cs ON cs.subject_id = c.subject_id
    WHERE cp.grade_scale_id IS NULL
      AND cs.title IN ('Filipino', 'English', 'Mathematics', 'Science',
          'Araling Panlipunan', 'Values Education (EsP)', 'TLE', 'MAPEH');

    INSERT INTO kerrfairtex.report_card_grade_scales
        (syear, school_id, title, comment, sort_order, gp_scale, gp_passing_value)
    SELECT DISTINCT m.syear, m.school_id, 'DepEd', 'DepEd K to 12 quarterly grades', 0, 100, 75
    FROM migration_019_classes m
    WHERE NOT EXISTS (
        SELECT 1 FROM kerrfairtex.report_card_grade_scales gs
        WHERE gs.syear = m.syear AND gs.school_id = m.school_id AND gs.title = 'DepEd'
    );

    -- GPA values are the quarterly grades themselves, so 75 earns the credit.
    INSERT INTO kerrfairtex.report_card_grades
        (syear, school_id, title, sort_order, gpa_value, unweighted_gp, break_off, comment, grade_scale_id)
    SELECT gs.syear, gs.school_id, g.code, g.sort_order, g.lowest, g.lowest, g.lowest, g.descriptor, gs.id
    FROM kerrfairtex.report_card_grade_scales gs
    CROSS JOIN (VALUES
        ('O', 'Outstanding', 90, 1),
        ('VS', 'Very Satisfactory', 85, 2),
        ('S', 'Satisfactory', 80, 3),
        ('FS', 'Fairly Satisfactory', 75, 4),
        ('DNME', 'Did Not Meet Expectations', 0, 5)
    ) AS g (code, descriptor, lowest, sort_order)
    WHERE gs.title = 'DepEd'
      AND NOT EXISTS (
          SELECT 1 FROM kerrfairtex.report_card_grades rcg WHERE rcg.grade_scale_id = gs.id
      );

    UPDATE kerrfairtex.course_periods cp
    SET grade_scale_id = (
            SELECT MIN(gs.id) FROM kerrfairtex.report_card_grade_scales gs
            WHERE gs.syear = m.syear AND gs.school_id = m.school_id AND gs.title = 'DepEd'
        ),
        updated_at = CURRENT_TIMESTAMP
    FROM migration_019_classes m
    WHERE cp.course_period_id = m.course_period_id
      AND cp.grade_scale_id IS NULL;

    INSERT INTO kerrfairtex.config (school_id, title, config_value)
    VALUES (0, 'MIGRATION_019_APPLIED', CURRENT_DATE::text);
END
$$;
