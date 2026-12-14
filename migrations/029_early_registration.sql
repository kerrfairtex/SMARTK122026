-- Migration 029: early registration as a second enrollment window
--
-- DepEd holds early registration (usually late January to February) for
-- learners entering Kindergarten, Grade 1, Grade 7 and Grade 11, and
-- transferees, before the regular enrollment in June to August. Each
-- school year can now have both windows:
--   enrollment_periods.early_opens / early_closes: optional, both or neither,
--     ending before regular enrollment opens (checked by the app).
--   enrollment_applications.intake: the window an application came in
--     through: 'early_registration' or 'enrollment'. NULL for applications
--     made before this migration.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_periods
    ADD COLUMN IF NOT EXISTS early_opens DATE,
    ADD COLUMN IF NOT EXISTS early_closes DATE;

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS intake TEXT;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint c
        JOIN pg_namespace n ON n.oid = c.connamespace
        WHERE n.nspname = 'kerrfairtex' AND c.conname = 'enrollment_applications_intake_check'
    ) THEN
        ALTER TABLE kerrfairtex.enrollment_applications
            ADD CONSTRAINT enrollment_applications_intake_check
            CHECK (intake IS NULL OR intake IN ('early_registration', 'enrollment'));
    END IF;
END $$;
