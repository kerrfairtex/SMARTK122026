<?php
/**
 * SmartCampus pages must pass the Content Security Policy plugin's rules.
 *
 * The policy (config CONTENT_SECURITY_POLICY) allows scripts from this
 * server only: no inline <script>, no onclick="" style handlers, and no
 * stylesheets from other sites. Inline scripts made every admin login show
 * "Content Security Policy Violations"; scripts now live in
 * assets/js/csp/modules/smartcampus/.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SmartCampusCspTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../modules/SmartCampus';

    /**
     * @return iterable<string, array{string}>
     */
    public static function pageFiles(): iterable
    {
        $files = array_merge(
            glob(self::MODULE_DIR . '/*.php') ?: [],
            glob(self::MODULE_DIR . '/*.html') ?: [],
            glob(self::MODULE_DIR . '/includes/*.php') ?: []
        );

        foreach ($files as $file) {
            yield basename($file) => [$file];
        }
    }

    /** Source without comments, so notes like "no inline <script>" don't count. */
    private static function markup(string $file): string
    {
        $source = (string) file_get_contents($file);

        if (str_ends_with($file, '.php')) {
            $kept = '';
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $kept .= is_array($token) ? $token[1] : $token;
            }
            $source = $kept;
        }

        return (string) preg_replace('/<!--.*?-->/s', '', $source);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pageFiles')]
    public function testNoInlineScripts(string $file): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/<script(?![^>]*\bsrc\s*=)[^>]*>/i',
            self::markup($file),
            basename($file) . ' has an inline <script>; move it to assets/js/csp/modules/smartcampus/.'
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pageFiles')]
    public function testNoInlineEventHandlers(string $file): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/<[a-z][^>]*\son[a-z]+\s*=\s*["\']/i',
            self::markup($file),
            basename($file) . ' has an inline on*="" handler; use addEventListener in a script file.'
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pageFiles')]
    public function testNoExternalScriptsOrStylesheets(string $file): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/<(script|link)\b[^>]*\b(src|href)\s*=\s*["\']https?:\/\//i',
            self::markup($file),
            basename($file) . ' loads a script or stylesheet from another site.'
        );
    }

    public function testEveryReferencedScriptExists(): void
    {
        $root = dirname(__DIR__, 2);

        foreach (glob(self::MODULE_DIR . '/*.html') ?: [] as $file) {
            preg_match_all('/<script[^>]*\bsrc="([^"?]+)/', (string) file_get_contents($file), $m);
            foreach ($m[1] as $src) {
                $this->assertFileExists($root . '/' . $src, basename($file) . ' references a missing script.');
            }
        }
    }
}
