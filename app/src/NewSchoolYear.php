<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;
use Throwable;

/**
 * Starts the next school year and moves learners up a grade.
 *
 * Starting copies what the app needs from this year into the next (school,
 * staff accounts, terms with dates a year later, calendar, time slots,
 * attendance and enrollment codes, settings), then enrolls every learner
 * still enrolled this year in the next grade. Learners in the last grade
 * graduate and are not carried over. Staff then mark who repeats.
 *
 * Nothing changes for users until DEFAULT_SYEAR is set to the new year.
 */
final class NewSchoolYear
{
    public function __construct(
        private readonly Connection $conn,
        private readonly int $syear,
        private readonly int $schoolId
    ) {
    }

    public function next(): int
    {
        return $this->syear + 1;
    }

    public function isStarted(): bool
    {
        return $this->rows('SELECT 1 FROM schools WHERE id = $1 AND syear = $2', [$this->schoolId, $this->next()]) !== [];
    }

    /**
     * @return array{staff:int, terms:int, promoted:int, graduated:int}
     */
    public function start(): array
    {
        if ($this->isStarted()) {
            throw new RuntimeException('School year ' . $this->next() . '–' . ($this->next() + 1) . ' has already been started.');
        }

        if ($this->rows('SELECT 1 FROM schools WHERE id = $1 AND syear = $2', [$this->schoolId, $this->syear]) === []) {
            throw new RuntimeException('This school year (' . $this->syear . ') is not set up, so there is nothing to copy.');
        }

        $this->query('BEGIN', []);

        try {
            $summary = $this->copyYear() + $this->promote();
            $this->query('COMMIT', []);
        } catch (Throwable $exception) {
            $this->query('ROLLBACK', []);

            throw $exception instanceof RuntimeException ? $exception : new RuntimeException('Starting the new school year failed.', 0, $exception);
        }

        return $summary;
    }

    /**
     * Grades in order, with each one's next grade (null for the last).
     *
     * @return list<array{id:int, title:string, next_id:?int}>
     */
    public function grades(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'next_id' => $row['next_id'] === null ? null : (int) $row['next_id']],
            $this->rows($this->gradesSql() . ' ORDER BY g.sort_order NULLS LAST, g.id', [$this->schoolId])
        );
    }

    /**
     * Learners enrolled next year in a grade, with the grade they had this year.
     *
     * @return list<array{student_id:int, name:string, grade_id:int, previous:string, repeats:bool}>
     */
    public function learners(int $gradeId): array
    {
        return array_map(
            static fn (array $row): array => [
                'student_id' => (int) $row['student_id'],
                'name' => (string) $row['name'],
                'grade_id' => (int) $row['grade_id'],
                'previous' => (string) $row['previous'],
                'repeats' => $row['repeats'] === 't',
            ],
            $this->rows(
                "SELECT s.student_id, TRIM(s.last_name || ', ' || s.first_name) AS name, se.grade_id,
                    COALESCE(pg.title, '') AS previous, (prev.grade_id = se.grade_id) AS repeats
                FROM student_enrollment se
                JOIN students s ON s.student_id = se.student_id
                LEFT JOIN LATERAL (SELECT p.grade_id FROM student_enrollment p
                    WHERE p.student_id = se.student_id AND p.syear = $3 AND p.school_id = $1
                    ORDER BY p.start_date DESC NULLS LAST, p.id DESC LIMIT 1) prev ON true
                LEFT JOIN school_gradelevels pg ON pg.id = prev.grade_id
                WHERE se.school_id = $1 AND se.syear = $2 AND se.grade_id = $4 AND se.end_date IS NULL
                ORDER BY s.last_name, s.first_name, s.student_id",
                [$this->schoolId, $this->next(), $this->syear, $gradeId]
            )
        );
    }

    /**
     * Learners enrolled now, per grade: what starting the next year will move.
     *
     * @return array<int,int> grade id => learners
     */
    public function currentCounts(): array
    {
        $counts = [];

        foreach ($this->rows('SELECT grade_id, count(*) AS n FROM (' . $this->activeSql('$1', '$2') . ') a GROUP BY grade_id',
            [$this->schoolId, $this->syear]) as $row) {
            $counts[(int) $row['grade_id']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Learners counted per grade next year.
     *
     * @return array<int,int> grade id => learners
     */
    public function counts(): array
    {
        $counts = [];

        foreach ($this->rows('SELECT grade_id, count(*) AS n FROM student_enrollment
            WHERE school_id = $1 AND syear = $2 AND end_date IS NULL GROUP BY grade_id', [$this->schoolId, $this->next()]) as $row) {
            $counts[(int) $row['grade_id']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Learners who finished the last grade this year and are not enrolled next year.
     *
     * @return list<string> Names.
     */
    public function graduates(): array
    {
        return array_column($this->rows(
            "SELECT TRIM(s.last_name || ', ' || s.first_name) AS name
            FROM (" . $this->activeSql() . ") a
            JOIN students s ON s.student_id = a.student_id
            JOIN (" . $this->gradesSql() . ") g ON g.id = a.grade_id
            WHERE g.next_id IS NULL
            AND NOT EXISTS (SELECT 1 FROM student_enrollment n WHERE n.student_id = a.student_id AND n.syear = $2 AND n.school_id = $1)
            ORDER BY s.last_name, s.first_name",
            [$this->schoolId, $this->next(), $this->syear]
        ), 'name');
    }

    /**
     * Puts a learner in another grade next year (a repeater, or a correction).
     */
    public function setGrade(int $studentId, int $gradeId): void
    {
        if ($this->rows('SELECT 1 FROM school_gradelevels WHERE id = $1 AND school_id = $2', [$gradeId, $this->schoolId]) === []) {
            throw new RuntimeException('Choose one of the school\'s grades.');
        }

        $updated = $this->rows(
            'UPDATE student_enrollment SET grade_id = $1, updated_at = NOW()
            WHERE student_id = $2 AND school_id = $3 AND syear = $4 AND end_date IS NULL RETURNING id',
            [$gradeId, $studentId, $this->schoolId, $this->next()]
        );

        if ($updated === []) {
            throw new RuntimeException('That learner is not enrolled next school year.');
        }

        // A section placement belonged to the old grade.
        $this->query(
            'DELETE FROM schedule WHERE student_id = $1 AND school_id = $2 AND syear = $3',
            [$studentId, $this->schoolId, $this->next()]
        );
    }

    /**
     * @return array{staff:int, terms:int}
     */
    private function copyYear(): array
    {
        [$from, $to, $school] = [$this->syear, $this->next(), $this->schoolId];

        $this->copyColumns('schools', 'syear', 'id = $1 AND syear = $2', [$school, $from], ['created_at', 'updated_at']);

        // Staff sign in per school year: same accounts and passwords, new ids.
        $staff = $this->copyColumns('staff', 'syear', 'syear = $2 AND (current_school_id = $1 OR current_school_id IS NULL OR schools IS NULL OR schools = \'\' OR schools LIKE \'%,\' || $1 || \',%\')',
            [$school, $from], ['staff_id', 'rollover_id', 'created_at', 'updated_at'], 'staff_id');

        // Terms a year later, parents first so sub-terms can point at their copies.
        $terms = 0;

        foreach (['FY', 'SEM', 'QTR', 'PRO'] as $kind) {
            $terms += count($this->rows(
                "INSERT INTO school_marking_periods (syear, mp, school_id, parent_id, title, short_name, sort_order,
                    start_date, end_date, post_start_date, post_end_date, does_grades, does_comments, rollover_id)
                SELECT $3, m.mp, m.school_id,
                    (SELECT p.marking_period_id FROM school_marking_periods p WHERE p.rollover_id = m.parent_id AND p.syear = $3),
                    m.title, m.short_name, m.sort_order,
                    m.start_date + interval '1 year', m.end_date + interval '1 year',
                    m.post_start_date + interval '1 year', m.post_end_date + interval '1 year',
                    m.does_grades, m.does_comments, m.marking_period_id
                FROM school_marking_periods m
                WHERE m.school_id = $1 AND m.syear = $2 AND m.mp = $4
                RETURNING marking_period_id",
                [$school, $from, $to, $kind]
            ));
        }

        $this->rows("INSERT INTO attendance_calendars (school_id, title, syear, default_calendar, rollover_id)
            SELECT school_id, title, $3, default_calendar, calendar_id FROM attendance_calendars
            WHERE school_id = $1 AND syear = $2 RETURNING calendar_id", [$school, $from, $to]);

        $this->rows("INSERT INTO school_periods (syear, school_id, sort_order, title, short_name, length, start_time, end_time, block, attendance, rollover_id)
            SELECT $3, school_id, sort_order, title, short_name, length, start_time, end_time, block, attendance, period_id
            FROM school_periods WHERE school_id = $1 AND syear = $2 RETURNING period_id", [$school, $from, $to]);

        $this->rows("INSERT INTO attendance_code_categories (syear, school_id, title, sort_order, rollover_id)
            SELECT $3, school_id, title, sort_order, id FROM attendance_code_categories
            WHERE school_id = $1 AND syear = $2 RETURNING id", [$school, $from, $to]);

        // table_name is the code's category (0 = the main attendance codes).
        $this->rows("INSERT INTO attendance_codes (syear, school_id, title, short_name, type, state_code, default_code, table_name, sort_order)
            SELECT $3, c.school_id, c.title, c.short_name, c.type, c.state_code, c.default_code,
                COALESCE((SELECT n.id FROM attendance_code_categories n WHERE n.rollover_id = c.table_name AND n.syear = $3 AND n.school_id = $1), c.table_name),
                c.sort_order
            FROM attendance_codes c WHERE c.school_id = $1 AND c.syear = $2 RETURNING id", [$school, $from, $to]);

        // Enrollment codes are shared by every school: copy them once.
        $this->rows("INSERT INTO student_enrollment_codes (syear, title, short_name, type, default_code, sort_order)
            SELECT $2, title, short_name, type, default_code, sort_order FROM student_enrollment_codes c
            WHERE syear = $1 AND NOT EXISTS (SELECT 1 FROM student_enrollment_codes x WHERE x.syear = $2)
            RETURNING id", [$from, $to]);

        $this->rows("INSERT INTO program_config (syear, school_id, program, title, value)
            SELECT $3, school_id, program, title, value FROM program_config
            WHERE school_id = $1 AND syear = $2 RETURNING title", [$school, $from, $to]);

        return ['staff' => $staff, 'terms' => $terms];
    }

    /**
     * Enrolls next year, in the next grade, every learner still enrolled this year.
     *
     * @return array{promoted:int, graduated:int}
     */
    private function promote(): array
    {
        $params = [$this->schoolId, $this->next(), $this->syear];
        $graduated = count($this->graduates());

        $promoted = count($this->rows(
            "INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, enrollment_code, calendar_id)
            SELECT $2, $1, a.student_id, g.next_id,
                (SELECT min(start_date) FROM school_marking_periods WHERE school_id = $1 AND syear = $2 AND mp = 'FY'),
                (SELECT id FROM student_enrollment_codes WHERE syear = $2 AND type = 'Add'
                    ORDER BY (title ILIKE '%roll%' OR short_name ILIKE '%roll%') DESC, (default_code = 'Y') DESC NULLS LAST, sort_order, id LIMIT 1),
                (SELECT calendar_id FROM attendance_calendars WHERE school_id = $1 AND syear = $2
                    ORDER BY (default_calendar = 'Y') DESC NULLS LAST, calendar_id LIMIT 1)
            FROM (" . $this->activeSql() . ") a
            JOIN (" . $this->gradesSql() . ") g ON g.id = a.grade_id
            WHERE g.next_id IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM student_enrollment n WHERE n.student_id = a.student_id AND n.syear = $2 AND n.school_id = $1)
            RETURNING id",
            $params
        ));

        return ['promoted' => $promoted, 'graduated' => $graduated];
    }

    /**
     * Each learner's current enrollment this year, not dropped. The
     * arguments name the query parameters holding the school and this year.
     */
    private function activeSql(string $school = '$1', string $year = '$3'): string
    {
        return 'SELECT DISTINCT ON (student_id) student_id, grade_id FROM student_enrollment
            WHERE school_id = ' . $school . ' AND syear = ' . $year . ' AND end_date IS NULL AND grade_id IS NOT NULL
            ORDER BY student_id, start_date DESC NULLS LAST, id DESC';
    }

    /**
     * Grades of school $1 with next_id: next_grade_id, or else the grade that
     * follows in sort order; null for the last grade.
     */
    private function gradesSql(): string
    {
        return 'SELECT g.id, g.title, g.sort_order, COALESCE(g.next_grade_id,
                (SELECT n.id FROM school_gradelevels n WHERE n.school_id = g.school_id AND n.sort_order > g.sort_order
                ORDER BY n.sort_order, n.id LIMIT 1)) AS next_id
            FROM school_gradelevels g WHERE g.school_id = $1';
    }

    /**
     * Copies rows into the next year with every column except those skipped;
     * returns how many. $where uses $1 = school, $2 = this year.
     *
     * @param list<mixed> $params
     * @param list<string> $skip
     */
    private function copyColumns(string $table, string $yearColumn, string $where, array $params, array $skip, ?string $rolloverFrom = null): int
    {
        $columns = array_column($this->rows(
            'SELECT column_name FROM information_schema.columns
            WHERE table_schema = current_schema() AND table_name = $1 ORDER BY ordinal_position',
            [$table]
        ), 'column_name');
        $copied = array_values(array_diff($columns, array_merge($skip, [$yearColumn])));
        $quoted = array_map(fn (string $c): string => pg_escape_identifier($this->conn, $c), $copied);

        $insert = array_merge([pg_escape_identifier($this->conn, $yearColumn)], $quoted);
        $select = array_merge([(string) $this->next()], $quoted);

        if ($rolloverFrom !== null && in_array('rollover_id', $columns, true)) {
            $insert[] = 'rollover_id';
            $select[] = pg_escape_identifier($this->conn, $rolloverFrom);
        }

        return count($this->rows(
            'INSERT INTO ' . pg_escape_identifier($this->conn, $table) . ' (' . implode(', ', $insert) . ')
            SELECT ' . implode(', ', $select) . ' FROM ' . pg_escape_identifier($this->conn, $table) . ' WHERE ' . $where . ' RETURNING 1',
            $params
        ));
    }

    /**
     * @param list<mixed> $params
     */
    private function query(string $sql, array $params): void
    {
        if (pg_query_params($this->conn, $sql, $params) === false) {
            throw new RuntimeException('Database query failed: ' . pg_last_error($this->conn));
        }
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $result = pg_query_params($this->conn, $sql, $params);

        if ($result === false) {
            throw new RuntimeException('Database query failed: ' . pg_last_error($this->conn));
        }

        return pg_fetch_all($result) ?: [];
    }
}
