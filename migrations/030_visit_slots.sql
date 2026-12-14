-- Migration 030: visit times for bringing documents
--
-- The office sets times families can come in (to bring the PSA birth
-- certificate, report card and other documents). A family picks one on the
-- status page, after giving the reference number and the guardian's phone
-- digits.
--   enrollment_visit_slots: one time on one day, and how many families fit.
--   enrollment_applications.visit_slot_id: the time picked (NULL: none).
--     Deleting a time clears it (the app only deletes times nobody picked).
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

CREATE TABLE IF NOT EXISTS kerrfairtex.enrollment_visit_slots (
    id SERIAL PRIMARY KEY,
    visit_date DATE NOT NULL,
    starts_at TIME NOT NULL,
    capacity INTEGER NOT NULL CHECK (capacity BETWEEN 1 AND 200),
    created_by INTEGER,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (visit_date, starts_at)
);

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS visit_slot_id INTEGER
        REFERENCES kerrfairtex.enrollment_visit_slots (id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS enrollment_applications_visit_slot_idx
    ON kerrfairtex.enrollment_applications (visit_slot_id)
    WHERE visit_slot_id IS NOT NULL;
