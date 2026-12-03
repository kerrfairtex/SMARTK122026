<?php
/**
 * Runs the teacher pages' SQL (TeacherRecords, AttendanceTaker,
 * DailyAttendance, ClassAnnouncements) against the real RosarioSIS schema.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Loads rosariosis.sql into its own schema,
 * smartcampus_teacher_test, which is dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\AttendanceTaker;
use SmartCampus\App\ClassAnnouncements;
use SmartCampus\App\Db;
use SmartCampus\App\TeacherRecords;

final class AppTeacherTest extends TestCase
{
    private const SCHEMA = 'smartcampus_teacher_test';
    private const SYEAR = 2026;
    private const TEACHER = 2;        // Demo teacher: Math (main), English (secondary).
    private const OTHER_TEACHER = 4;  // English (main), History.

    /** Attendance codes from rosariosis.sql. */
    private const ABSENT = 1;
    private const PRESENT = 2;
    private const TARDY = 3;
    private const EXCUSED_OFFICIAL = 4;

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
            (string) file_get_contents($root . '/migrations/015_class_announcements.sql')
        ));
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
        self::$db->exec('TRUNCATE class_announcements, attendance_completed, attendance_day, attendance_period,
            schedule, course_period_school_periods, course_periods, courses, attendance_calendar CASCADE');
        self::$db->exec("DELETE FROM program_config WHERE program = 'attendance' AND title = 'TEST'");
        self::$db->exec("UPDATE config SET config_value = '0' WHERE title = 'ATTENDANCE_FULL_DAY_MINUTES'");
        self::$db->exec('UPDATE schools SET number_days_rotation = NULL');
        self::$db->exec("UPDATE program_config SET value = NULL WHERE title = 'ATTENDANCE_EDIT_DAYS_AFTER'");
        self::seed();
    }

    public function testTeacherSeesOwnAndSecondaryClassesOnly(): void
    {
        $records = new TeacherRecords(self::$db, self::TEACHER, self::SYEAR);
        $classes = $records->classes();

        $this->assertSame(['English', 'Math'], array_column($classes, 'subject'));
        $this->assertSame([2, 3], array_map('intval', array_column($classes, 'students')));
        $this->assertNotNull($records->ownedClass(2));
        $this->assertNull($records->ownedClass(3));
    }

    public function testStudentListFiltersAndSearch(): void
    {
        $records = new TeacherRecords(self::$db, self::TEACHER, self::SYEAR);

        $this->assertSame(['Bea', 'Carl', 'Student'], array_column($records->students(null, ''), 'first_name'));
        $this->assertSame(['Bea', 'Student'], array_column($records->students(2, ''), 'first_name'));
        $this->assertSame(['Bea'], array_column($records->students(null, 'bea'), 'first_name'));
        $this->assertSame(['Bea'], array_column($records->students(null, '1234567'), 'first_name'));
        $this->assertSame('123456789012', $records->students(null, 'bea')[0]['lrn']);
        // Dan is only in another teacher's class.
        $this->assertSame([], $records->students(null, 'dan'));
        // LIKE wildcards in the search are taken literally.
        $this->assertSame([], $records->students(null, '%'));
    }

    public function testMeetingsAreOwnAttendanceClassesOnASchoolDay(): void
    {
        $taker = $this->taker(self::TEACHER);

        $this->assertSame(['Math', 'English'], array_column($taker->meetings(self::day(0)), 'subject'));
        $this->assertSame([], $taker->meetings(self::day(-3)), 'not a school day');
        $this->assertNull($taker->meeting(self::day(0), 3, 6), 'History is not theirs');
        $this->assertNull($taker->meeting(self::day(0), 1, 5), 'Math does not meet in period 5');
    }

    public function testDateRules(): void
    {
        $taker = $this->taker(self::TEACHER);
        $today = new DateTimeImmutable(self::day(0));

        $this->assertSame('', $taker->dateProblem(1, self::day(0), $today));
        $this->assertSame('', $taker->dateProblem(1, self::day(-1), $today));
        $this->assertStringContainsString('future', $taker->dateProblem(1, self::day(1), $today));
        $this->assertStringContainsString('closed quarter', $taker->dateProblem(1, self::day(-40), $today));
        $this->assertStringContainsString('valid date', $taker->dateProblem(1, '2026-02-30', $today));

        self::$db->exec("UPDATE program_config SET value = '0' WHERE title = 'ATTENDANCE_EDIT_DAYS_AFTER'");
        $this->assertSame('', $taker->dateProblem(1, self::day(-1), $today), '0 means no limit');

        self::$db->exec("UPDATE program_config SET value = '1' WHERE title = 'ATTENDANCE_EDIT_DAYS_AFTER'");
        $this->assertSame('', $taker->dateProblem(1, self::day(-1), $today));
        $this->assertStringContainsString('1 days back', $taker->dateProblem(1, self::day(-2), $today));

        self::$db->exec('UPDATE schools SET number_days_rotation = 3');
        $this->assertStringContainsString('rotating', $taker->dateProblem(1, self::day(0), $today));
    }

    public function testSaveMarksRosterOnlyAndUpdatesDailyTotals(): void
    {
        $taker = $this->taker(self::TEACHER);
        $math = $taker->meeting(self::day(0), 1, 4);

        $saved = $taker->save(
            $math,
            self::day(0),
            [1 => self::ABSENT, 2 => (string) self::PRESENT, 4 => self::PRESENT],
            [1 => '  Fever  ']
        );

        $this->assertSame(2, $saved, 'Dan (4) is not on the Math roster');
        $this->assertSame(
            [
                ['student_id' => 1, 'attendance_code' => self::ABSENT, 'attendance_teacher_code' => self::ABSENT, 'marking_period_id' => 5, 'course_period_id' => 1, 'comment' => 'Fever'],
                ['student_id' => 2, 'attendance_code' => self::PRESENT, 'attendance_teacher_code' => self::PRESENT, 'marking_period_id' => 5, 'course_period_id' => 1, 'comment' => ''],
            ],
            self::fetchAll('SELECT student_id, attendance_code, attendance_teacher_code, marking_period_id, course_period_id, comment
                FROM attendance_period ORDER BY student_id')
        );

        // Student 1: Math 50 + English 50 + History 50 scheduled, Math absent -> 100 of 150 -> half day.
        // Student 2: Math 50 + English 50, none absent -> full day.
        $this->assertSame(
            [['student_id' => 1, 'minutes_present' => 100, 'state_value' => '0.5'], ['student_id' => 2, 'minutes_present' => 100, 'state_value' => '1.0']],
            self::fetchAll('SELECT student_id, minutes_present, state_value::text AS state_value FROM attendance_day ORDER BY student_id')
        );
        $this->assertSame(
            [['staff_id' => self::TEACHER, 'period_id' => 4]],
            self::fetchAll('SELECT staff_id, period_id FROM attendance_completed')
        );

        // Changing the mark updates the record and the daily total.
        $taker->save($math, self::day(0), [1 => self::TARDY], []);
        $this->assertSame(
            [['attendance_code' => self::TARDY, 'comment' => 'Fever', 'state_value' => '1.0', 'minutes_present' => 150]],
            self::fetchAll("SELECT ap.attendance_code, ap.comment, ad.state_value::text AS state_value, ad.minutes_present
                FROM attendance_period ap JOIN attendance_day ad USING (student_id, school_date) WHERE ap.student_id = 1")
        );
    }

    public function testUnknownCodeSavesNothing(): void
    {
        $taker = $this->taker(self::TEACHER);
        $math = $taker->meeting(self::day(0), 1, 4);

        try {
            $taker->save($math, self::day(0), [1 => self::PRESENT, 2 => self::EXCUSED_OFFICIAL], []);
            $this->fail('An official (admin) code must be refused.');
        } catch (RuntimeException) {
            $this->assertSame([], self::fetchAll('SELECT student_id FROM attendance_period'));
            $this->assertSame([], self::fetchAll('SELECT student_id FROM attendance_day'));
        }
    }

    public function testAdminOfficialCodeIsKept(): void
    {
        self::$db->exec(sprintf(
            "INSERT INTO attendance_period (student_id, school_date, period_id, attendance_code, admin, course_period_id)
            VALUES (3, '%s', 4, %d, 'Y', 1)",
            self::day(0),
            self::EXCUSED_OFFICIAL
        ));
        $taker = $this->taker(self::TEACHER);
        $taker->save($taker->meeting(self::day(0), 1, 4), self::day(0), [3 => self::PRESENT], []);

        $this->assertSame(
            [['attendance_code' => self::EXCUSED_OFFICIAL, 'attendance_teacher_code' => self::PRESENT]],
            self::fetchAll('SELECT attendance_code, attendance_teacher_code FROM attendance_period WHERE student_id = 3')
        );
    }

    public function testSecondaryTeacherRecordsCompletionForMainTeacher(): void
    {
        $taker = $this->taker(self::TEACHER);
        $english = $taker->meeting(self::day(0), 2, 5);

        $this->assertNotNull($english);
        $taker->save($english, self::day(0), [1 => self::PRESENT], []);
        $this->assertSame([['staff_id' => self::OTHER_TEACHER]], self::fetchAll('SELECT staff_id FROM attendance_completed'));
        $this->assertTrue((bool) $taker->meeting(self::day(0), 2, 5)['completed']);
    }

    public function testFullDayMinutesSetting(): void
    {
        self::$db->exec("UPDATE config SET config_value = '120' WHERE title = 'ATTENDANCE_FULL_DAY_MINUTES'");
        $taker = $this->taker(self::TEACHER);

        // 150 scheduled, 50 absent -> 100 present; day = 120 minutes -> half day.
        $taker->save($taker->meeting(self::day(0), 1, 4), self::day(0), [1 => self::ABSENT], []);
        $this->assertSame([['state_value' => '0.5']], self::fetchAll('SELECT state_value::text AS state_value FROM attendance_day'));

        // The calendar day's own minutes (90) take precedence -> full day.
        self::$db->exec(sprintf("UPDATE attendance_calendar SET minutes = 90 WHERE school_date = '%s'", self::day(0)));
        $taker->save($taker->meeting(self::day(0), 1, 4), self::day(0), [1 => self::ABSENT], []);
        $this->assertSame([['state_value' => '1.0']], self::fetchAll('SELECT state_value::text AS state_value FROM attendance_day'));
    }

    public function testClassAnnouncementsReachOnlyThatClass(): void
    {
        $posts = new ClassAnnouncements(self::$db, self::SYEAR);
        $posts->create(self::TEACHER, 1, 'Quiz Friday', 'Chapter 3', null);
        $posts->create(self::TEACHER, 1, 'Old', 'x', self::day(-1));

        $this->assertSame(['Quiz Friday'], array_column($posts->forStudent(1), 'title'));
        $this->assertSame('Math', $posts->forStudent(1)[0]['subject']);
        $this->assertSame('Ms. Teach Er', $posts->forStudent(1)[0]['teacher']);
        $this->assertSame([], $posts->forStudent(4), 'Dan is not in Math');
        $this->assertSame(['Old', 'Quiz Friday'], array_column($posts->byTeacher(self::TEACHER), 'title'), 'newest first');

        $id = (int) $posts->byTeacher(self::TEACHER)[0]['id'];
        $this->assertFalse($posts->delete(self::OTHER_TEACHER, $id), 'Only the author can delete');
        $this->assertTrue($posts->delete(self::TEACHER, $id));
    }

    private function taker(int $staffId): AttendanceTaker
    {
        return new AttendanceTaker(self::$db, $staffId, self::SYEAR);
    }

    private static function day(int $offset): string
    {
        return (new DateTimeImmutable('today'))->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
    }

    /**
     * @return list<array<string,mixed>>
     */
    private static function fetchAll(string $sql): array
    {
        $rows = self::$db->query($sql)->fetchAll();

        return array_map(static fn (array $row): array => array_map(
            static fn ($value) => is_string($value) && preg_match('/^-?[0-9]+$/', $value) ? (int) $value : $value,
            $row
        ), $rows);
    }

    private static function seed(): void
    {
        $d = static fn (int $offset): string => "'" . self::day($offset) . "'";

        // Quarters around today: Q1 (id 4) closed, Q2 (id 5) current.
        self::$db->exec("
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 200, end_date = CURRENT_DATE + 200 WHERE marking_period_id IN (1, 2);
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 200, end_date = CURRENT_DATE - 31,
                post_start_date = NULL, post_end_date = NULL WHERE marking_period_id = 4;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE - 30, end_date = CURRENT_DATE + 30 WHERE marking_period_id = 5;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE + 31, end_date = CURRENT_DATE + 100 WHERE marking_period_id = 6;
            UPDATE school_marking_periods SET start_date = CURRENT_DATE + 101, end_date = CURRENT_DATE + 200 WHERE marking_period_id IN (3, 7);
        ");

        self::$db->exec("
            INSERT INTO staff (syear, staff_id, title, first_name, last_name, username, profile)
                VALUES (2026, 4, 'Mr.', 'Other', 'Teacher', 'other', 'teacher')
                ON CONFLICT (staff_id) DO NOTHING;
            UPDATE staff SET title = 'Ms.', first_name = 'Teach', last_name = 'Er' WHERE staff_id = 2;

            INSERT INTO students (student_id, last_name, first_name, username) VALUES
                (2, 'B', 'Bea', 'bea'), (3, 'C', 'Carl', 'carl'), (4, 'D', 'Dan', 'dan')
                ON CONFLICT (student_id) DO NOTHING;
            DELETE FROM student_enrollment WHERE student_id IN (2, 3, 4);
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id) VALUES
                (2026, 1, 2, 8, CURRENT_DATE - 200, 1), (2026, 1, 3, 8, CURRENT_DATE - 200, 1), (2026, 1, 4, 8, CURRENT_DATE - 200, 1);
            UPDATE student_enrollment SET start_date = CURRENT_DATE - 200 WHERE student_id = 1;
        ");

        // LRN field as migration 007 creates it.
        self::$db->exec("
            DO \$\$ BEGIN
                IF NOT EXISTS (SELECT 1 FROM custom_fields WHERE title = 'LRN' AND category_id = 1) THEN
                    INSERT INTO custom_fields (id, type, title, sort_order, category_id) VALUES (900, 'text', 'LRN', 0, 1);
                    ALTER TABLE students ADD COLUMN custom_900 text;
                END IF;
            END \$\$;
            UPDATE students SET custom_900 = '123456789012' WHERE student_id = 2;
        ");

        // Every day of the week, so the test doesn't depend on today's weekday;
        // today and yesterday are school days, 3 days ago is not.
        self::$db->exec("
            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES
                (2026, 1, 1, 1, 'Math'), (2026, 2, 1, 1, 'English'), (2026, 3, 1, 1, 'History');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name,
                marking_period_id, teacher_id, secondary_teacher_id, does_attendance, calendar_id) VALUES
                (2026, 1, 1, 1, 'Math', 'M7', 1, 2, NULL, ',0,', 1),
                (2026, 1, 2, 2, 'English', 'E7', 1, 4, 2, ',0,', 1),
                (2026, 1, 3, 3, 'History', 'H7', 1, 4, NULL, ',0,', 1);
            INSERT INTO course_period_school_periods (course_period_id, period_id, days) VALUES
                (1, 4, 'UMTWHFS'), (2, 5, 'UMTWHFS'), (3, 6, 'UMTWHFS');
            INSERT INTO schedule (syear, school_id, student_id, start_date, course_id, course_period_id, marking_period_id) VALUES
                (2026, 1, 1, CURRENT_DATE - 60, 1, 1, 1), (2026, 1, 2, CURRENT_DATE - 60, 1, 1, 1), (2026, 1, 3, CURRENT_DATE - 60, 1, 1, 1),
                (2026, 1, 1, CURRENT_DATE - 60, 2, 2, 1), (2026, 1, 2, CURRENT_DATE - 60, 2, 2, 1),
                (2026, 1, 1, CURRENT_DATE - 60, 3, 3, 1), (2026, 1, 4, CURRENT_DATE - 60, 3, 3, 1);
            INSERT INTO attendance_calendar (syear, school_id, school_date, minutes, calendar_id) VALUES
                (2026, 1, " . $d(0) . ", NULL, 1), (2026, 1, " . $d(-1) . ", NULL, 1), (2026, 1, " . $d(-2) . ", NULL, 1),
                (2026, 1, " . $d(-40) . ", NULL, 1);
        ");
    }
}
