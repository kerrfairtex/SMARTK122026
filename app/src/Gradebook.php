<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Enter Grades: DepEd class record on RosarioSIS's own gradebook tables.
 *
 * - Components (Written Work, Performance Tasks, Quarterly Assessment) are
 *   gradebook_assignment_types with their weight in final_grade_percent.
 * - Activities are gradebook_assignments; scores are gradebook_grades.
 * - Posting writes student_report_card_grades and grades_completed the way
 *   Grades > Input Final Grades does.
 *
 * Which work counts follows RosarioSIS (FinalGradesGetAssignmentsPoints):
 * the class's or the course's activities of the main teacher in that
 * quarter; a missing score counts as 0 once the activity is due; a
 * negative score (excused) is left out.
 *
 * Secondary teachers work on the main teacher's gradebook, as in RosarioSIS.
 */
final class Gradebook
{
    public const TITLE_MAX = 100;

    public function __construct(
        private readonly PDO $db,
        private readonly int $staffId,
        private readonly int $syear
    ) {
    }

    /**
     * The teacher's classes that are graded (have a grading scale).
     *
     * @return list<array<string,mixed>>
     */
    public function classes(): array
    {
        return $this->classRows(null);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function ownedClass(int $coursePeriodId): ?array
    {
        return $this->classRows($coursePeriodId)[0] ?? null;
    }

    /**
     * Quarters of the class's term that take grades (or are current).
     *
     * @param array<string,mixed> $class
     * @return list<array<string,mixed>>
     */
    public function quarters(array $class): array
    {
        return $this->rows(
            "SELECT q.marking_period_id AS id, q.title, q.start_date, q.end_date,
                q.post_start_date, q.post_end_date
            FROM school_marking_periods q
            JOIN school_marking_periods term ON term.marking_period_id = :term
            WHERE q.mp = 'QTR' AND q.school_id = :school AND q.syear = :syear
            AND q.start_date >= term.start_date AND q.end_date <= term.end_date
            AND (q.does_grades = 'Y' OR CURRENT_DATE BETWEEN q.start_date AND q.end_date)
            ORDER BY q.start_date",
            [':term' => (int) $class['term_id'], ':school' => (int) $class['school_id'], ':syear' => $this->syear]
        );
    }

    /**
     * @param array<string,mixed> $class
     * @return list<array{id:int, title:string, weight:float}>
     */
    public function components(array $class): array
    {
        $rows = $this->rows(
            'SELECT assignment_type_id AS id, title, COALESCE(final_grade_percent, 0) AS weight
            FROM gradebook_assignment_types
            WHERE staff_id = :teacher AND course_id = :course
            ORDER BY sort_order IS NULL, sort_order, assignment_type_id',
            [':teacher' => (int) $class['teacher_id'], ':course' => (int) $class['course_id']]
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'weight' => (float) $row['weight'],
        ], $rows);
    }

    /**
     * Create the three DepEd components for the class's course, and turn on
     * weighted grades for the teacher so RosarioSIS's gradebook agrees.
     *
     * @param array<string,mixed> $class
     */
    public function setUpComponents(array $class, string $preset, int $quarterId): void
    {
        $weights = DepEdGrading::PRESETS[$preset]['weights'] ?? null;

        if ($weights === null) {
            throw new RuntimeException('Unknown learning area.');
        }

        if ($this->components($class) !== []) {
            return;
        }

        $teacherId = (int) $class['teacher_id'];
        $insert = $this->db->prepare(
            'INSERT INTO gradebook_assignment_types (staff_id, course_id, title, final_grade_percent, sort_order, created_mp)
            VALUES (:teacher, :course, :title, :weight, :sort, :quarter)'
        );

        $this->db->beginTransaction();

        try {
            foreach (DepEdGrading::COMPONENTS as $i => $title) {
                $insert->execute([
                    ':teacher' => $teacherId,
                    ':course' => (int) $class['course_id'],
                    ':title' => $title,
                    ':weight' => $weights[$i] / 100,
                    ':sort' => $i + 1,
                    ':quarter' => $quarterId,
                ]);
            }

            $update = $this->db->prepare(
                "UPDATE program_user_config SET value = 'Y'
                WHERE user_id = :teacher AND program = 'Gradebook' AND title = 'WEIGHT'"
            );
            $update->execute([':teacher' => $teacherId]);

            if ($update->rowCount() === 0) {
                $this->db->prepare(
                    "INSERT INTO program_user_config (user_id, program, title, value)
                    VALUES (:teacher, 'Gradebook', 'WEIGHT', 'Y')"
                )->execute([':teacher' => $teacherId]);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    /**
     * Activities that count for the class in this quarter.
     *
     * @param array<string,mixed> $class
     * @return list<array<string,mixed>>
     */
    public function activities(array $class, int $quarterId): array
    {
        return $this->rows(
            'SELECT ga.assignment_id AS id, ga.title, ga.points AS highest, ga.assignment_type_id AS component_id,
                ga.course_period_id IS NOT NULL AS this_class_only, ga.due_date,
                (SELECT count(*) FROM gradebook_grades gg
                    WHERE gg.assignment_id = ga.assignment_id AND gg.course_period_id = :cp2) AS scored
            FROM gradebook_assignments ga
            JOIN gradebook_assignment_types gt ON gt.assignment_type_id = ga.assignment_type_id
                AND gt.course_id = :course2
            WHERE ga.staff_id = :teacher AND ga.marking_period_id = :quarter
            AND (ga.course_period_id = :cp OR ga.course_id = :course)
            ORDER BY gt.sort_order IS NULL, gt.sort_order, ga.due_date NULLS LAST, ga.assignment_id',
            $this->activityParams($class, $quarterId)
        );
    }

    /**
     * @param array<string,mixed> $class
     * @return array<string,mixed>|null
     */
    public function activity(array $class, int $quarterId, int $activityId): ?array
    {
        foreach ($this->activities($class, $quarterId) as $activity) {
            if ((int) $activity['id'] === $activityId) {
                return $activity;
            }
        }

        return null;
    }

    /**
     * Problems with a new activity, as messages. Empty when valid.
     *
     * @param list<array{id:int, title:string, weight:float}> $components
     * @return list<string>
     */
    public static function validateActivity(array $components, int $componentId, string $title, string $highest): array
    {
        $errors = [];

        if (!in_array($componentId, array_column($components, 'id'), true)) {
            $errors[] = 'Please choose a component.';
        }

        if ($title === '') {
            $errors[] = 'Please enter a title, e.g. "Quiz 1".';
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $errors[] = 'The title can be at most ' . self::TITLE_MAX . ' characters.';
        }

        if (!preg_match('/^[1-9][0-9]{0,3}$/', $highest)) {
            $errors[] = 'The highest possible score must be a whole number from 1 to 9999.';
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $class
     */
    public function addActivity(array $class, int $quarterId, int $componentId, string $title, int $highest): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO gradebook_assignments (staff_id, marking_period_id, course_period_id, assignment_type_id, title, points)
            VALUES (:teacher, :quarter, :cp, :component, :title, :points)
            RETURNING assignment_id'
        );
        $statement->execute([
            ':teacher' => (int) $class['teacher_id'],
            ':quarter' => $quarterId,
            ':cp' => (int) $class['course_period_id'],
            ':component' => $componentId,
            ':title' => $title,
            ':points' => $highest,
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Deletes an activity of this class (not one shared by all sections of
     * the course) with its scores.
     *
     * @param array<string,mixed> $class
     */
    public function deleteActivity(array $class, int $quarterId, int $activityId): bool
    {
        $activity = $this->activity($class, $quarterId, $activityId);

        if ($activity === null || !$activity['this_class_only']) {
            return false;
        }

        $this->db->beginTransaction();

        try {
            $this->db->prepare('DELETE FROM gradebook_grades WHERE assignment_id = :id')
                ->execute([':id' => $activityId]);
            $this->db->prepare('DELETE FROM gradebook_assignments WHERE assignment_id = :id AND course_period_id = :cp')
                ->execute([':id' => $activityId, ':cp' => (int) $class['course_period_id']]);
            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return true;
    }

    /**
     * Students in the class during the quarter, with their score for one activity.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return list<array<string,mixed>>
     */
    public function scores(array $class, array $quarter, int $activityId): array
    {
        return $this->rows(
            'WITH ' . self::ROSTER . '
            SELECT r.student_id, r.last_name, r.first_name, r.left_on, gg.points
            FROM roster r
            LEFT JOIN gradebook_grades gg ON gg.student_id = r.student_id
                AND gg.assignment_id = :activity AND gg.course_period_id = :cp2
            ORDER BY r.last_name, r.first_name',
            $this->rosterParams($class, $quarter) + [':activity' => $activityId, ':cp2' => (int) $class['course_period_id']]
        );
    }

    /**
     * Problems with entered scores, keyed by student id. Empty when valid.
     * Blank means no score; "x" means excused.
     *
     * @param array<int|string,mixed> $scores
     * @return array<int,string>
     */
    public static function validateScores(array $scores, int $highest): array
    {
        $errors = [];

        foreach ($scores as $studentId => $value) {
            $value = is_string($value) ? trim($value) : '';

            if ($value === '' || strtolower($value) === 'x') {
                continue;
            }

            if (!preg_match('/^[0-9]{1,4}(\.[0-9]{1,2})?$/', $value) || (float) $value > $highest) {
                $errors[(int) $studentId] = 'Enter a score from 0 to ' . $highest . ', "x" if excused, or leave blank.';
            }
        }

        return $errors;
    }

    /**
     * Saves valid scores (see validateScores) for students on the roster.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @param array<int|string,mixed> $scores student_id => score
     * @return int Students saved.
     */
    public function saveScores(array $class, array $quarter, int $activityId, array $scores): int
    {
        $roster = array_map('intval', array_column($this->scores($class, $quarter, $activityId), 'student_id'));
        $cp = (int) $class['course_period_id'];
        $upsert = $this->db->prepare(
            'INSERT INTO gradebook_grades (student_id, course_period_id, assignment_id, points)
            VALUES (:student, :cp, :activity, :points)
            ON CONFLICT (student_id, assignment_id, course_period_id)
            DO UPDATE SET points = EXCLUDED.points, updated_at = CURRENT_TIMESTAMP'
        );
        $delete = $this->db->prepare(
            'DELETE FROM gradebook_grades WHERE student_id = :student AND course_period_id = :cp AND assignment_id = :activity'
        );
        $saved = 0;

        $this->db->beginTransaction();

        try {
            foreach ($scores as $studentId => $value) {
                $studentId = (int) $studentId;
                $value = is_string($value) ? strtolower(trim($value)) : '';

                if (!in_array($studentId, $roster, true)) {
                    continue;
                }

                $key = [':student' => $studentId, ':cp' => $cp, ':activity' => $activityId];

                if ($value === '') {
                    $delete->execute($key);
                } else {
                    // RosarioSIS marks an excused score with -1.
                    $upsert->execute($key + [':points' => $value === 'x' ? '-1' : $value]);
                }

                $saved++;
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $saved;
    }

    /**
     * The DepEd class record for the quarter.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return array{components:list<array<string,mixed>>, students:list<array<string,mixed>>, problems:list<string>}
     */
    public function classRecord(array $class, array $quarter): array
    {
        $components = $this->components($class);
        $activities = $this->activities($class, (int) $quarter['id']);
        $problems = [];

        if ($components !== []) {
            $weights = (int) round(array_sum(array_column($components, 'weight')) * 100);

            if ($weights !== 100) {
                $problems[] = 'The component weights add up to ' . $weights . '%, not 100%.';
            }
        }

        foreach ($components as $component) {
            if ($component['weight'] > 0 && !in_array($component['id'], array_map('intval', array_column($activities, 'component_id')), true)) {
                $problems[] = 'There is no ' . $component['title'] . ' activity yet this quarter.';
            }
        }

        $totals = [];

        foreach ($this->totals($class, $quarter) as $row) {
            $totals[(int) $row['student_id']][(int) $row['component_id']] = [(float) $row['score'], (float) $row['highest']];
        }

        $students = [];

        foreach ($this->postedGrades($class, $quarter) as $row) {
            $id = (int) $row['student_id'];
            $grade = DepEdGrading::grade(array_map(static fn (array $component): array => [
                'score' => $totals[$id][$component['id']][0] ?? 0.0,
                'highest' => $totals[$id][$component['id']][1] ?? 0.0,
                'weight' => $component['weight'],
            ], $components));

            $students[] = [
                'student_id' => $id,
                'name' => trim($row['last_name'] . ', ' . $row['first_name']),
                'left_on' => $row['left_on'],
                'grade' => $grade,
                'posted' => $row['grade_percent'] === null ? null : (float) $row['grade_percent'],
            ];
        }

        return ['components' => $components, 'students' => $students, 'problems' => $problems];
    }

    /**
     * Why scores can't be changed for this quarter, or '' when they can
     * (RosarioSIS Grades.php: current or future quarter, or school setting).
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     */
    public function scoresProblem(array $class, array $quarter, DateTimeImmutable $today): string
    {
        $day = $today->format('Y-m-d');

        if ((string) $quarter['end_date'] >= $day
            || $this->programConfig((int) $class['school_id'], 'GRADES_GRADEBOOK_TEACHER_ALLOW_EDIT') !== '') {
            return '';
        }

        return 'This quarter has ended, so its scores can no longer be changed.';
    }

    /**
     * Why grades can't be posted for this quarter, or '' when they can
     * (RosarioSIS Input Final Grades: inside the posting dates, or the
     * school lets teachers edit once posting has started).
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     */
    public function postProblem(array $class, array $quarter, DateTimeImmutable $today): string
    {
        $day = $today->format('Y-m-d');
        $start = $quarter['post_start_date'];
        $end = $quarter['post_end_date'];

        if ($start !== null && $end !== null && $day >= (string) $start && $day <= (string) $end) {
            return '';
        }

        if ($this->programConfig((int) $class['school_id'], 'GRADES_TEACHER_ALLOW_EDIT') !== ''
            && ($start === null || (string) $start <= $day)) {
            return '';
        }

        if ($start === null || $end === null) {
            return 'Grade posting is not open for this quarter. Please ask the registrar.';
        }

        return 'Grades for this quarter can be posted from ' . Format::date($start) . ' to ' . Format::date($end) . '.';
    }

    /**
     * Post the quarterly grades to the report card.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return int Students posted.
     */
    public function post(array $class, array $quarter): int
    {
        $record = $this->classRecord($class, $quarter);

        if ($record['problems'] !== []) {
            throw new RuntimeException($record['problems'][0]);
        }

        $scale = $this->scale((int) $class['grade_scale_id'], (int) $class['school_id']);
        $quarterId = (int) $quarter['id'];
        $credits = $this->rows('SELECT credit(:cp, :quarter) AS credits', [
            ':cp' => (int) $class['course_period_id'],
            ':quarter' => $quarterId,
        ])[0]['credits'];
        $existing = [];

        foreach ($this->rows(
            'SELECT student_id FROM student_report_card_grades
            WHERE course_period_id = :cp AND marking_period_id = :quarter AND syear = :syear AND school_id = :school',
            [':cp' => (int) $class['course_period_id'], ':quarter' => $quarterId, ':syear' => $this->syear, ':school' => (int) $class['school_id']]
        ) as $row) {
            $existing[(int) $row['student_id']] = true;
        }

        $posted = 0;

        $this->db->beginTransaction();

        try {
            foreach ($record['students'] as $student) {
                if ($student['grade'] === null) {
                    continue;
                }

                $percent = $student['grade']['quarterly'];
                $grade = self::scaleGrade($scale, $percent);

                if ($grade === null) {
                    throw new RuntimeException('The grading scale has no grade for ' . $percent . '. Please ask the registrar.');
                }

                $this->writeReportCardGrade($class, $quarterId, (int) $student['student_id'], $percent, $grade, $credits, isset($existing[(int) $student['student_id']]));
                $posted++;
            }

            if ($posted > 0 && $posted === count($record['students'])) {
                $this->db->prepare(
                    'INSERT INTO grades_completed (staff_id, marking_period_id, course_period_id)
                    VALUES (:teacher, :quarter, :cp)
                    ON CONFLICT (staff_id, marking_period_id, course_period_id) DO NOTHING'
                )->execute([
                    ':teacher' => (int) $class['teacher_id'],
                    ':quarter' => $quarterId,
                    ':cp' => (int) $class['course_period_id'],
                ]);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $posted;
    }

    /**
     * Highest grade on the scale whose break-off the percent reaches
     * (RosarioSIS _makeLetterGrade).
     *
     * @param list<array<string,mixed>> $scale Ordered by break_off, highest first.
     * @return array<string,mixed>|null
     */
    public static function scaleGrade(array $scale, int $percent): ?array
    {
        foreach ($scale as $grade) {
            if ($grade['break_off'] !== null && $percent >= (float) $grade['break_off']) {
                return $grade;
            }
        }

        return null;
    }

    /**
     * Same columns as Input Final Grades; an existing comment is kept.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $grade
     */
    private function writeReportCardGrade(array $class, int $quarterId, int $studentId, int $percent, array $grade, mixed $credits, bool $exists): void
    {
        $weighted = $grade['gpa_value'];
        $earned = $weighted !== null && (float) $weighted > 0 && (float) $weighted >= (float) $grade['gp_passing_value']
            ? $credits
            : '0';
        $values = [
            ':grade_id' => (int) $grade['id'],
            ':percent' => $percent,
            ':letter' => (string) $grade['title'],
            ':weighted' => $weighted,
            ':unweighted' => $grade['unweighted_gp'],
            ':scale' => $grade['gp_scale'],
            ':title' => (string) $class['subject'],
            ':attempted' => $credits,
            ':earned' => $earned,
            ':rank' => $class['does_class_rank'],
            ':student' => $studentId,
            ':cp' => (int) $class['course_period_id'],
            ':quarter' => $quarterId,
            ':syear' => $this->syear,
            ':school' => (int) $class['school_id'],
        ];

        if ($exists) {
            $this->db->prepare(
                'UPDATE student_report_card_grades SET report_card_grade_id = :grade_id, grade_percent = :percent,
                    grade_letter = :letter, weighted_gp = :weighted, unweighted_gp = :unweighted, gp_scale = :scale,
                    course_title = :title, credit_attempted = :attempted, credit_earned = :earned, class_rank = :rank,
                    updated_at = CURRENT_TIMESTAMP
                WHERE student_id = :student AND course_period_id = :cp AND marking_period_id = :quarter
                AND syear = :syear AND school_id = :school'
            )->execute($values);

            return;
        }

        $this->db->prepare(
            'INSERT INTO student_report_card_grades (syear, school_id, student_id, course_period_id, marking_period_id,
                report_card_grade_id, grade_percent, grade_letter, weighted_gp, unweighted_gp, gp_scale,
                course_title, credit_attempted, credit_earned, class_rank, credit_hours)
            VALUES (:syear, :school, :student, :cp, :quarter, :grade_id, :percent, :letter, :weighted, :unweighted,
                :scale, :title, :attempted, :earned, :rank, :hours)'
        )->execute($values + [':hours' => $class['credit_hours']]);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function scale(int $scaleId, int $schoolId): array
    {
        return $this->rows(
            'SELECT rcg.id, rcg.title, rcg.gpa_value, rcg.unweighted_gp, rcg.break_off, gs.gp_scale, gs.gp_passing_value
            FROM report_card_grades rcg
            JOIN report_card_grade_scales gs ON gs.id = rcg.grade_scale_id
            WHERE rcg.grade_scale_id = :scale AND rcg.syear = :syear AND rcg.school_id = :school
            ORDER BY rcg.break_off IS NULL, rcg.break_off DESC, rcg.sort_order IS NULL, rcg.sort_order',
            [':scale' => $scaleId, ':syear' => $this->syear, ':school' => $schoolId]
        );
    }

    /**
     * Students in the class at some point during the quarter, with the
     * dates RosarioSIS uses to decide which activities count for them.
     */
    private const ROSTER = "roster AS (
        SELECT DISTINCT ON (s.student_id) s.student_id, st.last_name, st.first_name,
            s.start_date AS schedule_start, s.end_date AS schedule_end,
            se.start_date AS enrolled_start, se.end_date AS enrolled_end,
            CASE WHEN s.end_date < CURRENT_DATE THEN s.end_date END AS left_on
        FROM schedule s
        JOIN students st ON st.student_id = s.student_id
        JOIN student_enrollment se ON se.student_id = s.student_id AND se.syear = s.syear
            AND se.school_id = s.school_id
            AND (se.start_date IS NULL OR se.start_date <= CAST(:q_end1 AS DATE))
            AND (se.end_date IS NULL OR se.end_date >= CAST(:q_start1 AS DATE))
        WHERE s.course_period_id = :roster_cp AND s.syear = :roster_syear
        AND s.start_date <= CAST(:q_end2 AS DATE)
        AND (s.end_date IS NULL OR s.end_date >= CAST(:q_start2 AS DATE))
        ORDER BY s.student_id, s.start_date DESC, se.start_date DESC NULLS LAST
    )";

    /**
     * Per student and component: score and highest possible score.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return list<array<string,mixed>>
     */
    private function totals(array $class, array $quarter): array
    {
        return $this->rows(
            'WITH ' . self::ROSTER . "
            SELECT r.student_id, ga.assignment_type_id AS component_id,
                sum(CASE WHEN gg.points < 0 THEN 0 ELSE COALESCE(gg.points, 0) END) AS score,
                sum(CASE WHEN gg.points < 0 THEN 0 ELSE ga.points END) AS highest
            FROM roster r
            JOIN gradebook_assignments ga ON ga.staff_id = :teacher AND ga.marking_period_id = :quarter
                AND (ga.course_period_id = :cp OR ga.course_id = :course)
            JOIN gradebook_assignment_types gt ON gt.assignment_type_id = ga.assignment_type_id
                AND gt.course_id = :course2
            LEFT JOIN gradebook_grades gg ON gg.student_id = r.student_id
                AND gg.assignment_id = ga.assignment_id AND gg.course_period_id = :cp2
            WHERE (gg.points IS NOT NULL
                OR (ga.assigned_date IS NULL OR CURRENT_DATE >= ga.assigned_date)
                    AND (ga.due_date IS NULL OR CURRENT_DATE >= ga.due_date)
                OR CURRENT_DATE > CAST(:q_end3 AS DATE))
            AND (gg.points IS NOT NULL
                OR ga.due_date IS NULL
                OR (ga.due_date >= r.schedule_start AND (r.schedule_end IS NULL OR ga.due_date <= r.schedule_end)
                    AND ga.due_date >= r.enrolled_start AND (r.enrolled_end IS NULL OR ga.due_date <= r.enrolled_end)))
            GROUP BY r.student_id, ga.assignment_type_id",
            $this->rosterParams($class, $quarter) + $this->activityParams($class, (int) $quarter['id']) + [
                ':q_end3' => (string) $quarter['end_date'],
            ]
        );
    }

    /**
     * Roster with any grade already on the report card.
     *
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return list<array<string,mixed>>
     */
    private function postedGrades(array $class, array $quarter): array
    {
        return $this->rows(
            'WITH ' . self::ROSTER . '
            SELECT r.student_id, r.last_name, r.first_name, r.left_on, g.grade_percent
            FROM roster r
            LEFT JOIN student_report_card_grades g ON g.student_id = r.student_id
                AND g.course_period_id = :cp AND g.marking_period_id = :quarter
            ORDER BY r.last_name, r.first_name',
            $this->rosterParams($class, $quarter) + [
                ':cp' => (int) $class['course_period_id'],
                ':quarter' => (int) $quarter['id'],
            ]
        );
    }

    /**
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return array<string,mixed>
     */
    private function rosterParams(array $class, array $quarter): array
    {
        return [
            ':roster_cp' => (int) $class['course_period_id'],
            ':roster_syear' => $this->syear,
            ':q_start1' => (string) $quarter['start_date'],
            ':q_start2' => (string) $quarter['start_date'],
            ':q_end1' => (string) $quarter['end_date'],
            ':q_end2' => (string) $quarter['end_date'],
        ];
    }

    /**
     * @param array<string,mixed> $class
     * @return array<string,int>
     */
    private function activityParams(array $class, int $quarterId): array
    {
        return [
            ':teacher' => (int) $class['teacher_id'],
            ':quarter' => $quarterId,
            ':cp' => (int) $class['course_period_id'],
            ':cp2' => (int) $class['course_period_id'],
            ':course' => (int) $class['course_id'],
            ':course2' => (int) $class['course_id'],
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function classRows(?int $coursePeriodId): array
    {
        $params = [':staff' => $this->staffId, ':staff2' => $this->staffId, ':syear' => $this->syear];
        $filter = '';

        if ($coursePeriodId !== null) {
            $filter = ' AND cp.course_period_id = :cp';
            $params[':cp'] = $coursePeriodId;
        }

        return $this->rows(
            'SELECT cp.course_period_id, cp.course_id, cp.school_id, cp.teacher_id, cp.grade_scale_id,
                cp.marking_period_id AS term_id, cp.does_class_rank, c.title AS subject,
                cp.short_name AS section, c.credit_hours
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            WHERE cp.syear = :syear AND cp.grade_scale_id IS NOT NULL
            AND (cp.teacher_id = :staff OR cp.secondary_teacher_id = :staff2)'
            . $filter . '
            ORDER BY c.title, cp.short_name',
            $params
        );
    }

    private function programConfig(int $schoolId, string $title): string
    {
        $rows = $this->rows(
            "SELECT value FROM program_config
            WHERE syear = :syear AND school_id = :school AND program = 'grades' AND title = :title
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
