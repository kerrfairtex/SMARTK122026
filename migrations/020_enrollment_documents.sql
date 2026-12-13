-- Migration 020: enrollment documents checklist
--
-- documents: what the family said they have when applying.
-- documents_received: what staff have checked at the school.
-- Both are comma-separated keys from the app's Enrollment::DOCUMENTS
-- (birth_certificate, report_card, transfer_credentials, other).
--
-- The live table predates 004, so documents may be missing there too
-- (see 016). Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS documents TEXT,
    ADD COLUMN IF NOT EXISTS documents_received TEXT;
