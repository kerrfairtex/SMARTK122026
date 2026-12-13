-- Migration 022: who approved, rejected or enrolled an application
--
-- decided_by / decided_at: the staff account that approved or rejected it.
-- enrolled_by / enrolled_at: the staff account that enrolled the learner.
-- Staff ids are kerrfairtex.staff.staff_id. No foreign key: staff rows are
-- per school year, and a record of who decided must outlive them.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS decided_by INTEGER,
    ADD COLUMN IF NOT EXISTS decided_at TIMESTAMP,
    ADD COLUMN IF NOT EXISTS enrolled_by INTEGER,
    ADD COLUMN IF NOT EXISTS enrolled_at TIMESTAMP;
