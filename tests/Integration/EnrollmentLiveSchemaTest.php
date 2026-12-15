<?php
/**
 * Migrations 016-018 against a table shaped like the live one: approving
 * works once the missing columns are added, and text the old public form
 * HTML-escaped is decoded exactly once, however often migrations run.
 *
 * Needs TEST_DB_HOST (and TEST_DB_*) pointing at a disposable test
 * database, never production. Uses its own schema, dropped at the end.
 */

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once __DIR__ . '/bootstrap.php';

use PDO;
use PgSql\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\ApplicationRetention;
use SmartCampus\App\Db;
use SmartCampus\App\Enrollment;
use SmartCampus\App\View;
use SmartCampus\App\WalkInApplication;

final class EnrollmentLiveSchemaTest extends TestCase
{
    private const SCHEMA = 'smartcampus_live_schema_test';

    private static ?PDO $db = null;
    private static ?Connection $conn = null;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('TEST_DB_HOST') ?: '';

        if ($host === '') {
            self::markTestSkipped('Set TEST_DB_HOST (and TEST_DB_*) to run integration tests against a test database.');
        }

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
        self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE; CREATE SCHEMA ' . self::SCHEMA . ';');
        self::$db->exec((string) file_get_contents(dirname(__DIR__, 2) . '/rosariosis.sql'));

        foreach (['004', '005', '006', '007', '008'] as $number) {
            self::$db->exec(self::migration($number));
        }

        // The live table predates 004 and lacks these columns (notes: found
        // 2026-12-16, when migration 026 failed on every deploy because of it).
        self::$db->exec('ALTER TABLE enrollment_applications DROP COLUMN updated_at, DROP COLUMN parent_relationship,
            DROP COLUMN parent_address, DROP COLUMN prev_school_address, DROP COLUMN prev_sy, DROP COLUMN notes');

        // Later additive migrations run on every deploy, like on the live site.
        foreach (['020', '021', '022', '023', '025', '026', '027', '029', '030'] as $number) {
            self::$db->exec(self::migration($number));
        }

        self::$conn = Db::pgConnect(...$settings);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$db !== null) {
            self::$conn = null;
            self::$db->exec('DROP SCHEMA IF EXISTS ' . self::SCHEMA . ' CASCADE');
            self::$db = null;
        }
    }

    public function testApproveWorksAndEscapedTextIsDecodedOnce(): void
    {
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username)
            VALUES (9001, 'Ma&#039;an', 'O&#039;Brien', 'mobrien')");
        self::$db->exec("INSERT INTO enrollment_applications (ref, learner_name, first_name, last_name, address,
                parent_name, parent_contact, grade_level, status, student_id)
            VALUES ('BB-0101', 'Ma&#039;an O&#039;Brien', 'Ma&#039;an', 'O&#039;Brien', 'Purok 1 &amp; 2',
                    'Rosa &quot;Osang&quot; O&#039;Brien', 'none', 'Grade 7', 'enrolled', 9001),
                   ('BB-0102', 'Ben Cruz', 'Ben', 'Cruz', 'Sitio &lt;3&gt;', 'Lito Cruz', 'none', 'Grade 7', 'submitted', NULL)");
        $pending = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-0102'")->fetchColumn();
        $enrollment = new Enrollment(self::$conn);

        try {
            $enrollment->decide($pending, true);
            $this->fail('Approving should fail on the live-shaped table before 016');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('updated_at', $exception->getMessage());
        }

        // Twice, as migrate.php re-runs every migration on each start.
        self::$db->exec(self::migration('016'));
        self::$db->exec(self::migration('016'));

        $this->assertSame('skipped', $enrollment->decide($pending, true), 'not a mobile number');
        $this->assertSame('approved', $enrollment->find($pending)['status']);

        $this->assertSame(
            ["Ma'an O'Brien", "Ma'an", "O'Brien", 'Purok 1 & 2', 'Rosa "Osang" O\'Brien'],
            array_values(self::$db->query("SELECT learner_name, first_name, last_name, address, parent_name
                FROM enrollment_applications WHERE ref = 'BB-0101'")->fetch(PDO::FETCH_ASSOC))
        );
        $this->assertSame('Sitio <3>', self::$db->query("SELECT address FROM enrollment_applications WHERE ref = 'BB-0102'")->fetchColumn());
        $this->assertSame(
            ["Ma'an", "O'Brien", 'mobrien'],
            array_values(self::$db->query('SELECT first_name, last_name, username FROM students WHERE student_id = 9001')->fetch(PDO::FETCH_ASSOC))
        );

        // Text typed after the repair ("&amp;" literally) survives later runs.
        self::$db->exec("UPDATE enrollment_applications SET address = 'Lot &amp; Block' WHERE ref = 'BB-0102'");
        self::$db->exec(self::migration('016'));
        $this->assertSame('Lot &amp; Block', self::$db->query("SELECT address FROM enrollment_applications WHERE ref = 'BB-0102'")->fetchColumn());
    }

    /**
     * @depends testApproveWorksAndEscapedTextIsDecodedOnce
     */
    public function testWalkInApplicationSavesOnTheLiveTable(): void
    {
        $form = WalkInApplication::form([
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'birth_date' => '2013-01-05', 'sex' => 'Female',
            'birthplace' => 'Batu-Batu', 'address' => 'Purok 1', 'grade_level' => 'Grade 7', 'enrollment_type' => 'New',
            'last_grade' => 'Grade 6', 'parent_name' => 'Rosa Cruz', 'parent_relationship' => 'Mother',
            'parent_contact' => '09171234567', 'documents' => ['report_card'], 'consent' => '1',
        ]);
        $this->assertSame([], WalkInApplication::validate($form, '2026-12-13'));

        $saved = (new WalkInApplication(self::$conn, 1))->save($form, '2026-2027');
        $row = self::$db->query('SELECT source, created_by, parent_relationship, documents_received FROM enrollment_applications WHERE id = ' . $saved['id'])->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame(['walk_in', 1, 'Mother', 'report_card'], [$row['source'], (int) $row['created_by'], $row['parent_relationship'], $row['documents_received']]);
        $this->assertStringContainsString('Walk-in application entered by ', View::render('enrollment-application', [
            'application' => (new Enrollment(self::$conn))->find($saved['id']), 'sections' => [], 'matches' => [], 'csrf' => 'x', 'admin' => true, 'preferred' => [],
        ]));
    }

    public function testEnrollmentListAndClearingWorkOnTheLiveTable(): void
    {
        // Migrate.php re-runs every file on each start: 026 must keep applying.
        self::$db->exec(self::migration('026'));

        self::$db->exec("INSERT INTO enrollment_applications (ref, learner_name, status, created_at)
            VALUES ('BB-0301', 'Old Applicant', 'rejected', NOW() - INTERVAL '400 days')");
        $enrollment = new Enrollment(self::$conn);

        // What the admin Enrollment page loads (it failed live without 026's columns).
        $this->assertContains('BB-0301', array_column($enrollment->applications('', ''), 'ref'));
        $this->assertGreaterThanOrEqual(1, $enrollment->counts()['rejected'] ?? 0);
        $enrollment->followUpCounts();

        $retention = new ApplicationRetention(self::$conn);
        $today = date('Y-m-d');
        $this->assertGreaterThanOrEqual(1, $retention->due($today));
        $this->assertGreaterThanOrEqual(1, $retention->clear($today), 'clearing sets notes and the other columns to NULL');
        $this->assertSame([null, true], array_values(self::$db->query(
            "SELECT learner_name, purged_at IS NOT NULL FROM enrollment_applications WHERE ref = 'BB-0301'"
        )->fetch(PDO::FETCH_NUM)));
    }

    public function testOldStatusSpellingsGetTheirButtonsBack(): void
    {
        self::$db->exec("ALTER TABLE enrollment_applications ALTER COLUMN status SET DEFAULT 'Submitted'");
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, parent_contact) VALUES ('BB-0201', 'Ana', 'Reyes', 'none')");
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, last_name, parent_contact, status)
            VALUES ('BB-0202', 'Cy', 'Lim', 'none', 'Under Review'), ('BB-0203', 'Di', 'Go', 'none', 'Approved'),
                   ('BB-0204', 'Ed', 'Uy', 'none', 'Pending'), ('BB-0205', 'Fe', 'Sy', 'none', NULL)");
        $id = (int) self::$db->query("SELECT id FROM enrollment_applications WHERE ref = 'BB-0201'")->fetchColumn();
        $enrollment = new Enrollment(self::$conn);

        $this->assertStringNotContainsString('value="approve"', $this->page($enrollment, $id), 'no button before 017');

        self::$db->exec(self::migration('017'));
        self::$db->exec(self::migration('017'));

        $this->assertSame(
            ['submitted', 'under_review', 'approved', 'submitted', 'submitted'],
            self::$db->query("SELECT status FROM enrollment_applications WHERE ref LIKE 'BB-02%' ORDER BY ref")->fetchAll(PDO::FETCH_COLUMN)
        );
        $this->assertStringContainsString('value="approve"', $this->page($enrollment, $id));
        $this->assertSame('skipped', $enrollment->decide($id, true));

        self::$db->exec("INSERT INTO enrollment_applications (ref, parent_contact) VALUES ('BB-0206', 'none')");
        $this->assertSame('submitted', self::$db->query("SELECT status FROM enrollment_applications WHERE ref = 'BB-0206'")->fetchColumn());
    }

    /**
     * @depends testApproveWorksAndEscapedTextIsDecodedOnce
     */
    public function testEscapedUsernamesAreRenamedOnce(): void
    {
        // 9001 "mobrien" exists from the first test, so 9002 gets "mobrien1".
        self::$db->exec("INSERT INTO students (student_id, first_name, last_name, username) VALUES
            (9002, 'Ma''an', 'O''Brien', 'mo039brien'),
            (9003, 'Jo', 'O''Brien', 'jo039brien'),
            (9004, 'Carlo', 'Dela Cruz', 'cdelacruz039'),
            (9005, 'Jo', 'O''Reilly', 'jo039reilly')");
        self::$db->exec("INSERT INTO enrollment_applications (ref, first_name, status, student_id) VALUES
            ('BB-0302', 'Ma''an', 'enrolled', 9002), ('BB-0304', 'Carlo', 'enrolled', 9004),
            ('BB-0305', 'Jo', 'enrolled', 9005)");

        self::$db->exec(self::migration('018'));
        self::$db->exec("UPDATE students SET username = 'jo039reilly' WHERE student_id = 9005");
        self::$db->exec(self::migration('018'));

        $this->assertSame(
            ['mobrien', 'mobrien1', 'jo039brien', 'cdelacruz039', 'jo039reilly'],
            self::$db->query('SELECT username FROM students WHERE student_id BETWEEN 9001 AND 9005 ORDER BY student_id')->fetchAll(PDO::FETCH_COLUMN),
            'not linked to an application (9003) or no apostrophe (9004): unchanged; second run does nothing'
        );
        $this->assertSame(
            [[9002, 'mo039brien', 'mobrien1'], [9005, 'jo039reilly', 'joreilly']],
            self::$db->query('SELECT student_id, old_username, new_username FROM username_renames ORDER BY student_id')->fetchAll(PDO::FETCH_NUM)
        );
    }

    private function page(Enrollment $enrollment, int $id): string
    {
        return View::render('enrollment-application', ['application' => $enrollment->find($id), 'sections' => [], 'matches' => [], 'csrf' => 'x', 'admin' => true, 'preferred' => []]);
    }

    private static function migration(string $number): string
    {
        $file = glob(dirname(__DIR__, 2) . '/migrations/' . $number . '_*.sql')[0];

        return str_replace('kerrfairtex', self::SCHEMA, (string) file_get_contents($file));
    }
}
