<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\BeefFields;

final class BeefFieldsTest extends TestCase
{
    public function testEverythingIsOptionalForJuniorHigh(): void
    {
        $form = BeefFields::form([]);

        $this->assertSame([], BeefFields::validate($form, 'Grade 7'));
        $this->assertSame(array_fill_keys(BeefFields::COLUMNS, null), BeefFields::values($form, 'Grade 7', 'Purok 1'));
    }

    public function testSeniorHighNeedsSemesterAndTrack(): void
    {
        $errors = BeefFields::validate(BeefFields::form([]), 'Grade 11');
        $this->assertSame(['shs_semester', 'shs_track'], array_keys($errors));

        $form = BeefFields::form(['shs_semester' => '1', 'shs_track' => 'TechPro', 'shs_strand' => 'ICT']);
        $this->assertSame([], BeefFields::validate($form, 'Grade 12'));
        $this->assertSame(['1', 'TechPro', 'ICT'], array_values(array_intersect_key(BeefFields::values($form, 'Grade 12', ''), array_flip(['shs_semester', 'shs_track', 'shs_strand']))));

        // Junior High: Senior High answers are not kept.
        $this->assertNull(BeefFields::values($form, 'Grade 9', '')['shs_track']);
    }

    public function testChecksPhonesSchoolYearAndSchoolId(): void
    {
        $errors = BeefFields::validate(BeefFields::form([
            'father_contact' => 'call me',
            'mother_contact' => '0917 123 4567',
            'prev_sy' => '2025-2027',
            'prev_school_id' => '30 45',
            'religion' => str_repeat('x', 61),
        ]), 'Grade 8');

        $this->assertSame(['religion', 'father_contact', 'prev_sy', 'prev_school_id'], array_keys($errors));
        $this->assertStringStartsWith("Father's mobile number:", $errors['father_contact']);
        $this->assertStringStartsWith('Religion:', $errors['religion']);
        $this->assertSame([], BeefFields::validate(BeefFields::form(['prev_sy' => '2025-2026', 'prev_school_id' => '304 512']), 'Grade 8'));
    }

    public function testYesNoAnswersAndTheirDetails(): void
    {
        $values = BeefFields::values(BeefFields::form([
            'is_ip' => 'yes', 'ip_group' => 'Sama',
            'is_4ps' => 'no', 'household_4ps_id' => '123',
            'has_disability' => 'maybe', 'disability_detail' => 'x',
        ]), 'Grade 7', '');

        $this->assertSame([true, 'Sama', false, null, null, null], [
            $values['is_ip'], $values['ip_group'], $values['is_4ps'], $values['household_4ps_id'], $values['has_disability'], $values['disability_detail'],
        ], 'a detail without a "yes" is dropped; an unknown answer is unanswered');
        $this->assertSame(['t', 'f'], [BeefFields::params($values)[3], BeefFields::params($values)[5]]);
    }

    public function testSameAsHomeAddressCopiesIt(): void
    {
        $form = BeefFields::form(['same_address' => '1', 'permanent_address' => 'ignored']);

        $this->assertSame('Purok 2, Batu-Batu', BeefFields::values($form, 'Grade 7', ' Purok 2, Batu-Batu ')['permanent_address']);
        $this->assertSame('Elsewhere', BeefFields::values(BeefFields::form(['permanent_address' => 'Elsewhere']), 'Grade 7', 'Purok 2')['permanent_address']);
    }

    public function testFactsForTheStaffPage(): void
    {
        $facts = BeefFields::facts([
            'religion' => 'Islam', 'is_ip' => 't', 'ip_group' => 'Sama', 'is_4ps' => 'f',
            'father_name' => 'Ali', 'father_contact' => '09171234567', 'shs_track' => 'Academic', 'mother_tongue' => null,
        ]);

        $this->assertSame([
            "Father's name" => 'Ali · 09171234567',
            'Track' => 'Academic',
        ], $facts, 'sensitive answers are left out');
        $this->assertSame([
            'Religion' => 'Islam',
            'Indigenous Peoples (IP) community' => 'Yes: Sama',
            '4Ps beneficiary' => 'No',
        ], BeefFields::facts(['religion' => 'Islam', 'is_ip' => 't', 'ip_group' => 'Sama', 'is_4ps' => 'f', 'father_name' => 'Ali'], true));
        $this->assertSame([], BeefFields::facts([]), 'an older application shows nothing');
    }
}
