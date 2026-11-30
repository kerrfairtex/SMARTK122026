-- Migration 011: hide Food Service and Student Billing from the sidebar
--
-- The sidebar lists the modules switched on in config MODULES (a PHP
-- serialized array). This switches the two modules off exactly as
-- School > Configuration > Modules > Deactivate does (value true -> false).
-- Module code, tables and data are kept.
--
-- migrate.php re-runs every file on every start, so this runs ONCE: it
-- records a marker row, and an admin can switch either module back on
-- in School > Configuration > Modules without it being undone on deploy.
-- Replacing b:1 with b:0 keeps the serialized string length valid.

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM kerrfairtex.config
        WHERE school_id = 0 AND title = 'MIGRATION_011_APPLIED'
    ) THEN
        RETURN;
    END IF;

    UPDATE kerrfairtex.config
    SET config_value = replace(
            replace(
                config_value,
                's:15:"Student_Billing";b:1;',
                's:15:"Student_Billing";b:0;'
            ),
            's:12:"Food_Service";b:1;',
            's:12:"Food_Service";b:0;'
        ),
        updated_at = CURRENT_TIMESTAMP
    WHERE title = 'MODULES';

    INSERT INTO kerrfairtex.config (school_id, title, config_value)
    VALUES (0, 'MIGRATION_011_APPLIED', '1');
END $$;
