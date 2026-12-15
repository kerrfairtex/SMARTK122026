<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\ReferenceNumber;

final class ReferenceNumberTest extends TestCase
{
    public function testSchoolYearCountBirthdayAndAge(): void
    {
        $today = new DateTimeImmutable('2026-06-01');

        $this->assertSame('2627-0012-150310-16', ReferenceNumber::make('2026-2027', 12, '2010-03-15', $today));
        $this->assertSame('2627-0001-020713-12', ReferenceNumber::make('2026-2027', 1, '2013-07-02', $today), 'birthday not reached yet this year');
        $this->assertSame('2627-12345-010110-16', ReferenceNumber::make('2026-2027', 12345, '2010-01-01', $today), 'the count grows past 4 digits');
    }

    public function testRefusesBadInput(): void
    {
        $this->expectException(RuntimeException::class);
        ReferenceNumber::make('2026', 1, '2010-03-15', new DateTimeImmutable('2026-06-01'));
    }

    public function testRefusesImpossibleBirthDate(): void
    {
        $this->expectException(RuntimeException::class);
        ReferenceNumber::make('2026-2027', 1, '2010-02-30', new DateTimeImmutable('2026-06-01'));
    }

    public function testNormalizeAndValidate(): void
    {
        $this->assertSame('2627-0012-150310-14', ReferenceNumber::normalize(' 2627 0012 150310 14 '));
        $this->assertSame('2627-0012-150310-14', ReferenceNumber::normalize('2627001215031014'));
        $this->assertSame('BATU-2026-674489', ReferenceNumber::normalize('batu-2026-674489'));

        $this->assertTrue(ReferenceNumber::isValid('2627-0012-150310-14'));
        $this->assertTrue(ReferenceNumber::isValid('BATU-2026-674489'), 'older numbers still work');
        $this->assertFalse(ReferenceNumber::isValid('2627-12-150310-14'));
        $this->assertFalse(ReferenceNumber::isValid("2627-0012-150310-14' OR 1=1"));
    }
}
