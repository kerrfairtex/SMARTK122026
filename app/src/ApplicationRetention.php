<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

/**
 * Keeps an application's personal details for one year when it did not lead
 * to enrollment (rejected, never decided, or approved but never enrolled).
 * After that an administrator clears them: the row stays with its reference,
 * grade, sex, school year, type and status so counts still add up. Enrolled
 * applications are part of the learner's school record and are kept.
 */
final class ApplicationRetention
{
    /** How long, as a PHP relative date. Matches the privacy notice. */
    public const KEEP_FOR = '1 year';

    /** Personal columns cleared. Sex, grade and school year stay for counts. */
    private const PERSONAL = [
        'learner_name', 'first_name', 'middle_name', 'last_name', 'name_suffix', 'birth_date', 'birthplace', 'address',
        'parent_name', 'parent_relationship', 'parent_contact', 'parent_address', 'parent_email',
        'prev_school', 'prev_school_address', 'learner_ref_no', 'notes', 'decision_note',
        'psa_cert_no', 'religion', 'mother_tongue', 'is_ip', 'ip_group', 'is_4ps', 'household_4ps_id',
        'permanent_address', 'father_name', 'father_contact', 'mother_name', 'mother_contact',
        'guardian_name', 'guardian_contact', 'has_disability', 'disability_detail',
    ];

    public function __construct(private readonly Connection $conn)
    {
    }

    /** Applications made before this day are due (Y-m-d). */
    public static function cutoff(string $today): string
    {
        return date('Y-m-d', (int) strtotime($today . ' -' . self::KEEP_FOR));
    }

    public function due(string $today): int
    {
        $result = @pg_query_params($this->conn, 'SELECT count(*) FROM enrollment_applications WHERE ' . self::WHERE, [self::cutoff($today)]);

        if ($result === false) {
            throw new RuntimeException('Could not count old applications.');
        }

        return (int) pg_fetch_result($result, 0, 0);
    }

    /** Clears the due applications; returns how many. */
    public function clear(string $today): int
    {
        $set = implode(', ', array_map(static fn (string $column): string => $column . ' = NULL', self::PERSONAL));
        $result = @pg_query_params(
            $this->conn,
            'UPDATE enrollment_applications SET ' . $set . ', purged_at = NOW() WHERE ' . self::WHERE,
            [self::cutoff($today)]
        );

        if ($result === false) {
            throw new RuntimeException('Could not clear old applications. Nothing was changed.');
        }

        return pg_affected_rows($result);
    }

    /** Not enrolled, not already cleared, made before the cutoff ($1). */
    private const WHERE = 'student_id IS NULL AND purged_at IS NULL AND created_at < $1::date';
}
