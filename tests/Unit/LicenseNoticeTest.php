<?php
/**
 * This system is based on RosarioSIS (GPL-2.0-or-later). The login page's
 * "About" box carries its copyright notice and link, and the notice must
 * stay visible. A CSS rule once hid it (a[href*="rosariosis.org"]{font-size:0}).
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LicenseNoticeTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testLoginPageShowsTheRosarioSisCopyright(): void
    {
        $login = (string) file_get_contents(self::ROOT . '/index.php');

        $this->assertStringContainsString('&copy; 2012-2026 <a href="https://www.rosariosis.org"', $login);
        $this->assertStringContainsString('&copy; 2004-2009 The Miller Group', $login);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stylesheets(): iterable
    {
        foreach (glob(self::ROOT . '/assets/themes/*/{stylesheet.css,css/*.css}', GLOB_BRACE) ?: [] as $file) {
            yield str_replace(self::ROOT . '/', '', $file) => [$file];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('stylesheets')]
    public function testNoStylesheetHidesTheCredit(string $file): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($file));

        $this->assertDoesNotMatchRegularExpression(
            '/(rosariosis\.org|about-rosariosis)[^{}]*\{[^}]*(font-size\s*:\s*0|display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?![.\d]))/i',
            $css,
            basename($file) . ' hides the RosarioSIS copyright notice.'
        );
    }
}
