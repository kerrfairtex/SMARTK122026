<?php
/**
 * Runs the admin pages' SQL (StudentDirectory, UserAccounts,
 * SchoolAnnouncements) against the real RosarioSIS schema.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Loads rosariosis.sql, migration 009 and the
 * LRN field into its own schema, smartcampus_admin_test, dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use DateTimeImmutable;
use PDO;
use SmartCampus\App\PdoAccountStore;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\AdminPages;
use SmartCampus\App\Csrf;
use SmartCampus\App\Db;
use SmartCampus\App\LoginResult;
use SmartCampus\App\Auth;
use SmartCampus\App\SchoolAnnouncements;
use SmartCampus\App\StudentDirectory;
use SmartCampus\App\UserAccounts;

final class AppAdminTest extends TestCase
{
    private const SCHEMA = 'smartcampus_admin_test';
    private const SYEAR = 2026;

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
        self::$db->exec(str_replace(
            'kerrfairtex.',
            $schema . '.',
            (string) file_get_contents($root . '/migrations/024_enrollment_end_reasons.sql')
        ));
        // The LRN field as migration 007 creates it (its backfill needs the enrollment tables).
        self::$db->exec("INSERT INTO custom_fields (id, type, title, sort_order, category_id) VALUES (900, 'text', 'LRN', 0, 1);
            ALTER TABLE students ADD COLUMN custom_900 text;");
        // Last school year, for a learner who isn't enrolled this year.
        self::$db->exec("INSERT INTO schools (syear, id, title) SELECT 2025, id, title FROM schools WHERE syear = 2026 AND id = 1");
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
        self::$db->exec('TRUNCATE announcements');
        self::$db->exec("DELETE FROM staff WHERE username NOT IN ('admin', 'teacher', 'parent')");
        self::$db->exec("DELETE FROM schedule WHERE student_id <> 1; DELETE FROM student_enrollment WHERE student_id <> 1; DELETE FROM students WHERE student_id <> 1");
        self::$db->exec("INSERT INTO students (student_id, last_name, first_name, username) VALUES
            (2, 'Dela Cruz', 'Bea', 'bea'), (3, 'Reyes', 'Carl', NULL), (4, 'Old', 'Dan', 'dan')");
        self::$db->exec("INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date, calendar_id) VALUES
            (2026, 1, 2, 8, '2026-06-15', 1), (2026, 1, 3, 9, '2026-06-15', 1), (2025, 1, 4, 8, '2025-06-15', 1)");
    }

    public function testStudentSearch(): void
    {
        $directory = new StudentDirectory(self::$db, self::SYEAR);
        $lrn = $this->lrnColumn();
        self::$db->exec("UPDATE students SET {$lrn} = '111122223333' WHERE student_id = 2");

        $this->assertSame([2, 3, 1], array_map('intval', array_column($directory->search('', null), 'student_id')), 'enrolled this year only');
        $this->assertContains(4, array_map('intval', array_column($directory->search('', null, true), 'student_id')));
        $this->assertSame([2], array_map('intval', array_column($directory->search('2222', null), 'student_id')), 'by LRN');
        $this->assertSame([2], array_map('intval', array_column($directory->search('dela', null), 'student_id')), 'by name');
        $this->assertSame([3], array_map('intval', array_column($directory->search('', 9), 'student_id')), 'by grade');
        $this->assertSame([], $directory->search('%', null), 'wildcards are literal');
    }

    public function testAdminPrintsAndDownloadsTheLearnerList(): void
    {
        $adminId = (int) self::$db->query("SELECT staff_id FROM staff WHERE username = 'admin' AND syear = 2026")->fetchColumn();
        $pages = new AdminPages(self::$db, $adminId, self::SYEAR, new DateTimeImmutable('2026-12-15'));
        $session = [];
        $lrn = $this->lrnColumn();
        // Bea is in the Sampaguita section (its advisory class); Carl's name looks like a formula.
        self::$db->exec("UPDATE students SET {$lrn} = '111122223333' WHERE student_id = 2;
            UPDATE students SET last_name = '=1+1' WHERE student_id = 3;
            INSERT INTO course_subjects (syear, school_id, subject_id, title) VALUES (2026, 1, 701, 'Advisory');
            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES (2026, 701, 701, 1, 'Advisory');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, marking_period_id, teacher_id)
                SELECT 2026, 1, 701, 701, 'Advisory', 'Sampaguita', 1, staff_id FROM staff WHERE username = 'teacher' AND syear = 2026;
            INSERT INTO schedule (syear, school_id, student_id, start_date, course_id, course_period_id) VALUES (2026, 1, 2, '2026-06-15', 701, 701)");

        $directory = new StudentDirectory(self::$db, self::SYEAR);
        $this->assertSame([1, 2, 3], array_map('intval', array_column($directory->roster(null), 'student_id')), 'by grade, then name');
        $this->assertSame([3], array_map('intval', array_column($directory->roster(9), 'student_id')));
        $this->assertContains(4, array_map('intval', array_column($directory->roster(null, true), 'student_id')));

        $page = html_entity_decode($pages->handle('students', ['format' => 'print'], [], false, $session)['html'], ENT_QUOTES);
        $this->assertStringContainsString('Learner list', $page);
        $this->assertStringContainsString('All grade levels, enrolled this school year', $page);
        $this->assertStringContainsString('Dela Cruz, Bea', $page);
        $this->assertStringContainsString('Sampaguita', $page);
        $this->assertStringContainsString('111122223333', $page);
        $this->assertStringNotContainsString('Old, Dan', $page, 'not enrolled this year');

        $csv = $pages->handle('students', ['format' => 'csv', 'grade' => '8'], [], false, $session)['download'];
        $this->assertStringEndsWith('.csv', $csv['name']);
        $this->assertStringContainsString('"Name (Last, First, Middle)",LRN,Sex,"Grade level",Section', $csv['body']);
        $this->assertStringContainsString('"Dela Cruz, Bea",111122223333', $csv['body']);
        $this->assertStringNotContainsString('Carl', $csv['body'], 'grade 8 only');

        $all = $pages->handle('students', ['format' => 'csv'], [], false, $session)['download']['body'];
        $this->assertStringContainsString("\"'=1+1, Carl\"", $all, 'a formula-looking name is kept as text');

        self::$db->exec('DELETE FROM schedule WHERE course_period_id = 701; DELETE FROM course_periods WHERE course_period_id = 701;
            DELETE FROM courses WHERE course_id = 701; DELETE FROM course_subjects WHERE subject_id = 701');
    }

    public function testSettingsPageListsSetupAndTheTeam(): void
    {
        $session = [];
        $page = (new AdminPages(self::$db, 1, self::SYEAR, new DateTimeImmutable('2026-12-15')))->handle('settings', [], [], false, $session)['html'];

        $this->assertStringContainsString('Enrollment dates', $page);
        $this->assertStringContainsString('Change your password', $page);
        $this->assertStringContainsString('Al-Khalid I. Kadil', $page);
        $this->assertStringContainsString('Safry Manalo', $page);
    }

    public function testStudentValidationAndUpdate(): void
    {
        $directory = new StudentDirectory(self::$db, self::SYEAR);
        $today = new DateTimeImmutable('2026-12-04');
        $lrn = $this->lrnColumn();
        self::$db->exec("UPDATE students SET {$lrn} = '111122223333' WHERE student_id = 2");
        $form = ['last_name' => 'Reyes', 'first_name' => 'Carlo', 'middle_name' => 'M', 'lrn' => '999988887777', 'gender' => 'Male', 'birthdate' => '2013-05-01'];

        $this->assertSame([], $directory->validate(3, $form, $today));
        $this->assertSame(['Another learner already has this LRN.'], $directory->validate(3, ['lrn' => '111122223333'] + $form, $today));
        $this->assertSame([], $directory->validate(2, ['lrn' => '111122223333'] + $form, $today), 'own LRN is fine');
        $this->assertSame(
            ['First name is required.', 'The LRN must be exactly 12 digits.', 'Please choose Male or Female.', 'Please enter a valid birthdate in the past.'],
            $directory->validate(3, ['first_name' => '', 'lrn' => '12345', 'gender' => 'M', 'birthdate' => '2027-01-01'] + $form, $today)
        );

        $directory->update(3, $form);
        $student = $directory->find(3);
        $this->assertSame(
            ['first_name' => 'Carlo', 'middle_name' => 'M', 'lrn' => '999988887777', 'gender' => 'Male', 'birthdate' => '2013-05-01'],
            array_intersect_key($student, array_flip(['first_name', 'middle_name', 'lrn', 'gender', 'birthdate']))
        );

        $directory->update(3, ['lrn' => '', 'middle_name' => '', 'birthdate' => ''] + $form);
        $this->assertSame(['', null, null], [$directory->find(3)['middle_name'], $directory->find(3)['lrn'], $directory->find(3)['birthdate']]);
    }

    public function testStaffListAndPasswordsWorkInBothSystems(): void
    {
        $accounts = new UserAccounts(self::$db, self::SYEAR);

        $this->assertSame(['admin', 'teacher'], array_column($accounts->staff(''), 'username'), 'parents are not listed');
        // Enrolled this year, by last name: Dela Cruz, Reyes (no sign-in yet), Student. Dan isn't enrolled.
        $this->assertSame(['bea', '', 'student'], array_column($accounts->students(''), 'username'));

        $teacherId = (int) $accounts->staff('teacher')[0]['id'];
        self::$db->exec("UPDATE staff SET failed_login = 5 WHERE staff_id = {$teacherId}");
        $accounts->setPassword('staff', $teacherId, 'new-secret-1');
        $row = self::$db->query("SELECT password, failed_login FROM staff WHERE staff_id = {$teacherId}")->fetch();

        $this->assertTrue(password_verify('new-secret-1', $row['password']), 'new app sign-in');
        $this->assertTrue(hash_equals($row['password'], crypt('new-secret-1', $row['password'])), 'RosarioSIS match_password()');
        $this->assertFalse(password_verify('wrong', $row['password']));
        $this->assertNull($row['failed_login']);

        // A student with no sign-in gets a username with the password; an existing username is kept.
        $accounts->setPassword('student', 3, 'carl-pass-1', 'carl.reyes');
        $accounts->setPassword('student', 2, 'bea-pass-12', 'ignored');
        $this->assertSame(['carl.reyes', 'bea'], [$accounts->find('student', 3)['username'], $accounts->find('student', 2)['username']]);
        $this->assertNull($accounts->find('staff', 3), 'parent accounts are not found');
    }

    /**
     * @depends testStaffListAndPasswordsWorkInBothSystems
     */
    public function testUsersChangeTheirOwnPassword(): void
    {
        $accounts = new UserAccounts(self::$db, self::SYEAR);

        // setUp() recreates the students, so give Bea a known password first.
        $accounts->setPassword('student', 2, 'bea-pass-12');
        $this->assertSame(['Your current password is not right.'], $accounts->changeOwnPassword('student', 2, 'wrong', 'new-pass-123', 'new-pass-123'));
        $this->assertSame(['The password must be 8 to 72 characters.', 'The two passwords do not match.'], $accounts->changeOwnPassword('student', 2, 'bea-pass-12', 'short', 'other'));
        $this->assertSame(['Choose a password different from your current one.'], $accounts->changeOwnPassword('student', 2, 'bea-pass-12', 'bea-pass-12', 'bea-pass-12'));
        $this->assertSame([], $accounts->changeOwnPassword('student', 2, 'bea-pass-12', 'bea-own-pass', 'bea-own-pass'));
        $this->assertTrue(password_verify('bea-own-pass', (string) self::$db->query('SELECT password FROM students WHERE student_id = 2')->fetchColumn()));

        // A staff account's row for a later, already started school year changes too.
        $teacherId = (int) $accounts->staff('teacher')[0]['id'];
        self::$db->exec("INSERT INTO staff (syear, first_name, last_name, username, password, profile)
            SELECT syear + 1, first_name, last_name, username, password, profile FROM staff WHERE staff_id = {$teacherId}");
        $this->assertSame([], $accounts->changeOwnPassword('staff', $teacherId, 'new-secret-1', 'teacher-own-1', 'teacher-own-1'));
        $hashes = self::$db->query("SELECT syear, password FROM staff WHERE username = 'teacher' ORDER BY syear")->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->assertCount(2, $hashes);
        foreach ($hashes as $hash) {
            $this->assertTrue(password_verify('teacher-own-1', (string) $hash));
        }
        $this->assertFalse(password_verify('teacher-own-1', (string) self::$db->query("SELECT password FROM staff WHERE username = 'admin'")->fetchColumn()), 'other accounts untouched');

        self::$db->exec("DELETE FROM staff WHERE username = 'teacher' AND syear = " . (self::SYEAR + 1));
    }

    public function testAdminEndsAnEnrollment(): void
    {
        $adminId = (int) self::$db->query("SELECT staff_id FROM staff WHERE username = 'admin' AND syear = 2026")->fetchColumn();
        $today = new DateTimeImmutable('today');
        $pages = new AdminPages(self::$db, $adminId, self::SYEAR, $today);
        $session = [];
        $csrf = Csrf::token($session);
        $post = static function (int $id, array $fields) use ($pages, $csrf, &$session): array {
            return $pages->handle('students', ['id' => (string) $id], ['csrf' => $csrf, 'action' => 'end'] + $fields, true, $session);
        };

        // Bea (2) has a class this year, and is already moved up into next year.
        self::$db->exec("INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES (2026, 700, 1, 1, 'Math');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, marking_period_id, teacher_id)
                SELECT 2026, 1, 700, 700, 'Math', 'MATH', 1, staff_id FROM staff WHERE username = 'teacher' AND syear = 2026;
            INSERT INTO schedule (syear, school_id, student_id, start_date, course_id, course_period_id) VALUES
                (2026, 1, 2, '2026-06-15', 700, 700), (2026, 1, 2, '" . $today->modify('+30 days')->format('Y-m-d') . "', 700, 700);
            INSERT INTO schools (syear, id, title) SELECT 2027, id, title FROM schools WHERE syear = 2026 AND id = 1 ON CONFLICT DO NOTHING;
            INSERT INTO student_enrollment (syear, school_id, student_id, grade_id, start_date) VALUES (2027, 1, 2, 9, '2027-06-14')");

        $page = $pages->handle('students', ['id' => '2'], [], false, $session)['html'];
        $this->assertStringContainsString('End enrollment', $page);
        $this->assertStringContainsString('Transferred out', $page);

        $this->assertStringContainsString('Choose why the enrollment ends.', $post(2, ['reason' => '', 'date' => $today->format('Y-m-d'), 'confirm' => '1'])['html']);
        $this->assertStringContainsString('can\'t be in the future', html_entity_decode($post(2, ['reason' => 'dropped', 'date' => $today->modify('+1 day')->format('Y-m-d'), 'confirm' => '1'])['html'], ENT_QUOTES));
        $this->assertStringContainsString('before the enrollment started', $post(2, ['reason' => 'dropped', 'date' => '2026-06-01', 'confirm' => '1'])['html']);
        $this->assertStringContainsString('Tick the box to confirm.', $post(2, ['reason' => 'transferred', 'date' => $today->format('Y-m-d')])['html']);
        $this->assertNull(self::$db->query('SELECT end_date FROM student_enrollment WHERE student_id = 2 AND syear = 2026')->fetchColumn(), 'nothing changed yet');

        $lastDay = $today->modify('-1 day')->format('Y-m-d');
        $this->assertArrayHasKey('redirect', $post(2, ['reason' => 'transferred', 'date' => $lastDay, 'confirm' => '1']));
        $this->assertStringContainsString('Enrollment ended (Transferred out)', $session['flash']['text']);
        $row = self::$db->query("SELECT se.end_date::text AS end_date, c.title FROM student_enrollment se JOIN student_enrollment_codes c ON c.id = se.drop_code WHERE se.student_id = 2 AND se.syear = 2026")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame([$lastDay, 'Transferred out'], [$row['end_date'], $row['title']]);
        $this->assertSame([$lastDay], self::$db->query('SELECT end_date::text FROM schedule WHERE student_id = 2')->fetchAll(PDO::FETCH_COLUMN), 'class under way ended, class not begun removed');
        $this->assertSame(0, (int) self::$db->query('SELECT count(*) FROM student_enrollment WHERE student_id = 2 AND syear = 2027')->fetchColumn(), 'not carried into next year');

        // Ended: no more form, the reason shows in the history, and she can't sign in.
        $page = $pages->handle('students', ['id' => '2'], [], false, $session)['html'];
        $this->assertStringNotContainsString('name="action" value="end"', $page);
        $this->assertStringContainsString('Transferred out', $page);
        $this->assertNull((new PdoAccountStore(self::$db))->findActiveStudent('bea', self::SYEAR));

        // Enrolled by mistake ends on the first day, whatever date is sent.
        $post(3, ['reason' => 'mistake', 'date' => '', 'confirm' => '1']);
        $this->assertSame('2026-06-15', self::$db->query('SELECT end_date::text FROM student_enrollment WHERE student_id = 3 AND syear = 2026')->fetchColumn());
        $this->assertSame(1, (int) self::$db->query('SELECT count(*) FROM student_enrollment WHERE student_id = 1 AND syear = 2026 AND end_date IS NULL')->fetchColumn(), 'other learners untouched');

        self::$db->exec('DELETE FROM schedule WHERE course_id = 700; DELETE FROM course_periods WHERE course_period_id = 700; DELETE FROM courses WHERE course_id = 700;
            DELETE FROM schools WHERE syear = 2027');
    }

    public function testCreateStaffAndUniqueUsernames(): void
    {
        $accounts = new UserAccounts(self::$db, self::SYEAR);

        $this->assertSame(['That username is already used. Please choose another.'], $accounts->validateUsername('TEACHER'));
        $this->assertSame(['That username is already used. Please choose another.'], $accounts->validateUsername('Bea'), 'students too');
        $this->assertSame(['The username must be 3 to 50 letters, numbers, dots, dashes or underscores.'], $accounts->validateUsername('a b'));

        $form = ['first_name' => 'Maria', 'last_name' => 'Santos', 'username' => 'msantos', 'profile' => 'teacher'];
        $this->assertSame([], $accounts->validateStaff($form));
        $id = $accounts->createStaff($form, 'maria-pass-1', 1);

        $row = self::$db->query("SELECT s.syear, s.current_school_id, s.profile, s.schools, p.profile AS profile_name, s.password
            FROM staff s JOIN user_profiles p ON p.id = s.profile_id WHERE s.staff_id = {$id}")->fetch();
        $this->assertSame(['2026', 1, 'teacher', ',1,', 'teacher'], [(string) $row['syear'], (int) $row['current_school_id'], $row['profile'], $row['schools'], $row['profile_name']]);
        $this->assertTrue(password_verify('maria-pass-1', $row['password']));
        $this->assertSame(['That username is already used. Please choose another.'], $accounts->validateUsername('MSantos'));
        $this->assertSame(['Please choose Teacher or Administrator.'], $accounts->validateStaff(['profile' => 'parent', 'username' => 'newone'] + $form));
    }

    public function testAdminChangesStaffRole(): void
    {
        $accounts = new UserAccounts(self::$db, self::SYEAR);
        $adminId = (int) $accounts->staff('admin')[0]['id'];
        $teacherId = (int) $accounts->staff('teacher')[0]['id'];
        $pages = new AdminPages(self::$db, $adminId, self::SYEAR, new DateTimeImmutable('2026-09-01'));
        $session = [];
        $csrf = Csrf::token($session);
        $post = static fn (int $id, string $profile, string $token) => static function (array &$session) use ($pages, $id, $profile, $token): array {
            return $pages->handle('users', ['kind' => 'staff', 'id' => (string) $id], ['csrf' => $token, 'action' => 'role', 'profile' => $profile], true, $session);
        };

        $this->assertStringContainsString('Save role', $pages->handle('users', ['kind' => 'staff', 'id' => (string) $teacherId], [], false, $session)['html']);
        $this->assertStringContainsString("can't change your own role", $pages->handle('users', ['kind' => 'staff', 'id' => (string) $adminId], [], false, $session)['html']);
        $this->assertStringNotContainsString('Save role', $pages->handle('users', ['kind' => 'student', 'id' => '2'], [], false, $session)['html']);

        $post($teacherId, 'admin', 'stale')($session);
        $this->assertSame('teacher', $accounts->staffRole($teacherId), 'bad CSRF token changes nothing');

        $post($teacherId, 'parent', $csrf)($session);
        $this->assertSame(['teacher', 'Please choose Teacher or Administrator.'], [$accounts->staffRole($teacherId), $session['flash']['text']]);

        $post($adminId, 'teacher', $csrf)($session);
        $this->assertSame(['admin', "You can't change your own role. Ask another administrator."], [$accounts->staffRole($adminId), $session['flash']['text']]);

        $result = $post($teacherId, 'admin', $csrf)($session);
        $this->assertSame('./?page=users&kind=staff&id=' . $teacherId, $result['redirect']);
        $this->assertStringContainsString("'s role is now Administrator.", $session['flash']['text']);
        $row = self::$db->query("SELECT s.profile, p.profile AS profile_name FROM staff s JOIN user_profiles p ON p.id = s.profile_id WHERE s.staff_id = {$teacherId}")->fetch();
        $this->assertSame(['admin', 'admin'], [$row['profile'], $row['profile_name']], 'RosarioSIS profile follows');
        $this->assertSame('admin', $accounts->staffRole($teacherId));

        $accounts->changeRole($teacherId, 'teacher');
        $this->assertSame('teacher', $accounts->staffRole($teacherId));
        $this->assertNull($accounts->staffRole((int) self::$db->query("SELECT staff_id FROM staff WHERE username = 'parent'")->fetchColumn()), 'parents may not sign in');
        $this->assertNull($accounts->staffRole(999999));
    }

    public function testAdminRemovesStaffAccess(): void
    {
        $accounts = new UserAccounts(self::$db, self::SYEAR);
        $adminId = (int) $accounts->staff('admin')[0]['id'];
        $teacherId = (int) $accounts->staff('teacher')[0]['id'];
        $pages = new AdminPages(self::$db, $adminId, self::SYEAR, new DateTimeImmutable('2026-09-01'));
        $session = [];
        $csrf = Csrf::token($session);
        $remove = static function (int $id, array $fields) use ($pages, $csrf, &$session): array {
            return $pages->handle('users', ['kind' => 'staff', 'id' => (string) $id], ['csrf' => $csrf, 'action' => 'remove'] + $fields, true, $session);
        };

        // The teacher advises a section, and is in a next school year already started.
        self::$db->exec("INSERT INTO course_subjects (syear, school_id, subject_id, title) VALUES (2026, 1, 800, 'Advisory');
            INSERT INTO courses (syear, course_id, subject_id, school_id, title) VALUES (2026, 800, 800, 1, 'Advisory');
            INSERT INTO course_periods (syear, school_id, course_period_id, course_id, title, short_name, marking_period_id, teacher_id)
                VALUES (2026, 1, 800, 800, 'Rosal', 'Rosal', 1, {$teacherId});
            INSERT INTO staff (syear, first_name, last_name, username, profile) SELECT syear + 1, first_name, last_name, username, profile FROM staff WHERE staff_id = {$teacherId}");

        try {
            $this->assertStringContainsString('Remove access', $pages->handle('users', ['kind' => 'staff', 'id' => (string) $teacherId], [], false, $session)['html']);
            $this->assertStringNotContainsString('name="action" value="remove"', $pages->handle('users', ['kind' => 'staff', 'id' => (string) $adminId], [], false, $session)['html'], 'not on your own account');

            $remove($adminId, ['confirm' => '1']);
            $this->assertSame(['admin', "You can't remove your own access. Ask another administrator."], [$accounts->staffRole($adminId), $session['flash']['text']]);

            $remove($teacherId, []);
            $this->assertSame('teacher', $accounts->staffRole($teacherId), 'not confirmed: nothing changes');
            $this->assertStringContainsString('Tick the box', $session['flash']['text']);

            $remove($teacherId, ['confirm' => '1']);
            $this->assertNull($accounts->staffRole($teacherId), 'signed out on their next page, and can\'t sign in');
            $this->assertStringContainsString('can no longer sign in', $session['flash']['text']);
            $this->assertStringContainsString('They still advise Rosal', $session['flash']['text']);
            $this->assertSame(['none'], array_values(array_unique(self::$db->query("SELECT profile FROM staff WHERE username = 'teacher'")->fetchAll(PDO::FETCH_COLUMN))), 'later year too');
            self::$db->exec("UPDATE staff SET password = '" . password_hash('teacher-pass-9', PASSWORD_DEFAULT) . "' WHERE username = 'teacher'");
            $this->assertSame(LoginResult::INACTIVE, (new Auth(new PdoAccountStore(self::$db), self::SYEAR))->attempt('teacher', 'teacher-pass-9', '1.2.3.4', 'UA')->status, 'right password, no access');

            // Still listed, as "No access"; choosing a role gives access back.
            $list = $pages->handle('users', ['kind' => 'staff'], [], false, $session)['html'];
            $this->assertStringContainsString('No access', $list);
            $page = $pages->handle('users', ['kind' => 'staff', 'id' => (string) $teacherId], [], false, $session)['html'];
            $this->assertStringContainsString('This account has no access', $page);
            $this->assertStringNotContainsString('name="action" value="remove"', $page);
            $pages->handle('users', ['kind' => 'staff', 'id' => (string) $teacherId], ['csrf' => $csrf, 'action' => 'role', 'profile' => 'teacher'], true, $session);
            $this->assertSame('teacher', $accounts->staffRole($teacherId));
            $this->assertSame((int) self::$db->query("SELECT count(*) FROM course_periods WHERE teacher_id = {$teacherId}")->fetchColumn(), 1, 'their section is kept');
        } finally {
            self::$db->exec("DELETE FROM course_periods WHERE course_period_id = 800; DELETE FROM courses WHERE course_id = 800; DELETE FROM course_subjects WHERE subject_id = 800;
                DELETE FROM staff WHERE username = 'teacher' AND syear = 2027;
                UPDATE staff SET profile = 'teacher', profile_id = (SELECT min(id) FROM user_profiles WHERE profile = 'teacher') WHERE username = 'teacher'");
        }
    }

    public function testSchoolAnnouncements(): void
    {
        $announcements = new SchoolAnnouncements(self::$db);
        $form = SchoolAnnouncements::form(['title' => 'Foundation Day', 'category' => 'event', 'event_date' => '2027-01-15', 'body' => 'Program at 8 AM', 'is_published' => '1']);

        $this->assertTrue($announcements->save($form, 1));
        $saved = $announcements->all()[0];
        $this->assertSame(['Foundation Day', 'event', '2027-01-15', true], [$saved['title'], $saved['category'], $saved['event_date'], $saved['is_published']]);

        $this->assertTrue($announcements->save(['id' => (int) $saved['id'], 'category' => 'news', 'is_published' => false] + $form, 1));
        $updated = $announcements->find((int) $saved['id']);
        $this->assertSame(['news', null, false], [$updated['category'], $updated['event_date'], $updated['is_published']], 'event date dropped for news');

        $this->assertTrue($announcements->delete((int) $saved['id']));
        $this->assertFalse($announcements->delete((int) $saved['id']));
        $this->assertFalse($announcements->save(['id' => (int) $saved['id']] + $form, 1), 'editing a deleted post');
    }

    private function lrnColumn(): string
    {
        return (string) self::$db->query("SELECT 'custom_' || id FROM custom_fields WHERE title = 'LRN' AND category_id = 1")->fetchColumn();
    }
}
