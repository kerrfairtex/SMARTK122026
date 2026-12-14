<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollment.fnc.php';

/**
 * Data for the DepEd school forms, from the same records as sf1.php and
 * sf2.php:
 * - SF1 School Register: learners of a grade or section;
 * - SF2 Daily Attendance: a section's month, from the attendance taken in
 *   its Advisory class ("x" absent, "T" tardy, blank present);
 * - SF9 Report Card: a learner's details and monthly attendance (grades
 *   come from StudentRecords and Sf9Grades).
 * Learners are listed males first, then females, each alphabetical.
 */
final class DepEdForms
{
    private const SEX_ORDER = ['M' => 0, 'F' => 1, '' => 2];

    /** @var array{school_id:int, syear:int} */
    private readonly array $context;

    public function __construct(private readonly Connection $conn)
    {
        $this->context = SmartCampusSchoolContext($conn);
    }

    public function syear(): int
    {
        return $this->context['syear'];
    }

    /**
     * @return array{name:string, id:string}
     */
    public function school(): array
    {
        $row = $this->rows(
            "SELECT COALESCE(title, '') AS name, COALESCE(school_number, '') AS id FROM schools WHERE id = $1 AND syear = $2",
            [$this->context['school_id'], $this->context['syear']]
        )[0] ?? ['name' => '', 'id' => ''];

        return ['name' => (string) $row['name'], 'id' => (string) $row['id']];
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
     * Sections by advisory class id; only those $adviserId advises when given.
     *
     * @return array<int,array{name:string, adviser:string, teacher_id:int, learners:int, grade_id:int, grade:string}>
     */
    public function sections(?int $adviserId): array
    {
        $sections = [];

        foreach ($this->gradeLevels() as $gradeId => $grade) {
            foreach (SmartCampusGradeSections($this->conn, $this->context, $gradeId) as $id => $section) {
                if ($adviserId === null || (int) $section['teacher_id'] === $adviserId) {
                    $sections[(int) $id] = [
                        'name' => (string) $section['name'],
                        'adviser' => (string) $section['adviser'],
                        'teacher_id' => (int) $section['teacher_id'],
                        'learners' => (int) $section['learners'],
                        'grade_id' => $gradeId,
                        'grade' => $grade,
                    ];
                }
            }
        }

        return $sections;
    }

    /**
     * SF1: learners enrolled in a grade this school year, optionally only one section.
     *
     * Mother tongue, IP, religion and parents come from the learner's
     * application (DepEd enrollment form answers, migration 025).
     *
     * @return list<array{student_id:int, lrn:string, name:string, sex:string, birth_date:string, age:string, address:string, guardian:string, relation:string, phone:string, mother_tongue:string, ip:string, religion:string, father:string, mother:string, last_name:string, first_name:string, middle_name:string, extension:string}>
     */
    public function register(int $gradeId, ?int $sectionId): array
    {
        $params = [$this->context['syear'], $this->context['school_id'], $gradeId];
        $sectionFilter = '';

        if ($sectionId !== null) {
            $params[] = $sectionId;
            $sectionFilter = 'AND EXISTS (SELECT 1 FROM schedule sec WHERE sec.student_id = s.student_id
                AND sec.course_period_id = $4 AND (sec.end_date IS NULL OR sec.end_date >= CURRENT_DATE))';
        }

        // Student fields first, falling back to the application they came from.
        $rows = $this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, s.middle_name, s.name_suffix, '
            . $this->studentFields() . ',
                (SELECT a.address FROM students_join_address sja JOIN address a ON a.address_id = sja.address_id
                    WHERE sja.student_id = s.student_id ORDER BY (sja.residence = \'Y\') DESC NULLS LAST, sja.id LIMIT 1) AS address,
                g.guardian, g.relation, g.phone,
                COALESCE(ea.mother_tongue, \'\') AS mother_tongue, COALESCE(ea.religion, \'\') AS religion,
                CASE WHEN ea.is_ip THEN COALESCE(NULLIF(ea.ip_group, \'\'), \'Yes\') ELSE \'\' END AS ip,
                COALESCE(ea.father_name, \'\') AS father, COALESCE(ea.mother_name, \'\') AS mother
            FROM students s
            JOIN student_enrollment se ON se.id = (
                SELECT id FROM student_enrollment
                WHERE student_id = s.student_id AND syear = $1 AND school_id = $2
                AND (end_date IS NULL OR end_date >= CURRENT_DATE)
                ORDER BY start_date DESC NULLS LAST, id DESC LIMIT 1)
            LEFT JOIN LATERAL (
                SELECT learner_ref_no, sex, birth_date, mother_tongue, religion, is_ip, ip_group, father_name, mother_name
                FROM enrollment_applications
                WHERE student_id = s.student_id ORDER BY id DESC LIMIT 1) ea ON true
            LEFT JOIN LATERAL (
                SELECT TRIM(p.first_name || \' \' || p.last_name) AS guardian, sjp.student_relation AS relation,
                    (SELECT value FROM people_join_contacts c WHERE c.person_id = p.person_id AND c.title = \'Phone\' ORDER BY c.id LIMIT 1) AS phone
                FROM students_join_people sjp JOIN people p ON p.person_id = sjp.person_id
                WHERE sjp.student_id = s.student_id
                ORDER BY (sjp.custody = \'Y\') DESC NULLS LAST, sjp.id LIMIT 1) g ON true
            WHERE se.grade_id = $3 ' . $sectionFilter,
            $params
        );

        $learners = [];

        foreach ($rows as $row) {
            $learner = $this->learnerBasics($row);
            $learners[] = $learner + [
                'address' => (string) $row['address'],
                'guardian' => (string) $row['guardian'],
                'relation' => (string) $row['relation'],
                'phone' => (string) $row['phone'],
                'mother_tongue' => (string) $row['mother_tongue'],
                'ip' => (string) $row['ip'],
                'religion' => (string) $row['religion'],
                'father' => (string) $row['father'],
                'mother' => (string) $row['mother'],
                // Separate name parts, in LIS order, for the LIS CSV.
                'last_name' => (string) $row['last_name'],
                'first_name' => (string) $row['first_name'],
                'middle_name' => (string) $row['middle_name'],
                'extension' => (string) $row['name_suffix'],
            ];
        }

        return self::sortBySex($learners);
    }

    /**
     * Learners enrolled today by grade and sex, the way LIS Quick Count asks
     * for them; Senior High also by track (Academic / Tech-Pro) from the
     * learner's application, '' when it wasn't recorded.
     *
     * @return list<array{grade:string, M:int, F:int, T:int, tracks:array<string,array{M:int, F:int, T:int}>}>
     */
    public function quickCount(): array
    {
        $grades = [];

        foreach ($this->gradeLevels() as $gradeId => $title) {
            $grades[$gradeId] = ['grade' => $title, 'M' => 0, 'F' => 0, 'T' => 0, 'tracks' => []];
        }

        foreach ($this->rows(
            'SELECT grade_id, gender, track, count(*) AS n FROM (
                SELECT se.grade_id, ' . $this->studentFields() . ', COALESCE(ea.shs_track, \'\') AS track
                FROM students s
                JOIN student_enrollment se ON se.id = (
                    SELECT id FROM student_enrollment
                    WHERE student_id = s.student_id AND syear = $1 AND school_id = $2
                    AND (end_date IS NULL OR end_date >= CURRENT_DATE)
                    ORDER BY start_date DESC NULLS LAST, id DESC LIMIT 1)
                LEFT JOIN LATERAL (
                    SELECT learner_ref_no, sex, birth_date, shs_track FROM enrollment_applications
                    WHERE student_id = s.student_id ORDER BY id DESC LIMIT 1) ea ON true
            ) x GROUP BY grade_id, gender, track',
            [$this->context['syear'], $this->context['school_id']]
        ) as $row) {
            $gradeId = (int) $row['grade_id'];

            if (!isset($grades[$gradeId])) {
                continue;
            }

            $sex = $row['gender'] === 'Male' ? 'M' : ($row['gender'] === 'Female' ? 'F' : null);
            $n = (int) $row['n'];
            $grade = &$grades[$gradeId];
            $grade['T'] += $n;

            if ($sex !== null) {
                $grade[$sex] += $n;
            }

            if (in_array($grade['grade'], BeefFields::SHS_GRADES, true)) {
                $track = isset(BeefFields::TRACKS[$row['track']]) ? (string) $row['track'] : '';
                $grade['tracks'][$track] ??= ['M' => 0, 'F' => 0, 'T' => 0];
                $grade['tracks'][$track]['T'] += $n;

                if ($sex !== null) {
                    $grade['tracks'][$track][$sex] += $n;
                }
            }

            unset($grade);
        }

        // Academic, Tech-Pro, then not recorded.
        $order = array_flip([...array_keys(BeefFields::TRACKS), '']);
        foreach ($grades as &$grade) {
            uksort($grade['tracks'], static fn ($a, $b): int => $order[(string) $a] <=> $order[(string) $b]);
        }
        unset($grade);

        return array_values($grades);
    }

    /**
     * SF2: school days of the month and each learner's marks.
     *
     * @return array{days:list<string>, learners:list<array{student_id:int, name:string, sex:string, marks:array<string,string>, absent:int, tardy:int}>, present:array<string,array{M:int, F:int, T:int}>}
     */
    public function attendance(int $sectionId, DateTimeImmutable $month): array
    {
        $first = $month->modify('first day of this month')->format('Y-m-d');
        $last = $month->modify('last day of this month')->format('Y-m-d');

        // School days from the section's calendar; Mon–Fri if the calendar is empty.
        $days = array_column($this->rows(
            'SELECT ac.school_date FROM attendance_calendar ac
            JOIN course_periods cp ON cp.calendar_id = ac.calendar_id
            WHERE cp.course_period_id = $1 AND ac.school_date BETWEEN $2 AND $3
            ORDER BY ac.school_date',
            [$sectionId, $first, $last]
        ), 'school_date');

        if ($days === []) {
            for ($day = new DateTimeImmutable($first); $day->format('Y-m-d') <= $last; $day = $day->modify('+1 day')) {
                if ((int) $day->format('N') <= 5) {
                    $days[] = $day->format('Y-m-d');
                }
            }
        }

        $learners = [];

        // Learners in the section at any time during the month.
        foreach ($this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, s.middle_name, s.name_suffix, ' . $this->studentFields() . '
            FROM students s
            LEFT JOIN LATERAL (
                SELECT learner_ref_no, sex, birth_date FROM enrollment_applications
                WHERE student_id = s.student_id ORDER BY id DESC LIMIT 1) ea ON true
            WHERE s.student_id IN (SELECT student_id FROM schedule WHERE course_period_id = $1
                AND start_date <= $3 AND (end_date IS NULL OR end_date >= $2))',
            [$sectionId, $first, $last]
        ) as $row) {
            $basics = $this->learnerBasics($row);
            $learners[$basics['student_id']] = [
                'student_id' => $basics['student_id'],
                'name' => $basics['name'],
                'sex' => $basics['sex'],
                'marks' => [],
            ];
        }

        // Absent = state code A; tardy = code "T" (present but late).
        foreach ($this->rows(
            "SELECT ap.student_id, ap.school_date,
                CASE WHEN ac.state_code = 'A' THEN 'x' WHEN UPPER(ac.short_name) = 'T' THEN 'T' ELSE '' END AS mark
            FROM attendance_period ap JOIN attendance_codes ac ON ac.id = ap.attendance_code
            WHERE ap.course_period_id = $1 AND ap.school_date BETWEEN $2 AND $3",
            [$sectionId, $first, $last]
        ) as $row) {
            if (isset($learners[(int) $row['student_id']]) && $row['mark'] !== '') {
                $learners[(int) $row['student_id']]['marks'][(string) $row['school_date']] = (string) $row['mark'];
            }
        }

        $present = [];

        foreach ($days as $day) {
            $present[$day] = ['M' => 0, 'F' => 0, 'T' => 0];

            foreach ($learners as $learner) {
                if (($learner['marks'][$day] ?? '') !== 'x') {
                    $present[$day]['T']++;

                    if ($learner['sex'] !== '') {
                        $present[$day][$learner['sex']]++;
                    }
                }
            }
        }

        $learners = array_map(static function (array $learner): array {
            $counts = array_count_values($learner['marks']);

            return $learner + ['absent' => $counts['x'] ?? 0, 'tardy' => $counts['T'] ?? 0];
        }, array_values($learners));

        return ['days' => $days, 'learners' => self::sortBySex($learners), 'present' => $present];
    }

    /**
     * Learners currently in a section, for choosing a report card.
     *
     * @return list<array{student_id:int, name:string, sex:string}>
     */
    public function sectionLearners(int $sectionId): array
    {
        $learners = [];

        foreach ($this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, s.middle_name, s.name_suffix, ' . $this->studentFields() . '
            FROM students s
            LEFT JOIN LATERAL (
                SELECT learner_ref_no, sex, birth_date FROM enrollment_applications
                WHERE student_id = s.student_id ORDER BY id DESC LIMIT 1) ea ON true
            WHERE s.student_id IN (SELECT student_id FROM schedule WHERE course_period_id = $1
                AND (end_date IS NULL OR end_date >= CURRENT_DATE))',
            [$sectionId]
        ) as $row) {
            $basics = $this->learnerBasics($row);
            $learners[] = ['student_id' => $basics['student_id'], 'name' => $basics['name'], 'sex' => $basics['sex']];
        }

        return self::sortBySex($learners);
    }

    /**
     * SF9 front page details for a learner in a section.
     *
     * @return array{student_id:int, lrn:string, name:string, sex:string, birth_date:string, age:string}|null
     */
    public function learner(int $studentId, int $sectionId): ?array
    {
        $row = $this->rows(
            'SELECT s.student_id, s.last_name, s.first_name, s.middle_name, s.name_suffix, ' . $this->studentFields() . '
            FROM students s
            LEFT JOIN LATERAL (
                SELECT learner_ref_no, sex, birth_date FROM enrollment_applications
                WHERE student_id = s.student_id ORDER BY id DESC LIMIT 1) ea ON true
            WHERE s.student_id = $1 AND EXISTS (SELECT 1 FROM schedule WHERE student_id = s.student_id
                AND course_period_id = $2 AND (end_date IS NULL OR end_date >= CURRENT_DATE))',
            [$studentId, $sectionId]
        )[0] ?? null;

        return $row === null ? null : $this->learnerBasics($row);
    }

    /**
     * Quarter ids of this school year, in date order.
     *
     * @return list<int>
     */
    public function quarterIds(): array
    {
        return array_map('intval', array_column($this->rows(
            "SELECT marking_period_id FROM school_marking_periods
            WHERE syear = $1 AND school_id = $2 AND mp = 'QTR' ORDER BY start_date, sort_order",
            [$this->context['syear'], $this->context['school_id']]
        ), 'marking_period_id'));
    }

    /**
     * SF9 attendance record: per month of the school year, school days so
     * far, days present and days absent (absent in the Advisory class).
     *
     * @return list<array{month:string, days:int, present:int, absent:int}>
     */
    public function monthlyAttendance(int $studentId, DateTimeImmutable $today): array
    {
        $rows = $this->rows(
            "WITH days AS (
                SELECT ac.school_date FROM attendance_calendar ac
                WHERE ac.syear = $1 AND ac.school_id = $2 AND ac.school_date <= $4
                AND ac.calendar_id = (SELECT calendar_id FROM attendance_calendars
                    WHERE syear = $1 AND school_id = $2
                    ORDER BY (default_calendar = 'Y') DESC NULLS LAST, calendar_id LIMIT 1)
            ), absent AS (
                SELECT DISTINCT ap.school_date FROM attendance_period ap
                JOIN attendance_codes ac ON ac.id = ap.attendance_code
                JOIN course_periods cp ON cp.course_period_id = ap.course_period_id
                JOIN courses c ON c.course_id = cp.course_id
                JOIN course_subjects cs ON cs.subject_id = c.subject_id
                WHERE ap.student_id = $3 AND ac.state_code = 'A' AND cs.title = $5 AND cp.syear = $1
            )
            SELECT to_char(d.school_date, 'YYYY-MM') AS month, count(*) AS days,
                count(a.school_date) AS absent
            FROM days d LEFT JOIN absent a ON a.school_date = d.school_date
            GROUP BY 1 ORDER BY 1",
            [$this->context['syear'], $this->context['school_id'], $studentId, $today->format('Y-m-d'), SMARTCAMPUS_ADVISORY]
        );

        return array_map(static fn (array $row): array => [
            'month' => (new DateTimeImmutable($row['month'] . '-01'))->format('M Y'),
            'days' => (int) $row['days'],
            'present' => (int) $row['days'] - (int) $row['absent'],
            'absent' => (int) $row['absent'],
        ], $rows);
    }

    /**
     * Months of the school year (June to May), "Y-m" => "F Y".
     *
     * @return array<string,string>
     */
    public function months(): array
    {
        $months = [];
        $end = new DateTimeImmutable(($this->context['syear'] + 1) . '-05-01');

        for ($month = new DateTimeImmutable($this->context['syear'] . '-06-01'); $month <= $end; $month = $month->modify('+1 month')) {
            $months[$month->format('Y-m')] = $month->format('F Y');
        }

        return $months;
    }

    /**
     * DepEd reports age as of the first Friday of June of the school year.
     */
    public static function age(string $birthDate, int $syear): string
    {
        $birth = DateTimeImmutable::createFromFormat('!Y-m-d', substr($birthDate, 0, 10));

        if ($birth === false) {
            return '';
        }

        $june1 = new DateTimeImmutable($syear . '-06-01');
        $firstFriday = $june1->format('N') === '5' ? $june1 : $june1->modify('next friday');

        return $birth > $firstFriday ? '' : (string) $birth->diff($firstFriday)->y;
    }

    /**
     * Males first, then females, then sex not recorded; each by name.
     *
     * @template T of array{sex:string, name:string}
     * @param list<T> $learners
     * @return list<T>
     */
    public static function sortBySex(array $learners): array
    {
        usort($learners, static fn (array $a, array $b): int =>
            [self::SEX_ORDER[$a['sex']] ?? 2, mb_strtolower($a['name'])] <=> [self::SEX_ORDER[$b['sex']] ?? 2, mb_strtolower($b['name'])]);

        return $learners;
    }

    /**
     * LRN, sex and birthdate columns (custom student fields), each falling
     * back to the enrollment application (alias ea).
     */
    private function studentFields(): string
    {
        $columns = SmartCampusStudentFieldColumns($this->conn);
        $field = fn (?string $column, string $fallback, string $alias): string => ($column
            ? 'COALESCE(NULLIF(s.' . pg_escape_identifier($this->conn, $column) . "::text, ''), ea." . $fallback . '::text)'
            : 'ea.' . $fallback . '::text') . ' AS ' . $alias;

        return implode(', ', [
            $field($columns['lrn'], 'learner_ref_no', 'lrn'),
            $field($columns['gender'], 'sex', 'gender'),
            $field($columns['birthdate'], 'birth_date', 'birthdate'),
        ]);
    }

    /**
     * @param array<string,mixed> $row
     * @return array{student_id:int, lrn:string, name:string, sex:string, birth_date:string, age:string}
     */
    private function learnerBasics(array $row): array
    {
        $birth = (string) $row['birthdate'];
        $name = trim($row['last_name'] . ', ' . $row['first_name'] . ' ' . (string) $row['name_suffix'])
            . ($row['middle_name'] ? ' ' . $row['middle_name'] : '');

        return [
            'student_id' => (int) $row['student_id'],
            'lrn' => (string) $row['lrn'],
            'name' => $name,
            'sex' => $row['gender'] === 'Male' ? 'M' : ($row['gender'] === 'Female' ? 'F' : ''),
            'birth_date' => $birth !== '' ? (string) date('m/d/Y', (int) strtotime($birth)) : '',
            'age' => $birth !== '' ? self::age($birth, $this->context['syear']) : '',
        ];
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
