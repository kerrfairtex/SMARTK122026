<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\Enrollment;

final class EnrollmentDocumentsTest extends TestCase
{
    public function testRequiredDocumentsStillMissing(): void
    {
        $this->assertSame(['birth_certificate', 'report_card'], Enrollment::missingDocuments(['enrollment_type' => 'New', 'documents_received' => '']));
        $this->assertSame(['report_card'], Enrollment::missingDocuments(['enrollment_type' => 'New', 'documents_received' => 'birth_certificate,other']));
        $this->assertSame([], Enrollment::missingDocuments(['enrollment_type' => 'Continuing', 'documents_received' => 'report_card,birth_certificate']));
        $this->assertSame(['transfer_credentials'], Enrollment::missingDocuments(['enrollment_type' => 'Transferee', 'documents_received' => 'birth_certificate,report_card']));
        $this->assertSame(['birth_certificate', 'report_card'], Enrollment::missingDocuments([]), 'an older application with nothing recorded');
    }

    public function testDocumentsAreDueByOctoberThirtyFirst(): void
    {
        $this->assertSame('2026-10-31', Enrollment::documentsDue('2026-2027'));
        $this->assertSame('', Enrollment::documentsDue(''));
        $this->assertSame('', Enrollment::documentsDue('SY 26'));
    }

    public function testEveryStatusHasOneTagTone(): void
    {
        $tones = array_map(Enrollment::statusTone(...), array_keys(Enrollment::STATUSES));
        $this->assertSame(['tag-info', 'tag-warning', 'tag-success', 'tag-success', 'tag-alert'], $tones);
        $this->assertSame('', Enrollment::statusTone('something_else'));
    }
}
