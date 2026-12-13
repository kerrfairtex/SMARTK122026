-- Migration 021: reason for an enrollment decision
--
-- decision_note: what staff wrote when rejecting an application (sent to
-- the guardian by SMS and shown to staff). Kept apart from the old notes
-- column, which may hold other text on the live table.
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS decision_note TEXT;
