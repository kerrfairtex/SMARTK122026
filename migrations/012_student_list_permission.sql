-- Migration 012: let admins and teachers open SmartCampus > Student List
--
-- RosarioSIS only shows and opens a program when the user's profile has a
-- profile_exceptions row with can_use = 'Y' (AllowUse()). The list is
-- read-only, so can_edit stays NULL. Teachers only see their own students
-- (enforced in SmartCampusListStudents()).
--
-- Runs ONCE (marker row): unticking the page in Users > User Profiles
-- deletes its row, and a re-run on the next deploy must not re-grant it.

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM kerrfairtex.config
        WHERE school_id = 0 AND title = 'MIGRATION_012_APPLIED'
    ) THEN
        RETURN;
    END IF;

    INSERT INTO kerrfairtex.profile_exceptions (profile_id, modname, can_use, can_edit)
    SELECT up.id, 'SmartCampus/StudentList.php', 'Y', NULL
    FROM kerrfairtex.user_profiles up
    WHERE up.profile IN ('admin', 'teacher')
      AND NOT EXISTS (
          SELECT 1 FROM kerrfairtex.profile_exceptions pe
          WHERE pe.profile_id = up.id
            AND pe.modname = 'SmartCampus/StudentList.php'
      );

    INSERT INTO kerrfairtex.config (school_id, title, config_value)
    VALUES (0, 'MIGRATION_012_APPLIED', '1');
END $$;
