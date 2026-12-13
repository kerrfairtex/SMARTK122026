-- Migration 027: "Encoded in LIS" on enrollment applications
--
-- An enrolled learner still has to be entered in DepEd's Learner
-- Information System (LIS, beginning-of-school-year encoding by the
-- adviser). Staff tick it off here so the school can see who is left.
-- lis_encoded_at / lis_encoded_by: when and by whom (NULL = not yet).
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS lis_encoded_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS lis_encoded_by INTEGER;
