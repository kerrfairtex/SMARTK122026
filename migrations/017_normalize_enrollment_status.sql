-- Migration 017: enrollment application statuses in the app's spelling
--
-- The app recognises 'submitted', 'under_review', 'approved', 'enrolled'
-- and 'rejected'. The live table defaulted to 'Submitted' and the old
-- admin screen saved 'Approved' / 'Rejected' / 'Enrolled', so those
-- applications showed no Approve or Enroll button. Lower-case them and
-- turn spaces into underscores ('Under Review' -> 'under_review'); empty
-- or 'Pending' means not yet reviewed.
--
-- Only touches schema kerrfairtex. Idempotent: a second run changes nothing.

ALTER TABLE kerrfairtex.enrollment_applications
    ALTER COLUMN status SET DEFAULT 'submitted';

UPDATE kerrfairtex.enrollment_applications
SET status = CASE
        WHEN status IS NULL OR btrim(status) = '' OR lower(btrim(status)) = 'pending' THEN 'submitted'
        ELSE lower(regexp_replace(btrim(status), '\s+', '_', 'g'))
    END
WHERE status IS NULL
    OR status <> lower(regexp_replace(btrim(status), '\s+', '_', 'g'))
    OR btrim(status) = ''
    OR lower(btrim(status)) = 'pending';
