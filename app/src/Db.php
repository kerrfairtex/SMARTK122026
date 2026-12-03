<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;
use RuntimeException;

/**
 * Database connection, read from the same environment variables as the
 * rest of the site (see docker-entrypoint.sh and render.yaml).
 */
final class Db
{
    public const SCHOOL_SCHEMA = 'kerrfairtex';

    /**
     * @param array<string,string|false> $env Environment values, e.g. from getenv().
     */
    public static function connectFromEnv(array $env): PDO
    {
        $pick = static function (string ...$names) use ($env): string {
            foreach ($names as $name) {
                if (!empty($env[$name])) {
                    return (string) $env[$name];
                }
            }
            return '';
        };

        $host = $pick('DB_SERVER', 'DATABASE_SERVER');

        if ($host === '') {
            throw new RuntimeException('DB_SERVER is not set.');
        }

        return self::connect(
            $host,
            $pick('DB_PORT', 'DATABASE_PORT') ?: '5432',
            $pick('DB_NAME', 'DATABASE_NAME') ?: 'postgres',
            $pick('DB_USER', 'DATABASE_USER') ?: 'postgres',
            $pick('DB_PASSWORD', 'DATABASE_PASSWORD'),
            $pick('SUPABASE_SSL_MODE') ?: 'require',
            self::SCHOOL_SCHEMA
        );
    }

    public const DEFAULT_TIMEZONE = 'Asia/Manila';

    /**
     * A pgsql (pg_*) connection with the same settings as connectFromEnv(),
     * for SmartCampus's existing ProgramFunctions helpers (enrollment,
     * school setup, SMS), which use pg_query_params.
     *
     * @param array<string,string|false> $env
     * @return \PgSql\Connection
     */
    public static function pgConnectFromEnv(array $env, string $schema = self::SCHOOL_SCHEMA): \PgSql\Connection
    {
        $pick = static function (string ...$names) use ($env): string {
            foreach ($names as $name) {
                if (!empty($env[$name])) {
                    return (string) $env[$name];
                }
            }
            return '';
        };
        $host = $pick('DB_SERVER', 'DATABASE_SERVER');

        if ($host === '') {
            throw new RuntimeException('DB_SERVER is not set.');
        }

        return self::pgConnect(
            $host,
            $pick('DB_PORT', 'DATABASE_PORT') ?: '5432',
            $pick('DB_NAME', 'DATABASE_NAME') ?: 'postgres',
            $pick('DB_USER', 'DATABASE_USER') ?: 'postgres',
            $pick('DB_PASSWORD', 'DATABASE_PASSWORD'),
            $pick('SUPABASE_SSL_MODE') ?: 'require',
            $schema
        );
    }

    public static function pgConnect(
        string $host,
        string $port,
        string $name,
        string $user,
        string $password,
        string $sslmode,
        string $schema
    ): \PgSql\Connection {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $schema)) {
            throw new RuntimeException('Invalid schema name.');
        }

        // libpq values in single quotes, with backslashes and quotes escaped.
        $quote = static fn (string $value): string => "'" . addcslashes($value, "'\\") . "'";
        $options = '-c search_path=' . $schema . ',public -c TimeZone=' . self::timezone(date_default_timezone_get());
        $connection = pg_connect(implode(' ', [
            'host=' . $quote($host),
            'port=' . $quote($port),
            'dbname=' . $quote($name),
            'user=' . $quote($user),
            'password=' . $quote($password),
            'sslmode=' . $quote($sslmode),
            'options=' . $quote($options),
        ]), PGSQL_CONNECT_FORCE_NEW);

        if ($connection === false) {
            throw new RuntimeException('Could not connect to the database.');
        }

        return $connection;
    }

    /**
     * A valid time zone identifier: the given one, or the school's default.
     */
    public static function timezone(string $name): string
    {
        return in_array($name, \DateTimeZone::listIdentifiers(), true) ? $name : self::DEFAULT_TIMEZONE;
    }

    public static function connect(
        string $host,
        string $port,
        string $name,
        string $user,
        string $password,
        string $sslmode,
        string $schema
    ): PDO {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $schema)) {
            throw new RuntimeException('Invalid schema name.');
        }

        // The school tables live in their own schema on a shared database.
        // The session time zone matches PHP's, so CURRENT_DATE is the school's today.
        $dsn = sprintf(
            "pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;options='-c search_path=%s,public -c TimeZone=%s'",
            $host,
            $port,
            $name,
            $sslmode,
            $schema,
            self::timezone(date_default_timezone_get())
        );

        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Supabase's transaction pooler (port 6543) does not keep
            // server-side prepared statements between transactions, so PDO
            // binds the parameters itself. Values are still never put into
            // SQL by hand.
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);
    }
}
