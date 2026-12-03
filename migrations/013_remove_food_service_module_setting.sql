-- Migration 013: drop the Food_Service entry from config MODULES
--
-- The Food Service module code was deleted (PR #21), but MODULES (a PHP
-- serialized array) still lists it, so School > Configuration > Modules
-- shows "Food Service" with a "Menu.php file missing" warning.
--
-- This removes the 's:12:"Food_Service";b:0;' (or b:1) entry and lowers
-- the array count by one, e.g. a:14:{...} -> a:13:{...}, keeping the
-- serialized value valid. Food service tables and data are kept.
--
-- Safe to re-run on every start: once the entry is gone, no row matches.

UPDATE kerrfairtex.config
SET config_value =
        'a:' || (substring(config_value FROM '^a:([0-9]+):')::int - 1)::text
        || regexp_replace(
            regexp_replace(config_value, '^a:[0-9]+', ''),
            's:12:"Food_Service";b:[01];',
            ''
        ),
    updated_at = CURRENT_TIMESTAMP
WHERE title = 'MODULES'
  AND config_value ~ '^a:[0-9]+:\{'
  AND config_value ~ 's:12:"Food_Service";b:[01];';
