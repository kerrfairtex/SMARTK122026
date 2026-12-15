<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;

/**
 * Learner records for the registrar: search, view and correct names, LRN,
 * sex and birthdate. Uses the same student fields as SF1: LRN (migration
 * 007), Gender (custom_200000000) and Birthdate (custom_200000004).
 */
final class StudentDirectory
{
    public const GENDER_COLUMN = 'custom_200000000';
    public const BIRTHDATE_COLUMN = 'custom_200000004';
    public const NAME_MAX = 50;
    private const LIMIT = 200;
    /** The subject of a section's advisory class (SMARTCAMPUS_ADVISORY). */
    private const ADVISORY = 'Advisory';

    /** @var array{lrn:?string, gender:?string, birthdate:?string}|null */
    private ?array $columns = null;

    public function __construct(private readonly PDO $db, private readonly int $syear)
    {
    }

    /**
     * Learners enrolled this school year (or ever, with $everyone), matching
     * a name, username or LRN.
     *
     * @return list<array<string,mixed>>
     */
    public function search(string $query, ?int $gradeId, bool $everyone = false): array
    {
        $params = [':syear' => $this->syear];
        $where = [];

        if (!$everyone) {
            $where[] = 'e.student_id IS NOT NULL';
        }

        if ($gradeId !== null) {
            $where[] = 'e.grade_id = :grade';
            $params[':grade'] = $gradeId;
        }

        if ($query !== '') {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $where[] = '(s.last_name ILIKE :q1 OR s.first_name ILIKE :q2 OR s.username ILIKE :q3'
                . ($this->column('lrn') ? ' OR ' . $this->column('lrn') . ' ILIKE :q4' : '') . ')';
            $params += [':q1' => $like, ':q2' => $like, ':q3' => $like];

            if ($this->column('lrn')) {
                $params[':q4'] = $like;
            }
        }

        return $this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, COALESCE(s.middle_name, \'\') AS middle_name,
                ' . $this->select('lrn') . ', ' . $this->select('gender') . ',
                COALESCE(g.title, \'\') AS grade_level, e.student_id IS NOT NULL AS enrolled
            FROM students s
            LEFT JOIN LATERAL (
                SELECT se.student_id, se.grade_id FROM student_enrollment se
                WHERE se.student_id = s.student_id AND se.syear = :syear
                ORDER BY se.start_date DESC NULLS LAST LIMIT 1
            ) e ON TRUE
            LEFT JOIN school_gradelevels g ON g.id = e.grade_id
            ' . ($where === [] ? '' : 'WHERE ' . implode(' AND ', $where)) . '
            ORDER BY s.last_name, s.first_name, s.student_id
            LIMIT ' . self::LIMIT,
            $params
        );
    }

    /**
     * Every learner enrolled this school year (or ever, with $everyone), in
     * one grade or all, with their section, for printing: no row limit,
     * sorted by grade, section and name.
     *
     * @return list<array<string,mixed>>
     */
    public function roster(?int $gradeId, bool $everyone = false): array
    {
        $params = [':syear' => $this->syear, ':syear2' => $this->syear, ':advisory' => self::ADVISORY];
        $where = [];

        if (!$everyone) {
            $where[] = 'e.student_id IS NOT NULL';
        }

        if ($gradeId !== null) {
            $where[] = 'e.grade_id = :grade';
            $params[':grade'] = $gradeId;
        }

        return $this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, COALESCE(s.middle_name, \'\') AS middle_name,
                ' . $this->select('lrn') . ', ' . $this->select('gender') . ',
                COALESCE(g.title, \'\') AS grade_level, COALESCE(sec.section, \'\') AS section,
                e.student_id IS NOT NULL AS enrolled
            FROM students s
            LEFT JOIN LATERAL (
                SELECT se.student_id, se.grade_id FROM student_enrollment se
                WHERE se.student_id = s.student_id AND se.syear = :syear
                ORDER BY se.start_date DESC NULLS LAST LIMIT 1
            ) e ON TRUE
            LEFT JOIN school_gradelevels g ON g.id = e.grade_id
            LEFT JOIN LATERAL (
                SELECT cp.short_name AS section FROM schedule sch
                JOIN course_periods cp ON cp.course_period_id = sch.course_period_id
                JOIN courses c ON c.course_id = cp.course_id
                JOIN course_subjects cs ON cs.subject_id = c.subject_id
                WHERE sch.student_id = s.student_id AND sch.syear = :syear2 AND cs.title = :advisory
                AND (sch.end_date IS NULL OR sch.end_date >= CURRENT_DATE)
                ORDER BY sch.start_date DESC LIMIT 1
            ) sec ON TRUE
            ' . ($where === [] ? '' : 'WHERE ' . implode(' AND ', $where)) . '
            ORDER BY g.sort_order NULLS LAST, g.id NULLS LAST, sec.section NULLS LAST, s.last_name, s.first_name, s.student_id',
            $params
        );
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function gradeLevels(): array
    {
        return $this->rows('SELECT id, title FROM school_gradelevels ORDER BY sort_order, id', []);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $studentId): ?array
    {
        $rows = $this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, COALESCE(s.middle_name, \'\') AS middle_name,
                COALESCE(s.username, \'\') AS username,
                ' . $this->select('lrn') . ', ' . $this->select('gender') . ', ' . $this->select('birthdate') . '
            FROM students s WHERE s.student_id = :id',
            [':id' => $studentId]
        );

        return $rows[0] ?? null;
    }

    /**
     * Enrollment history and this year's classes.
     *
     * @return array{enrollment:list<array<string,mixed>>, classes:list<array<string,mixed>>}
     */
    public function details(int $studentId): array
    {
        return [
            'enrollment' => $this->rows(
                "SELECT se.syear, sch.title AS school, COALESCE(g.title, '') AS grade_level, se.start_date, se.end_date,
                    COALESCE(dc.title, '') AS end_reason
                FROM student_enrollment se
                JOIN schools sch ON sch.id = se.school_id AND sch.syear = se.syear
                LEFT JOIN school_gradelevels g ON g.id = se.grade_id
                LEFT JOIN student_enrollment_codes dc ON dc.id = se.drop_code
                WHERE se.student_id = :id
                ORDER BY se.syear DESC, se.start_date DESC NULLS LAST",
                [':id' => $studentId]
            ),
            'classes' => $this->rows(
                "SELECT DISTINCT c.title AS subject, cp.short_name AS section,
                    concat_ws(' ', t.first_name, t.last_name) AS teacher
                FROM schedule s
                JOIN course_periods cp ON cp.course_period_id = s.course_period_id
                JOIN courses c ON c.course_id = cp.course_id
                LEFT JOIN staff t ON t.staff_id = cp.teacher_id
                WHERE s.student_id = :id AND s.syear = :syear
                AND s.start_date <= CURRENT_DATE AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)
                ORDER BY c.title",
                [':id' => $studentId, ':syear' => $this->syear]
            ),
        ];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{last_name:string, first_name:string, middle_name:string, lrn:string, gender:string, birthdate:string}
     */
    public static function form(array $post): array
    {
        $field = static fn (string $key): string => isset($post[$key]) && is_string($post[$key])
            ? trim(preg_replace('/\s+/', ' ', $post[$key]) ?? '')
            : '';

        return [
            'last_name' => $field('last_name'),
            'first_name' => $field('first_name'),
            'middle_name' => $field('middle_name'),
            'lrn' => $field('lrn'),
            'gender' => $field('gender'),
            'birthdate' => $field('birthdate'),
        ];
    }

    /**
     * @param array<string,string> $form
     * @return list<string>
     */
    public function validate(int $studentId, array $form, DateTimeImmutable $today): array
    {
        $errors = [];

        foreach (['last_name' => 'Last name', 'first_name' => 'First name'] as $key => $label) {
            if ($form[$key] === '') {
                $errors[] = $label . ' is required.';
            }
        }

        foreach (['last_name' => 'Last name', 'first_name' => 'First name', 'middle_name' => 'Middle name'] as $key => $label) {
            if (mb_strlen($form[$key]) > self::NAME_MAX) {
                $errors[] = $label . ' can be at most ' . self::NAME_MAX . ' characters.';
            }
        }

        if ($form['lrn'] !== '') {
            if (!preg_match('/^[0-9]{12}$/', $form['lrn'])) {
                $errors[] = 'The LRN must be exactly 12 digits.';
            } elseif ($this->column('lrn') === null) {
                $errors[] = 'The LRN cannot be saved yet because the system needs an update. Please contact the SmartCampus project team.';
            } elseif ($this->lrnTaken($studentId, $form['lrn'])) {
                $errors[] = 'Another learner already has this LRN.';
            }
        }

        if (!in_array($form['gender'], ['', 'Male', 'Female'], true)) {
            $errors[] = 'Please choose Male or Female.';
        }

        if ($form['birthdate'] !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $form['birthdate']);

            if (!$date || $date->format('Y-m-d') !== $form['birthdate'] || $date >= $today) {
                $errors[] = 'Please enter a valid birthdate in the past.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string,string> $form A form that passed validate().
     */
    public function update(int $studentId, array $form): void
    {
        $sets = ['last_name = :last', 'first_name = :first', 'middle_name = :middle', 'updated_at = CURRENT_TIMESTAMP'];
        $params = [
            ':last' => $form['last_name'],
            ':first' => $form['first_name'],
            ':middle' => $form['middle_name'] === '' ? null : $form['middle_name'],
            ':id' => $studentId,
        ];

        foreach (['lrn' => ':lrn', 'gender' => ':gender', 'birthdate' => ':birthdate'] as $key => $param) {
            $column = $this->column($key);

            if ($column !== null) {
                $sets[] = $column . ' = ' . $param;
                $params[$param] = $form[$key] === '' ? null : $form[$key];
            }
        }

        $this->db->prepare('UPDATE students SET ' . implode(', ', $sets) . ' WHERE student_id = :id')->execute($params);
    }

    private function lrnTaken(int $studentId, string $lrn): bool
    {
        return $this->rows(
            'SELECT 1 FROM students WHERE ' . $this->column('lrn') . ' = :lrn AND student_id <> :id LIMIT 1',
            [':lrn' => $lrn, ':id' => $studentId]
        ) !== [];
    }

    private function select(string $key): string
    {
        $column = $this->column($key);

        return ($column === null ? 'NULL' : 's.' . $column) . ' AS ' . $key;
    }

    /**
     * The students column for a field, or null when it doesn't exist.
     * Names come from custom_fields/information_schema and are checked
     * against /^custom_[0-9]+$/ before use in SQL.
     */
    private function column(string $key): ?string
    {
        if ($this->columns === null) {
            $existing = array_column($this->rows(
                "SELECT column_name FROM information_schema.columns
                WHERE table_schema = current_schema() AND table_name = 'students'",
                []
            ), 'column_name');
            $lrn = $this->rows(
                "SELECT 'custom_' || id AS col FROM custom_fields WHERE title = 'LRN' AND category_id = 1 ORDER BY id LIMIT 1",
                []
            )[0]['col'] ?? null;
            $wanted = ['lrn' => $lrn, 'gender' => self::GENDER_COLUMN, 'birthdate' => self::BIRTHDATE_COLUMN];
            $this->columns = array_map(
                static fn (?string $c): ?string => $c !== null && preg_match('/^custom_[0-9]+$/', $c) && in_array($c, $existing, true) ? $c : null,
                $wanted
            );
        }

        return $this->columns[$key];
    }

    /**
     * @param array<string,mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }
}
