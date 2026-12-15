-- Migration 026: privacy for enrollment applications (RA 10173)
--
-- consent_at  When the parent or guardian agreed to the privacy notice: on
--             the online form, or recorded by staff on a walk-in. NULL for
--             applications made before this migration.
-- purged_at   When an administrator cleared the personal details of an
--             application that did not lead to enrollment, one year on. The
--             row stays (reference, grade, school year, status) for counts.
-- enrollment_sensitive_views
--             Who opened an application's sensitive answers (religion, IP,
--             4Ps, disability, PSA no.) and when.
--
-- Clearing sets the personal columns to NULL, so they must allow it. The live
-- table predates migration 004 and its constraints are not known: DROP NOT
-- NULL is a no-op where the column already allows NULL. Every column cleared
-- is added first if missing: the live table had no "notes", which made this
-- whole file fail (and roll back) on every deploy until 2026-12-16.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS consent_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS purged_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS learner_name TEXT,
    ADD COLUMN IF NOT EXISTS first_name TEXT,
    ADD COLUMN IF NOT EXISTS middle_name TEXT,
    ADD COLUMN IF NOT EXISTS last_name TEXT,
    ADD COLUMN IF NOT EXISTS name_suffix TEXT,
    ADD COLUMN IF NOT EXISTS birth_date DATE,
    ADD COLUMN IF NOT EXISTS birthplace TEXT,
    ADD COLUMN IF NOT EXISTS address TEXT,
    ADD COLUMN IF NOT EXISTS parent_name TEXT,
    ADD COLUMN IF NOT EXISTS parent_relationship TEXT,
    ADD COLUMN IF NOT EXISTS parent_contact TEXT,
    ADD COLUMN IF NOT EXISTS parent_address TEXT,
    ADD COLUMN IF NOT EXISTS parent_email TEXT,
    ADD COLUMN IF NOT EXISTS prev_school TEXT,
    ADD COLUMN IF NOT EXISTS prev_school_address TEXT,
    ADD COLUMN IF NOT EXISTS learner_ref_no TEXT,
    ADD COLUMN IF NOT EXISTS notes TEXT,
    ADD COLUMN IF NOT EXISTS decision_note TEXT;

ALTER TABLE kerrfairtex.enrollment_applications
    ALTER COLUMN learner_name DROP NOT NULL,
    ALTER COLUMN first_name DROP NOT NULL,
    ALTER COLUMN middle_name DROP NOT NULL,
    ALTER COLUMN last_name DROP NOT NULL,
    ALTER COLUMN name_suffix DROP NOT NULL,
    ALTER COLUMN birth_date DROP NOT NULL,
    ALTER COLUMN birthplace DROP NOT NULL,
    ALTER COLUMN address DROP NOT NULL,
    ALTER COLUMN parent_name DROP NOT NULL,
    ALTER COLUMN parent_relationship DROP NOT NULL,
    ALTER COLUMN parent_contact DROP NOT NULL,
    ALTER COLUMN parent_address DROP NOT NULL,
    ALTER COLUMN parent_email DROP NOT NULL,
    ALTER COLUMN prev_school DROP NOT NULL,
    ALTER COLUMN prev_school_address DROP NOT NULL,
    ALTER COLUMN learner_ref_no DROP NOT NULL,
    ALTER COLUMN notes DROP NOT NULL,
    ALTER COLUMN decision_note DROP NOT NULL;

CREATE TABLE IF NOT EXISTS kerrfairtex.enrollment_sensitive_views (
    id SERIAL PRIMARY KEY,
    application_id INTEGER NOT NULL REFERENCES kerrfairtex.enrollment_applications(id) ON DELETE CASCADE,
    staff_id INTEGER NOT NULL,
    viewed_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_enrollment_sensitive_views_application
ON kerrfairtex.enrollment_sensitive_views (application_id, viewed_at DESC);
