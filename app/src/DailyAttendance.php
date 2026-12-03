<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;

/**
 * Recalculates a student's daily attendance (attendance_day) from their
 * per-class records, exactly as RosarioSIS UpdateAttendanceDaily() does
 * (modules/Attendance/includes/UpdateAttendanceDaily.fnc.php), for schools
 * on a normal weekday schedule (no rotating days).
 *
 * Minutes scheduled = sum of the lengths of the student's attendance-taking
 * class periods that meet that day. Absent periods count fully, half-day
 * periods count half. Full day >= day minutes, half day >= half of them.
 */
final class DailyAttendance
{
    public function __construct(private readonly PDO $db, private readonly int $syear)
    {
    }

    public function update(int $studentId, int $schoolId, string $date, ?int $quarterId): void
    {
        $scheduled = $this->scheduledMinutes($studentId, $schoolId, $date);

        // RosarioSIS skips the day when no attendance periods are scheduled.
        if ($scheduled == 0) {
            return;
        }

        $present = $scheduled
            - $this->markedMinutes($studentId, $date, 'A')
            - $this->markedMinutes($studentId, $date, 'H') * 0.5;

        $dayMinutes = $this->dayMinutes($studentId, $schoolId, $date, $scheduled);

        $stateValue = match (true) {
            $present >= $dayMinutes => '1.0',
            $present >= $dayMinutes / 2 => '0.5',
            default => '0.0',
        };

        $current = $this->one(
            'SELECT minutes_present, state_value FROM attendance_day WHERE student_id = :student AND school_date = :date',
            [':student' => $studentId, ':date' => $date]
        );

        if ($current === null) {
            $this->db->prepare(
                'INSERT INTO attendance_day (syear, student_id, school_date, minutes_present, state_value, marking_period_id)
                VALUES (:syear, :student, :date, :minutes, :state, :quarter)'
            )->execute([
                ':syear' => $this->syear,
                ':student' => $studentId,
                ':date' => $date,
                ':minutes' => (int) $present,
                ':state' => $stateValue,
                ':quarter' => $quarterId,
            ]);

            return;
        }

        if ((int) $current['minutes_present'] !== (int) $present
            || (float) $current['state_value'] !== (float) $stateValue) {
            $this->db->prepare(
                'UPDATE attendance_day SET minutes_present = :minutes, state_value = :state
                WHERE student_id = :student AND school_date = :date'
            )->execute([
                ':minutes' => (int) $present,
                ':state' => $stateValue,
                ':student' => $studentId,
                ':date' => $date,
            ]);
        }
    }

    private function scheduledMinutes(int $studentId, int $schoolId, string $date): float
    {
        $row = $this->one(
            "SELECT SUM(sp2.length) AS total
            FROM schedule s2
            JOIN course_periods cp2 ON s2.course_period_id = cp2.course_period_id AND s2.syear = cp2.syear
            JOIN course_period_school_periods cpsp2 ON cp2.course_period_id = cpsp2.course_period_id
            JOIN school_periods sp2 ON sp2.period_id = cpsp2.period_id
            JOIN attendance_calendar ac2 ON ac2.calendar_id = cp2.calendar_id
                AND ac2.school_id = s2.school_id AND ac2.syear = s2.syear
            WHERE s2.student_id = :student
            AND s2.syear = :syear
            AND s2.school_id = :school
            AND position(',0,' IN cp2.does_attendance) > 0
            AND ac2.school_date = :date1
            AND (CAST(:date2 AS DATE) BETWEEN s2.start_date AND s2.end_date
                OR (s2.end_date IS NULL AND CAST(:date3 AS DATE) >= s2.start_date))
            AND s2.marking_period_id IN (
                SELECT marking_period_id FROM school_marking_periods
                WHERE mp <> 'PRO' AND school_id = ac2.school_id
                AND ac2.school_date BETWEEN start_date AND end_date)
            AND (sp2.block IS NULL
                AND position(substring('UMTWHFS' FROM CAST(extract(DOW FROM ac2.school_date) + 1 AS int) FOR 1) IN cpsp2.days) > 0
                OR (sp2.block IS NOT NULL AND ac2.block = sp2.block))",
            [
                ':student' => $studentId,
                ':syear' => $this->syear,
                ':school' => $schoolId,
                ':date1' => $date,
                ':date2' => $date,
                ':date3' => $date,
            ]
        );

        return (float) ($row['total'] ?? 0);
    }

    private function markedMinutes(int $studentId, string $date, string $stateCode): float
    {
        $row = $this->one(
            'SELECT SUM(sp.length) AS total
            FROM attendance_period ap
            JOIN school_periods sp ON sp.period_id = ap.period_id
            JOIN attendance_codes ac ON ac.id = ap.attendance_code
            WHERE ap.student_id = :student AND ap.school_date = :date
            AND sp.syear = :syear AND ac.state_code = :state',
            [':student' => $studentId, ':date' => $date, ':syear' => $this->syear, ':state' => $stateCode]
        );

        return (float) ($row['total'] ?? 0);
    }

    /**
     * Minutes for a full day: the scheduled minutes, unless the school set
     * ATTENDANCE_FULL_DAY_MINUTES, in which case the student's calendar day
     * minutes are used (or that setting when the calendar day has none / 999).
     */
    private function dayMinutes(int $studentId, int $schoolId, string $date, float $scheduled): float
    {
        $setting = $this->one(
            "SELECT config_value FROM config
            WHERE title = 'ATTENDANCE_FULL_DAY_MINUTES' AND school_id IN (0, :school)
            ORDER BY school_id DESC LIMIT 1",
            [':school' => $schoolId]
        )['config_value'] ?? null;

        // Same test as RosarioSIS: unset, '' and '0' mean "not set".
        if ($setting === null || !(bool) $setting) {
            return $scheduled;
        }

        $calendarMinutes = $this->one(
            'SELECT ac.minutes
            FROM attendance_calendar ac
            WHERE ac.school_date = :date1 AND ac.school_id = :school AND ac.syear = :syear
            AND ac.calendar_id = (
                SELECT se.calendar_id FROM student_enrollment se
                WHERE se.student_id = :student AND se.school_id = :school2 AND se.syear = :syear2
                AND (CAST(:date2 AS DATE) BETWEEN se.start_date AND se.end_date
                    OR (se.end_date IS NULL AND CAST(:date3 AS DATE) >= se.start_date))
                LIMIT 1)',
            [
                ':date1' => $date,
                ':school' => $schoolId,
                ':syear' => $this->syear,
                ':student' => $studentId,
                ':school2' => $schoolId,
                ':syear2' => $this->syear,
                ':date2' => $date,
                ':date3' => $date,
            ]
        )['minutes'] ?? null;

        if ($calendarMinutes === null || !(bool) $calendarMinutes || (string) $calendarMinutes === '999') {
            return (float) $setting;
        }

        return (float) $calendarMinutes;
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }
}
