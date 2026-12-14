<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

/**
 * Need-to-know access to an application's sensitive answers (religion, IP,
 * 4Ps, disability, PSA no.: BeefFields::SENSITIVE). Administrators may open
 * them; a teacher only for a learner in a section they advise this school
 * year, since advisers copy them into LIS. Every opening is recorded.
 */
final class SensitiveDetails
{
    /** Subject title of the advisory class that makes a section. */
    private const ADVISORY = 'Advisory';

    public function __construct(
        private readonly Connection $conn,
        private readonly int $syear,
        private readonly string $today
    ) {
    }

    /**
     * May this person open them? $teacherId is null for an administrator.
     *
     * @param array<string,mixed> $application
     */
    public function allowed(array $application, ?int $teacherId): bool
    {
        if ($teacherId === null) {
            return true;
        }

        $studentId = (int) ($application['student_id'] ?? 0);

        if ($studentId === 0) {
            return false;
        }

        $result = @pg_query_params(
            $this->conn,
            'SELECT 1 FROM schedule s
            JOIN course_periods cp ON cp.course_period_id = s.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            WHERE s.student_id = $1 AND cp.teacher_id = $2 AND s.syear = $3 AND cs.title = $4
            AND (s.end_date IS NULL OR s.end_date >= $5)
            LIMIT 1',
            [$studentId, $teacherId, $this->syear, self::ADVISORY, $this->today]
        );

        if ($result === false) {
            throw new RuntimeException('Could not check the section adviser.');
        }

        return pg_num_rows($result) > 0;
    }

    public function record(int $applicationId, int $staffId): void
    {
        if (@pg_query_params($this->conn, 'INSERT INTO enrollment_sensitive_views (application_id, staff_id) VALUES ($1, $2)', [$applicationId, $staffId]) === false) {
            throw new RuntimeException('Could not record who opened the sensitive details.');
        }
    }

    /**
     * The latest openings, newest first.
     *
     * @return list<array{name:string, at:string}>
     */
    public function views(int $applicationId, int $limit = 10): array
    {
        $result = @pg_query_params(
            $this->conn,
            "SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', st.first_name, st.last_name)), ''), 'Staff #' || v.staff_id) AS name, v.viewed_at
            FROM enrollment_sensitive_views v
            LEFT JOIN staff st ON st.staff_id = v.staff_id
            WHERE v.application_id = $1
            ORDER BY v.viewed_at DESC, v.id DESC
            LIMIT $2",
            [$applicationId, $limit]
        );

        if ($result === false) {
            return [];
        }

        return array_map(
            static fn (array $row): array => ['name' => (string) $row['name'], 'at' => (string) $row['viewed_at']],
            pg_fetch_all($result) ?: []
        );
    }
}
