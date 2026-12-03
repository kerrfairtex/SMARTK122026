<?php
/**
 * SmartCampus K12 app: class loader.
 *
 * The new app lives in app/ and runs alongside RosarioSIS until every role
 * has moved over. It does not load any RosarioSIS file.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'SmartCampus\\App\\';

    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

// The school's own day decides "today" (attendance dates, expiry), not the
// server's UTC clock. APP_TIMEZONE can override it.
date_default_timezone_set(\SmartCampus\App\Db::timezone(getenv('APP_TIMEZONE') ?: ''));
