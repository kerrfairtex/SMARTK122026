<?php
/**
 * Runs StudentRecords' SQL against the real RosarioSIS schema.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Loads rosariosis.sql (with its demo school,
 * student and teacher) into its own schema, smartcampus_records_test,
 * which is dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use PDO;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\Db;
use SmartCampus\App\StudentPages;
use SmartCampus\App\StudentRecords;
use SmartCampus\App\View;

final class AppStudentRecordsTest extends TestCase
{
    private const SCHEMA = 'smartcampus_records_test';
    private const SYEAR = 2026;

    /** Demo student from rosariosis.sql, and a second student added here. */
    private const STUDENT = 1;
    private const OTHER_STUDENT = 2;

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
        $root = dirname(__DIR__, 2);
        self::$db->exec("DROP SCHEMA IF EXISTS {$schema} CASCADE; CREATE SCHEMA {$schema};");
        self::$db->exec((string) file_get_contents($root . '/rosariosis.sql'));
        self::$db->exec(str_replace(
            'kerrfairtex.',
            $schema . '.',
            (string) file_get_contents($root . '/migrations/009_announcements.sql')
        ));

        self::seed();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== null) {
            self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE');
            self::$db = null;
        }
    }

    public function testEnrollment(): void
    {
        $this->assertSame(
            ['school_id' => 1, 'school' => 'BATU-BATU National High School', 'grade_level' => '6th'],
            $this->records()->enrollment()
        );
    }

    public function testHomeShowsGradeSectionAndAdviser(): void
    {
        // No advisory class yet: enrolled, but no section.
        $this->assertNull($this->records()->section());
        $this->assertSame(
            ['school_year' => '2026–2027', 'grade' => '6th', 'section' => '', 'adviser' => ''],
            StudentPages::enrolledIn($this->records(), self::SYEAR)
        );

        self::$db->exec("
            INSERT INTO course_subjects (syear, school_id, subject_id, title) VALUES (2026, 1, 900, 'Advisory');
            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES (2026, 900, 900, 1, 'Advisory 6th');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, marking_period_id, teacher_id) VALUES
                (2026, 1, 900, 900, 'Rosal', 'Rosal', 1, 2);
            INSERT INTO schedule (syear, school_id, student_id, start_date, end_date, course_id, course_period_id, marking_period_id) VALUES
                (2026, 1, 1, CURRENT_DATE - 10, NULL, 900, 900, 1)");

        try {
            $adviser = (string) self::$db->query("SELECT TRIM(first_name || ' ' || last_name) FROM staff WHERE staff_id = 2")->fetchColumn();
            $summary = StudentPages::enrolledIn($this->records(), self::SYEAR);
            $this->assertSame('Rosal', $summary['section']);
            $this->assertStringContainsString($adviser, $summary['adviser']);
            $this->assertNull((new StudentRecords(self::$db, self::OTHER_STUDENT, self::SYEAR))->section(), 'only their own section');

            $html = View::render('home', ['user' => ['first_name' => 'Kai'], 'menu' => [], 'overview' => null, 'enrolled' => $summary]);
            $this->assertStringContainsString("You're enrolled for SY 2026–2027", html_entity_decode($html, ENT_QUOTES));
            $this->assertStringContainsString('Rosal', $html);
        } finally {
            self::$db->exec('DELETE FROM schedule WHERE course_period_id = 900; DELETE FROM course_periods WHERE course_period_id = 900;
                DELETE FROM courses WHERE course_id = 900; DELETE FROM course_subjects WHERE subject_id = 900');
        }

        $this->assertNull(StudentPages::enrolledIn(new StudentRecords(self::$db, 999, self::SYEAR), self::SYEAR), 'not enrolled: no summary');
    }

    public function testReportCardHasOnlyThisStudentsGradesForThisYear(): void
    {
        $rows = $this->records()->reportCardGrades();

        $grades = array_map(
            static fn (array $r): string => $r['course_title'] . '|' . $r['mp_title'] . '|' . $r['grade_percent'],
            $rows
        );
        sort($grades);
        $this->assertSame(
            ['Math|Full Year|88.0', 'Math|Quarter 1|85.0', 'Math|Quarter 2|87.5', 'Science|Quarter 1|90.0'],
            $grades
        );
        $this->assertContains('Keep practising fractions.', array_column($rows, 'comment'));
    }

    public function testAttendanceTotalsCountPastSessionsOfThisStudent(): void
    {
        $this->assertSame(
            [
                ['title' => 'Absent', 'state_code' => 'A', 'sessions' => 1],
                ['title' => 'Present', 'state_code' => 'P', 'sessions' => 3],
                ['title' => 'Tardy', 'state_code' => 'P', 'sessions' => 1],
            ],
            self::sortedBy($this->records()->attendanceTotals(), ['title'])
        );
    }

    public function testAttendanceExceptionsLeaveOutPresentAndAreNewestFirst(): void
    {
        $rows = $this->records()->attendanceExceptions();

        $this->assertSame(['Tardy', 'Absent'], array_column($rows, 'code'));
        $this->assertSame('Math', $rows[1]['subject']);
        $this->assertSame('Period 1', $rows[1]['period']);
        $this->assertSame('Fever', $rows[1]['comment']);
    }

    public function testScheduleHasCurrentClassesInPeriodOrder(): void
    {
        $rows = $this->records()->schedule();

        $this->assertSame(['Math', 'Science'], array_column($rows, 'subject'));
        $this->assertSame('101', $rows[0]['room']);
        $this->assertSame('MTWHF', $rows[0]['days']);
        $this->assertSame('07:30', $rows[0]['start_time']);
        $this->assertSame('Teach', $rows[0]['teacher_first']);
    }

    public function testUpcomingEventsWithin60Days(): void
    {
        $this->assertSame(['Sports Fest'], array_column($this->records()->upcomingEvents(1), 'title'));
    }

    public function testPortalNotesPublishedToStudentsOnly(): void
    {
        $this->assertSame(['For students'], array_column($this->records()->portalNotes(1), 'title'));
    }

    public function testAnnouncementsPublishedAndNotExpired(): void
    {
        $this->assertSame(['Enrollment is open'], array_column($this->records()->announcements(), 'title'));
    }

    public function testOtherStudentSeesOnlyTheirOwnRecords(): void
    {
        $other = new StudentRecords(self::$db, self::OTHER_STUDENT, self::SYEAR);

        $this->assertSame(['Math|70.0'], array_map(
            static fn (array $r): string => $r['course_title'] . '|' . $r['grade_percent'],
            $other->reportCardGrades()
        ));
        $this->assertSame([['title' => 'Absent', 'state_code' => 'A', 'sessions' => 1]], $other->attendanceTotals());
        $this->assertSame(['Math'], array_column($other->schedule(), 'subject'));
    }

    private function records(): StudentRecords
    {
        return new StudentRecords(self::$db, self::STUDENT, self::SYEAR);
    }

    private static function seed(): void
    {
        // Demo data: school 1, year 2026, student 1 (grade id 7), teacher staff 2,
        // marking periods 1 FY, 4 Q1, 5 Q2, attendance codes 1 A, 2 P, 3 T, periods 4 and 5.
        self::$db->exec("
            INSERT INTO students (student_id, last_name, first_name, username) VALUES (2, 'Other', 'Olga', 'other');
            SELECT setval('students_student_id_seq', 2);
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date)
                VALUES (2026, 1, 2, 8, CURRENT_DATE - 30);

            UPDATE school_periods SET start_time = '07:30', end_time = '08:30' WHERE period_id = 4;

            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES
                (2026, 1, 1, 1, 'Math'), (2026, 2, 1, 1, 'Science'), (2026, 3, 1, 1, 'Old Club');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, marking_period_id, teacher_id, room) VALUES
                (2026, 1, 1, 1, 'Period 1 - Math', 'MATH', 1, 2, '101'),
                (2026, 1, 2, 2, 'Period 2 - Science', 'SCI', 1, 2, '102'),
                (2026, 1, 3, 3, 'Period 3 - Old Club', 'CLUB', 1, 2, NULL);
            INSERT INTO course_period_school_periods (course_period_id, period_id, days) VALUES
                (1, 4, 'MTWHF'), (2, 5, 'MWF'), (3, 6, 'F');

            INSERT INTO schedule (syear, school_id, student_id, start_date, end_date, course_id, course_period_id, marking_period_id) VALUES
                (2026, 1, 1, CURRENT_DATE - 60, NULL, 2, 2, 1),
                (2026, 1, 1, CURRENT_DATE - 60, NULL, 1, 1, 1),
                (2026, 1, 1, CURRENT_DATE - 60, CURRENT_DATE - 1, 3, 3, 1),
                (2026, 1, 2, CURRENT_DATE - 60, NULL, 1, 1, 1);

            INSERT INTO student_report_card_grades (syear, school_id, student_id, course_period_id, grade_percent, marking_period_id, course_title, comment) VALUES
                (2026, 1, 1, 1, 85, 4, 'Math', NULL),
                (2026, 1, 1, 1, 87.5, 5, 'Math', 'Keep practising fractions.'),
                (2026, 1, 1, 1, 88, 1, 'Math', NULL),
                (2026, 1, 1, 2, 90, 4, 'Science', NULL),
                (2025, 1, 1, 1, 60, 4, 'Math', 'Last year'),
                (2026, 1, 2, 1, 70, 4, 'Math', NULL);

            INSERT INTO attendance_period (student_id, school_date, period_id, attendance_code, course_period_id, comment) VALUES
                (1, CURRENT_DATE - 5, 4, 2, 1, NULL),
                (1, CURRENT_DATE - 4, 4, 2, 1, NULL),
                (1, CURRENT_DATE - 4, 5, 2, 2, NULL),
                (1, CURRENT_DATE - 3, 4, 1, 1, 'Fever'),
                (1, CURRENT_DATE - 2, 5, 3, 2, NULL),
                (1, CURRENT_DATE + 1, 4, 1, 1, 'Future: not counted'),
                (2, CURRENT_DATE - 3, 4, 1, 1, NULL);

            INSERT INTO calendar_events (syear, school_id, school_date, title) VALUES
                (2026, 1, CURRENT_DATE + 5, 'Sports Fest'),
                (2026, 1, CURRENT_DATE + 90, 'Too far ahead'),
                (2026, 1, CURRENT_DATE - 1, 'Already over');

            INSERT INTO portal_notes (school_id, syear, title, content, published_profiles, start_date, end_date) VALUES
                (1, 2026, 'For students', '<p>Hello</p>', ',0,1,', NULL, NULL),
                (1, 2026, 'Staff only', 'x', ',1,2,', NULL, NULL),
                (1, 2026, 'Expired', 'x', ',0,', CURRENT_DATE - 10, CURRENT_DATE - 1);
        ");

        self::$db->exec(sprintf(
            "INSERT INTO %s.announcements (title, body, is_published, expires_on) VALUES
                ('Enrollment is open', 'Visit the office.', TRUE, NULL),
                ('Draft', 'x', FALSE, NULL),
                ('Old', 'x', TRUE, CURRENT_DATE - 1)",
            self::SCHEMA
        ));
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param list<string> $keys
     * @return list<array<string,mixed>>
     */
    private static function sortedBy(array $rows, array $keys): array
    {
        usort($rows, static function (array $a, array $b) use ($keys): int {
            foreach ($keys as $key) {
                $order = strcmp((string) $a[$key], (string) $b[$key]);

                if ($order !== 0) {
                    return $order;
                }
            }

            return 0;
        });

        return $rows;
    }
}
