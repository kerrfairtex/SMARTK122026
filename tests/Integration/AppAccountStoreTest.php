<?php
/**
 * Runs PdoAccountStore's SQL against a real PostgreSQL.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Everything happens in its own schema,
 * smartcampus_app_test, which is dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use PDO;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\Auth;
use SmartCampus\App\Db;
use SmartCampus\App\LoginResult;
use SmartCampus\App\PdoAccountStore;

final class AppAccountStoreTest extends TestCase
{
    private const SCHEMA = 'smartcampus_app_test';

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
        // Only the columns the app uses, as in rosariosis.sql.
        self::$db->exec("
            CREATE TABLE {$schema}.staff (syear numeric(4,0) NOT NULL, staff_id serial PRIMARY KEY,
                first_name varchar(50) NOT NULL, last_name varchar(50) NOT NULL, username varchar(100),
                password varchar(106), profile varchar(30), last_login timestamp, failed_login integer);
            CREATE TABLE {$schema}.students (student_id serial PRIMARY KEY, last_name varchar(50) NOT NULL,
                first_name varchar(50) NOT NULL, username varchar(100) UNIQUE, password varchar(106),
                last_login timestamp, failed_login integer);
            CREATE TABLE {$schema}.student_enrollment (id serial PRIMARY KEY, syear numeric(4,0) NOT NULL,
                student_id integer, start_date date, end_date date);
            CREATE TABLE {$schema}.access_log (syear numeric(4,0) NOT NULL, username varchar(100),
                profile varchar(30), ip_address varchar(50), user_agent text, status varchar(50),
                created_at timestamp DEFAULT current_timestamp);
            CREATE TABLE {$schema}.config (school_id integer NOT NULL, title varchar(100) NOT NULL, config_value text);
        ");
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
        self::$db->exec('TRUNCATE staff, students, student_enrollment, access_log, config RESTART IDENTITY');

        $insertStaff = self::$db->prepare(
            'INSERT INTO staff (syear, first_name, last_name, username, password, profile)
            VALUES (:syear, :first, :last, :username, :password, :profile)'
        );
        $insertStaff->execute([':syear' => 2026, ':first' => 'Ana', ':last' => 'Cruz', ':username' => 'admin', ':password' => self::hash('pw'), ':profile' => 'admin']);
        // Same username last school year: must not be used.
        $insertStaff->execute([':syear' => 2025, ':first' => 'Old', ':last' => 'Year', ':username' => 'oldtimer', ':password' => self::hash('pw'), ':profile' => 'teacher']);

        self::$db->exec("INSERT INTO students (first_name, last_name, username, password) VALUES
            ('Eva', 'Reyes', 'learner', '" . self::hash('pw') . "'),
            ('Leo', 'Santos', 'leftschool', '" . self::hash('pw') . "'),
            ('Mia', 'Lim', 'notyet', '" . self::hash('pw') . "')");
        self::$db->exec("INSERT INTO student_enrollment (syear, student_id, start_date, end_date) VALUES
            (2026, 1, CURRENT_DATE - 30, NULL),
            (2026, 2, CURRENT_DATE - 60, CURRENT_DATE - 1),
            (2026, 3, CURRENT_DATE + 7, NULL)");
    }

    public function testFindsStaffForTheSchoolYearOnly(): void
    {
        $store = new PdoAccountStore(self::$db);

        $this->assertSame('Ana', $store->findStaff('ADMIN', 2026)['first_name']);
        $this->assertSame(1, $store->findStaff('admin', 2026)['id']);
        $this->assertNull($store->findStaff('oldtimer', 2026));
    }

    public function testFindsOnlyCurrentlyEnrolledStudents(): void
    {
        $store = new PdoAccountStore(self::$db);

        $this->assertSame(1, $store->findActiveStudent('Learner', 2026)['id']);
        $this->assertNull($store->findActiveStudent('leftschool', 2026));
        $this->assertNull($store->findActiveStudent('notyet', 2026));
        $this->assertNull($store->findActiveStudent('learner', 2025));
    }

    public function testFindsStudentsEnrolledAhead(): void
    {
        $store = new PdoAccountStore(self::$db);

        $notYet = $store->findUpcomingStudent('NotYet', 2026);
        $this->assertSame([3, 2026, true], [$notYet['id'], $notYet['syear'], $notYet['starts_later']]);
        $this->assertSame((new \DateTimeImmutable('+7 days'))->format('Y-m-d'), $notYet['starts']);
        $this->assertTrue(password_verify('pw', $notYet['password']));
        $this->assertNull($store->findUpcomingStudent('learner', 2026), 'already enrolled today');
        $this->assertNull($store->findUpcomingStudent('leftschool', 2026), 'left, nothing ahead');

        // Next school year, its first day already passed but not switched to yet.
        self::$db->exec('INSERT INTO student_enrollment (syear, student_id, start_date, end_date) VALUES (2027, 2, CURRENT_DATE - 1, NULL)');

        try {
            $next = $store->findUpcomingStudent('leftschool', 2026);
            $this->assertSame([2, 2027, false], [$next['id'], $next['syear'], $next['starts_later']]);
            $this->assertNull($store->findUpcomingStudent('leftschool', 2027), 'in its own year it is current, not ahead');
        } finally {
            self::$db->exec('DELETE FROM student_enrollment WHERE syear = 2027');
        }
    }

    public function testFailedLoginLimitDefaultsTo30(): void
    {
        $store = new PdoAccountStore(self::$db);
        $this->assertSame(30, $store->failedLoginLimit());

        self::$db->exec("INSERT INTO config VALUES (0, 'FAILED_LOGIN_LIMIT', '3')");
        $this->assertSame(3, $store->failedLoginLimit());
    }

    public function testFullSignInFlowAgainstTheDatabase(): void
    {
        $store = new PdoAccountStore(self::$db);
        self::$db->exec("INSERT INTO config VALUES (0, 'FAILED_LOGIN_LIMIT', '3')");
        $auth = new Auth($store, 2026);

        $ok = $auth->attempt('admin', 'pw', '203.0.113.9', 'UA');
        $this->assertSame(LoginResult::OK, $ok->status);
        $this->assertNotNull(self::$db->query('SELECT last_login FROM staff WHERE staff_id = 1')->fetchColumn());

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(LoginResult::FAILED, $auth->attempt('learner', 'bad', '203.0.113.9', 'UA')->status);
        }
        $this->assertSame(3, (int) self::$db->query('SELECT failed_login FROM students WHERE student_id = 1')->fetchColumn());

        // 4th try is blocked even with the right password, from another browser too.
        $this->assertSame(LoginResult::BLOCKED, $auth->attempt('learner', 'pw', '198.51.100.7', 'Other UA')->status);
        // Other accounts on other browsers are unaffected.
        $this->assertSame(LoginResult::OK, $auth->attempt('admin', 'pw', '198.51.100.8', 'Third UA')->status);

        $counts = self::$db->query(
            "SELECT COALESCE(status, 'failed') AS status, COUNT(*) AS n FROM access_log GROUP BY 1"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        ksort($counts);
        $this->assertSame(['B' => 1, 'Y' => 2, 'failed' => 3], array_map('intval', $counts));
    }

    private static function hash(string $plain): string
    {
        return crypt($plain, '$6$' . substr(sha1((string) random_int(999999999, 9999999999)), 0, 16));
    }
}
