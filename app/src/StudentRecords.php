<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;

/**
 * What a signed-in student may see about themselves, read from the
 * RosarioSIS tables. Every query is limited to one student, or to the
 * student's own school.
 */
final class StudentRecords
{
    /** The subject of a section's advisory class (SMARTCAMPUS_ADVISORY). */
    private const ADVISORY = 'Advisory';

    /** Most absences and late arrivals the Attendance page lists. */
    public const EXCEPTIONS_SHOWN = 30;

    public function __construct(
        private readonly PDO $db,
        private readonly int $studentId,
        private readonly int $syear
    ) {
    }

    public function studentId(): int
    {
        return $this->studentId;
    }

    /**
     * Today's enrollment: school and grade level.
     *
     * @return array{school_id:int, school:string, grade_level:string}|null
     */
    public function enrollment(): ?array
    {
        $rows = $this->rows(
            'SELECT se.school_id, COALESCE(sc.title, \'\') AS school, COALESCE(gl.title, \'\') AS grade_level
            FROM student_enrollment se
            LEFT JOIN schools sc ON sc.id = se.school_id AND sc.syear = se.syear
            LEFT JOIN school_gradelevels gl ON gl.id = se.grade_id
            WHERE se.student_id = :student AND se.syear = :syear
            AND (se.start_date IS NULL OR se.start_date <= CURRENT_DATE)
            AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)
            ORDER BY se.start_date DESC NULLS LAST
            LIMIT 1'
        );

        if ($rows === []) {
            return null;
        }

        return [
            'school_id' => (int) $rows[0]['school_id'],
            'school' => (string) $rows[0]['school'],
            'grade_level' => (string) $rows[0]['grade_level'],
        ];
    }

    /**
     * Today's section and its adviser, from the advisory class the student is
     * scheduled in. Null when the student has no section yet.
     *
     * @return array{section:string, adviser:string}|null
     */
    public function section(): ?array
    {
        $rows = $this->rows(
            "SELECT COALESCE(cp.short_name, '') AS section, COALESCE(t.title, '') AS adviser_title,
                COALESCE(t.first_name, '') AS adviser_first, COALESCE(t.last_name, '') AS adviser_last
            FROM schedule s
            JOIN course_periods cp ON cp.course_period_id = s.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            LEFT JOIN staff t ON t.staff_id = cp.teacher_id
            WHERE s.student_id = :student AND s.syear = :syear AND cs.title = :advisory
            AND s.start_date <= CURRENT_DATE
            AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)
            ORDER BY s.start_date DESC
            LIMIT 1",
            [':advisory' => self::ADVISORY]
        );

        if ($rows === []) {
            return null;
        }

        return [
            'section' => (string) $rows[0]['section'],
            'adviser' => Format::personName((string) $rows[0]['adviser_title'], (string) $rows[0]['adviser_first'], (string) $rows[0]['adviser_last']),
        ];
    }

    /**
     * Posted report card grades for quarters, semesters and the final grade.
     * Progress periods (PRO) are left out.
     *
     * @return list<array<string,mixed>>
     */
    public function reportCardGrades(): array
    {
        return $this->rows(
            "SELECT g.course_title, g.marking_period_id, mp.title AS mp_title, mp.mp AS mp_kind,
                mp.start_date AS mp_start, g.grade_percent, g.grade_letter, g.comment
            FROM student_report_card_grades g
            JOIN school_marking_periods mp ON mp.marking_period_id = g.marking_period_id
            WHERE g.student_id = :student AND g.syear = :syear
            AND mp.mp IN ('QTR', 'SEM', 'FY')
            ORDER BY g.course_title"
        );
    }

    /**
     * How many class sessions were marked with each attendance code, so far.
     *
     * Counted from per-class records (attendance_period), which both the
     * RosarioSIS and the SmartCampus attendance pages write.
     *
     * @return list<array{title:string, state_code:string, sessions:int}>
     */
    public function attendanceTotals(): array
    {
        $rows = $this->rows(
            "SELECT ac.title, COALESCE(ac.state_code, '') AS state_code, COUNT(*) AS sessions
            FROM attendance_period ap
            JOIN attendance_codes ac ON ac.id = ap.attendance_code
            WHERE ap.student_id = :student AND ac.syear = :syear
            AND ap.school_date <= CURRENT_DATE
            GROUP BY ac.id, ac.title, ac.state_code, ac.sort_order
            ORDER BY ac.sort_order NULLS LAST, ac.title"
        );

        return array_map(static fn (array $row): array => [
            'title' => (string) $row['title'],
            'state_code' => (string) $row['state_code'],
            'sessions' => (int) $row['sessions'],
        ], $rows);
    }

    /**
     * Latest sessions that were not a plain "present": absences, tardies, excused.
     *
     * @return list<array<string,mixed>>
     */
    public function attendanceExceptions(int $limit = self::EXCEPTIONS_SHOWN): array
    {
        return $this->rows(
            "SELECT ap.school_date, ac.title AS code, COALESCE(ac.state_code, '') AS state_code,
                COALESCE(c.title, '') AS subject, COALESCE(sp.title, '') AS period,
                COALESCE(ap.comment, '') AS comment
            FROM attendance_period ap
            JOIN attendance_codes ac ON ac.id = ap.attendance_code
            LEFT JOIN course_periods cp ON cp.course_period_id = ap.course_period_id
            LEFT JOIN courses c ON c.course_id = cp.course_id
            LEFT JOIN school_periods sp ON sp.period_id = ap.period_id
            WHERE ap.student_id = :student AND ac.syear = :syear
            AND ap.school_date <= CURRENT_DATE
            AND (ac.state_code IS DISTINCT FROM 'P' OR ac.default_code IS DISTINCT FROM 'Y')
            ORDER BY ap.school_date DESC, sp.sort_order NULLS LAST
            LIMIT " . max(1, $limit)
        );
    }

    /**
     * Classes the student is scheduled in today, one row per class meeting.
     *
     * @return list<array<string,mixed>>
     */
    public function schedule(): array
    {
        return $this->rows(
            "SELECT c.title AS subject, COALESCE(cp.room, '') AS room,
                COALESCE(sp.title, '') AS period, COALESCE(sp.start_time, '') AS start_time,
                COALESCE(sp.end_time, '') AS end_time, COALESCE(cpsp.days, '') AS days,
                COALESCE(t.title, '') AS teacher_title, COALESCE(t.first_name, '') AS teacher_first,
                COALESCE(t.last_name, '') AS teacher_last
            FROM schedule s
            JOIN course_periods cp ON cp.course_period_id = s.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            LEFT JOIN course_period_school_periods cpsp ON cpsp.course_period_id = cp.course_period_id
            LEFT JOIN school_periods sp ON sp.period_id = cpsp.period_id
            LEFT JOIN staff t ON t.staff_id = cp.teacher_id
            WHERE s.student_id = :student AND s.syear = :syear
            AND s.start_date <= CURRENT_DATE
            AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE)
            ORDER BY sp.sort_order NULLS LAST, sp.title, c.title"
        );
    }

    /**
     * School calendar events from today, for the next 60 days.
     *
     * @return list<array<string,mixed>>
     */
    public function upcomingEvents(int $schoolId): array
    {
        return $this->rows(
            "SELECT school_date, title, COALESCE(description, '') AS description
            FROM calendar_events
            WHERE school_id = :school AND syear = :syear
            AND school_date BETWEEN CURRENT_DATE AND CURRENT_DATE + 60
            ORDER BY school_date, title
            LIMIT 30",
            [':school' => $schoolId],
            false
        );
    }

    /**
     * Portal notes published to students (profile 0), as RosarioSIS shows them.
     *
     * @return list<array<string,mixed>>
     */
    public function portalNotes(int $schoolId): array
    {
        return $this->rows(
            "SELECT title, COALESCE(content, '') AS content, created_at
            FROM portal_notes
            WHERE school_id = :school AND syear = :syear
            AND (start_date IS NULL OR start_date <= CURRENT_DATE)
            AND (end_date IS NULL OR end_date >= CURRENT_DATE)
            AND position(',0,' IN published_profiles) > 0
            ORDER BY sort_order IS NULL, sort_order, created_at DESC
            LIMIT 20",
            [':school' => $schoolId],
            false
        );
    }

    /**
     * School announcements, with the same visibility as the public website.
     *
     * @return list<array<string,mixed>>
     */
    public function announcements(): array
    {
        return $this->rows(
            'SELECT title, body, category, event_date, created_at
            FROM announcements
            WHERE is_published AND (expires_on IS NULL OR expires_on >= CURRENT_DATE)
            ORDER BY created_at DESC
            LIMIT 10',
            [],
            false,
            false
        );
    }

    /**
     * @param array<string,mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params = [], bool $withStudent = true, bool $withYear = true): array
    {
        if ($withStudent) {
            $params[':student'] = $this->studentId;
        }

        if ($withYear) {
            $params[':syear'] = $this->syear;
        }

        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }
}
