<?php
/**
 * Guards against login backdoors coming back.
 *
 * The old staff login (view_students_application.php, removed with
 * RosarioSIS) once accepted admin/admin and teacher/teacher before checking
 * the staff table. Sign-in (app/) must only ever be verified against the
 * database.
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
        $files = array_merge(glob($root . '/*.php') ?: [], glob($root . '/app/*.php') ?: [], glob($root . '/app/src/*.php') ?: []);
        foreach ($files as $file) {
            yield substr($file, strlen($root) + 1) => [$file];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rootPhpFiles')]
    public function testNoLiteralPasswordsInEntryPoints(string $file): void
    {
        $source = (string) file_get_contents($file);

        $this->assertDoesNotMatchRegularExpression(
            self::LITERAL_PASSWORD,
            $source,
            $file . ' contains a literal password; verify staff against the database instead.'
        );
    }

    public function testAppSignInVerifiesStoredHashes(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/src/Auth.php');

        $this->assertStringContainsString('password_verify(', $source);
        $this->assertStringNotContainsString('hardcoded_users', $source);
    }
}
