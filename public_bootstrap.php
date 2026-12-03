<?php
/**
 * Start-up for the public endpoints (enrollment, status, news, contact, …)
 * now that RosarioSIS's Warehouse.php is gone: database settings
 * (config.inc.php, written by docker-entrypoint.sh from env vars), the
 * PostgreSQL helpers (db_start), and the school's time zone.
 *
 * Include it at file scope: config.inc.php defines globals db_start() reads.
 */

declare(strict_types=1);

if (!is_file(__DIR__ . '/config.inc.php')) {
    http_response_code(503);
    exit('Service is not configured.');
}

require_once __DIR__ . '/config.inc.php';
require_once __DIR__ . '/database.inc.php';

// Same "today" as the SmartCampus app: Asia/Manila unless APP_TIMEZONE says otherwise.
$smartcampus_timezone = getenv('APP_TIMEZONE') ?: 'Asia/Manila';
date_default_timezone_set(
    in_array($smartcampus_timezone, DateTimeZone::listIdentifiers(), true) ? $smartcampus_timezone : 'Asia/Manila'
);
unset($smartcampus_timezone);
