-- Migration 014: drop the Student_Billing entry from config MODULES
--
-- The Student Billing module code was deleted, but MODULES (a PHP
-- serialized array) still lists it, so School > Configuration > Modules
-- would show "Student Billing" with a "Menu.php file missing" warning.
--
-- Same method as 013: removes 's:15:"Student_Billing";b:0;' (or b:1)
-- and lowers the array count by one, keeping the serialized value
-- valid. Student billing tables and data are kept.
--
-- Safe to re-run on every start: once the entry is gone, no row matches.

UPDATE kerrfairtex.config
SET config_value =
        'a:' || (substring(config_value FROM '^a:([0-9]+):')::int - 1)::text
        || regexp_replace(
            regexp_replace(config_value, '^a:[0-9]+', ''),
            's:15:"Student_Billing";b:[01];',
            ''
        ),
    updated_at = CURRENT_TIMESTAMP
WHERE title = 'MODULES'
  AND config_value ~ '^a:[0-9]+:\{'
  AND config_value ~ 's:15:"Student_Billing";b:[01];';
