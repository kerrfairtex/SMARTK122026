<?php
/**
 * Idempotent database migration runner.
 * Runs all SQL migrations in migrations/NNN_*.sql in order.
 * Safe to run on every container start.
 */

// Command line only (docker-entrypoint.sh). The file sits in the web root,
// so a page visit must never change the shared database.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = __DIR__ . '/config.inc.php';
if (!file_exists($config)) {
    fwrite(STDERR, "[MIGRATION] config.inc.php not found, skipping\n");
    exit(0);
}

require_once $config;
require_once __DIR__ . '/database.inc.php';

$conn = db_start(false);
if (!$conn) {
    fwrite(STDERR, "[MIGRATION] Database not available, skipping\n");
    exit(0);
}

// The Supabase database is shared with other projects. Migrations use
// search_path = kerrfairtex,public, so if the school schema were missing,
// CREATE TABLE would silently land in the shared public schema. Refuse to run.
$schema_check = pg_query(
    $conn,
    "SELECT 1 FROM information_schema.schemata WHERE schema_name = 'kerrfairtex'"
);
if ($schema_check === false || pg_num_rows($schema_check) === 0) {
    fwrite(STDERR, "[MIGRATION] ERROR: schema kerrfairtex not found; refusing to migrate\n");
    exit(1);
}

$migration_dir = __DIR__ . '/migrations';
$migrations = glob($migration_dir . '/[0-9][0-9][0-9]_*.sql');
sort($migrations);

foreach ($migrations as $migration_file) {
    $name = basename($migration_file);
    echo "[MIGRATION] Applying: $name\n";

    $sql = file_get_contents($migration_file);
    if (!$sql) {
        fwrite(STDERR, "[MIGRATION] ERROR: Could not read $name\n");
        continue;
    }

    $result = pg_query($conn, $sql);
    if ($result === false) {
        fwrite(STDERR, "[MIGRATION] ERROR in $name: " . pg_last_error($conn) . "\n");
    } else {
        echo "[MIGRATION] Applied: $name\n";
    }
}

echo "[MIGRATION] All migrations applied.\n";
