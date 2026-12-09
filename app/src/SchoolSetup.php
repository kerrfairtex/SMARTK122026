<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollment.fnc.php';

/**
 * Sections & Schedules: wraps SmartCampus's existing school-setup helpers
 * (ProgramFunctions/SmartCampusSchoolSetup.fnc.php, also used by
 * school_setup.php), and lets the registrar change a class's teacher,
 * room and time.
 *
 * A section is the "Advisory" class of a grade level; every class of that
 * section in the grade has the section name as its short name.
 */
final class SchoolSetup
{
    public const DAY_LETTERS = 'MTWHF';
    public const MAX_SECTIONS = 10;

    /** @var array{school_id:int, syear:int} */
    private readonly array $context;

    public function __construct(private readonly Connection $conn)
    {
        $this->context = SmartCampusSchoolContext($conn);
    }

    /**
     * @return array{school_id:int, syear:int}
     */
    public function context(): array
    {
        return $this->context;
    }

    /**
     * @return array<int,string> grade id => title
     */
    public function gradeLevels(): array
    {
        $grades = [];

        foreach ($this->rows('SELECT id, title FROM school_gradelevels WHERE school_id = $1 ORDER BY sort_order, id', [$this->context['school_id']]) as $row) {
            $grades[(int) $row['id']] = (string) $row['title'];
        }

        return $grades;
    }

    /**
     * Teachers and admins of this school year (possible advisers and teachers).
     *
     * @return array<int,string> staff id => name
     */
    public function staff(): array
    {
        $staff = [];

        foreach ($this->rows(
            "SELECT staff_id, TRIM(first_name || ' ' || last_name) AS name, profile FROM staff
            WHERE syear = $1 AND profile IN ('teacher', 'admin')
            AND (schools IS NULL OR schools = '' OR schools LIKE '%,' || $2 || ',%')
            ORDER BY (profile = 'teacher') DESC, last_name, first_name",
            [$this->context['syear'], (string) $this->context['school_id']]
        ) as $row) {
            $staff[(int) $row['staff_id']] = $row['name'] . ($row['profile'] === 'admin' ? ' (admin)' : '');
        }

        return $staff;
    }

    /**
     * Per grade level: its sections, learners enrolled, and learners without a section.
     *
     * @return list<array{id:int, title:string, sections:array<int,array<string,mixed>>, enrolled:int, unplaced:int}>
     */
    public function overview(): array
    {
        $counts = [];

        foreach ($this->rows(
            "SELECT se.grade_id, count(DISTINCT se.student_id) AS enrolled,
                count(DISTINCT se.student_id) FILTER (WHERE NOT EXISTS (
                    SELECT 1 FROM schedule s
                    JOIN course_periods cp ON cp.course_period_id = s.course_period_id
                    JOIN courses c ON c.course_id = cp.course_id
                    JOIN course_subjects cs ON cs.subject_id = c.subject_id
                    WHERE s.student_id = se.student_id AND cs.title = $3 AND cp.syear = se.syear
                    AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE))) AS unplaced
            FROM student_enrollment se
            WHERE se.syear = $1 AND se.school_id = $2
            AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)
            GROUP BY se.grade_id",
            [$this->context['syear'], $this->context['school_id'], SMARTCAMPUS_ADVISORY]
        ) as $row) {
            $counts[(int) $row['grade_id']] = [(int) $row['enrolled'], (int) $row['unplaced']];
        }

        $overview = [];

        foreach ($this->gradeLevels() as $id => $title) {
            $overview[] = [
                'id' => $id,
                'title' => $title,
                'sections' => SmartCampusGradeSections($this->conn, $this->context, $id),
                'enrolled' => $counts[$id][0] ?? 0,
                'unplaced' => $counts[$id][1] ?? 0,
            ];
        }

        return $overview;
    }

    /**
     * "Sampaguita, Rosal" -> ['Sampaguita', 'Rosal'] (same rules as school_setup.php).
     *
     * @return list<string>
     */
    public static function parseSections(string $raw): array
    {
        $names = [];

        foreach (explode(',', $raw) as $name) {
            $name = trim((string) preg_replace('/\s+/', ' ', $name));

            if ($name === '') {
                continue;
            }

            if (!preg_match("/^[\\p{L}\\p{N} .'-]{1,25}$/u", $name)) {
                throw new RuntimeException('Section names may use letters, numbers, spaces, hyphens and apostrophes (up to 25 characters): "' . $name . '".');
            }

            // A repeated name (any capitals) keeps its first spelling.
            $names[mb_strtolower($name)] ??= $name;
        }

        if (count($names) > self::MAX_SECTIONS) {
            throw new RuntimeException('Up to ' . self::MAX_SECTIONS . ' sections per grade at a time.');
        }

        return array_values($names);
    }

    /**
     * Create sections (and Junior High learning-area classes) and place
     * learners without a section. Re-running only adds what is missing.
     *
     * @param array<int,array{sections:list<string>, adviser:int}> $plan grade id => sections and adviser
     * @return array<string,int> What was created / assigned.
     */
    public function run(array $plan, bool $learningAreas, bool $placeEveryone): array
    {
        $grades = $this->gradeLevels();
        $staff = $this->staff();

        foreach ($plan as $gradeId => $config) {
            if (!isset($grades[$gradeId])) {
                throw new RuntimeException('Unknown grade level.');
            }

            if (!isset($staff[$config['adviser']])) {
                throw new RuntimeException('Choose an adviser for ' . $grades[$gradeId] . '.');
            }
        }

        if ($placeEveryone) {
            foreach ($grades as $gradeId => $title) {
                if (!isset($plan[$gradeId]) && SmartCampusGradeSections($this->conn, $this->context, $gradeId) !== []) {
                    $plan[$gradeId] = ['sections' => [], 'adviser' => 0];
                }
            }
        }

        if ($plan === []) {
            throw new RuntimeException('Type at least one section name for a grade level.');
        }

        return SmartCampusRunSchoolSetup($this->conn, $this->context, $plan, $learningAreas);
    }

    /**
     * The classes of one section: advisory first, then learning areas.
     *
     * @return list<array<string,mixed>>
     */
    public function sectionClasses(int $advisoryId): array
    {
        $advisory = $this->rows(
            'SELECT cp.short_name, c.grade_level FROM course_periods cp JOIN courses c ON c.course_id = cp.course_id
            WHERE cp.course_period_id = $1 AND cp.syear = $2 AND cp.school_id = $3',
            [$advisoryId, $this->context['syear'], $this->context['school_id']]
        )[0] ?? null;

        if ($advisory === null) {
            return [];
        }

        $classes = $this->rows(
            "SELECT cp.course_period_id, cp.short_name AS section, c.title AS subject, cs.title = $4 AS is_advisory, cp.teacher_id,
                COALESCE(cp.room, '') AS room, cpsp.period_id, COALESCE(cpsp.days, '') AS days,
                COALESCE(sp.title, '') AS period,
                (SELECT count(*) FROM schedule s WHERE s.course_period_id = cp.course_period_id
                    AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)) AS learners
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            LEFT JOIN course_period_school_periods cpsp ON cpsp.course_period_id = cp.course_period_id
            LEFT JOIN school_periods sp ON sp.period_id = cpsp.period_id
            WHERE cp.short_name = $1 AND c.grade_level = $2 AND cp.syear = $3 AND cp.school_id = $5
            ORDER BY cs.title <> $4, cs.sort_order NULLS LAST, c.title",
            [$advisory['short_name'], $advisory['grade_level'], $this->context['syear'], SMARTCAMPUS_ADVISORY, $this->context['school_id']]
        );

        // pg returns booleans as 't' / 'f', and 'f' is truthy in PHP.
        return array_map(static fn (array $class): array => ['is_advisory' => $class['is_advisory'] === 't'] + $class, $classes);
    }

    /**
     * Sections a teacher advises this school year.
     *
     * @return array<int,string> advisory class id => "Grade 7 — Rosal"
     */
    public function advisedSections(int $staffId): array
    {
        $sections = [];

        foreach ($this->rows(
            "SELECT cp.course_period_id, cp.short_name, g.title AS grade
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            JOIN school_gradelevels g ON g.id = c.grade_level
            WHERE cs.title = $1 AND cp.teacher_id = $2 AND cp.syear = $3 AND cp.school_id = $4
            ORDER BY g.sort_order, cp.short_name",
            [SMARTCAMPUS_ADVISORY, $staffId, $this->context['syear'], $this->context['school_id']]
        ) as $row) {
            $sections[(int) $row['course_period_id']] = $row['grade'] . ' — ' . $row['short_name'];
        }

        return $sections;
    }

    /**
     * Learners enrolled in a section's grade level who have no section yet.
     *
     * @return array<int,array{name:string, start_date:string}> student id => name, enrollment start
     */
    public function unplacedLearners(int $advisoryId): array
    {
        $section = $this->section($advisoryId);

        if ($section === null) {
            return [];
        }

        $learners = [];

        foreach ($this->rows(
            "SELECT DISTINCT ON (s.last_name, s.first_name, s.student_id) s.student_id,
                TRIM(s.first_name || ' ' || s.last_name) AS name, se.start_date
            FROM students s
            JOIN student_enrollment se ON se.student_id = s.student_id
            WHERE se.syear = $1 AND se.school_id = $2 AND se.grade_id = $3
            AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)
            AND NOT EXISTS (
                SELECT 1 FROM schedule sch
                JOIN course_periods cp ON cp.course_period_id = sch.course_period_id
                JOIN courses c ON c.course_id = cp.course_id
                JOIN course_subjects cs ON cs.subject_id = c.subject_id
                WHERE sch.student_id = s.student_id AND cs.title = $4 AND cp.syear = se.syear
                AND (sch.end_date IS NULL OR sch.end_date >= CURRENT_DATE))
            ORDER BY s.last_name, s.first_name, s.student_id, se.start_date DESC",
            [$this->context['syear'], $this->context['school_id'], $section['grade_id'], SMARTCAMPUS_ADVISORY]
        ) as $row) {
            $learners[(int) $row['student_id']] = ['name' => (string) $row['name'], 'start_date' => (string) $row['start_date']];
        }

        return $learners;
    }

    /**
     * Put the chosen learners (only ones without a section, in this
     * section's grade) in this section and its classes.
     *
     * @param list<int> $studentIds
     * @return int Learners placed.
     */
    public function placeLearners(int $advisoryId, array $studentIds): int
    {
        $section = $this->section($advisoryId);
        $unplaced = $this->unplacedLearners($advisoryId);
        $chosen = array_intersect_key($unplaced, array_flip($studentIds));

        if ($section === null || $chosen === []) {
            return 0;
        }

        $placed = 0;
        pg_query($this->conn, 'BEGIN');

        try {
            $yearStart = SmartCampusSetupBasics($this->conn, $this->context)['fy_start'];

            foreach ($chosen as $studentId => $learner) {
                $start = max($learner['start_date'], $yearStart);

                if (SmartCampusAssignToSection($this->conn, $this->context, $studentId, $section['grade_id'], $start, $section['name']) !== null) {
                    $placed++;
                }
            }

            pg_query($this->conn, 'COMMIT');
        } catch (\Throwable $exception) {
            pg_query($this->conn, 'ROLLBACK');
            throw $exception;
        }

        return $placed;
    }

    /**
     * @return array{name:string, grade_id:int}|null
     */
    private function section(int $advisoryId): ?array
    {
        $row = $this->rows(
            'SELECT cp.short_name, c.grade_level FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            WHERE cp.course_period_id = $1 AND cs.title = $2 AND cp.syear = $3 AND cp.school_id = $4',
            [$advisoryId, SMARTCAMPUS_ADVISORY, $this->context['syear'], $this->context['school_id']]
        )[0] ?? null;

        return $row === null ? null : ['name' => (string) $row['short_name'], 'grade_id' => (int) $row['grade_level']];
    }

    /**
     * Time slots of this school year.
     *
     * @return array<int,string> period id => title with times
     */
    public function periods(): array
    {
        $periods = [];

        foreach ($this->rows(
            "SELECT period_id, title, COALESCE(start_time, '') AS start_time, COALESCE(end_time, '') AS end_time
            FROM school_periods WHERE syear = $1 AND school_id = $2 ORDER BY sort_order, period_id",
            [$this->context['syear'], $this->context['school_id']]
        ) as $row) {
            $time = Format::timeRange((string) $row['start_time'], (string) $row['end_time']);
            $periods[(int) $row['period_id']] = $row['title'] . ($time !== '' ? ' (' . $time . ')' : '');
        }

        return $periods;
    }

    /**
     * Problems with a class change, as messages. Empty when valid.
     *
     * @return list<string>
     */
    public function validateClass(int $teacherId, int $periodId, string $days, string $room): array
    {
        $errors = [];

        if (!isset($this->staff()[$teacherId])) {
            $errors[] = 'Please choose a teacher.';
        }

        if (!isset($this->periods()[$periodId])) {
            $errors[] = 'Please choose a time slot.';
        }

        if ($days === '' || strspn($days, self::DAY_LETTERS) !== strlen($days)) {
            $errors[] = 'Please choose at least one school day.';
        }

        if (mb_strlen($room) > 10) {
            $errors[] = 'The room can be at most 10 characters.';
        }

        return $errors;
    }

    /**
     * Change a class's teacher, room, time slot and days (only classes of
     * this school year at this school).
     */
    public function updateClass(int $classId, int $teacherId, int $periodId, string $days, string $room): bool
    {
        pg_query($this->conn, 'BEGIN');

        try {
            $updated = pg_query_params(
                $this->conn,
                'UPDATE course_periods SET teacher_id = $1, room = NULLIF($2, \'\'), updated_at = CURRENT_TIMESTAMP
                WHERE course_period_id = $3 AND syear = $4 AND school_id = $5',
                [$teacherId, $room, $classId, $this->context['syear'], $this->context['school_id']]
            );

            if ($updated === false || pg_affected_rows($updated) === 0) {
                pg_query($this->conn, 'ROLLBACK');

                return false;
            }

            // One time slot per class, as school setup creates them.
            $this->rows('DELETE FROM course_period_school_periods WHERE course_period_id = $1', [$classId]);
            $this->rows(
                'INSERT INTO course_period_school_periods (course_period_id, period_id, days) VALUES ($1, $2, $3)',
                [$classId, $periodId, self::orderedDays($days)]
            );
            pg_query($this->conn, 'COMMIT');
        } catch (\Throwable $exception) {
            pg_query($this->conn, 'ROLLBACK');
            throw $exception;
        }

        return true;
    }

    /**
     * Mon–Fri letters in week order, e.g. "FM" -> "MF".
     */
    public static function orderedDays(string $days): string
    {
        return implode('', array_filter(str_split(self::DAY_LETTERS), static fn (string $d): bool => str_contains($days, $d)));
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
