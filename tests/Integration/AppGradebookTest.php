<?php
/**
 * Runs Enter Grades' SQL (Gradebook) against the real RosarioSIS schema.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Loads rosariosis.sql into its own schema,
 * smartcampus_grades_test, which is dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\Db;
use SmartCampus\App\Gradebook;

final class AppGradebookTest extends TestCase
{
    private const SCHEMA = 'smartcampus_grades_test';
    private const SYEAR = 2026;
    private const TEACHER = 2;        // Math (main), English (secondary).
    private const OTHER_TEACHER = 4;  // English (main), History.
    private const CURRENT_QUARTER = 5;
    private const PAST_QUARTER = 4;

    private static ?PDO $db = null;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('TEST_DB_HOST') ?: '';

        if ($host === '') {
            self::markTestSkipped('Set TEST_DB_HOST (and TEST_DB_*) to run integration tests against a test database.');
        }

        self::$db = Db::connect(
            $host,
            getenv('TEST_DB_PORT') ?: '5432',
            getenv('TEST_DB_NAME') ?: 'postgres',
            getenv('TEST_DB_USER') ?: 'postgres',
            getenv('TEST_DB_PASSWORD') ?: '',
            getenv('TEST_DB_SSLMODE') ?: 'prefer',
            self::SCHEMA
        );

        $schema = self::SCHEMA;
        self::$db->exec("DROP SCHEMA IF EXISTS {$schema} CASCADE; CREATE SCHEMA {$schema};");
        self::$db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/rosariosis.sql'));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== null) {
            self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE');
            self::$db = null;
        }
    }

    protected function setUp(): void
    {
        self::$db->exec('TRUNCATE gradebook_grades, gradebook_assignments, gradebook_assignment_types, grades_completed,
            student_report_card_grades, schedule, course_period_school_periods, course_periods, courses CASCADE');
        self::$db->exec("DELETE FROM program_user_config WHERE program = 'Gradebook'");
        self::$db->exec("UPDATE program_config SET value = NULL
            WHERE program = 'grades' AND title IN ('GRADES_TEACHER_ALLOW_EDIT', 'GRADES_GRADEBOOK_TEACHER_ALLOW_EDIT')");
        self::seed();
    }

    public function testGradedClassesAreTheTeachersOwn(): void
    {
        $gradebook = $this->gradebook(self::TEACHER);

        $this->assertSame(['English', 'Math'], array_column($gradebook->classes(), 'subject'), 'History has no grading scale');
        $this->assertNull($gradebook->ownedClass(3));
        $this->assertSame(
            ['Quarter 1', 'Quarter 2', 'Quarter 3', 'Quarter 4'],
            array_column($gradebook->quarters($gradebook->ownedClass(1)), 'title')
        );
    }

    public function testSetUpComponentsOnce(): void
    {
        $gradebook = $this->gradebook(self::TEACHER);
        $math = $gradebook->ownedClass(1);

        $gradebook->setUpComponents($math, 'math-science', self::CURRENT_QUARTER);
        $gradebook->setUpComponents($math, 'languages', self::CURRENT_QUARTER);

        $this->assertSame(
            [['title' => 'Written Work', 'weight' => 0.4], ['title' => 'Performance Tasks', 'weight' => 0.4], ['title' => 'Quarterly Assessment', 'weight' => 0.2]],
            array_map(static fn (array $c): array => ['title' => $c['title'], 'weight' => $c['weight']], $gradebook->components($math))
        );
        $this->assertSame(
            [['user_id' => self::TEACHER, 'value' => 'Y']],
            self::fetchAll("SELECT user_id, value FROM program_user_config WHERE program = 'Gradebook' AND title = 'WEIGHT'")
        );

        $this->expectException(RuntimeException::class);
        $gradebook->setUpComponents($gradebook->ownedClass(2), 'nonsense', self::CURRENT_QUARTER);
    }

    public function testSecondaryTeacherWorksOnTheMainTeachersGradebook(): void
    {
        $gradebook = $this->gradebook(self::TEACHER);
        $english = $gradebook->ownedClass(2);
        $gradebook->setUpComponents($english, 'languages', self::CURRENT_QUARTER);
        $id = $gradebook->addActivity($english, self::CURRENT_QUARTER, $gradebook->components($english)[0]['id'], 'Essay', 20);

        $this->assertSame([['staff_id' => self::OTHER_TEACHER]], self::fetchAll('SELECT DISTINCT staff_id FROM gradebook_assignment_types'));
        $this->assertSame([['staff_id' => self::OTHER_TEACHER, 'course_period_id' => 2]], self::fetchAll(
            'SELECT staff_id, course_period_id FROM gradebook_assignments WHERE assignment_id = ' . $id
        ));
    }

    public function testScoresRosterOnlyExcusedAndBlank(): void
    {
        [$gradebook, $math, $quarter, $ids] = $this->mathWithActivities();

        $this->assertSame(
            [2 => 'Enter a score from 0 to 10, "x" if excused, or leave blank.', 3 => 'Enter a score from 0 to 10, "x" if excused, or leave blank.'],
            Gradebook::validateScores([1 => '8.5', 2 => '11', 3 => 'abc', 4 => '', 5 => 'X'], 10)
        );

        $saved = $gradebook->saveScores($math, $quarter, $ids['quiz'], [1 => '8', 2 => 'x', 3 => '5', 4 => '9']);
        $this->assertSame(3, $saved, 'Dan (4) is not in Math');
        $this->assertSame(
            [['student_id' => 1, 'points' => '8.00'], ['student_id' => 2, 'points' => '-1.00'], ['student_id' => 3, 'points' => '5.00']],
            self::fetchAll('SELECT student_id, points::text AS points FROM gradebook_grades ORDER BY student_id')
        );

        $gradebook->saveScores($math, $quarter, $ids['quiz'], [3 => ' ']);
        $this->assertSame([1, 2], array_column(self::fetchAll('SELECT student_id FROM gradebook_grades ORDER BY 1'), 'student_id'));
    }

    public function testClassRecordMatchesDepEdAndRosarioSis(): void
    {
        [$gradebook, $math, $quarter, $ids] = $this->mathWithActivities();
        $gradebook->saveScores($math, $quarter, $ids['quiz'], [1 => '8', 2 => 'x']);
        $gradebook->saveScores($math, $quarter, $ids['project'], [1 => '15', 2 => '20']);
        $gradebook->saveScores($math, $quarter, $ids['exam'], [1 => '40', 2 => '25']);

        $record = $gradebook->classRecord($math, $quarter);
        $this->assertSame([], $record['problems']);
        $byName = array_column($record['students'], 'grade', 'name');

        // Student: WW 8/10, PT 15/20, QA 40/50 at 40/40/20 -> 32 + 30 + 16 = 78 -> 86.
        $this->assertSame([80.0, 75.0, 80.0], $byName['Student, Student']['ps']);
        $this->assertSame(78.0, $byName['Student, Student']['initial']);
        $this->assertSame(86, $byName['Student, Student']['quarterly']);

        // Bea: excused from all Written Work -> PT 100 x .4 + QA 50 x .2 = 50 over weight .6 -> 83.33 -> 89.
        $this->assertSame([null, 100.0, 50.0], $byName['B, Bea']['ps']);
        $this->assertSame(83.33, $byName['B, Bea']['initial']);
        $this->assertSame(89, $byName['B, Bea']['quarterly']);

        // Carl: no scores yet; due work counts as 0 -> 60.
        $this->assertSame(0.0, $byName['C, Carl']['initial']);
        $this->assertSame(60, $byName['C, Carl']['quarterly']);

        // RosarioSIS (FinalGradesQtrOrProCalculate, weighted): sum(points/total x weight) / sum(weights).
        $rosario = static fn (array $parts): float => round(
            array_sum(array_map(static fn (array $p): float => $p[0] / $p[1] * $p[2], $parts))
            / array_sum(array_column($parts, 2)) * 100,
            1
        );
        $this->assertSame($rosario([[8, 10, .4], [15, 20, .4], [40, 50, .2]]), round($byName['Student, Student']['initial'], 1));
        $this->assertSame($rosario([[20, 20, .4], [25, 50, .2]]), round($byName['B, Bea']['initial'], 1));
    }

    public function testMissingComponentAndWeightsAreProblems(): void
    {
        $gradebook = $this->gradebook(self::TEACHER);
        $math = $gradebook->ownedClass(1);
        $quarter = $this->quarter($gradebook, $math, self::CURRENT_QUARTER);
        $gradebook->setUpComponents($math, 'math-science', self::CURRENT_QUARTER);
        $gradebook->addActivity($math, self::CURRENT_QUARTER, $gradebook->components($math)[0]['id'], 'Quiz', 10);
        self::$db->exec("UPDATE gradebook_assignment_types SET final_grade_percent = 0.3 WHERE title = 'Written Work'");

        $this->assertSame([
            'The component weights add up to 90%, not 100%.',
            'There is no Performance Tasks activity yet this quarter.',
            'There is no Quarterly Assessment activity yet this quarter.',
        ], $gradebook->classRecord($math, $quarter)['problems']);

        $this->expectException(RuntimeException::class);
        $gradebook->post($math, $quarter);
    }

    public function testPostWritesReportCardLikeInputFinalGrades(): void
    {
        [$gradebook, $math, $quarter, $ids] = $this->mathWithActivities();
        $gradebook->saveScores($math, $quarter, $ids['quiz'], [1 => '8', 2 => '10', 3 => '0']);
        $gradebook->saveScores($math, $quarter, $ids['project'], [1 => '15', 2 => '20', 3 => '0']);
        $gradebook->saveScores($math, $quarter, $ids['exam'], [1 => '40', 2 => '50', 3 => '0']);

        $this->assertSame(3, $gradebook->post($math, $quarter));
        $this->assertSame(
            [
                ['student_id' => 1, 'grade_percent' => '86.0', 'grade_letter' => 'B', 'weighted_gp' => '3.00', 'gp_scale' => '4.00', 'course_title' => 'Math', 'credit_earned' => '0.25'],
                ['student_id' => 2, 'grade_percent' => '100.0', 'grade_letter' => 'A+', 'weighted_gp' => '4.00', 'gp_scale' => '4.00', 'course_title' => 'Math', 'credit_earned' => '0.25'],
                // 60 reaches the demo scale's D- break-off (60), as in RosarioSIS.
                ['student_id' => 3, 'grade_percent' => '60.0', 'grade_letter' => 'D-', 'weighted_gp' => '0.75', 'gp_scale' => '4.00', 'course_title' => 'Math', 'credit_earned' => '0.25'],
            ],
            self::fetchAll('SELECT student_id, grade_percent::text AS grade_percent, grade_letter, weighted_gp::text AS weighted_gp,
                gp_scale::text AS gp_scale, course_title, round(credit_earned, 2)::text AS credit_earned
                FROM student_report_card_grades WHERE marking_period_id = 5 ORDER BY student_id')
        );
        $this->assertSame([['staff_id' => self::TEACHER, 'marking_period_id' => 5, 'course_period_id' => 1]],
            self::fetchAll('SELECT staff_id, marking_period_id, course_period_id FROM grades_completed'));

        // Posting again updates the grade and keeps a registrar's comment.
        self::$db->exec("UPDATE student_report_card_grades SET comment = 'Keep it up' WHERE student_id = 1");
        $gradebook->saveScores($math, $quarter, $ids['exam'], [1 => '50']);
        $gradebook->post($math, $quarter);
        // Exam now 50/50: 32 + 30 + 20 = 82 -> 88.
        $this->assertSame([['grade_percent' => '88.0', 'comment' => 'Keep it up', 'count' => 1]], self::fetchAll(
            'SELECT grade_percent::text AS grade_percent, comment, count(*) OVER () AS count
            FROM student_report_card_grades WHERE student_id = 1'
        ));
        $this->assertSame(88, $gradebook->classRecord($math, $quarter)['students'][2]['grade']['quarterly']);
    }

    public function testEditAndPostingWindows(): void
    {
        $gradebook = $this->gradebook(self::TEACHER);
        $math = $gradebook->ownedClass(1);
        $today = new DateTimeImmutable('today');
        $current = $this->quarter($gradebook, $math, self::CURRENT_QUARTER);
        $past = $this->quarter($gradebook, $math, self::PAST_QUARTER);

        $this->assertSame('', $gradebook->scoresProblem($math, $current, $today));
        $this->assertStringContainsString('has ended', $gradebook->scoresProblem($math, $past, $today));
        self::$db->exec("UPDATE program_config SET value = 'Y' WHERE title = 'GRADES_GRADEBOOK_TEACHER_ALLOW_EDIT'");
        $this->assertSame('', $gradebook->scoresProblem($math, $past, $today));

        // Current quarter's posting window is open (seeded around today); the past one's closed.
        $this->assertSame('', $gradebook->postProblem($math, $current, $today));
        $this->assertStringContainsString('can be posted from', $gradebook->postProblem($math, $past, $today));
        self::$db->exec("UPDATE program_config SET value = 'Y' WHERE title = 'GRADES_TEACHER_ALLOW_EDIT'");
        $this->assertSame('', $gradebook->postProblem($math, $past, $today), 'school lets teachers edit after posting starts');

        $notOpen = ['post_start_date' => null, 'post_end_date' => null] + $current;
        self::$db->exec("UPDATE program_config SET value = NULL WHERE title = 'GRADES_TEACHER_ALLOW_EDIT'");
        $this->assertStringContainsString('not open', $gradebook->postProblem($math, $notOpen, $today));
    }

    public function testActivitiesSharedByAllSectionsCountButCannotBeDeletedHere(): void
    {
        [$gradebook, $math, $quarter, $ids] = $this->mathWithActivities();
        $typeId = $gradebook->components($math)[0]['id'];
        self::$db->exec("INSERT INTO gradebook_assignments (staff_id, marking_period_id, course_id, assignment_type_id, title, points)
            VALUES (2, 5, 1, {$typeId}, 'Shared quiz', 5)");
        $shared = (int) self::fetchAll("SELECT assignment_id FROM gradebook_assignments WHERE title = 'Shared quiz'")[0]['assignment_id'];

        $this->assertContains('Shared quiz', array_column($gradebook->activities($math, self::CURRENT_QUARTER), 'title'));
        $this->assertFalse($gradebook->deleteActivity($math, self::CURRENT_QUARTER, $shared));
        $this->assertNull($this->gradebook(self::OTHER_TEACHER)->ownedClass(1), 'another teacher cannot open Math at all');

        $gradebook->saveScores($math, $quarter, $ids['quiz'], [1 => '8']);
        $this->assertTrue($gradebook->deleteActivity($math, self::CURRENT_QUARTER, $ids['quiz']));
        $this->assertSame([], self::fetchAll('SELECT 1 FROM gradebook_grades WHERE assignment_id = ' . $ids['quiz']));
    }

    /**
     * @return array{0:Gradebook, 1:array<string,mixed>, 2:array<string,mixed>, 3:array<string,int>}
     */
    private function mathWithActivities(): array
    {
        $gradebook = $this->gradebook(self::TEACHER);
        $math = $gradebook->ownedClass(1);
        $gradebook->setUpComponents($math, 'math-science', self::CURRENT_QUARTER);
        [$ww, $pt, $qa] = array_column($gradebook->components($math), 'id');

        return [$gradebook, $math, $this->quarter($gradebook, $math, self::CURRENT_QUARTER), [
            'quiz' => $gradebook->addActivity($math, self::CURRENT_QUARTER, $ww, 'Quiz 1', 10),
            'project' => $gradebook->addActivity($math, self::CURRENT_QUARTER, $pt, 'Project', 20),
            'exam' => $gradebook->addActivity($math, self::CURRENT_QUARTER, $qa, 'Quarterly exam', 50),
        ]];
    }

    /**
     * @param array<string,mixed> $class
     * @return array<string,mixed>
     */
    private function quarter(Gradebook $gradebook, array $class, int $id): array
    {
        foreach ($gradebook->quarters($class) as $quarter) {
            if ((int) $quarter['id'] === $id) {
                return $quarter;
            }
        }

        $this->fail('Quarter ' . $id . ' not found');
    }

    private function gradebook(int $staffId): Gradebook
    {
        return new Gradebook(self::$db, $staffId, self::SYEAR);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function fetchAll(string $sql): array
    {
        return array_map(static fn (array $row): array => array_map(
            static fn ($value) => is_string($value) && preg_match('/^-?[0-9]+$/', $value) ? (int) $value : $value,
            $row
        ), self::$db->query($sql)->fetchAll());
    }

    private static function seed(): void
    {
        // Q1 (4) closed, Q2 (5) current with posting open, Q3/Q4 later; all within the full year (1).
        self::$db->exec("
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 200, end_date = CURRENT_DATE + 200 WHERE marking_period_id = 1;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 200, end_date = CURRENT_DATE + 30 WHERE marking_period_id = 2;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE + 31, end_date = CURRENT_DATE + 200 WHERE marking_period_id = 3;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 200, end_date = CURRENT_DATE - 31,
                post_start_date = CURRENT_DATE - 35, post_end_date = CURRENT_DATE - 31 WHERE marking_period_id = 4;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 30, end_date = CURRENT_DATE + 30,
                post_start_date = CURRENT_DATE - 1, post_end_date = CURRENT_DATE + 30 WHERE marking_period_id = 5;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE + 31, end_date = CURRENT_DATE + 100 WHERE marking_period_id = 6;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE + 101, end_date = CURRENT_DATE + 200 WHERE marking_period_id = 7;

            INSERT INTO staff (syear, staff_id, title, first_name, last_name, username, profile)
                VALUES (2026, 4, 'Mr.', 'Other', 'Teacher', 'other', 'teacher') ON CONFLICT (staff_id) DO NOTHING;
            INSERT INTO students (student_id, last_name, first_name, username) VALUES
                (2, 'B', 'Bea', 'bea'), (3, 'C', 'Carl', 'carl'), (4, 'D', 'Dan', 'dan')
                ON CONFLICT (student_id) DO NOTHING;
            DELETE FROM student_enrollment WHERE student_id IN (2, 3, 4);
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id) VALUES
                (2026, 1, 2, 8, CURRENT_DATE - 200, 1), (2026, 1, 3, 8, CURRENT_DATE - 200, 1), (2026, 1, 4, 8, CURRENT_DATE - 200, 1);
            UPDATE student_enrollment SET start_date = CURRENT_DATE - 200 WHERE student_id = 1;

            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES
                (2026, 1, 1, 1, 'Math'), (2026, 2, 1, 1, 'English'), (2026, 3, 1, 1, 'History');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, mp,
                marking_period_id, teacher_id, secondary_teacher_id, grade_scale_id, credits, does_class_rank) VALUES
                (2026, 1, 1, 1, 'Math', 'M7', 'FY', 1, 2, NULL, 1, 1, 'Y'),
                (2026, 1, 2, 2, 'English', 'E7', 'FY', 1, 4, 2, 1, 1, NULL),
                (2026, 1, 3, 3, 'History', 'H7', 'FY', 1, 4, NULL, NULL, 1, NULL);
            INSERT INTO schedule (syear, school_id, student_id, start_date, course_id, course_period_id, marking_period_id) VALUES
                (2026, 1, 1, CURRENT_DATE - 60, 1, 1, 1), (2026, 1, 2, CURRENT_DATE - 60, 1, 1, 1), (2026, 1, 3, CURRENT_DATE - 60, 1, 1, 1),
                (2026, 1, 1, CURRENT_DATE - 60, 2, 2, 1), (2026, 1, 4, CURRENT_DATE - 60, 3, 3, 1);
        ");
    }
}
