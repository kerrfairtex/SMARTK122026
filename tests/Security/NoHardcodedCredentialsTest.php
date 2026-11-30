<?php
/**
 * Guards against login backdoors coming back.
 *
 * view_students_application.php once accepted admin/admin and teacher/teacher
 * before checking the staff table, granting a full admin session to anyone.
 * Staff logins must only ever be verified against the database.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NoHardcodedCredentialsTest extends TestCase
{
    /** Matches array entries like 'password' => 'admin' (a literal password). */
    private const LITERAL_PASSWORD = "/['\"]password['\"]\s*=>\s*['\"][^'\"]+['\"]/i";

    /**
     * @return iterable<string, array{string}>
     */
    public static function rootPhpFiles(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach (glob($root . '/*.php') ?: [] as $file) {
            yield basename($file) => [$file];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rootPhpFiles')]
    public function testNoLiteralPasswordsInEntryPoints(string $file): void
    {
        $source = (string) file_get_contents($file);

        $this->assertDoesNotMatchRegularExpression(
            self::LITERAL_PASSWORD,
            $source,
            basename($file) . ' contains a literal password; verify staff against the database instead.'
        );
    }

    public function testStaffApplicationLoginOnlyChecksDatabase(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/view_students_application.php');

        $this->assertStringNotContainsString('hardcoded_users', $source);
        $this->assertStringContainsString('pg_query_params', $source);
        $this->assertStringContainsString('match_password', $source);
    }
}
