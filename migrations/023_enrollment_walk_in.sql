-- Migration 023: walk-in applications entered by staff
--
-- source: 'online' (the public form) or 'walk_in' (entered by staff at the
-- office). Existing rows are online applications.
-- created_by: the staff account that entered a walk-in application
-- (kerrfairtex.staff.staff_id). No foreign key: staff rows are per school
-- year, and the record must outlive them.
-- parent_relationship: in migration 004's column list, but the live table
-- predates 004, so it may be missing there. The walk-in form records it.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS source TEXT NOT NULL DEFAULT 'online',
    ADD COLUMN IF NOT EXISTS created_by INTEGER,
    ADD COLUMN IF NOT EXISTS parent_relationship TEXT;
