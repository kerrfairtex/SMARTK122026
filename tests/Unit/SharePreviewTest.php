<?php

declare(strict_types=1);

namespace BBNIHS\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Links to the public site are mostly shared on Facebook and Messenger,
 * and parents save it to their home screen: the preview image and the icon
 * must be real files of the size the pages claim, and stay light.
 */
final class SharePreviewTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return ['homepage' => ['public/index.php'], 'status check' => ['enroll_status.php']];
    }

    /**
     * @dataProvider pages
     */
    public function testSharedLinkImageIsARealWidePhoto(string $page): void
    {
        $html = (string) file_get_contents(self::ROOT . '/' . $page);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https://smartcampk12\.onrender\.com/assets/images/([\w.-]+)">#', $html);
        preg_match('#<meta property="og:image" content="https://smartcampk12\.onrender\.com/assets/images/([\w.-]+)">#', $html, $m);
        $file = self::ROOT . '/public/assets/images/' . $m[1];

        $this->assertFileExists($file);
        [$width, $height, $type] = getimagesize($file) ?: [0, 0, 0];
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$width, $height, $type], 'the size and type Facebook expects');
        $this->assertStringContainsString('<meta property="og:image:width" content="1200">', $html);
        $this->assertStringContainsString('<meta property="og:image:height" content="630">', $html);
        $this->assertStringContainsString('<meta property="og:image:alt" content="', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
        $this->assertLessThan(150_000, filesize($file), 'light on mobile data');
    }

    public function testHomeScreenIconIsASmallPng(): void
    {
        $file = self::ROOT . '/apple-touch-icon.png';
        [$width, $height, $type] = getimagesize($file) ?: [0, 0, 0];

        $this->assertSame([180, 180, IMAGETYPE_PNG], [$width, $height, $type]);
        $this->assertLessThan(50_000, filesize($file));
    }
}
