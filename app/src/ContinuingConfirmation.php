<?php

declare(strict_types=1);

namespace SmartCampus\App;

// SMARTCAMPUS_ADVISORY: the subject whose class is a section.
require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusSchoolSetup.fnc.php';

use PgSql\Connection;
use RuntimeException;

/**
 * DepEd's confirmation slip for continuing learners: before the next school
 * year, a learner enrolled now says whether they will continue here. The
 * slip shows while the enrollment dates set for next year are upcoming or
 * open; learners in the last grade and those already enrolled for next year
 * don't get one.
 */
final class ContinuingConfirmation
{
    public function __construct(
        private readonly Connection $conn,
        private readonly int $syear,
        private readonly string $today
    ) {
    }

    /** "2027-2028" when this school year is 2026-2027. */
    public function nextSchoolYear(): string
    {
        return ($this->syear + 1) . '-' . ($this->syear + 2);
    }

    /**
     * The enrollment dates for next school year, while upcoming or open.
     *
     * @return array<string,mixed>|null
     */
    public function window(): ?array
    {
        $window = (new EnrollmentPeriods($this->conn))->current($this->today);

        return $window !== null && $window['school_year'] === $this->nextSchoolYear() && $window['state'] !== 'closed' ? $window : null;
    }

    /**
     * The learner's slip, or null when they don't get one.
     *
     * @return array{school_year:string, next_grade:string, closes:string, continuing:?bool, confirmed_at:?string}|null
     */
    public function slip(int $studentId): ?array
    {
        $window = $this->window();

        if ($window === null) {
            return null;
        }

        $row = $this->rows(
            "SELECT n.title AS next_grade, c.continuing, c.confirmed_at,
                EXISTS (SELECT 1 FROM student_enrollment later WHERE later.student_id = se.student_id AND later.syear = $2 + 1) AS enrolled_ahead
            FROM student_enrollment se
            JOIN school_gradelevels g ON g.id = se.grade_id
            LEFT JOIN school_gradelevels n ON n.id = COALESCE(g.next_grade_id,
                (SELECT x.id FROM school_gradelevels x WHERE x.school_id = g.school_id AND x.sort_order > g.sort_order ORDER BY x.sort_order, x.id LIMIT 1))
            LEFT JOIN enrollment_confirmations c ON c.student_id = se.student_id AND c.school_year = $3
            WHERE se.student_id = $1 AND se.syear = $2 AND (se.end_date IS NULL OR se.end_date >= $4)
            ORDER BY se.start_date DESC NULLS LAST, se.id DESC
            LIMIT 1",
            [$studentId, $this->syear, $this->nextSchoolYear(), $this->today]
        )[0] ?? null;

        if ($row === null || $row['next_grade'] === null || $row['enrolled_ahead'] === 't') {
            return null;
        }

        return [
            'school_year' => $this->nextSchoolYear(),
            'next_grade' => (string) $row['next_grade'],
            'closes' => (string) $window['closes'],
            'continuing' => $row['continuing'] === null ? null : $row['continuing'] === 't',
            'confirmed_at' => $row['confirmed_at'] !== null ? (string) $row['confirmed_at'] : null,
        ];
    }

    /** Records (or changes) the learner's answer. */
    public function answer(int $studentId, bool $continuing): void
    {
        if ($this->slip($studentId) === null) {
            throw new RuntimeException('Confirmation for next school year is not open for you.');
        }

        $this->rows(
            'INSERT INTO enrollment_confirmations (student_id, school_year, continuing) VALUES ($1, $2, $3)
            ON CONFLICT (student_id, school_year) DO UPDATE SET continuing = EXCLUDED.continuing, confirmed_at = NOW()
            RETURNING id',
            [$studentId, $this->nextSchoolYear(), $continuing ? 't' : 'f']
        );
    }

    /**
     * Answers so far per section (advisory class id) this school year.
     *
     * @return array<int,array{continuing:int, leaving:int}>
     */
    public function bySection(): array
    {
        $counts = [];

        foreach ($this->rows(
            "SELECT sch.course_period_id, count(*) FILTER (WHERE c.continuing) AS continuing, count(*) FILTER (WHERE NOT c.continuing) AS leaving
            FROM schedule sch
            JOIN course_periods cp ON cp.course_period_id = sch.course_period_id
            JOIN courses co ON co.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = co.subject_id
            JOIN enrollment_confirmations c ON c.student_id = sch.student_id AND c.school_year = $2
            WHERE cp.syear = $1 AND cs.title = $3 AND (sch.end_date IS NULL OR sch.end_date >= $4)
            GROUP BY sch.course_period_id",
            [$this->syear, $this->nextSchoolYear(), SMARTCAMPUS_ADVISORY, $this->today]
        ) as $row) {
            $counts[(int) $row['course_period_id']] = ['continuing' => (int) $row['continuing'], 'leaving' => (int) $row['leaving']];
        }

        return $counts;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $result = @pg_query_params($this->conn, $sql, $params);

        if ($result === false) {
            throw new RuntimeException('Could not read confirmations: ' . pg_last_error($this->conn));
        }

        return pg_fetch_all($result) ?: [];
    }
}
