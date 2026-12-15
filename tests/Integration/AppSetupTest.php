<?php
/**
 * Runs Enrollment, Sections & Schedules and School Year & Quarters against
 * the real RosarioSIS schema plus SmartCampus migrations 004-009, and
 * migration 019 (DepEd grading scale on learning-area classes).
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Uses its own schema, smartcampus_setup_test,
 * dropped at the end. SMS sending is disabled (no API key, closed URL).
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use PDO;
use PgSql\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\AdminOverview;
use SmartCampus\App\AdviserPages;
use SmartCampus\App\ApplicationRetention;
use SmartCampus\App\ContinuingConfirmation;
use SmartCampus\App\Csrf;
use SmartCampus\App\Db;
use SmartCampus\App\Enrollment;
use SmartCampus\App\EnrollmentPeriods;
use SmartCampus\App\Gradebook;
use SmartCampus\App\NewSchoolYear;
use SmartCampus\App\SchoolSetup;
use SmartCampus\App\SchoolYear;
use SmartCampus\App\SensitiveDetails;
use SmartCampus\App\SetupPages;
use SmartCampus\App\View;
use SmartCampus\App\VisitSlots;

final class AppSetupTest extends TestCase
{
    private const SCHEMA = 'smartcampus_setup_test';
    private const SYEAR = 2026;
    private const TEACHER = 2;

    private static ?PDO $db = null;
    private static ?Connection $conn = null;
    private static int $grade7 = 0;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('TEST_DB_HOST') ?: '';

        if ($host === '') {
            self::markTestSkipped('Set TEST_DB_HOST (and TEST_DB_*) to run integration tests against a test database.');
        }

        putenv('DEFAULT_SYEAR=' . self::SYEAR);
        putenv('SEMAPHORE_API_KEY=');
        putenv('SEMAPHORE_API_URL=http://127.0.0.1:9/');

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

        foreach (['004', '005', '006', '007', '008', '009', '020', '021', '022', '023', '025', '026', '027', '028', '029', '030'] as $number) {
            $file = glob($root . '/migrations/' . $number . '_*.sql')[0];
            self::$db->exec(str_replace('kerrfairtex', $schema, (string) file_get_contents($file)));
        }

        self::$conn = Db::pgConnect(...$settings);
        self::$grade7 = (int) self::$db->query("SELECT id FROM school_gradelevels WHERE title ~ '(^|[^0-9])7([^0-9]|$)' ORDER BY id LIMIT 1")->fetchColumn();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== null) {
            self::$conn = null;
            self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE');
            self::$db = null;
        }
    }

    public function testSectionsSetupPlacementAndClassChanges(): void
    {
        $this->assertGreaterThan(0, self::$grade7, 'demo data has a Grade 7');
        self::$db->exec('UPDATE student_enrollment SET grade_id = ' . self::$grade7 . ', end_date = NULL WHERE student_id = 1');
        $setup = new SchoolSetup(self::$conn);

        $this->assertSame(['Rosal', 'Sampaguita'], SchoolSetup::parseSections(' Rosal ,, Sampaguita, rosal '));
        $this->expectExceptionOnce(static fn () => SchoolSetup::parseSections('Bad<Name>'), 'Section names may use');
        $this->expectExceptionOnce(static fn () => $setup->run([self::$grade7 => ['sections' => ['A'], 'adviser' => 999]], false, false), 'Choose an adviser');
        $this->expectExceptionOnce(static fn () => $setup->run([], false, false), 'at least one section');

        $summary = $setup->run([self::$grade7 => ['sections' => ['Rosal', 'Sampaguita'], 'adviser' => self::TEACHER]], true, false);
        $this->assertSame(2, $summary['sections']);
        $this->assertSame(16, $summary['classes'], '8 learning areas x 2 sections');
        $this->assertSame(1, $summary['assigned']);

        $grade = array_values(array_filter($setup->overview(), static fn (array $g): bool => $g['id'] === self::$grade7))[0];
        $this->assertSame(['Rosal', 'Sampaguita'], array_values(array_column($grade['sections'], 'name')));
        $this->assertSame([1, 0], [$grade['enrolled'], $grade['unplaced']]);

        // Running again adds nothing.
        $again = $setup->run([self::$grade7 => ['sections' => ['Rosal'], 'adviser' => self::TEACHER]], true, true);
        $this->assertSame([0, 0, 0], [$again['sections'], $again['classes'], $again['assigned']]);

        $rosal = (int) array_key_first($grade['sections']);
        $classes = $setup->sectionClasses($rosal);
        $this->assertCount(9, $classes);
        $this->assertSame([true, false], [$classes[0]['is_advisory'], $classes[1]['is_advisory']]);
        $this->assertSame(1, (int) $classes[0]['learners']);

        $math = (int) array_values(array_filter($classes, static fn (array $c): bool => $c['subject'] === 'Mathematics 7'))[0]['course_period_id'];
        $period = (int) array_key_first($setup->periods());
        $this->assertSame(
            ['Please choose a teacher.', 'Please choose a time slot.', 'Please choose at least one school day.', 'The room can be at most 10 characters.'],
            $setup->validateClass(999, 999, 'MX', str_repeat('r', 11))
        );
        $this->assertSame([], $setup->validateClass(self::TEACHER, $period, 'FWM', '101'));
        $this->assertTrue($setup->updateClass($math, self::TEACHER, $period, 'FWM', '101'));
        $this->assertSame(
            [['room' => '101', 'period_id' => $period, 'days' => 'MWF']],
            self::$db->query("SELECT cp.room, cpsp.period_id, cpsp.days FROM course_periods cp
                JOIN course_period_school_periods cpsp USING (course_period_id) WHERE cp.course_period_id = {$math}")->fetchAll()
        );
        $this->assertFalse($setup->updateClass(999999, self::TEACHER, $period, 'M', ''), 'unknown class');
    }

    /**
     * @depends testSectionsSetupPlacementAndClassChanges
     */
    public function testLearningAreaClassesAreGradable(): void
    {
        $scales = self::$db->query("SELECT id FROM report_card_grade_scales WHERE title = 'DepEd'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $scales, 'running setup twice made one scale');
        $this->assertSame(
            [['title' => 'O', 'break_off' => '90.00'], ['title' => 'VS', 'break_off' => '85.00'], ['title' => 'S', 'break_off' => '80.00'],
                ['title' => 'FS', 'break_off' => '75.00'], ['title' => 'DNME', 'break_off' => '0.00']],
            self::$db->query("SELECT title, break_off FROM report_card_grades WHERE grade_scale_id = {$scales[0]} ORDER BY sort_order")->fetchAll()
        );
        $this->assertSame(
            [['advisory' => false, 'scale' => (int) $scales[0], 'classes' => 16], ['advisory' => true, 'scale' => null, 'classes' => 2]],
            $this->classScales()
        );
        $this->assertCount(16, (new Gradebook(self::$db, self::TEACHER, self::SYEAR))->classes(), 'teacher sees them in Enter Grades');

        // Classes made before the fix: migration 019 gives them the scale, once.
        self::$db->exec("UPDATE course_periods SET grade_scale_id = NULL;
            DELETE FROM report_card_grades WHERE grade_scale_id = {$scales[0]};
            DELETE FROM report_card_grade_scales WHERE id = {$scales[0]}");
        $this->runMigration019();
        $scale = (int) self::$db->query("SELECT id FROM report_card_grade_scales WHERE title = 'DepEd'")->fetchColumn();
        $this->assertSame([['advisory' => false, 'scale' => $scale, 'classes' => 16], ['advisory' => true, 'scale' => null, 'classes' => 2]], $this->classScales());
        $this->assertSame(5, (int) self::$db->query("SELECT count(*) FROM report_card_grades WHERE grade_scale_id = {$scale}")->fetchColumn());

        self::$db->exec("UPDATE course_periods SET grade_scale_id = NULL WHERE course_period_id = (SELECT MIN(course_period_id) FROM course_periods WHERE grade_scale_id IS NOT NULL)");
        $this->runMigration019();
        $this->assertSame(1, (int) self::$db->query("SELECT count(*) FROM report_card_grade_scales WHERE title = 'DepEd'")->fetchColumn());
        $this->assertSame(15, (int) self::$db->query("SELECT count(*) FROM course_periods WHERE grade_scale_id = {$scale}")->fetchColumn(), 'second run changes nothing');

        // Re-running setup still repairs a class left without a scale.
        (new SchoolSetup(self::$conn))->run([self::$grade7 => ['sections' => ['Rosal'], 'adviser' => self::TEACHER]], true, false);
        $this->assertSame(16, (int) self::$db->query("SELECT count(*) FROM course_periods WHERE grade_scale_id = {$scale}")->fetchColumn());
    }

    /**
     * @return list<array{advisory:bool, scale:?int, classes:int}>
     */
    private function classScales(): array
    {
        $rows = self::$db->query("SELECT cs.title = 'Advisory' AS advisory, cp.grade_scale_id AS scale, count(*) AS classes
            FROM course_periods cp JOIN courses c USING (course_id) JOIN course_subjects cs ON cs.subject_id = c.subject_id
            WHERE cp.short_name IN ('Rosal', 'Sampaguita')
            GROUP BY 1, 2 ORDER BY 1, 2")->fetchAll();

        return array_map(static fn (array $r): array => [
            'advisory' => (bool) $r['advisory'],
            'scale' => $r['scale'] === null ? null : (int) $r['scale'],
            'classes' => (int) $r['classes'],
        ], $rows);
    }

    private function runMigration019(): void
    {
        $file = dirname(__DIR__, 2) . '/migrations/019_deped_grading_scale.sql';
        self::$db->exec(str_replace('kerrfairtex', self::SCHEMA, (string) file_get_contents($file)));
    }

    /**
     * @depends testSectionsSetupPlacementAndClassChanges
     */
    public function testEnrollmentApproveAndEnroll(): void
    {
        $lrn = (string) self::$db->query("SELECT 'custom_' || id FROM custom_fields WHERE title = 'LRN' AND category_id = 1")->fetchColumn();
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, sex, birth_date,
                learner_ref_no, parent_name, parent_contact, address, status)
            VALUES ('BB-0001', 'Ana', 'Reyes', 'Grade 7', 'Female', '2013-02-03', '400000000001', 'Rosa Reyes', '0917 123 4567', 'Purok 1', 'submitted'),
                   ('BB-0002', 'Ben', 'Cruz', 'Grade 7', 'Male', NULL, NULL, 'Lito Cruz', 'none', NULL, 'submitted')");
        $ids = array_map('intval', self::$db->query('SELECT id FROM enrollment_applications ORDER BY ref')->fetchAll(PDO::FETCH_COLUMN));
        $enrollment = new Enrollment(self::$conn);

        $this->assertSame(2, $enrollment->counts()['submitted']);
        $this->assertSame(['BB-0001'], array_column($enrollment->applications('', '400000000001'), 'ref'));
        $this->assertSame(['BB-0002'], array_column($enrollment->applications('submitted', 'cruz'), 'ref'));

        $enrollment->saveReceived($ids[0], ['report_card', 'birth_certificate', 'bogus']);
        $this->assertSame('birth_certificate,report_card', self::$db->query("SELECT documents_received FROM enrollment_applications WHERE id = {$ids[0]}")->fetchColumn());
        $this->assertSame(['birth_certificate', 'report_card'], Enrollment::documentKeys($enrollment->applications('', 'BB-0001')[0]['documents_received']));
        $this->assertSame(['report_card', 'other'], Enrollment::documentKeys('other, x ,report_card'));
        $this->assertSame([Enrollment::TYPES['Transferee'], 'Someday'], [Enrollment::typeLabel('Transfer'), Enrollment::typeLabel('Someday')]);
        $this->expectExceptionOnce(static fn () => $enrollment->saveReceived(999999, []), 'not found');

        $this->expectExceptionOnce(static fn () => $enrollment->enroll($ids[0]), 'Approve the application before enrolling');
        $this->assertSame('dry_run', $enrollment->decide($ids[0], true));
        $this->assertSame('skipped', $enrollment->decide($ids[1], false), 'not a mobile number');
        $this->expectExceptionOnce(static fn () => $enrollment->decide($ids[0], false), 'already approved');

        // Before enrolling: what will happen, with nothing saved.
        $before = (int) self::$db->query('SELECT count(*) FROM sms_log')->fetchColumn();
        $preview = $enrollment->enrollPreview($enrollment->find($ids[0]), null, null);
        $this->assertSame(['Ana Reyes', 'Grade 7', null, 'Sampaguita'], [$preview['name'], $preview['grade'], $preview['existing'], $preview['section']['name']]);
        $this->assertSame([], $preview['missing'], 'both documents were marked received above');
        $this->assertStringContainsString('Ana is ENROLLED', $preview['sms']['text']);
        $this->assertStringContainsString('section Sampaguita', $preview['sms']['text']);
        $this->assertSame('0917***4567', $preview['sms']['to']);
        $this->assertSame('approved', $enrollment->find($ids[0])['status'], 'a preview saves nothing');
        $this->assertSame($before, (int) self::$db->query('SELECT count(*) FROM sms_log')->fetchColumn(), 'and sends nothing');
        $this->expectExceptionOnce(static fn () => $enrollment->enrollPreview($enrollment->find($ids[0]), 'Nowhere', null), 'is not a section of Grade 7');
        $this->expectExceptionOnce(static fn () => $enrollment->enrollPreview($enrollment->find($ids[0]), null, 999999), 'choose one listed on this page');
        $page = View::render('enroll-preview', ['preview' => $preview, 'here' => './?page=enrollment&id=' . $ids[0], 'csrf' => 't']);
        $this->assertStringContainsString('Confirm and enroll', $page);
        $this->assertStringContainsString('name="section" value="Sampaguita"', $page);

        $student = $enrollment->enroll($ids[0]);
        // Rosal already has learner 1, so the smallest section is Sampaguita.
        $this->assertSame(['Ana Reyes', 'Sampaguita', 'dry_run'], [$student['name'], $student['section'], $student['sms']]);
        $this->assertSame(10, strlen($student['password']));

        $row = self::$db->query("SELECT s.username, s.{$lrn} AS lrn, s.password, se.grade_id, a.status, a.student_id
            FROM students s JOIN student_enrollment se ON se.student_id = s.student_id
            JOIN enrollment_applications a ON a.student_id = s.student_id WHERE s.student_id = {$student['student_id']}")->fetch();
        $this->assertSame([$student['username'], '400000000001', self::$grade7, 'enrolled', $student['student_id']],
            [$row['username'], $row['lrn'], (int) $row['grade_id'], $row['status'], (int) $row['student_id']]);
        $this->assertTrue(password_verify($student['password'], $row['password']), 'temporary password signs in');
        $this->assertSame(3, (int) self::$db->query("SELECT count(*) FROM sms_log")->fetchColumn());

        $this->expectExceptionOnce(static fn () => $enrollment->enroll($ids[0]), 'already enrolled');
        $this->expectExceptionOnce(static fn () => $enrollment->enroll($ids[1]), 'Only an approved application can be enrolled. This one is rejected.');
    }

    /**
     * @depends testEnrollmentApproveAndEnroll
     */
    public function testEnrollmentReviewSectionsAndExistingLearners(): void
    {
        $enrollment = new Enrollment(self::$conn);
        $ana = (int) self::$db->query("SELECT student_id FROM enrollment_applications WHERE ref = 'BB-0001'")->fetchColumn();
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username, custom_200000004)
            VALUES (9101, 'Dan', 'Uy', 'duy', '2012-05-06')");
        $students = static fn (): int => (int) self::$db->query('SELECT count(*) FROM students')->fetchColumn();
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, birth_date,
                learner_ref_no, enrollment_type, parent_name, parent_contact, status)
            VALUES ('BB-0011', 'Cara', 'Lim', 'Grade 7', '2013-01-01', '400000000001', 'New', 'Ana Lim', 'none', 'submitted'),
                   ('BB-0012', 'dan ', 'UY', 'Grade 7', '2012-05-06', NULL, 'Continuing', 'Lea Uy', 'none', 'submitted'),
                   ('BB-0013', 'Eve', 'Tan', 'Grade 7', NULL, NULL, 'New', 'Ian Tan', 'none', 'approved')");
        [$cara, $dan, $eve] = array_map('intval', self::$db->query("SELECT id FROM enrollment_applications
            WHERE ref IN ('BB-0011', 'BB-0012', 'BB-0013') ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN));

        $enrollment->markUnderReview($cara);
        $this->assertSame('under_review', $enrollment->find($cara)['status']);
        $this->expectExceptionOnce(static fn () => $enrollment->markUnderReview($cara), 'already under review');

        $match = $enrollment->matches($enrollment->find($cara));
        $this->assertCount(1, $match);
        $this->assertSame([$ana, 'Ana Reyes', '400000000001', true, 'Same LRN'],
            [$match[0]['student_id'], $match[0]['name'], $match[0]['lrn'], $match[0]['enrolled'], $match[0]['reason']]);
        $this->assertNotSame('', $match[0]['grade']);

        $this->assertSame('skipped', $enrollment->decide($cara, false, "  Grade 7 is full;\n  please apply at Bongao NHS  " . str_repeat('x', 100)));
        $note = (string) $enrollment->find($cara)['decision_note'];
        $this->assertSame(Enrollment::REASON_MAX, mb_strlen($note));
        $this->assertStringStartsWith('Grade 7 is full; please apply at Bongao NHS x', $note);
        $this->assertSame(
            "Batu-Batu NHS: Cara's application (Ref BB-0011) was not approved: Grade 7 is full. Visit the school office for help.",
            SmartCampusSmsText('rejected', ['first_name' => 'Cara', 'ref' => 'BB-0011', 'reason' => 'Grade 7 is full.'])
        );

        $enrollment->decide($dan, true);
        $this->assertNull($enrollment->find($dan)['decision_note'], 'approval keeps no reason');
        $this->assertSame([[9101, 'Same name and birth date', false]], array_map(
            static fn (array $m): array => [$m['student_id'], $m['reason'], $m['enrolled']],
            $enrollment->matches($enrollment->find($dan))
        ));
        $this->assertSame(['Rosal', 'Sampaguita'], array_column($enrollment->sectionsFor($enrollment->find($dan)), 'name'));
        $this->assertSame([], $enrollment->matches($enrollment->find($eve)), 'no LRN or birth date to match on');

        $before = $students();
        $this->expectExceptionOnce(static fn () => $enrollment->enroll($dan, 'Nope', 9101), 'not a section of Grade 7');
        $this->expectExceptionOnce(static fn () => $enrollment->enroll($dan, null, 999999), 'record was not found');
        $placed = $enrollment->enroll($dan, 'Sampaguita', 9101);
        $this->assertSame([9101, null, null, 'Sampaguita'], [$placed['student_id'], $placed['username'], $placed['password'], $placed['section']]);
        $this->assertSame($before, $students(), 'no second record');
        $this->assertSame([9101, 'enrolled'], array_values(self::$db->query("SELECT student_id, status FROM enrollment_applications WHERE id = {$dan}")->fetch(PDO::FETCH_NUM)));
        $this->assertSame('duy', self::$db->query('SELECT username FROM students WHERE student_id = 9101')->fetchColumn(), 'sign-in unchanged');

        $this->expectExceptionOnce(static fn () => $enrollment->enroll($eve, null, $ana), 'already enrolled for school year 2026–2027');
        $new = $enrollment->enroll($eve, 'Rosal');
        $this->assertSame(['Rosal', $before + 1], [$new['section'], $students()]);
        $this->assertNotNull($new['password']);
    }

    /**
     * @depends testSectionsSetupPlacementAndClassChanges
     */
    public function testAdviserManagesOwnSectionOnly(): void
    {
        $setup = new SchoolSetup(self::$conn);
        $sections = $setup->advisedSections(self::TEACHER);
        $this->assertSame(['Rosal', 'Sampaguita'], array_map(static fn (string $s): string => substr($s, strrpos($s, ' ') + 1), array_values($sections)));
        [$rosal, $sampaguita] = array_keys($sections);
        $this->assertSame([], $setup->advisedSections(1), 'the admin advises nothing');

        self::$db->exec("INSERT INTO students (student_id, last_name, first_name) VALUES (50, 'Zamora', 'Ana');
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id)
            VALUES (2026, 1, 50, " . self::$grade7 . ", '2026-06-15', 1)");
        $this->assertSame([50], array_keys($setup->unplacedLearners($rosal)));

        $session = [];
        $csrf = Csrf::token($session);
        $adviser = new AdviserPages(self::$conn, self::TEACHER);
        $open = static function (int $section, array $post = []) use ($adviser, &$session): array {
            return $adviser->handle(['section' => (string) $section], $post, $post !== [], $session);
        };

        $list = $adviser->handle([], [], false, $session)['html'];
        $this->assertStringContainsString('Rosal', $list);
        $this->assertStringContainsString('Sampaguita', $list);
        $page = $open($rosal)['html'];
        $this->assertStringContainsString('Only the registrar can change', $page);
        $this->assertStringContainsString('Ana Zamora', $page);

        $this->assertArrayHasKey('redirect', $open($sampaguita, ['csrf' => 'stale', 'action' => 'place', 'learners' => ['50']]));
        $this->assertSame([50], array_keys($setup->unplacedLearners($rosal)), 'bad CSRF token places no one');

        $open($sampaguita, ['csrf' => $csrf, 'action' => 'place', 'learners' => ['50', '1', 'x']]);
        $this->assertSame('1 learner added to this section and its classes.', $session['flash']['text'], 'learner 1 already had a section');
        $this->assertSame(9, (int) self::$db->query("SELECT count(*) FROM schedule sch JOIN course_periods cp USING (course_period_id)
            WHERE sch.student_id = 50 AND cp.short_name = 'Sampaguita'")->fetchColumn(), 'advisory + 8 subject classes');
        $this->assertSame([], $setup->unplacedLearners($rosal));

        $classes = $setup->sectionClasses($rosal);
        $period = (int) array_key_first($setup->periods());
        $form = ['csrf' => $csrf, 'teacher' => '1', 'period' => (string) $period, 'days' => ['M', 'W'], 'room' => '7A'];
        $html = $open($rosal, ['class' => (string) $rosal] + $form)['html'];
        $this->assertStringContainsString('That class is not in this section.', $html, 'advisers cannot hand the advisory class away');
        $this->assertSame(self::TEACHER, (int) self::$db->query("SELECT teacher_id FROM course_periods WHERE course_period_id = {$rosal}")->fetchColumn());

        $english = (int) array_values(array_filter($classes, static fn (array $c): bool => $c['subject'] === 'English 7'))[0]['course_period_id'];
        $this->assertSame(['redirect' => './?page=my-section&section=' . $rosal], $open($rosal, ['class' => (string) $english] + $form));
        $this->assertSame(1, (int) self::$db->query("SELECT teacher_id FROM course_periods WHERE course_period_id = {$english}")->fetchColumn());

        $other = new AdviserPages(self::$conn, 1);
        $this->assertSame(['redirect' => './?page=my-section'], $other->handle(['section' => (string) $rosal], ['class' => (string) $english] + $form, true, $session));
        $this->assertSame('You are not the adviser of that section.', $session['flash']['text']);
        $this->assertStringContainsString("aren't the adviser", $other->handle([], [], false, $session)['html']);
    }

    public function testSchoolYearDatesStayConsistent(): void
    {
        $year = new SchoolYear(self::$db, self::SYEAR, 1);
        $periods = $year->periods();
        $this->assertSame(['FY', 'SEM', 'QTR', 'QTR', 'SEM', 'QTR', 'QTR'], array_column($periods, 'mp'));

        $q1 = $year->find(4);
        $form = ['title' => 'Quarter 1', 'start_date' => '2026-06-13', 'end_date' => '2026-09-13',
            'post_start_date' => '2026-09-07', 'post_end_date' => '2026-09-13', 'does_grades' => true];
        $this->assertSame([], $year->validate($q1, $form));

        $this->assertSame(['It overlaps Quarter 2 (Mon, Sep 14, 2026 to Thu, Dec 31, 2026).'],
            $year->validate($q1, ['end_date' => '2026-09-20'] + $form));
        $this->assertSame(['It must stay within Semester 1 (Sat, Jun 13, 2026 to Thu, Dec 31, 2026).'],
            $year->validate($q1, ['start_date' => '2026-06-01'] + $form));
        $this->assertSame(['Give both grade posting dates, or neither.'], $year->validate($q1, ['post_end_date' => ''] + $form));
        $this->assertSame(['Grade posting must start on or before it ends.'], $year->validate($q1, ['post_start_date' => '2026-09-20'] + $form));
        $this->assertSame(['The start date must be on or before the end date.'], $year->validate($q1, ['start_date' => '2026-09-14'] + $form));

        $semester = $year->find(2);
        $this->assertSame(['Quarter 2 (Mon, Sep 14, 2026 to Thu, Dec 31, 2026) must stay inside it.'], $year->validate(
            $semester,
            ['title' => 'Semester 1', 'start_date' => '2026-06-13', 'end_date' => '2026-12-20', 'post_start_date' => '', 'post_end_date' => '', 'does_grades' => false]
        ));

        $year->update(4, ['post_start_date' => '', 'post_end_date' => '', 'does_grades' => false] + $form);
        $updated = $year->find(4);
        $this->assertSame([null, null, false], [$updated['post_start_date'], $updated['post_end_date'], $updated['does_grades']]);
    }

    public function testEnrollmentDatesDecideTheOpenWindow(): void
    {
        $periods = new EnrollmentPeriods(self::$conn);
        $this->assertNull($periods->current('2026-07-01'), 'no dates yet');
        $this->assertSame('2026-2027', $periods->nextSchoolYear(self::SYEAR));

        $form = static fn (string $sy, string $opens, string $closes, string $begins = '', string $earlyOpens = '', string $earlyCloses = ''): array =>
            ['school_year' => $sy, 'opens' => $opens, 'closes' => $closes, 'classes_begin' => $begins, 'early_opens' => $earlyOpens, 'early_closes' => $earlyCloses];

        $this->assertSame(
            ['Write the school year as two years in a row, like 2027-2028.', 'Enrollment must close on or after the day it opens.', 'Classes can\'t begin before enrollment opens.'],
            $periods->validate($form('2026-2028', '2026-06-01', '2026-05-01', '2026-05-15'), null)
        );
        $this->assertSame(['Choose the day enrollment opens.', 'The first day of classes is not a valid date.'], $periods->validate($form('2026-2027', '2026-02-30', '2026-08-15', 'soon'), null));

        $first = $periods->save(null, $form('2026-2027', '2026-06-01', '2026-08-15', '2026-08-17'));
        $this->assertSame(['School year 2026-2027 already has enrollment dates. Edit those instead.'], $periods->validate($form('2026-2027', '2026-06-01', '2026-08-15'), null));
        $this->assertSame([], $periods->validate($form('2026-2027', '2026-06-01', '2026-08-20'), $first), 'editing itself is fine');

        $this->assertSame('upcoming', $periods->current('2026-05-31')['state']);
        $this->assertSame('open', $periods->current('2026-06-01')['state']);
        $this->assertSame('open', $periods->current('2026-08-15')['state'], 'the closing day still counts');
        $this->assertSame(['closed', '2026-2027'], [$periods->current('2026-12-13')['state'], $periods->current('2026-12-13')['school_year']]);

        $second = $periods->save(null, $form('2027-2028', '2027-06-01', '2027-08-15'));
        $this->assertSame('2028-2029', $periods->nextSchoolYear(self::SYEAR));
        $this->assertSame(['upcoming', '2027-2028'], [$periods->current('2026-12-13')['state'], $periods->current('2026-12-13')['school_year']], 'the next year beats the one that closed');
        $this->assertSame(['open', '2026-2027'], [$periods->current('2026-07-01')['state'], $periods->current('2026-07-01')['school_year']], 'an open year beats an upcoming one');

        $periods->save($second, $form('2027-2028', '2026-12-01', '2027-08-15', '2027-08-16'));
        $now = $periods->current('2026-12-13');
        $this->assertSame(['open', '2027-2028', '2027-08-16'], [$now['state'], $now['school_year'], $now['classes_begin']]);
        $this->assertSame(['2027-2028', '2026-2027'], array_column($periods->all(), 'school_year'));
        $this->expectExceptionOnce(static fn () => $periods->save(999999, $form('2030-2031', '2030-06-01', '2030-08-15')), 'not found');

        // Early registration: a second window for the same school year.
        $early = static fn (string $earlyOpens, string $earlyCloses): array => $form('2028-2029', '2028-06-01', '2028-08-15', '', $earlyOpens, $earlyCloses);
        $this->assertSame(['For early registration, choose both the day it opens and the day it closes, or leave both empty.'], $periods->validate($early('2028-01-27', ''), null));
        $this->assertSame(['Early registration must close on or after the day it opens.'], $periods->validate($early('2028-02-27', '2028-01-27'), null));
        $this->assertSame(['Early registration must close before enrollment opens.'], $periods->validate($early('2028-01-27', '2028-06-01'), null));
        $third = $periods->save(null, $early('2028-01-29', '2028-02-29'));
        $this->assertSame(['2028-01-29', '2028-02-29'], [$periods->find($third)['early_opens'], $periods->find($third)['early_closes']]);
        $feb = $periods->current('2028-02-10');
        $this->assertSame(['open', 'early_registration', '2028-2029', '2028-02-29'], [$feb['state'], $feb['kind'], $feb['school_year'], $feb['closes']]);
        $march = $periods->current('2028-03-10');
        $this->assertSame(['upcoming', 'enrollment', '2028-06-01'], [$march['state'], $march['kind'], $march['opens']], 'after early registration: regular enrollment is next');
        $this->assertSame('enrollment', $periods->current('2028-07-01')['kind']);
        $this->assertSame('early_registration', $periods->current('2028-01-01')['kind'], 'before both: the first to open');
        $html = View::render('enrollment-window', ['window' => $feb, 'link' => false]);
        $this->assertStringContainsString('for early registration for SY 2028–2029', $html);
        self::$db->exec("DELETE FROM enrollment_periods WHERE id = {$third}");
        $this->assertSame('2027-2028', $periods->current('2026-12-13')['school_year'], 'back as before for the tests that follow');
    }

    /**
     * @depends testEnrollmentReviewSectionsAndExistingLearners
     */
    public function testAdminHomeOverview(): void
    {
        $this->assertSame(['submitted' => 0, 'under_review' => 0, 'to_enroll' => 0], (new Enrollment(self::$conn))->waiting());
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status)
            VALUES ('BB-0031', 'Ian', 'Go', 'Grade 7', 'none', 'submitted'), ('BB-0032', 'Jo', 'Ko', 'Grade 7', 'none', 'approved')");

        $overview = AdminOverview::build(self::$conn, '2026-07-01');
        $this->assertSame(['open', '2026-2027'], [$overview['window']['state'], $overview['window']['school_year']], 'dates saved by the enrollment dates test');
        $this->assertSame(['submitted' => 1, 'under_review' => 0, 'to_enroll' => 1], $overview['waiting']);
        $grades = array_column($overview['grades'], null, 'id');
        $this->assertArrayHasKey(self::$grade7, $grades);
        $this->assertSame(['Rosal', 'Sampaguita'], array_values(array_column($grades[self::$grade7]['sections'], 'name')));
        $this->assertSame(0, $grades[self::$grade7]['unplaced']);
        $this->assertFalse(in_array('Kindergarten', array_column($overview['grades'], 'title'), true), 'empty grades are left out');

        $html = View::render('admin-overview', ['overview' => $overview]);
        $this->assertStringContainsString('1 new application to review', $html);
        if ($grades[self::$grade7]['enrolled'] > 0) {
            $this->assertStringContainsString('<svg class="grade-chart"', $html);
            $this->assertStringContainsString('<title>' . View::e($grades[self::$grade7]['title']) . ': ' . $grades[self::$grade7]['enrolled'] . ' enrolled', $html);
        }
        $this->assertStringContainsString('1 approved learner to enroll', $html);
        $this->assertStringNotContainsString('under review', $html);
        $this->assertStringContainsString('The online form is open', $html);

        // Needs attention: how long the oldest has waited, overdue first.
        $today = AdminOverview::attention(self::$conn, date('Y-m-d'), true);
        $this->assertSame(['1 new application to review', 'oldest came in today', false], [$today[0]['text'], $today[0]['age'], $today[0]['overdue']]);
        $later = AdminOverview::attention(self::$conn, date('Y-m-d', strtotime('+10 days')), true);
        $this->assertSame(['1 new application to review', 'oldest waiting 10 days', true], [$later[0]['text'], $later[0]['age'], $later[0]['overdue']]);
        $this->assertSame(['1 approved learner to enroll', true], [$later[1]['text'], $later[1]['overdue']]);
        $html = View::render('attention', ['items' => $later]);
        $this->assertSame(2, substr_count($html, 'Overdue'), 'marked with a word, not colour alone');

        // The waiting lists are queues: oldest first. Other lists stay newest first.
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status, created_at)
            VALUES ('BB-0033', 'Kim', 'Lo', 'Grade 7', 'none', 'submitted', NOW() - INTERVAL '5 days')");
        $this->assertSame(['BB-0033', 'BB-0031'], array_column((new Enrollment(self::$conn))->applications('submitted', ''), 'ref'));
        $this->assertNotSame('BB-0033', (new Enrollment(self::$conn))->applications('', '')[0]['ref'], 'All: newest first');

        // Teachers get the same list on Home, without admin-only items.
        $teacherHome = View::render('home', ['user' => ['first_name' => 'T'], 'menu' => [], 'overview' => null, 'enrolled' => null,
            'attention' => AdminOverview::attention(self::$conn, date('Y-m-d'), false)]);
        $this->assertStringContainsString('Enrollment: needs attention', $teacherHome);
        $this->assertStringContainsString('2 new applications to review', $teacherHome);
        $this->assertStringNotContainsString('without a section', $teacherHome);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref IN ('BB-0031', 'BB-0032', 'BB-0033')");
        $this->assertStringNotContainsString('to review', View::render('admin-overview', ['overview' => AdminOverview::build(self::$conn, '2026-07-01')]));
    }

    /**
     * @depends testAdminHomeOverview
     */
    public function testAdminsEnterWalkInApplications(): void
    {
        $session = [];
        $csrf = Csrf::token($session);
        $admin = new SetupPages(self::$db, self::$conn, self::SYEAR, null, 1);
        self::$db->exec("DELETE FROM enrollment_periods; INSERT INTO enrollment_periods (school_year, enrollment_opens, enrollment_closes)
            VALUES ('2026-2027', CURRENT_DATE - 60, CURRENT_DATE - 1)");
        $valid = [
            'csrf' => $csrf, 'first_name' => 'Rhea', 'middle_name' => '', 'last_name' => "O'Neil", 'name_suffix' => '',
            'lrn' => '1234 5678 9012', 'birth_date' => '2013-04-02', 'sex' => 'Female', 'birthplace' => 'Batu-Batu',
            'address' => 'Purok 2', 'grade_level' => 'Grade 7', 'enrollment_type' => 'New', 'prev_school' => '',
            'last_grade' => 'Grade 6', 'parent_name' => "Lita O'Neil", 'parent_relationship' => 'Mother',
            'parent_contact' => '0917 123 4567', 'parent_email' => '', 'documents' => ['birth_certificate', 'report_card', 'bogus'],
            'mother_tongue' => 'Sinama', 'is_4ps' => 'yes', 'household_4ps_id' => '1234-5678', 'same_address' => '1',
            'mother_name' => 'Lita Santos', 'mother_contact' => '0917 765 4321', 'prev_school_id' => '304512',
            'consent' => '1',
        ];

        // Closed online, but walk-ins can still be entered.
        $page = $admin->handle('enrollment', ['view' => 'new'], [], false, $session)['html'];
        $this->assertStringContainsString('online enrollment is closed', $page);
        $this->assertStringContainsString('Add walk-in application', $admin->handle('enrollment', [], [], false, $session)['html']);

        $bad = $admin->handle('enrollment', ['view' => 'new'], ['enrollment_type' => 'Transferee', 'lrn' => '123', 'parent_contact' => 'abc', 'birth_date' => '2099-01-01', 'consent' => ''] + $valid, true, $session)['html'];
        foreach (['Enter the previous school', 'The LRN is 12 digits', 'Enter a mobile number', 'Check the birthdate', 'Read the privacy notice to the parent or guardian'] as $message) {
            $this->assertStringContainsString($message, $bad);
        }
        $this->assertStringContainsString('aria-invalid="true"', $bad);
        $this->assertSame(0, (int) self::$db->query("SELECT count(*) FROM enrollment_applications WHERE last_name = 'O''Neil'")->fetchColumn());

        $done = $admin->handle('enrollment', ['view' => 'new'], $valid, true, $session);
        $this->assertArrayHasKey('redirect', $done);
        $this->assertMatchesRegularExpression('/Walk-in application saved\. Reference 2627-\d{4}-\d{6}-\d{2}/', $session['flash']['text']);
        $row = self::$db->query("SELECT * FROM enrollment_applications WHERE last_name = 'O''Neil'")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(
            ['walk_in', 1, 'submitted', '2026-2027', '123456789012', 'Rhea O\'Neil', 'birth_certificate,report_card', 'birth_certificate,report_card', 'Mother'],
            [$row['source'], (int) $row['created_by'], $row['status'], $row['school_year'], $row['learner_ref_no'], $row['learner_name'], $row['documents'], $row['documents_received'], $row['parent_relationship']]
        );
        // Tagged with the window open today (none: left empty).
        $window = (new EnrollmentPeriods(self::$conn))->current(date('Y-m-d'));
        $this->assertSame($window['state'] === 'open' ? $window['kind'] : null, $row['intake']);
        $this->assertSame(['Sinama', true, '1234-5678', 'Purok 2', 'Lita Santos', '304512', null], [
            $row['mother_tongue'], $row['is_4ps'], $row['household_4ps_id'], $row['permanent_address'], $row['mother_name'], $row['prev_school_id'], $row['shs_track'],
        ]);
        $shown = html_entity_decode($admin->handle('enrollment', ['id' => (string) $row['id']], [], false, $session)['html'], ENT_QUOTES);
        $this->assertStringContainsString('Walk-in application entered by ', $shown);
        foreach (['DepEd enrollment form', 'Sinama', "Mother's maiden name", 'Lita Santos · 0917 765 4321', '304512', 'Show sensitive details'] as $text) {
            $this->assertStringContainsString($text, $shown);
        }
        $this->assertNotNull($row['consent_at'], 'the guardian agreed to the privacy notice');

        // 4Ps is sensitive: shown only when opened, and the opening is recorded.
        $this->assertStringNotContainsString('Household ID 1234-5678', $shown);
        $opened = $admin->handle('enrollment', ['id' => (string) $row['id']], ['csrf' => $csrf, 'action' => 'sensitive'], true, $session)['html'];
        $this->assertStringContainsString('Yes: Household ID 1234-5678', $opened);
        $this->assertSame(1, (int) self::$db->query('SELECT count(*) FROM enrollment_sensitive_views WHERE staff_id = 1 AND application_id = ' . (int) $row['id'])->fetchColumn());
        $again = $admin->handle('enrollment', ['id' => (string) $row['id']], [], false, $session)['html'];
        $this->assertStringContainsString('Opened once', $again);
        $this->assertStringNotContainsString('Household ID 1234-5678', $again);

        // Senior High needs the semester and track.
        $shs = $admin->handle('enrollment', ['view' => 'new'], ['grade_level' => 'Grade 11', 'lrn' => ''] + $valid, true, $session)['html'];
        $this->assertStringContainsString('Choose the Senior High semester.', $shs);
        $this->assertStringContainsString('Choose the Senior High track.', $shs);

        // The same LRN again is refused, like on the online form.
        $again = $admin->handle('enrollment', ['view' => 'new'], $valid, true, $session)['html'];
        $this->assertStringContainsString('An application with this LRN already exists', $again);

        // Admin-only: a teacher gets the list instead.
        $teacherPage = (new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER))->handle('enrollment', ['view' => 'new'], $valid, true, $session)['html'];
        $this->assertStringNotContainsString('Add a walk-in application', $teacherPage);
        $this->assertStringNotContainsString('Add walk-in application', $teacherPage);
        $this->assertSame(1, (int) self::$db->query("SELECT count(*) FROM enrollment_applications WHERE last_name = 'O''Neil'")->fetchColumn());

        // Online applications are marked as such.
        $this->assertSame(0, (int) self::$db->query("SELECT count(*) FROM enrollment_applications WHERE source IS NULL")->fetchColumn());
        self::$db->exec("DELETE FROM enrollment_applications WHERE last_name = 'O''Neil'");
    }

    /**
     * @depends testEnrollmentReviewSectionsAndExistingLearners
     */
    public function testOnlyTheAdviserOrAdminSeesSensitiveDetails(): void
    {
        // Dan (student 9101) was enrolled in Sampaguita, which TEACHER advises.
        self::$db->exec("UPDATE enrollment_applications SET religion = 'Islam', is_ip = true, ip_group = 'Sama' WHERE ref = 'BB-0012'");
        $id = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-0012'")->fetchColumn();
        $session = [];
        $csrf = Csrf::token($session);
        $views = static fn (): int => (int) self::$db->query('SELECT count(*) FROM enrollment_sensitive_views WHERE application_id = ' . $id)->fetchColumn();

        $other = new SetupPages(self::$db, self::$conn, self::SYEAR, 999);
        $page = html_entity_decode($other->handle('enrollment', ['id' => (string) $id], [], false, $session)['html'], ENT_QUOTES);
        $this->assertStringContainsString("Only administrators and the learner's adviser", $page);
        $this->assertStringNotContainsString('Show sensitive details', $page);
        $refused = $other->handle('enrollment', ['id' => (string) $id], ['csrf' => $csrf, 'action' => 'sensitive'], true, $session);
        $this->assertArrayHasKey('redirect', $refused);
        $this->assertSame('error', $session['flash']['type']);
        $this->assertSame(0, $views(), 'nothing recorded');

        $adviser = new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER);
        $opened = $adviser->handle('enrollment', ['id' => (string) $id], ['csrf' => $csrf, 'action' => 'sensitive'], true, $session)['html'];
        $this->assertStringContainsString('Islam', $opened);
        $this->assertStringContainsString('Yes: Sama', $opened);
        $this->assertSame(1, $views());
        $this->assertStringNotContainsString('Opened once', $adviser->handle('enrollment', ['id' => (string) $id], [], false, $session)['html'], 'only admins see who opened them');

        // Not yet enrolled: no adviser yet, so teachers can't open them.
        $this->assertFalse((new SensitiveDetails(self::$conn, self::SYEAR, date('Y-m-d')))->allowed(['student_id' => null], self::TEACHER));
        $this->assertTrue((new SensitiveDetails(self::$conn, self::SYEAR, date('Y-m-d')))->allowed(['student_id' => null], null), 'admins can');
    }

    public function testFamiliesCheckStatusWithReferenceAndPhoneDigits(): void
    {
        require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusStatusCheck.fnc.php';
        // Fresh references and address each run: failed-try counters last an hour.
        $refA = sprintf('BATU-2026-%06d', random_int(0, 499999));
        $refB = sprintf('BATU-2026-%06d', random_int(600000, 999999));
        $ip = '203.0.113.' . random_int(1, 254) . '#' . bin2hex(random_bytes(4));
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status, decision_note)
            VALUES ('{$refA}', 'Ria', 'Tan', 'Grade 7', '+63 917 123 4567', 'rejected', 'Grade 7 is full'),
                   ('{$refB}', 'Rio', 'Tan', 'Grade 7', 'none', 'submitted', NULL)");

        $found = SmartCampusStatusCheck(self::$conn, ' ' . strtolower($refA) . ' ', '4567', $ip);
        $this->assertSame('found', $found['result'], 'lower case and spaces are fine');
        $this->assertSame([$refA, 'rejected', 'Grade 7 is full'], [$found['application']['ref'], $found['application']['status'], $found['application']['reason']]);
        $this->assertArrayNotHasKey('first_name', $found['application'], 'never the learner\'s details');

        // Wrong digits and an unknown reference look the same.
        $this->assertSame(['result' => 'not_found', 'application' => null], SmartCampusStatusCheck(self::$conn, $refA, '1234', $ip));
        $this->assertSame(['result' => 'not_found', 'application' => null], SmartCampusStatusCheck(self::$conn, 'BATU-2026-999999', '4567', $ip));
        $this->assertSame('invalid', SmartCampusStatusCheck(self::$conn, $refB, 'none', $ip)['result'], 'letters are not digits');
        $this->assertSame('not_found', SmartCampusStatusCheck(self::$conn, $refB, '0000', $ip)['result'], 'no phone on file: nothing matches');
        $this->assertSame('invalid', SmartCampusStatusCheck(self::$conn, $refA, '45678', $ip)['result']);
        $this->assertSame('invalid', SmartCampusStatusCheck(self::$conn, 'BB-0001', '4567', $ip)['result']);

        // Too many wrong tries for one reference: locked for the hour, even with the right digits.
        $other = $ip . '-b';
        for ($i = 0; $i < SMARTCAMPUS_STATUS_REF_LIMIT; $i++) {
            SmartCampusStatusCheck(self::$conn, $refA, sprintf('%04d', $i), $other . $i);
        }
        $this->assertSame('locked', SmartCampusStatusCheck(self::$conn, $refA, '4567', $ip . '-c')['result']);

        // And for one address, across references.
        $busy = $ip . '-d';
        for ($i = 0; $i < SMARTCAMPUS_STATUS_IP_LIMIT; $i++) {
            SmartCampusStatusCheck(self::$conn, sprintf('BATU-2025-%06d', random_int(0, 999999)), '0000', $busy);
        }
        $this->assertSame('locked', SmartCampusStatusCheck(self::$conn, $refB, '0000', $busy)['result']);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref IN ('{$refA}', '{$refB}')");
    }

    public function testStatusPageListsOnlyTheDocumentsStillNeeded(): void
    {
        require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusStatusCheck.fnc.php';
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status, enrollment_type, documents_received)
            VALUES ('BATU-2026-880001', 'Ana', 'Go', 'Grade 7', '09170000001', 'enrolled', 'New', 'birth_certificate,report_card'),
                   ('BATU-2026-880002', 'Ben', 'Go', 'Grade 7', '09170000002', 'enrolled', 'New', 'report_card'),
                   ('BATU-2026-880003', 'Cy', 'Go', 'Grade 8', '09170000003', 'approved', 'Transferee', NULL),
                   ('BATU-2026-880004', 'Di', 'Go', 'Grade 8', '09170000004', 'rejected', 'New', NULL)");
        $status = static fn (string $ref): array => SmartCampusStatusForVerifiedRef(self::$conn, $ref);

        $complete = $status('BATU-2026-880001');
        $this->assertSame([[], false], [$complete['missing'], $complete['can_visit']], 'enrolled with everything in: no visit to book');

        $this->assertSame([['PSA birth certificate'], true], [$status('BATU-2026-880002')['missing'], $status('BATU-2026-880002')['can_visit']]);
        $this->assertSame(['PSA birth certificate', 'Report card (SF9)', 'Transfer credentials'], $status('BATU-2026-880003')['missing'], 'a transferee also brings credentials');
        $this->assertSame([[], false], [$status('BATU-2026-880004')['missing'], $status('BATU-2026-880004')['can_visit']], 'rejected: nothing to bring');

        $this->assertSame('The learner is enrolled, and the school has the required documents.', SmartCampusStatusNextStep('enrolled', false));
        $this->assertStringContainsString('October 31', SmartCampusStatusNextStep('enrolled', true));
        $this->assertStringContainsString('reviewing', SmartCampusStatusNextStep('under_review', false));
        $this->assertSame('', SmartCampusStatusNextStep('something_else', false));

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref LIKE 'BATU-2026-88000%'");
    }

    public function testFamiliesPickAVisitTimeForDocuments(): void
    {
        require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusStatusCheck.fnc.php';
        $this->assertSame(['08:00', '09:30', '13:30'], VisitSlots::parseTimes('9:30, 8:00; 1:30 PM, 13:30'), 'sorted, duplicates once');
        $this->assertSame(['00:15', '12:00'], VisitSlots::parseTimes('12:15 AM 12 pm'));
        $this->assertNull(VisitSlots::parseTimes('9:75'));
        $this->assertNull(VisitSlots::parseTimes('noon'));
        $this->assertSame(
            ['Choose today or a day ahead.', 'Write the times, like 8:00, 9:00, 13:30 (or 1:30 PM).', 'Families per time must be a number from 1 to 200.'],
            VisitSlots::validate(['date' => '2026-01-01', 'times' => '', 'capacity' => '0'], '2026-12-14')
        );

        $slots = new VisitSlots(self::$conn);
        $day = date('Y-m-d', strtotime('+3 days'));
        $this->assertSame(2, $slots->add(['date' => $day, 'times' => '8:00, 9:00', 'capacity' => '1'], null));
        $this->assertSame(0, $slots->add(['date' => $day, 'times' => '8:00', 'capacity' => ''], null), 'already offered');
        self::$db->exec("INSERT INTO enrollment_visit_slots (visit_date, starts_at, capacity) VALUES (CURRENT_DATE - 1, '08:00', 5)");
        $now = date('Y-m-d H:i:s');
        $open = SmartCampusOpenVisitSlots(self::$conn, $now);
        $this->assertSame([[$day, '08:00', 1], [$day, '09:00', 1]], array_map(static fn (array $s): array => [$s['visit_date'], $s['starts_at'], $s['left']], $open), 'only times ahead');

        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status)
            VALUES ('BATU-2026-770001', 'Ina', 'Lu', 'Grade 7', '09170000001', 'approved'),
                   ('BATU-2026-770002', 'Ola', 'Lu', 'Grade 8', '09170000002', 'submitted'),
                   ('BATU-2026-770003', 'Pia', 'Lu', 'Grade 9', '09170000003', 'rejected')");
        $id = static fn (string $ref): int => (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = '{$ref}'")->fetchColumn();
        [$eight, $nine] = [$open[0]['id'], $open[1]['id']];
        $past = (int) self::$db->query('SELECT id FROM enrollment_visit_slots WHERE visit_date < CURRENT_DATE')->fetchColumn();

        SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770001'), $eight, $now);
        $this->expectExceptionOnce(static fn () => SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770002'), $eight, $now), 'just filled up');
        $this->expectExceptionOnce(static fn () => SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770002'), $past, $now), 'no longer available');
        $this->expectExceptionOnce(static fn () => SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770003'), $nine, $now), 'can\'t book');
        SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770001'), $eight, $now);
        $this->assertSame([[$day, '09:00', 1]], array_map(static fn (array $s): array => [$s['visit_date'], $s['starts_at'], $s['left']], SmartCampusOpenVisitSlots(self::$conn, $now)), 'a full time is not offered; picking the same time again is fine');

        // What the family sees, and what staff see.
        $mine = SmartCampusStatusForVerifiedRef(self::$conn, 'BATU-2026-770001');
        $this->assertSame([SmartCampusVisitLabel($day, '08:00'), $eight, true], [$mine['visit'], $mine['visit_slot_id'], $mine['can_visit']]);
        $this->assertFalse(SmartCampusStatusForVerifiedRef(self::$conn, 'BATU-2026-770003')['can_visit']);
        $this->assertSame([$day, '08:00:00'], [(new Enrollment(self::$conn))->find($id('BATU-2026-770001'))['visit_date'], (new Enrollment(self::$conn))->find($id('BATU-2026-770001'))['visit_starts_at']]);
        $upcoming = $slots->upcoming(date('Y-m-d'));
        $this->assertSame(['Ina Lu'], array_column($upcoming[0]['families'], 'name'));
        $html = View::render('enrollment-visits', ['slots' => $upcoming, 'form' => VisitSlots::form([]), 'errors' => [], 'csrf' => 't', 'here' => './?page=enrollment&view=visits']);
        $this->assertStringContainsString('1 of 1 (full)', $html);
        $this->assertSame(1, substr_count($html, 'name="remove"'), 'only the empty time can be removed');

        $this->expectExceptionOnce(static fn () => $slots->delete($eight), 'nobody has picked');
        SmartCampusBookVisitSlot(self::$conn, $id('BATU-2026-770001'), null, $now);
        $this->assertNull(SmartCampusStatusForVerifiedRef(self::$conn, 'BATU-2026-770001')['visit'], 'cancelled');
        $slots->delete($eight);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref LIKE 'BATU-2026-77000_'");
        self::$db->exec('DELETE FROM enrollment_visit_slots');
    }

    public function testStatusChangesFollowOneTable(): void
    {
        $this->assertTrue(Enrollment::can(['status' => 'submitted'], 'under_review'));
        $this->assertTrue(Enrollment::can(['status' => 'under_review'], 'rejected'));
        $this->assertFalse(Enrollment::can(['status' => 'under_review'], 'under_review'));
        $this->assertFalse(Enrollment::can(['status' => 'approved'], 'rejected'), 'a decision stands');
        $this->assertFalse(Enrollment::can(['status' => 'rejected'], 'approved'));
        $this->assertFalse(Enrollment::can(['status' => 'submitted'], 'enrolled'), 'approve first');
        $this->assertTrue(Enrollment::can(['status' => 'approved', 'student_id' => null], 'enrolled'));
        $this->assertTrue(Enrollment::can(['status' => 'enrolled', 'student_id' => null], 'enrolled'), 'old rows marked enrolled without a learner');
        $this->assertFalse(Enrollment::can(['status' => 'enrolled', 'student_id' => 5], 'enrolled'));
        $this->assertFalse(Enrollment::can(['status' => 'submitted', 'purged_at' => '2026-01-01'], 'approved'), 'cleared applications are closed');
        $this->assertFalse(Enrollment::can(['status' => 'weird'], 'approved'));

        // Every status the app uses has a row, and every target is a status.
        $this->assertSame(array_keys(Enrollment::STATUSES), array_keys(Enrollment::TRANSITIONS) + array_keys(Enrollment::STATUSES));
        foreach (Enrollment::TRANSITIONS as $targets) {
            $this->assertSame([], array_diff($targets, array_keys(Enrollment::STATUSES)));
        }

        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status)
            VALUES ('BB-0041', 'Lu', 'Ma', 'Grade 7', 'none', 'under_review')");
        $id = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-0041'")->fetchColumn();
        $enrollment = new Enrollment(self::$conn);
        $this->expectExceptionOnce(static fn () => $enrollment->markUnderReview($id), 'already under review');
        $enrollment->decide($id, false, 'Full');
        $this->expectExceptionOnce(static fn () => $enrollment->decide($id, true), 'already rejected, so it can no longer be approved');
        $this->expectExceptionOnce(static fn () => $enrollment->markUnderReview($id), 'Only a new application can be marked under review');
        $html = View::render('enrollment-application', ['application' => $enrollment->find($id), 'sections' => [], 'matches' => [], 'csrf' => 't', 'admin' => true, 'preferred' => [], 'today' => date('Y-m-d')]);
        $this->assertStringNotContainsString('value="approve"', $html, 'no button for a change the table refuses');
        self::$db->exec("DELETE FROM enrollment_applications WHERE ref = 'BB-0041'");
    }

    public function testAdminPrintsAndDownloadsTheApplicationList(): void
    {
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, middle_name, last_name, learner_name, grade_level, learner_ref_no, enrollment_type, status) VALUES
            ('BB-PL1', 'Zoe', 'Ma', 'Abad', NULL, 'Grade 10', '400000000101', 'New', 'approved'),
            ('BB-PL2', 'Yan', NULL, 'Cruz', NULL, 'Grade 7', NULL, 'Transferee', 'approved'),
            ('BB-PL3', NULL, NULL, NULL, 'Old Form Name', 'Grade 7', NULL, 'New', 'approved'),
            ('BB-PL4', 'Xia', NULL, 'Bello', NULL, 'Grade 7', NULL, 'New', 'submitted')");
        $admin = new SetupPages(self::$db, self::$conn, self::SYEAR, null, 1);
        $session = [];

        $this->assertSame(['BB-PL2', 'BB-PL3', 'BB-PL1'], array_column((new Enrollment(self::$conn))->printList('approved', 'BB-PL'), 'ref'), 'Grade 7 before Grade 10, then by name');

        $page = html_entity_decode($admin->handle('enrollment', ['status' => 'approved', 'q' => 'BB-PL', 'format' => 'print'], [], false, $session)['html'], ENT_QUOTES);
        $this->assertStringContainsString('Enrollment list', $page);
        $this->assertStringContainsString('Status: Approved, matching "BB-PL"', $page);
        $this->assertStringContainsString('Abad, Zoe Ma', $page);
        $this->assertStringContainsString('Old Form Name', $page);
        $this->assertStringContainsString('400000000101', $page);
        $this->assertStringNotContainsString('Bello', $page, 'submitted is not on the Approved list');
        $this->assertStringContainsString('Print list', $admin->handle('enrollment', [], [], false, $session)['html']);

        $csv = $admin->handle('enrollment', ['status' => 'approved', 'q' => 'BB-PL', 'format' => 'csv'], [], false, $session)['download'];
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Name (Last, First, Middle)\",LRN,Grade,Type,Status,Applied,Reference", $csv['body']);
        $this->assertSame(4, substr_count($csv['body'], "\n"), 'header and three approved learners');

        // Teachers see the screen list, not the admin print.
        $teacher = new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER);
        $teacherPage = $teacher->handle('enrollment', ['status' => 'approved', 'format' => 'csv'], [], false, $session);
        $this->assertArrayNotHasKey('download', $teacherPage);
        $this->assertStringNotContainsString('Print list', $teacherPage['html']);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref LIKE 'BB-PL_'");
    }

    public function testAdminClearsOldApplicationsThatDidNotEnroll(): void
    {
        self::$db->exec("INSERT INTO enrollment_applications (ref, learner_name, first_name, last_name, birth_date, address, grade_level, sex, school_year, parent_name, parent_contact, religion, status, created_at, student_id)
            VALUES ('BB-OLD1', 'Old One', 'Old', 'One', '2010-01-01', 'Purok 9', 'Grade 8', 'Male', '2024-2025', 'Pa One', '09171234567', 'Islam', 'rejected', NOW() - INTERVAL '400 days', NULL),
                   ('BB-OLD2', 'Old Two', 'Old', 'Two', '2010-01-01', 'Purok 9', 'Grade 8', 'Male', '2024-2025', 'Pa Two', '09171234567', NULL, 'enrolled', NOW() - INTERVAL '400 days', 9101),
                   ('BB-NEW1', 'New One', 'New', 'One', '2010-01-01', 'Purok 9', 'Grade 8', 'Male', '2026-2027', 'Pa New', '09171234567', NULL, 'rejected', NOW() - INTERVAL '300 days', NULL)");
        $session = [];
        $csrf = Csrf::token($session);
        $admin = new SetupPages(self::$db, self::$conn, self::SYEAR, null, 1);

        $list = $admin->handle('enrollment', [], [], false, $session)['html'];
        $this->assertStringContainsString('Clear 1 old application', $list);
        $this->assertStringNotContainsString('Clear 1 old application', (new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER))->handle('enrollment', [], [], false, $session)['html'], 'admins only');

        $admin->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'clear-old', 'confirm' => '2'], true, $session);
        $this->assertStringContainsString('Type the number of applications (1)', $session['flash']['text']);
        (new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER))->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'clear-old', 'confirm' => '1'], true, $session);
        $this->assertNull(self::$db->query("SELECT purged_at FROM enrollment_applications WHERE ref = 'BB-OLD1'")->fetchColumn(), 'a teacher cannot clear');

        $admin->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'clear-old', 'confirm' => '1'], true, $session);
        $this->assertSame('Cleared the personal details of 1 old application.', $session['flash']['text']);
        $rows = self::$db->query("SELECT ref, learner_name, last_name, birth_date, address, parent_contact, religion, grade_level, sex, status, purged_at IS NOT NULL AS purged
            FROM enrollment_applications WHERE ref IN ('BB-OLD1', 'BB-OLD2', 'BB-NEW1') ORDER BY ref")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame(['BB-NEW1', 'New One', false], [$rows[0]['ref'], $rows[0]['learner_name'], $rows[0]['purged']], 'under a year: kept');
        $this->assertSame(['BB-OLD1', null, null, null, null, null, null, 'Grade 8', 'Male', 'rejected', true], array_values($rows[1]));
        $this->assertSame(['Old Two', false], [$rows[2]['learner_name'], $rows[2]['purged']], 'enrolled: part of the school record');

        $id = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-OLD1'")->fetchColumn();
        $this->assertStringContainsString('Details cleared', $admin->handle('enrollment', ['q' => 'BB-OLD1'], [], false, $session)['html']);
        $page = $admin->handle('enrollment', ['id' => (string) $id], [], false, $session)['html'];
        $this->assertStringContainsString('The personal details were cleared on', $page);
        $this->assertStringNotContainsString('Save documents', $page);
        $admin->handle('enrollment', ['id' => (string) $id], ['csrf' => $csrf, 'action' => 'approve'], true, $session);
        $this->assertStringContainsString('can no longer be changed', $session['flash']['text']);
        $this->assertSame(0, (new ApplicationRetention(self::$conn))->due(date('Y-m-d')), 'nothing left to clear');

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref IN ('BB-OLD1', 'BB-OLD2', 'BB-NEW1')");
    }

    public function testEnrolledLearnersToFollowUp(): void
    {
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username) VALUES (9201, 'Tia', 'Go', 'tgo');
            INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, school_year, enrollment_type, parent_contact, status, student_id, documents_received)
            VALUES ('BB-FU1', 'Tia', 'Go', 'Grade 8', '2026-2027', 'Transferee', 'none', 'enrolled', 9201, 'birth_certificate'),
                   ('BB-FU2', 'Uma', 'Go', 'Grade 8', '2026-2027', 'New', 'none', 'approved', NULL, '')");
        [$tia, $uma] = array_map('intval', self::$db->query("SELECT id FROM enrollment_applications WHERE ref IN ('BB-FU1', 'BB-FU2') ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN));
        $session = [];
        $csrf = Csrf::token($session);
        $teacher = new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER);
        $enrollment = new Enrollment(self::$conn);
        $before = $enrollment->followUpCounts();

        $this->assertContains('BB-FU1', array_column($enrollment->applications('', '', 'documents'), 'ref'));
        $this->assertNotContains('BB-FU2', array_column($enrollment->applications('', '', 'documents'), 'ref'), 'not enrolled yet');
        $this->assertContains('BB-FU1', array_column($enrollment->applications('', '', 'lis'), 'ref'));
        $list = $teacher->handle('enrollment', ['follow' => 'documents'], [], false, $session)['html'];
        $this->assertStringContainsString('Documents pending (' . $before['documents'] . ')', $list);
        $this->assertStringContainsString('documents pending, not in LIS', $list);

        $page = html_entity_decode($teacher->handle('enrollment', ['id' => (string) $tia], [], false, $session)['html'], ENT_QUOTES);
        $this->assertStringContainsString('Temporarily enrolled: documents pending.', $page);
        $this->assertStringContainsString('Still needs Report card (SF9), Transfer credentials.', $page);
        $this->assertMatchesRegularExpression('/(Due by|It was due by) Sat, Oct 31, 2026\./', $page);

        // Teachers mark the learner as encoded in LIS, and can undo it.
        $teacher->handle('enrollment', ['id' => (string) $tia], ['csrf' => $csrf, 'action' => 'lis'], true, $session);
        $this->assertSame('Marked as encoded in LIS.', $session['flash']['text']);
        $this->assertSame(self::TEACHER, (int) self::$db->query("SELECT lis_encoded_by FROM enrollment_applications WHERE id = {$tia}")->fetchColumn());
        $this->assertSame($before['lis'] - 1, $enrollment->followUpCounts()['lis']);
        $this->assertStringContainsString('Encoded in LIS on ', $teacher->handle('enrollment', ['id' => (string) $tia], [], false, $session)['html']);
        $teacher->handle('enrollment', ['id' => (string) $tia], ['csrf' => $csrf, 'action' => 'lis-undo'], true, $session);
        $this->assertNull(self::$db->query("SELECT lis_encoded_at FROM enrollment_applications WHERE id = {$tia}")->fetchColumn());

        // Not enrolled: refused.
        $teacher->handle('enrollment', ['id' => (string) $uma], ['csrf' => $csrf, 'action' => 'lis'], true, $session);
        $this->assertSame(['error', 'Only an enrolled learner can be marked as encoded in LIS.'], [$session['flash']['type'], $session['flash']['text']]);

        // Every document in: off the documents list.
        $enrollment->saveReceived($tia, ['birth_certificate', 'report_card', 'transfer_credentials']);
        $this->assertSame($before['documents'] - 1, $enrollment->followUpCounts()['documents']);

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref IN ('BB-FU1', 'BB-FU2'); DELETE FROM students WHERE student_id = 9201");
    }

    public function testFollowUpListsMarkManyAtOnce(): void
    {
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username) VALUES (9211, 'Vi', 'Ho', 'vho'), (9212, 'Wu', 'Ho', 'who'), (9213, 'Xi', 'Ho', 'xho');
            INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, school_year, enrollment_type, parent_contact, status, student_id, documents_received)
            VALUES ('BB-BK1', 'Vi', 'Ho', 'Grade 9', '2026-2027', 'Transferee', 'none', 'enrolled', 9211, 'other'),
                   ('BB-BK2', 'Wu', 'Ho', 'Grade 9', '2026-2027', 'New', 'none', 'enrolled', 9212, 'birth_certificate'),
                   ('BB-BK3', 'Xi', 'Ho', 'Grade 9', '2026-2027', 'New', 'none', 'enrolled', 9213, ''),
                   ('BB-BK4', 'Yo', 'Ho', 'Grade 9', '2026-2027', 'New', 'none', 'approved', NULL, '')");
        $ids = array_map('intval', self::$db->query("SELECT id FROM enrollment_applications WHERE ref LIKE 'BB-BK_' ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN));
        $session = [];
        $csrf = Csrf::token($session);
        $teacher = new SetupPages(self::$db, self::$conn, self::SYEAR, self::TEACHER);
        $enrollment = new Enrollment(self::$conn);

        // The follow-up lists get tick boxes; other lists don't.
        $list = $teacher->handle('enrollment', ['follow' => 'lis'], [], false, $session)['html'];
        $this->assertStringContainsString('name="ids[]" value="' . $ids[0] . '"', $list);
        $this->assertStringContainsString('Mark ticked as encoded in LIS', $list);
        $this->assertStringNotContainsString('name="ids[]"', $teacher->handle('enrollment', [], [], false, $session)['html']);

        // Ticked ones only; the not-enrolled one is never changed.
        $teacher->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'bulk-lis', 'scope' => 'ticked', 'ids' => [(string) $ids[0], (string) $ids[1], (string) $ids[3], 'x']], true, $session);
        $this->assertSame('2 learners marked as encoded in LIS. To undo one, open the learner\'s application.', $session['flash']['text']);
        $this->assertSame([true, true, false, false], array_map(
            static fn (int $id): bool => self::$db->query("SELECT lis_encoded_at IS NOT NULL FROM enrollment_applications WHERE id = {$id}")->fetchColumn(),
            $ids
        ));
        $this->assertSame([self::TEACHER], array_values(array_unique(array_map('intval', self::$db->query("SELECT lis_encoded_by FROM enrollment_applications WHERE ref IN ('BB-BK1', 'BB-BK2')")->fetchAll(PDO::FETCH_COLUMN)))));

        // Nothing ticked: says so.
        $teacher->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'bulk-lis', 'scope' => 'ticked'], true, $session);
        $this->assertSame(['error', 'Tick the learners to mark first.'], [$session['flash']['type'], $session['flash']['text']]);

        // "All listed": the required documents, keeping what was ticked before.
        $teacher->handle('enrollment', [], ['csrf' => $csrf, 'action' => 'bulk-documents', 'scope' => 'all', 'listed' => array_map('strval', $ids)], true, $session);
        $this->assertSame('Required documents marked received for 3 learners. To change one, open the learner\'s application.', $session['flash']['text']);
        $received = self::$db->query("SELECT ref, documents_received FROM enrollment_applications WHERE ref LIKE 'BB-BK_' ORDER BY ref")->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertSame([
            'BB-BK1' => 'birth_certificate,report_card,transfer_credentials,other',
            'BB-BK2' => 'birth_certificate,report_card',
            'BB-BK3' => 'birth_certificate,report_card',
            'BB-BK4' => '',
        ], $received);
        $this->assertNotContains('BB-BK1', array_column($enrollment->applications('', '', 'documents'), 'ref'));
        $this->assertSame(0, $enrollment->receiveRequiredMany($ids), 'nothing left to change');

        self::$db->exec("DELETE FROM enrollment_applications WHERE ref LIKE 'BB-BK_'; DELETE FROM students WHERE student_id IN (9211, 9212, 9213)");
    }

    /**
     * @depends testSectionsSetupPlacementAndClassChanges
     */
    public function testContinuingLearnersConfirmForNextYear(): void
    {
        // Learner 9401 in Grade 7, section Rosal (advised by TEACHER).
        $rosal = (int) self::$db->query("SELECT cp.course_period_id FROM course_periods cp JOIN courses c USING (course_id)
            JOIN course_subjects cs ON cs.subject_id = c.subject_id WHERE cs.title = 'Advisory' AND cp.short_name = 'Rosal' AND cp.syear = " . self::SYEAR)->fetchColumn();
        $course = (int) self::$db->query("SELECT course_id FROM course_periods WHERE course_period_id = {$rosal}")->fetchColumn();
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name) VALUES (9401, 'Ria', 'Ong');
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id) VALUES (2026, 1, 9401, " . self::$grade7 . ", '2026-06-15', 1);
            INSERT INTO schedule (syear, school_id, student_id, start_date, course_id, course_period_id) VALUES (2026, 1, 9401, '2026-06-15', {$course}, {$rosal})");
        $today = '2027-01-20';
        $slips = new ContinuingConfirmation(self::$conn, self::SYEAR, $today);

        // No dates for next year yet: no slip.
        self::$db->exec("DELETE FROM enrollment_periods; INSERT INTO enrollment_periods (school_year, enrollment_opens, enrollment_closes) VALUES ('2026-2027', '2026-05-01', '2026-06-30')");
        $this->assertNull($slips->slip(9401));
        $this->expectExceptionOnce(static fn () => $slips->answer(9401, true), 'not open for you');

        // Next year's dates are upcoming: the slip shows, with the next grade.
        self::$db->exec("INSERT INTO enrollment_periods (school_year, enrollment_opens, enrollment_closes) VALUES ('2027-2028', '2027-05-01', '2027-06-30')");
        $slip = $slips->slip(9401);
        $this->assertSame(['2027-2028', '2027-06-30', null], [$slip['school_year'], $slip['closes'], $slip['continuing']]);
        $nextGrade = (string) self::$db->query("SELECT title FROM school_gradelevels WHERE sort_order > (SELECT sort_order FROM school_gradelevels WHERE id = " . self::$grade7 . ") ORDER BY sort_order LIMIT 1")->fetchColumn();
        $this->assertSame($nextGrade, $slip['next_grade']);
        $home = View::render('home', ['user' => ['first_name' => 'Ria'], 'menu' => [], 'overview' => null, 'enrolled' => null, 'slip' => $slip, 'csrf' => 'x']);
        $this->assertStringContainsString('Will you continue at this school? You would be in ' . $nextGrade . '. Please answer by Wed, Jun 30, 2027.', $home);
        $this->assertStringContainsString('value="yes"', $home);

        $slips->answer(9401, true);
        $this->assertTrue($slips->slip(9401)['continuing']);
        $this->assertSame([$rosal => ['continuing' => 1, 'leaving' => 0]], $slips->bySection());
        $slips->answer(9401, false);
        $this->assertSame([$rosal => ['continuing' => 0, 'leaving' => 1]], $slips->bySection(), 'one answer per learner, changeable');
        $answered = View::render('home', ['user' => ['first_name' => 'Ria'], 'menu' => [], 'overview' => null, 'enrolled' => null, 'slip' => $slips->slip(9401), 'csrf' => 'x']);
        $this->assertStringContainsString('You said you are moving to another school.', $answered);
        $this->assertStringNotContainsString('value="no"', $answered);

        // The admin overview counts answers per section.
        $overview = View::render('admin-overview', ['overview' => AdminOverview::build(self::$conn, $today, self::SYEAR)]);
        $this->assertStringContainsString('Confirmed for SY 2027–2028', $overview);
        $this->assertMatchesRegularExpression('/Rosal: 0 of \d+ continuing, 1 leaving/', $overview);

        // Already enrolled for next year, or last grade: no slip.
        $addedSchool = self::$db->exec("INSERT INTO schools (syear, id, title) SELECT 2027, id, title FROM schools WHERE syear = 2026 AND id = 1
            AND NOT EXISTS (SELECT 1 FROM schools WHERE syear = 2027 AND id = 1)") > 0;
        self::$db->exec("INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id) VALUES (2027, 1, 9401, " . self::$grade7 . ", '2027-06-14', 1)");
        $this->assertNull($slips->slip(9401));
        $last = (int) self::$db->query('SELECT id FROM school_gradelevels ORDER BY sort_order DESC LIMIT 1')->fetchColumn();
        self::$db->exec("DELETE FROM student_enrollment WHERE student_id = 9401 AND syear = 2027; UPDATE student_enrollment SET grade_id = {$last} WHERE student_id = 9401");
        $this->assertNull($slips->slip(9401), 'graduating');

        self::$db->exec('DELETE FROM enrollment_confirmations; DELETE FROM schedule WHERE student_id = 9401; DELETE FROM student_enrollment WHERE student_id = 9401; DELETE FROM students WHERE student_id = 9401; DELETE FROM enrollment_periods');
        if ($addedSchool) {
            self::$db->exec('DELETE FROM schools WHERE syear = 2027 AND id = 1');
        }
    }

    public function testTeachersHandleEveryApplication(): void
    {
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status)
            VALUES ('BB-0041', 'Kai', 'Lu', 'Grade 7', 'none', 'submitted'), ('BB-0042', 'Lou', 'Ma', 'Grade 9', 'none', 'submitted')");
        [$grade7, $grade9] = array_map('intval', self::$db->query("SELECT id FROM enrollment_applications WHERE ref IN ('BB-0041', 'BB-0042') ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN));

        // Any teacher sees and handles any grade's applications.
        $teacher = new Enrollment(self::$conn, self::TEACHER);
        $refs = array_column($teacher->applications('', ''), 'ref');
        $this->assertContains('BB-0041', $refs);
        $this->assertContains('BB-0042', $refs);
        $this->assertSame(2, $teacher->counts()['submitted']);

        $teacher->markUnderReview($grade7);
        $teacher->decide($grade7, true);
        $this->assertSame('Rosal', $teacher->enroll($grade7, 'Rosal')['section']);
        $teacher->decide($grade9, false, 'Grade 9 is full');

        // Who decided and who enrolled is recorded, with names to show.
        $done = $teacher->find($grade7);
        $this->assertSame([self::TEACHER, self::TEACHER], [(int) $done['decided_by'], (int) $done['enrolled_by']]);
        $this->assertNotEmpty($done['decided_at']);
        $this->assertNotEmpty($done['enrolled_at']);
        $teacherName = (string) self::$db->query('SELECT TRIM(first_name || \' \' || last_name) FROM staff WHERE staff_id = ' . self::TEACHER)->fetchColumn();
        $this->assertSame([$teacherName, $teacherName], [$done['decided_by_name'], $done['enrolled_by_name']]);
        $page = View::render('enrollment-application', ['application' => $done, 'sections' => [], 'matches' => [], 'csrf' => 'x', 'admin' => false, 'preferred' => []]);
        $this->assertStringContainsString('Approved by ' . $teacherName . ' on ', $page);
        $this->assertStringContainsString('Enrolled by ' . $teacherName . ' on ', $page);
        $rejected = $teacher->find($grade9);
        $this->assertSame([self::TEACHER, null], [(int) $rejected['decided_by'], $rejected['enrolled_by']]);
        $this->assertStringContainsString('Rejected by ' . $teacherName, View::render('enrollment-application', ['application' => $rejected, 'sections' => [], 'matches' => [], 'csrf' => 'x', 'admin' => true, 'preferred' => []]));

        // Teachers, advisers or not, get the list but not the admin-only parts.
        $session = [];
        foreach ([self::TEACHER, 999] as $teacherId) {
            $pages = new SetupPages(self::$db, self::$conn, self::SYEAR, $teacherId);
            $html = $pages->handle('enrollment', ['view' => 'dates'], [], false, $session)['html'];
            $this->assertStringContainsString('BB-0042', $html, 'no dates page for teachers: the list instead');
            $this->assertStringNotContainsString('Change enrollment dates', $html);
        }

        try {
            $pages->handle('school-year', [], [], false, $session);
            $this->fail('Teachers must not open School Year & Quarters');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('only open Enrollment', $exception->getMessage());
        }

        // An admin's decision records the admin.
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, parent_contact, status)
            VALUES ('BB-0043', 'Mo', 'Ng', 'Grade 9', 'none', 'submitted')");
        $byAdmin = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-0043'")->fetchColumn();
        (new Enrollment(self::$conn, 1))->decide($byAdmin, false);
        $this->assertSame(1, (int) (new Enrollment(self::$conn))->find($byAdmin)['decided_by']);
    }

    /**
     * @depends testEnrollmentReviewSectionsAndExistingLearners
     */
    public function testStartingNextSchoolYearMovesLearnersUp(): void
    {
        $grade = static fn (string $title): int => (int) self::$db->query('SELECT id FROM school_gradelevels WHERE title = ' . self::$db->quote($title))->fetchColumn();
        [$g7, $g8, $g9, $g12] = [self::$grade7, $grade('8th'), $grade('Grade 9'), $grade('Grade 12')];
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username) VALUES (9201, 'Ola', 'Zed', 'ozed'), (9202, 'Pia', 'Ruiz', 'pruiz')");
        self::$db->exec("INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, end_date) VALUES
            (2026, 1, 9201, {$g12}, '2026-06-13', NULL), (2026, 1, 9202, {$g7}, '2026-06-13', '2026-09-01')");
        $grade7Now = (int) self::$db->query("SELECT count(*) FROM student_enrollment WHERE syear = 2026 AND grade_id = {$g7} AND end_date IS NULL")->fetchColumn();
        $staffNow = (int) self::$db->query('SELECT count(*) FROM staff WHERE syear = 2026')->fetchColumn();

        $next = new NewSchoolYear(self::$conn, self::SYEAR, 1);
        $this->assertFalse($next->isStarted());
        $grades = array_column($next->grades(), 'next_id', 'id');
        $this->assertSame([$g8, $g9, null], [$grades[$g7], $grades[$g8], $grades[$g12]], 'next_grade_id, else the next in order; none after the last');
        $this->assertSame($grade7Now, $next->currentCounts()[$g7]);
        $this->assertSame(['Zed, Ola'], $next->graduates());

        $done = $next->start();
        $this->assertSame([$staffNow, 7, $grade7Now, 1], [$done['staff'], $done['terms'], $done['promoted'], $done['graduated']]);
        $this->assertTrue($next->isStarted());
        $this->expectExceptionOnce(static fn () => $next->start(), 'already been started');

        $this->assertSame($staffNow, (int) self::$db->query('SELECT count(*) FROM staff WHERE syear = 2027')->fetchColumn(), 'staff can sign in next year');
        $this->assertSame(
            ['2027-06-13', '2028-06-12'],
            array_values(self::$db->query("SELECT start_date::text, end_date::text FROM school_marking_periods WHERE syear = 2027 AND mp = 'FY'")->fetch(PDO::FETCH_ASSOC))
        );
        $this->assertSame('Semester 1', self::$db->query("SELECT p.title FROM school_marking_periods q JOIN school_marking_periods p ON p.marking_period_id = q.parent_id
            WHERE q.syear = 2027 AND q.title = 'Quarter 2'")->fetchColumn(), 'quarters point at the new semesters');
        $this->assertSame(1, (int) self::$db->query("SELECT count(*) FROM schools WHERE syear = 2027")->fetchColumn());

        $moved = self::$db->query("SELECT se.student_id, se.grade_id, se.start_date::text AS start, c.syear AS calendar_year
            FROM student_enrollment se JOIN attendance_calendars c ON c.calendar_id = se.calendar_id
            WHERE se.syear = 2027 ORDER BY se.student_id")->fetchAll();
        $this->assertCount($grade7Now, $moved, 'graduate and drop-out not carried over');
        $this->assertSame([[$g8], ['2027-06-13'], ['2027']], [array_unique(array_map('intval', array_column($moved, 'grade_id'))), array_unique(array_column($moved, 'start')), array_unique(array_map('strval', array_column($moved, 'calendar_year')))]);

        $this->assertSame([$grade7Now, false, '7th'], [count($next->learners($g8)), $next->learners($g8)[0]['repeats'], $next->learners($g8)[0]['previous']]);
        $next->setGrade(9101, $g7);
        $this->assertSame([[9101, true]], array_map(static fn (array $l): array => [$l['student_id'], $l['repeats']], $next->learners($g7)));
        $this->assertSame([$g7 => 1, $g8 => $grade7Now - 1], array_intersect_key($next->counts(), [$g7 => 0, $g8 => 0]));
        $this->expectExceptionOnce(static fn () => $next->setGrade(9101, 999999), 'Choose one of');
        $this->expectExceptionOnce(static fn () => $next->setGrade(9201, $g8), 'not enrolled next school year');

        // Applications for next year enroll into it once it is started.
        $enrollment = new Enrollment(self::$conn);
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, grade_level, school_year, learner_ref_no, parent_name, parent_contact, status)
            VALUES ('BB-0021', 'Gia', 'Ong', 'Grade 7', '2027-2028', NULL, 'Al Ong', 'none', 'approved'),
                   ('BB-0022', 'Hal', 'Po', 'Grade 7', '2028-2029', NULL, 'Bo Po', 'none', 'approved'),
                   ('BB-0023', 'Ana', 'Reyes', 'Grade 8', '2027-2028', '400000000001', 'Rosa Reyes', 'none', 'approved')");
        [$gia, $hal, $anaNext] = array_map('intval', self::$db->query("SELECT id FROM enrollment_applications WHERE ref IN ('BB-0021', 'BB-0022', 'BB-0023') ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN));
        // Through the page, so staff see when Gia can sign in.
        $session = [];
        $csrf = Csrf::token($session);
        (new SetupPages(self::$db, self::$conn, self::SYEAR, null, 1))->handle('enrollment', ['id' => (string) $gia], ['csrf' => $csrf, 'action' => 'enroll', 'section' => ''], true, $session);
        $this->assertStringContainsString('Gia Ong is enrolled', $session['flash']['text']);
        $this->assertStringContainsString('They can sign in from Sun, Jun 13, 2027.', $session['flash']['text']);
        $giaId = (int) self::$db->query("SELECT student_id FROM enrollment_applications WHERE id = {$gia}")->fetchColumn();
        $this->assertSame([2027, '2027-06-13'], array_map(
            static fn ($v) => is_numeric($v) && strlen((string) $v) === 4 ? (int) $v : $v,
            array_values(self::$db->query("SELECT syear, start_date::text FROM student_enrollment WHERE student_id = {$giaId}")->fetch(PDO::FETCH_ASSOC))
        ));
        $this->expectExceptionOnce(static fn () => $enrollment->enroll($hal), 'has not been started yet');
        $this->assertTrue($enrollment->matches($enrollment->find($anaNext))[0]['enrolled'], 'Ana was moved up, so she is enrolled next year');
    }

    private function expectExceptionOnce(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Expected: ' . $message);
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
