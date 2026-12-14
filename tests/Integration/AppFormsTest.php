<?php
/**
 * DepEd Forms data (SF1, SF2, SF9) against the real RosarioSIS schema plus
 * SmartCampus migrations 004-009.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Uses its own schema, smartcampus_forms_test,
 * dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use DateTimeImmutable;
use PDO;
use PgSql\Connection;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\Db;
use SmartCampus\App\DepEdForms;
use SmartCampus\App\FormPages;
use SmartCampus\App\SchoolSetup;
use SmartCampus\App\Sf9Grades;
use SmartCampus\App\StudentRecords;
use SmartCampus\App\View;

final class AppFormsTest extends TestCase
{
    private const SCHEMA = 'smartcampus_forms_test';
    private const SYEAR = 2026;
    private const TEACHER = 2;
    private const STUDENT = 1;

    private static ?PDO $db = null;
    private static ?Connection $conn = null;
    private static int $section = 0;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('TEST_DB_HOST') ?: '';

        if ($host === '') {
            self::markTestSkipped('Set TEST_DB_HOST (and TEST_DB_*) to run integration tests against a test database.');
        }

        putenv('DEFAULT_SYEAR=' . self::SYEAR);
        $settings = [
            $host,
            getenv('TEST_DB_PORT') ?: '5432',
            getenv('TEST_DB_NAME') ?: 'postgres',
            getenv('TEST_DB_USER') ?: 'postgres',
            getenv('TEST_DB_PASSWORD') ?: '',
            getenv('TEST_DB_SSLMODE') ?: 'prefer',
            self::SCHEMA,
        ];
        self::$db = Db::connect(...$settings);

        $schema = self::SCHEMA;
        $root = dirname(__DIR__, 2);
        self::$db->exec("DROP SCHEMA IF EXISTS {$schema} CASCADE; CREATE SCHEMA {$schema};");
        self::$db->exec((string) file_get_contents($root . '/rosariosis.sql'));

        foreach (['004', '005', '006', '007', '008', '009', '021', '025', '026', '027', '029', '030'] as $number) {
            $file = glob($root . '/migrations/' . $number . '_*.sql')[0];
            self::$db->exec(str_replace('kerrfairtex', $schema, (string) file_get_contents($file)));
        }

        self::$conn = Db::pgConnect(...$settings);

        // Learner 1 in Grade 7, section Rosal, born 2013-06-05, LRN set, female.
        $grade7 = (int) self::$db->query("SELECT id FROM school_gradelevels WHERE title ~ '(^|[^0-9])7([^0-9]|$)' ORDER BY id LIMIT 1")->fetchColumn();
        self::$db->exec("UPDATE student_enrollment SET grade_id = {$grade7}, end_date = NULL WHERE student_id = " . self::STUDENT);
        (new SchoolSetup(self::$conn))->run([$grade7 => ['sections' => ['Rosal'], 'adviser' => self::TEACHER]], true, false);
        self::$section = (int) self::$db->query("SELECT cp.course_period_id FROM course_periods cp JOIN courses c USING (course_id)
            JOIN course_subjects cs ON cs.subject_id = c.subject_id WHERE cs.title = 'Advisory' AND cp.short_name = 'Rosal'")->fetchColumn();

        $fields = [];
        foreach (self::$db->query("SELECT id, title FROM custom_fields WHERE category_id = 1 AND title IN ('LRN', 'Gender', 'Birthdate')")->fetchAll() as $field) {
            $fields[$field['title']] = 'custom_' . $field['id'];
        }
        $set = [];
        $values = ['LRN' => '400000000009', 'Gender' => 'Female', 'Birthdate' => '2013-06-05'];
        foreach ($fields as $title => $column) {
            $set[] = "{$column} = " . self::$db->quote($values[$title]);
        }
        if ($set !== []) {
            self::$db->exec('UPDATE students SET ' . implode(', ', $set) . ' WHERE student_id = ' . self::STUDENT);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== null) {
            self::$conn = null;
            self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE');
            self::$db = null;
        }
    }

    public function testSectionsAndRegister(): void
    {
        $forms = new DepEdForms(self::$conn);
        $sections = $forms->sections(null);
        $this->assertArrayHasKey(self::$section, $sections);
        $this->assertSame(['Rosal', 1], [$sections[self::$section]['name'], $sections[self::$section]['learners']]);
        $this->assertSame([self::$section], array_keys($forms->sections(self::TEACHER)), 'the adviser sees their section');
        $this->assertSame([], $forms->sections(999), 'other teachers see none');

        $register = $forms->register($sections[self::$section]['grade_id'], self::$section);
        $this->assertCount(1, $register);
        $this->assertSame(['400000000009', 'F', '06/05/2013', '13'],
            [$register[0]['lrn'], $register[0]['sex'], $register[0]['birth_date'], $register[0]['age']]);
        $this->assertSame(['', '', '', '', ''], [$register[0]['mother_tongue'], $register[0]['ip'], $register[0]['religion'], $register[0]['father'], $register[0]['mother']], 'no application yet');

        // DepEd enrollment form answers on the learner's application fill the SF1 columns.
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status, student_id, mother_tongue, religion, is_ip, ip_group, father_name, mother_name)
            VALUES ('BB-SF1', 'A', 'B', 'Grade 7', 'none', 'enrolled', " . self::STUDENT . ", 'Sinama', 'Islam', true, '', 'Ali B', 'Fatima C')");
        $filled = $forms->register($sections[self::$section]['grade_id'], self::$section)[0];
        $this->assertSame(['Sinama', 'Yes', 'Islam', 'Ali B', 'Fatima C'], [$filled['mother_tongue'], $filled['ip'], $filled['religion'], $filled['father'], $filled['mother']]);
        $sheet = View::render('form-register', ['school' => $forms->school(), 'schoolYear' => '2026-2027', 'grade' => 'Grade 7', 'section' => null,
            'learners' => [$filled], 'counts' => ['M' => 0, 'F' => 1], 'csvUrl' => 'x']);
        $this->assertStringContainsString('<td>Sinama</td>', $sheet);
        $this->assertStringContainsString('<td>Fatima C</td>', $sheet);
        $this->assertStringContainsString('come from the enrollment application', $sheet);
        self::$db->exec("DELETE FROM enrollment_applications WHERE ref = 'BB-SF1'");

        $this->assertSame($register, $forms->register($sections[self::$section]['grade_id'], null), 'whole grade');
        $this->assertSame([], $forms->register($sections[self::$section]['grade_id'] + 1000, null));

        $this->assertSame(self::STUDENT, $forms->sectionLearners(self::$section)[0]['student_id']);
        $this->assertSame('F', $forms->learner(self::STUDENT, self::$section)['sex']);
        $this->assertNull($forms->learner(self::STUDENT, 999999), 'not in that section');
        $this->assertSame(['name' => 'BATU-BATU National High School', 'id' => '305053'], $forms->school());
    }

    public function testQuickCountAndListForLis(): void
    {
        // Two Senior High learners: one with a track on the application, one without.
        $grade11 = (int) self::$db->query("SELECT id FROM school_gradelevels WHERE title = 'Grade 11'")->fetchColumn();
        $enrollment = self::$db->query('SELECT syear, school_id, calendar_id FROM student_enrollment WHERE student_id = ' . self::STUDENT)->fetch(PDO::FETCH_ASSOC);
        self::$db->exec("INSERT INTO students (student_id, last_name, first_name) VALUES (9301, 'Ali', 'Omar'), (9302, 'Bas', 'Nur');
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id)
            VALUES ({$enrollment['syear']}, {$enrollment['school_id']}, 9301, {$grade11}, '2026-06-15', {$enrollment['calendar_id']}),
                   ({$enrollment['syear']}, {$enrollment['school_id']}, 9302, {$grade11}, '2026-06-15', {$enrollment['calendar_id']});
            INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status, student_id, sex, shs_track)
            VALUES ('BB-QC1', 'Omar', 'Ali', 'Grade 11', 'none', 'enrolled', 9301, 'Male', 'TechPro'),
                   ('BB-QC2', 'Nur', 'Bas', 'Grade 11', 'none', 'enrolled', 9302, 'Female', NULL)");

        $counts = array_column((new DepEdForms(self::$conn))->quickCount(), null, 'grade');
        $this->assertSame([1, 1, 2], [$counts['Grade 11']['M'], $counts['Grade 11']['F'], $counts['Grade 11']['T']]);
        $this->assertSame(['M' => 1, 'F' => 0, 'T' => 1], $counts['Grade 11']['tracks']['TechPro']);
        $this->assertSame(['M' => 0, 'F' => 1, 'T' => 1], $counts['Grade 11']['tracks']['']);
        $this->assertSame([0, 1, 1, []], [$counts['7th']['M'], $counts['7th']['F'], $counts['7th']['T'], $counts['7th']['tracks']], 'Junior High has no tracks');
        $this->assertSame(0, $counts['Grade 12']['T']);

        $session = [];
        $today = new DateTimeImmutable('2026-12-14');
        $admin = new FormPages(self::$db, self::$conn, null, $today);
        $page = $admin->handle(['form' => 'quick-count'], $session)['html'];
        foreach (['Learners enrolled as of Mon, Dec 14, 2026', 'Technical-Professional (Tech-Pro)', 'Track not recorded', '1 Senior High learner has no track recorded'] as $text) {
            $this->assertStringContainsString($text, $page);
        }
        $csv = $admin->handle(['form' => 'quick-count', 'format' => 'csv'], $session)['download']['body'];
        $this->assertStringContainsString('"Grade 11","Technical-Professional (Tech-Pro)",1,0,1' . "\n" . '"Grade 11","Track not recorded",0,1,1', $csv);
        $this->assertStringNotContainsString('Kindergarten', $csv, 'grades with nobody enrolled are left out');
        $this->assertStringContainsString('Total,,1,2,3', $csv);
        $adviser = new FormPages(self::$db, self::$conn, self::TEACHER, $today);
        $this->assertStringNotContainsString('Learners enrolled as of', $adviser->handle(['form' => 'quick-count'], $session)['html'], 'admins only');

        // The section in LIS order, names split; SF1 says it's a draft.
        $lis = $adviser->handle(['form' => 'sf1', 'section' => (string) self::$section, 'format' => 'lis'], $session)['download'];
        $this->assertStringStartsWith('LIS_list_', $lis['name']);
        $this->assertStringContainsString('LRN,"Last Name","First Name","Middle Name","Extension Name",Sex', $lis['body']);
        $this->assertStringContainsString("'400000000009,", $lis['body']);
        $this->assertStringContainsString('Pre-encoding draft', $adviser->handle(['form' => 'sf1', 'section' => (string) self::$section], $session)['html']);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref IN ('BB-QC1', 'BB-QC2'); DELETE FROM student_enrollment WHERE student_id IN (9301, 9302); DELETE FROM students WHERE student_id IN (9301, 9302)");
    }

    public function testDailyAndMonthlyAttendance(): void
    {
        $forms = new DepEdForms(self::$conn);
        $absent = (int) self::$db->query("SELECT id FROM attendance_codes WHERE syear = 2026 AND state_code = 'A' ORDER BY id LIMIT 1")->fetchColumn();
        $tardy = (int) self::$db->query("SELECT id FROM attendance_codes WHERE syear = 2026 AND UPPER(short_name) = 'T' ORDER BY id LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $absent);
        $section = self::$section;
        $period = (int) self::$db->query("SELECT period_id FROM course_period_school_periods WHERE course_period_id = {$section}")->fetchColumn();
        $insert = self::$db->prepare('INSERT INTO attendance_period (student_id, school_date, period_id, attendance_code, course_period_id, marking_period_id)
            VALUES (:student, :day, :period, :code, :cp, 4)');
        $insert->execute([':student' => self::STUDENT, ':day' => '2026-07-01', ':period' => $period, ':code' => $absent, ':cp' => $section]);
        if ($tardy > 0) {
            $insert->execute([':student' => self::STUDENT, ':day' => '2026-07-02', ':period' => $period, ':code' => $tardy, ':cp' => $section]);
        }

        $report = $forms->attendance($section, new DateTimeImmutable('2026-07-01'));
        $this->assertContains('2026-07-01', $report['days']);
        $this->assertNotContains('2026-07-04', $report['days'], 'Saturday');
        $learner = $report['learners'][0];
        $this->assertSame(['x', 1], [$learner['marks']['2026-07-01'], $learner['absent']]);
        $this->assertSame($tardy > 0 ? 1 : 0, $learner['tardy']);
        $this->assertSame(['M' => 0, 'F' => 0, 'T' => 0], $report['present']['2026-07-01']);
        $this->assertSame(['M' => 0, 'F' => 1, 'T' => 1], $report['present']['2026-07-03']);

        $months = $forms->monthlyAttendance(self::STUDENT, new DateTimeImmutable('2026-07-31'));
        $july = array_values(array_filter($months, static fn (array $m): bool => $m['month'] === 'Jul 2026'))[0] ?? null;
        $this->assertNotNull($july, 'July has school days');
        $this->assertSame([1, $july['days'] - 1], [$july['absent'], $july['present']]);
        $this->assertSame([], array_filter($months, static fn (array $m): bool => $m['month'] === 'Aug 2026'), 'nothing after today');
        $this->assertCount(12, $forms->months());
    }

    public function testReportCardGradesFromPostedQuarters(): void
    {
        $forms = new DepEdForms(self::$conn);
        $quarters = $forms->quarterIds();
        $this->assertCount(4, $quarters);

        $math = (int) self::$db->query("SELECT cp.course_period_id FROM course_periods cp JOIN courses c USING (course_id)
            WHERE c.title = 'Mathematics 7' AND cp.short_name = 'Rosal'")->fetchColumn();
        $insert = self::$db->prepare("INSERT INTO student_report_card_grades (syear, school_id, student_id, course_period_id, marking_period_id, grade_percent, course_title)
            VALUES (2026, 1, :student, :cp, :mp, :grade, 'Mathematics 7')");
        foreach ([88, 90, 91, 92] as $i => $grade) {
            $insert->execute([':student' => self::STUDENT, ':cp' => $math, ':mp' => $quarters[$i], ':grade' => $grade]);
        }

        $card = Sf9Grades::build((new StudentRecords(self::$db, self::STUDENT, self::SYEAR))->reportCardGrades(), $quarters);
        $this->assertSame([['title' => 'Mathematics 7', 'quarters' => [88, 90, 91, 92], 'final' => 90, 'remarks' => 'Passed']], $card['subjects']);
        $this->assertSame(90, $card['average']);
    }
}
