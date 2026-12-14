<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\ApplicationRetention;

final class ApplicationRetentionTest extends TestCase
{
    public function testKeepsApplicationsForOneYear(): void
    {
        $this->assertSame('2025-12-13', ApplicationRetention::cutoff('2026-12-13'));
        $this->assertSame('2027-03-01', ApplicationRetention::cutoff('2028-02-29'), 'a leap day rolls forward, never keeping less than a year');
    }
}
