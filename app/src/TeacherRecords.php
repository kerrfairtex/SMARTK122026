<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;

/**
 * A teacher's classes and students. Every query is limited to course
 * periods the teacher teaches (main or secondary teacher), this school year.
 */
final class TeacherRecords
{
    private const OWNS_CLASS = '(cp.teacher_id = :staff OR cp.secondary_teacher_id = :staff2)';

    public function __construct(
        private readonly PDO $db,
        private readonly int $staffId,
        private readonly int $syear
    ) {
    }

    /**
     * The teacher's classes this school year, with current student counts.
     *
     * @return list<array<string,mixed>>
     */
    public function classes(): array
    {
        return $this->rows(
            'SELECT cp.course_period_id, cp.school_id, c.title AS subject, cp.short_name AS section,
                COALESCE(cp.room, \'\') AS room,
                position(\',0,\' IN COALESCE(cp.does_attendance, \'\')) > 0 AS takes_attendance,
                (SELECT COUNT(DISTINCT s.student_id) FROM schedule s
                    WHERE s.course_period_id = cp.course_period_id AND s.syear = cp.syear
                    AND s.start_date <= CURRENT_DATE
                    AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)) AS students,
                (SELECT string_agg(
                        concat_ws(\' \', sp.title, NULLIF(cpsp.days, \'\')), \', \' ORDER BY sp.sort_order)
                    FROM course_period_school_periods cpsp
                    JOIN school_periods sp ON sp.period_id = cpsp.period_id
                    WHERE cpsp.course_period_id = cp.course_period_id) AS meets
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            WHERE cp.syear = :syear AND ' . self::OWNS_CLASS . '
            ORDER BY c.title, cp.short_name'
        );
    }

    /**
     * One of the teacher's classes, or null when it is not theirs.
     *
     * @return array<string,mixed>|null
     */
    public function ownedClass(int $coursePeriodId): ?array
    {
        $rows = $this->rows(
            'SELECT cp.course_period_id, cp.school_id, cp.teacher_id, c.title AS subject, cp.short_name AS section
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            WHERE cp.course_period_id = :cp AND cp.syear = :syear AND ' . self::OWNS_CLASS,
            [':cp' => $coursePeriodId]
        );

        return $rows[0] ?? null;
    }

    /**
     * Students currently scheduled in the teacher's classes.
     *
     * @return list<array<string,mixed>>
     */
    public function students(?int $coursePeriodId, string $search): array
    {
        $lrn = $this->lrnColumn();
        $lrnSql = $lrn === null ? "''" : 'COALESCE(st.' . $lrn . ", '')";
        $params = [];
        $filters = '';

        if ($coursePeriodId !== null) {
            $filters .= ' AND cp.course_period_id = :cp';
            $params[':cp'] = $coursePeriodId;
        }

        if ($search !== '') {
            $filters .= " AND (concat_ws(' ', st.first_name, st.last_name) ILIKE :search1
                OR concat_ws(' ', st.last_name, st.first_name) ILIKE :search2
                OR " . $lrnSql . ' ILIKE :search3)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $params += [':search1' => $like, ':search2' => $like, ':search3' => $like];
        }

        return $this->rows(
            'SELECT st.student_id, st.last_name, st.first_name, COALESCE(st.middle_name, \'\') AS middle_name,
                ' . $lrnSql . ' AS lrn,
                COALESCE((SELECT gl.title FROM student_enrollment se
                    JOIN school_gradelevels gl ON gl.id = se.grade_id
                    WHERE se.student_id = st.student_id AND se.syear = :syear2
                    ORDER BY se.start_date DESC NULLS LAST LIMIT 1), \'\') AS grade_level,
                string_agg(DISTINCT c.title, \', \') AS subjects
            FROM schedule s
            JOIN course_periods cp ON cp.course_period_id = s.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            JOIN students st ON st.student_id = s.student_id
            WHERE s.syear = :syear AND ' . self::OWNS_CLASS . '
            AND s.start_date <= CURRENT_DATE AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)'
            . $filters . '
            GROUP BY st.student_id, st.last_name, st.first_name, st.middle_name
            ORDER BY st.last_name, st.first_name
            LIMIT 500',
            $params + [':syear2' => $this->syear]
        );
    }

    /**
     * The students.custom_<id> column holding the LRN (migration 007), if any.
     */
    public function lrnColumn(): ?string
    {
        $statement = $this->db->query(
            "SELECT 'custom_' || cf.id AS name
            FROM custom_fields cf
            JOIN information_schema.columns col
                ON col.table_schema = current_schema() AND col.table_name = 'students'
                AND col.column_name = 'custom_' || cf.id
            WHERE cf.title = 'LRN' AND cf.category_id = 1
            ORDER BY cf.id LIMIT 1"
        );
        $name = $statement === false ? false : $statement->fetchColumn();

        return is_string($name) && preg_match('/^custom_[0-9]+$/', $name) ? $name : null;
    }

    /**
     * @param array<string,mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params + [':staff' => $this->staffId, ':staff2' => $this->staffId, ':syear' => $this->syear]);

        return $statement->fetchAll();
    }
}
