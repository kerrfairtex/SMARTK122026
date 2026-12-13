-- Migration 025: the rest of DepEd's Basic Education Enrollment Form (BEEF)
--
-- DO 017 s.2025 Annex B asks for these on every application; advisers copy
-- them into LIS. All may be empty (older applications, unanswered questions).
-- is_ip / is_4ps / has_disability are NULL when not answered.
-- prev_sy is in migration 004's column list, but the live table predates 004
-- and may lack it.
-- 4Ps, IP and disability are sensitive personal information (RA 10173).
--
-- Only touches schema kerrfairtex. Additive, safe to re-run.

ALTER TABLE kerrfairtex.enrollment_applications
    ADD COLUMN IF NOT EXISTS psa_cert_no TEXT,
    ADD COLUMN IF NOT EXISTS religion TEXT,
    ADD COLUMN IF NOT EXISTS mother_tongue TEXT,
    ADD COLUMN IF NOT EXISTS is_ip BOOLEAN,
    ADD COLUMN IF NOT EXISTS ip_group TEXT,
    ADD COLUMN IF NOT EXISTS is_4ps BOOLEAN,
    ADD COLUMN IF NOT EXISTS household_4ps_id TEXT,
    ADD COLUMN IF NOT EXISTS permanent_address TEXT,
    ADD COLUMN IF NOT EXISTS father_name TEXT,
    ADD COLUMN IF NOT EXISTS father_contact TEXT,
    ADD COLUMN IF NOT EXISTS mother_name TEXT,
    ADD COLUMN IF NOT EXISTS mother_contact TEXT,
    ADD COLUMN IF NOT EXISTS guardian_name TEXT,
    ADD COLUMN IF NOT EXISTS guardian_contact TEXT,
    ADD COLUMN IF NOT EXISTS prev_sy TEXT,
    ADD COLUMN IF NOT EXISTS prev_school_id TEXT,
    ADD COLUMN IF NOT EXISTS has_disability BOOLEAN,
    ADD COLUMN IF NOT EXISTS disability_detail TEXT,
    ADD COLUMN IF NOT EXISTS shs_semester TEXT,
    ADD COLUMN IF NOT EXISTS shs_track TEXT,
    ADD COLUMN IF NOT EXISTS shs_strand TEXT;
