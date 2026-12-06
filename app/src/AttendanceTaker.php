<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Take Attendance, with the same rules and records as RosarioSIS
 * Attendance > Take Attendance (modules/Attendance/TakeAttendance.php):
 *
 * - a class meeting (course period + school period) can be taken on a date
 *   when the class takes attendance, the date is a school day on the class
 *   calendar, in one of its marking periods, and the period meets that weekday;
 * - teachers use the 'teacher' attendance codes;
 * - only students on the class roster that day can be marked;
 * - an existing official code set by an admin is kept (only the teacher code changes);
 * - the daily total (attendance_day) is recalculated and the period is
 *   marked as taken (attendance_completed).
 *
 * Dates: today or earlier, in the current quarter (or a quarter still in its
 * grade posting window), and not further back than ATTENDANCE_EDIT_DAYS_AFTER.
 */
final class AttendanceTaker
{
    public function __construct(
        private readonly PDO $db,
        private readonly int $staffId,
        private readonly int $syear
    ) {
    }

    /**
     * The teacher's class meetings that can be taken on this date.
     *
     * @return list<array<string,mixed>>
     */
    public function meetings(string $date): array
    {
        return $this->meetingRows($date, null, null);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function meeting(string $date, int $coursePeriodId, int $periodId): ?array
    {
        return $this->meetingRows($date, $coursePeriodId, $periodId)[0] ?? null;
    }

    /**
     * Why attendance can't be taken on this date for this school, or '' when it can.
     */
    public function dateProblem(int $schoolId, string $date, DateTimeImmutable $today): string
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$day || $day->format('Y-m-d') !== $date) {
            return 'Please choose a valid date.';
        }

        if ($day > $today) {
            return 'You can\'t take attendance for a future date.';
        }

        if ($this->usesRotatingDays($schoolId)) {
            return 'This school uses rotating schedule days, which SmartCampus does not support yet. Please contact the SmartCampus project team.';
        }

        $quarter = $this->quarter($schoolId, $date);

        if ($quarter === null) {
            return 'This date is not in a school quarter.';
        }

        $todayQuarter = $this->quarter($schoolId, $today->format('Y-m-d'));
        $inPostingWindow = $quarter['post_start_date'] !== null
            && $quarter['post_end_date'] !== null
            && $today->format('Y-m-d') <= (string) $quarter['post_end_date'];

        if (($todayQuarter['id'] ?? null) !== $quarter['id'] && !$inPostingWindow) {
            return 'This date is in a closed quarter. Please ask the registrar to change it.';
        }

        $daysAfter = (int) $this->programConfig($schoolId, 'ATTENDANCE_EDIT_DAYS_AFTER');

        if ($daysAfter > 0 && $day < $today->modify('-' . $daysAfter . ' days')) {
            return 'Attendance can only be changed up to ' . $daysAfter . ' days back.';
        }

        return '';
    }

    /**
     * Attendance codes teachers may use, in display order.
     *
     * @return list<array<string,mixed>>
     */
    public function codes(int $schoolId): array
    {
        return $this->rows(
            "SELECT id, title, COALESCE(short_name, '') AS short_name, COALESCE(state_code, '') AS state_code,
                default_code = 'Y' AS is_default
            FROM attendance_codes
            WHERE syear = :syear AND school_id = :school AND type = 'teacher' AND table_name = 0
            ORDER BY sort_order IS NULL, sort_order, title",
            [':syear' => $this->syear, ':school' => $schoolId]
        );
    }

    /**
     * Students on the class roster that day, with any attendance already taken.
     *
     * @return list<array<string,mixed>>
     */
    public function roster(array $meeting, string $date): array
    {
        return $this->rows(
            "SELECT DISTINCT st.student_id, st.last_name, st.first_name,
                ap.attendance_teacher_code, ap.attendance_code, COALESCE(ap.admin, '') AS admin,
                COALESCE(ap.comment, '') AS comment
            FROM schedule s
            JOIN students st ON st.student_id = s.student_id
            JOIN student_enrollment se ON se.student_id = s.student_id AND se.syear = s.syear
                AND se.school_id = s.school_id
                AND (se.start_date IS NULL OR se.start_date <= CAST(:d1 AS DATE))
                AND (se.end_date IS NULL OR se.end_date >= CAST(:d2 AS DATE))
            LEFT JOIN attendance_period ap ON ap.student_id = s.student_id
                AND ap.school_date = CAST(:d3 AS DATE) AND ap.period_id = :period
            WHERE s.course_period_id = :cp AND s.syear = :syear
            AND s.start_date <= CAST(:d4 AS DATE) AND (s.end_date IS NULL OR s.end_date >= CAST(:d5 AS DATE))
            AND s.marking_period_id IN (
                SELECT marking_period_id FROM school_marking_periods
                WHERE mp <> 'PRO' AND school_id = s.school_id
                AND CAST(:d6 AS DATE) BETWEEN start_date AND end_date)
            ORDER BY st.last_name, st.first_name",
            [
                ':d1' => $date, ':d2' => $date, ':d3' => $date, ':d4' => $date, ':d5' => $date, ':d6' => $date,
                ':period' => (int) $meeting['period_id'],
                ':cp' => (int) $meeting['course_period_id'],
                ':syear' => $this->syear,
            ]
        );
    }

    /**
     * Save the marks for one class meeting. Rejects the whole save if a
     * code is not a teacher code; ignores students not on the roster.
     *
     * @param array<int|string, mixed> $marks    student_id => attendance code id
     * @param array<int|string, mixed> $comments student_id => comment
     * @return int Students saved.
     */
    public function save(array $meeting, string $date, array $marks, array $comments): int
    {
        $schoolId = (int) $meeting['school_id'];
        $allowedCodes = array_map('intval', array_column($this->codes($schoolId), 'id'));
        $roster = [];

        foreach ($this->roster($meeting, $date) as $row) {
            $roster[(int) $row['student_id']] = $row;
        }

        $quarter = $this->quarter($schoolId, $date);
        $quarterId = $quarter === null ? null : (int) $quarter['id'];
        $daily = new DailyAttendance($this->db, $this->syear);
        $saved = 0;

        $this->db->beginTransaction();

        try {
            foreach ($marks as $studentId => $code) {
                $studentId = (int) $studentId;
                $code = is_scalar($code) ? (int) $code : 0;

                if (!isset($roster[$studentId])) {
                    continue;
                }

                if (!in_array($code, $allowedCodes, true)) {
                    throw new RuntimeException('Unknown attendance code.');
                }

                $comment = isset($comments[$studentId]) && is_string($comments[$studentId])
                    ? mb_substr(trim($comments[$studentId]), 0, 100)
                    : null;

                $this->saveMark($roster[$studentId], $meeting, $date, $code, $comment, $quarterId);
                $daily->update($studentId, $schoolId, $date, $quarterId);
                $saved++;
            }

            if ($saved > 0) {
                $this->markCompleted($meeting, $date);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $saved;
    }

    /**
     * @param array<string,mixed> $current Roster row (with any existing record).
     * @param array<string,mixed> $meeting
     */
    private function saveMark(array $current, array $meeting, string $date, int $code, ?string $comment, ?int $quarterId): void
    {
        $key = [
            ':student' => (int) $current['student_id'],
            ':date' => $date,
            ':period' => (int) $meeting['period_id'],
        ];

        if ($current['attendance_teacher_code'] === null && $current['attendance_code'] === null) {
            $exists = $this->rows(
                'SELECT 1 FROM attendance_period WHERE student_id = :student AND school_date = :date AND period_id = :period',
                $key
            ) !== [];
        } else {
            $exists = true;
        }

        if (!$exists) {
            $this->db->prepare(
                'INSERT INTO attendance_period (student_id, school_date, period_id, marking_period_id,
                    course_period_id, attendance_code, attendance_teacher_code, comment)
                VALUES (:student, :date, :period, :quarter, :cp, :code, :teacher_code, :comment)'
            )->execute($key + [
                ':quarter' => $quarterId,
                ':cp' => (int) $meeting['course_period_id'],
                ':code' => $code,
                ':teacher_code' => $code,
                ':comment' => $comment ?? '',
            ]);

            return;
        }

        // An official code set by an admin wins; the teacher's own code is still recorded.
        $keepOfficial = $current['admin'] === 'Y' && $current['attendance_code'] !== null;

        $this->db->prepare(
            'UPDATE attendance_period
            SET attendance_teacher_code = :teacher_code, course_period_id = :cp'
            . ($keepOfficial ? '' : ', attendance_code = :code')
            . ($comment === null ? '' : ', comment = :comment') . '
            WHERE student_id = :student AND school_date = :date AND period_id = :period'
        )->execute($key + [
            ':teacher_code' => $code,
            ':cp' => (int) $meeting['course_period_id'],
        ] + ($keepOfficial ? [] : [':code' => $code])
          + ($comment === null ? [] : [':comment' => $comment]));
    }

    /**
     * RosarioSIS records the period as taken for the class's main teacher.
     *
     * @param array<string,mixed> $meeting
     */
    private function markCompleted(array $meeting, string $date): void
    {
        $this->db->prepare(
            'INSERT INTO attendance_completed (staff_id, school_date, period_id, table_name)
            VALUES (:staff, :date, :period, 0)
            ON CONFLICT (staff_id, school_date, period_id, table_name) DO NOTHING'
        )->execute([
            ':staff' => (int) $meeting['teacher_id'],
            ':date' => $date,
            ':period' => (int) $meeting['period_id'],
        ]);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function meetingRows(string $date, ?int $coursePeriodId, ?int $periodId): array
    {
        $filter = '';
        $params = [
            ':staff' => $this->staffId,
            ':staff2' => $this->staffId,
            ':syear' => $this->syear,
            ':date' => $date,
        ];

        if ($coursePeriodId !== null && $periodId !== null) {
            $filter = ' AND cp.course_period_id = :cp AND cpsp.period_id = :period';
            $params += [':cp' => $coursePeriodId, ':period' => $periodId];
        }

        return $this->rows(
            "SELECT cp.course_period_id, cp.school_id, cp.teacher_id, c.title AS subject,
                cp.short_name AS section, COALESCE(cp.room, '') AS room,
                sp.period_id, sp.title AS period, COALESCE(sp.start_time, '') AS start_time,
                COALESCE(sp.end_time, '') AS end_time,
                EXISTS (SELECT 1 FROM attendance_completed ac
                    WHERE ac.staff_id = cp.teacher_id AND ac.school_date = acc.school_date
                    AND ac.period_id = sp.period_id AND ac.table_name = 0) AS completed
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_period_school_periods cpsp ON cpsp.course_period_id = cp.course_period_id
            JOIN school_periods sp ON sp.period_id = cpsp.period_id
            JOIN attendance_calendar acc ON acc.calendar_id = cp.calendar_id
                AND acc.school_id = cp.school_id AND acc.syear = cp.syear
            WHERE cp.syear = :syear
            AND (cp.teacher_id = :staff OR cp.secondary_teacher_id = :staff2)
            AND acc.school_date = CAST(:date AS DATE)
            AND position(',0,' IN cp.does_attendance) > 0
            AND cp.marking_period_id IN (
                SELECT marking_period_id FROM school_marking_periods
                WHERE mp <> 'PRO' AND school_id = acc.school_id
                AND acc.school_date BETWEEN start_date AND end_date)
            AND (sp.block IS NULL
                AND position(substring('UMTWHFS' FROM CAST(extract(DOW FROM acc.school_date) + 1 AS int) FOR 1) IN cpsp.days) > 0
                OR (sp.block IS NOT NULL AND sp.block = acc.block))"
            . $filter . '
            ORDER BY sp.sort_order NULLS LAST, sp.title, c.title',
            $params
        );
    }

    /**
     * @return array{id:int, post_start_date:?string, post_end_date:?string}|null
     */
    private function quarter(int $schoolId, string $date): ?array
    {
        $rows = $this->rows(
            "SELECT marking_period_id, post_start_date, post_end_date
            FROM school_marking_periods
            WHERE mp = 'QTR' AND school_id = :school AND syear = :syear
            AND CAST(:date AS DATE) BETWEEN start_date AND end_date
            ORDER BY start_date LIMIT 1",
            [':school' => $schoolId, ':syear' => $this->syear, ':date' => $date]
        );

        if ($rows === []) {
            return null;
        }

        return [
            'id' => (int) $rows[0]['marking_period_id'],
            'post_start_date' => $rows[0]['post_start_date'],
            'post_end_date' => $rows[0]['post_end_date'],
        ];
    }

    private function usesRotatingDays(int $schoolId): bool
    {
        $rows = $this->rows(
            'SELECT number_days_rotation FROM schools WHERE id = :school AND syear = :syear',
            [':school' => $schoolId, ':syear' => $this->syear]
        );

        return ($rows[0]['number_days_rotation'] ?? null) !== null;
    }

    private function programConfig(int $schoolId, string $title): string
    {
        $rows = $this->rows(
            "SELECT value FROM program_config
            WHERE syear = :syear AND school_id = :school AND program = 'attendance' AND title = :title
            LIMIT 1",
            [':syear' => $this->syear, ':school' => $schoolId, ':title' => $title]
        );

        return (string) ($rows[0]['value'] ?? '');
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
