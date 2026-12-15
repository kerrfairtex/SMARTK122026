<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PgSql\Connection;
use RuntimeException;

/**
 * Application reference numbers: SYSY-NNNN-DDMMYY-AA, for example
 * 2627-0012-150310-14 = school year 2026-2027, the 12th application of that
 * school year, born 15 March 2010, aged 14 on the day of applying.
 *
 * The school chose this format. The last 4 digits of the guardian's mobile
 * number are still asked before any status is shown (SmartCampusStatusCheck),
 * because the number itself can be worked out from public facts.
 *
 * Older applications keep their BATU-YYYY-NNNNNN numbers, and both are accepted.
 */
final class ReferenceNumber
{
    private const NEW_FORMAT = '/^\d{4}-\d{4,}-\d{6}-\d{2,3}$/';
    private const OLD_FORMAT = '/^BATU-\d{4}-\d{6}$/';

    /** "2026-2027" => "2627". */
    public static function yearPart(string $schoolYear): string
    {
        if (!preg_match('/^\d{2}(\d{2})-\d{2}(\d{2})$/', $schoolYear, $m)) {
            throw new RuntimeException('The school year must look like 2026-2027.');
        }

        return $m[1] . $m[2];
    }

    public static function make(string $schoolYear, int $count, string $birthDate, DateTimeImmutable $today): string
    {
        $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
        if ($birth === false || $birth->format('Y-m-d') !== $birthDate) {
            throw new RuntimeException('The date of birth must look like 2010-03-15.');
        }

        return sprintf(
            '%s-%04d-%s-%02d',
            self::yearPart($schoolYear),
            $count,
            $birth->format('dmy'),
            $birth->diff($today)->y
        );
    }

    /**
     * The next unused number for this school year: one more than the highest
     * count already given (rows are kept, so this never reuses a count).
     */
    public static function next(Connection $conn, string $schoolYear, string $birthDate, DateTimeImmutable $today): string
    {
        $year = self::yearPart($schoolYear);
        $result = pg_query_params(
            $conn,
            "SELECT COALESCE(MAX(split_part(ref, '-', 2)::int), 0) AS last
               FROM enrollment_applications
              WHERE ref ~ $1",
            ['^' . $year . '-[0-9]{4,}-[0-9]{6}-[0-9]{2,3}$']
        );
        if ($result === false) {
            throw new RuntimeException('Could not make a reference number. Please try again.');
        }
        $count = (int) pg_fetch_result($result, 0, 'last');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $ref = self::make($schoolYear, ++$count, $birthDate, $today);
            $taken = pg_query_params($conn, 'SELECT 1 FROM enrollment_applications WHERE ref = $1', [$ref]);
            if ($taken !== false && pg_num_rows($taken) === 0) {
                return $ref;
            }
        }

        throw new RuntimeException('Could not make a reference number. Please try again.');
    }

    /** What a family typed, tidied: capitals, no spaces; 16 digits get their dashes back. */
    public static function normalize(string $typed): string
    {
        $ref = strtoupper((string) preg_replace('/\s+/', '', $typed));
        if (preg_match('/^(\d{4})(\d{4})(\d{6})(\d{2})$/', $ref, $m)) {
            $ref = "{$m[1]}-{$m[2]}-{$m[3]}-{$m[4]}";
        }

        return $ref;
    }

    public static function isValid(string $ref): bool
    {
        return preg_match(self::NEW_FORMAT, $ref) === 1 || preg_match(self::OLD_FORMAT, $ref) === 1;
    }
}
