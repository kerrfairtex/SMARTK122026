<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once dirname(__DIR__, 3) . '/ProgramFunctions/SmartCampusSms.fnc.php';

use PHPUnit\Framework\TestCase;

final class SmsTextTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('SCHOOL_PHONE');
    }

    public function testMostImportantFirstWithDates(): void
    {
        putenv('SCHOOL_PHONE');
        $app = ['first_name' => 'Maria Clarissa', 'ref' => 'BATU-2026-674489'];

        $this->assertSame(
            'Batu-Batu NHS: Application received for Maria, Ref BATU-2026-674489. Keep this number. We will text you after the school reviews it.',
            SmartCampusSmsText('submitted', $app)
        );
        $this->assertSame(
            "Batu-Batu NHS: Maria's application (Ref BATU-2026-674489) is APPROVED. Bring the PSA birth certificate and report card to the school by Tue Jun 30.",
            SmartCampusSmsText('approved', $app + ['closes' => '2026-06-30'])
        );
        $this->assertSame(
            'Batu-Batu NHS: Maria is ENROLLED for SY 2026-2027, section Rosal. Classes start Mon Jun 15.',
            SmartCampusSmsText('enrolled', $app + ['school_year' => '2026-2027', 'section' => 'Rosal', 'classes_begin' => '2026-06-15'])
        );
        $this->assertSame(
            'Batu-Batu NHS: Maria is ENROLLED. Welcome to Batu-Batu NHS!',
            SmartCampusSmsText('enrolled', $app),
            'without dates it still reads well'
        );
    }

    public function testNoBirthDateOrFullNameAndOneSegment(): void
    {
        $app = ['first_name' => 'Maria', 'last_name' => 'Dela Cruz', 'birth_date' => '2013-04-02', 'ref' => 'BATU-2026-674489', 'reason' => str_repeat('Grade 7 is full ', 20)];

        foreach (['submitted', 'approved', 'rejected', 'enrolled'] as $template) {
            $text = SmartCampusSmsText($template, $app);
            $this->assertLessThanOrEqual(160, strlen($text));
            $this->assertStringNotContainsString('Dela Cruz', $text);
            $this->assertStringNotContainsString('2013', $text);
        }
    }

    public function testSchoolPhoneWhenSetAndItFits(): void
    {
        putenv('SCHOOL_PHONE=0917 555 0101');
        $this->assertStringEndsWith('reviews it. Call 0917 555 0101', SmartCampusSmsText('submitted', ['first_name' => 'Ana', 'ref' => 'BATU-2026-000001']));

        // No room left: the phone is dropped rather than cutting the message.
        $long = SmartCampusSmsText('rejected', ['first_name' => 'Ana', 'ref' => 'BATU-2026-000001', 'reason' => str_repeat('x', 80)]);
        $this->assertStringNotContainsString('Call 0917', $long);
        $this->assertStringEndsWith(str_repeat('x', 80) . '.', $long, 'the reason is whole; the extra sentences are left out');
        $this->assertSame(
            "Batu-Batu NHS: Ana's application (Ref BATU-2026-000001) was not approved: Grade 7 is full. Visit the school office for help. Call 0917 555 0101",
            SmartCampusSmsText('rejected', ['first_name' => 'Ana', 'ref' => 'BATU-2026-000001', 'reason' => 'Grade 7 is full.'])
        );
    }
}
