-- Migration 010: consistent school and system name
--
-- Official name: "Batu-Batu National High School" (BBNHS).
-- NAME replaces "RosarioSIS" in help text, notes and the student ID label.
--
-- Idempotent and safe on every container start (migrate.php): only rows
-- still holding an old default are changed, so a name an admin sets later
-- in School > Configuration is never overwritten.

UPDATE kerrfairtex.config
SET config_value = 'BBNHS SIS', updated_at = CURRENT_TIMESTAMP
WHERE title = 'NAME'
  AND config_value IN ('BBNIHS', 'RosarioSIS');

UPDATE kerrfairtex.config
SET config_value = 'Batu-Batu National High School', updated_at = CURRENT_TIMESTAMP
WHERE title = 'TITLE'
  AND config_value IN ('BATU-BATU National High School', 'Rosario Student Information System');
