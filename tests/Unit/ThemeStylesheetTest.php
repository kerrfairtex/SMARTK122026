<?php
/**
 * FlatSIS only serves the built stylesheet.css (Warehouse.php), never the
 * files in css/. tokens.css (portal KPI cards, logo fit) was left out of the
 * build, so the portal cards were unstyled. Guard both the build list and
 * the built file.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ThemeStylesheetTest extends TestCase
{
    private const THEME = __DIR__ . '/../../assets/themes/FlatSIS';

    public function testTokensCssIsInTheGruntBuild(): void
    {
        $gruntfile = (string) file_get_contents(__DIR__ . '/../../Gruntfile.js');

        $this->assertStringContainsString("'assets/themes/FlatSIS/css/tokens.css'", $gruntfile);
    }

    public function testBuiltStylesheetHasThePortalCardStyles(): void
    {
        $built = (string) file_get_contents(self::THEME . '/stylesheet.css');

        foreach (['--sc-navy:', '.sc-kpi-grid{', '.sc-kpi-card{', '.sc-kpi-value{', '.sc-ring-svg{'] as $needle) {
            $this->assertStringContainsString($needle, $built, "Built FlatSIS stylesheet is missing $needle");
        }
    }

    public function testBuiltStylesheetBracesBalance(): void
    {
        $built = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(self::THEME . '/stylesheet.css'));

        $this->assertSame(substr_count($built, '{'), substr_count($built, '}'));
    }
}
