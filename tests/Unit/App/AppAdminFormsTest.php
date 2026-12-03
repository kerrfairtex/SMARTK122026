<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\SchoolAnnouncements;
use SmartCampus\App\StudentDirectory;
use SmartCampus\App\UserAccounts;

final class AppAdminFormsTest extends TestCase
{
    public function testAnnouncementFormAndRules(): void
    {
        $form = SchoolAnnouncements::form([
            'id' => '7', 'title' => '  Foundation Day ', 'category' => 'event', 'event_date' => '2027-01-15',
            'expires_on' => '', 'body' => "Line 1\r\nLine 2", 'is_published' => '1',
        ]);

        $this->assertSame(7, $form['id']);
        $this->assertSame('Foundation Day', $form['title']);
        $this->assertSame("Line 1\nLine 2", $form['body']);
        $this->assertTrue($form['is_published']);
        $this->assertSame([], SchoolAnnouncements::validate($form));

        $bad = SchoolAnnouncements::form(['id' => ['x'], 'title' => 'Hi', 'category' => 'party', 'event_date' => '2027-02-30', 'body' => '']);
        $this->assertSame(0, $bad['id']);
        $this->assertFalse($bad['is_published']);
        $this->assertSame([
            'The title must be 3 to 120 characters.',
            'The message must be 1 to 2000 characters.',
            'Please choose a category.',
            'The event date is not a valid date.',
        ], SchoolAnnouncements::validate($bad));

        $this->assertSame(['Events need an event date.'], SchoolAnnouncements::validate(
            ['event_date' => ''] + $form
        ));
    }

    public function testPasswordRules(): void
    {
        $this->assertSame([], UserAccounts::validatePassword('longenough', 'longenough'));
        $this->assertSame(['The password must be 8 to 72 characters.'], UserAccounts::validatePassword('short', 'short'));
        $this->assertSame(['The password must be 8 to 72 characters.'], UserAccounts::validatePassword(str_repeat('a', 73), str_repeat('a', 73)));
        $this->assertSame(['The two passwords do not match.'], UserAccounts::validatePassword('longenough', 'longenougH'));
    }

    public function testStudentFormCollapsesSpaces(): void
    {
        $this->assertSame(
            ['last_name' => 'Dela Cruz', 'first_name' => 'Juan', 'middle_name' => '', 'lrn' => '123456789012', 'gender' => 'Male', 'birthdate' => ''],
            StudentDirectory::form(['last_name' => ' Dela   Cruz ', 'first_name' => 'Juan', 'lrn' => '123456789012', 'gender' => 'Male', 'birthdate' => ['x']])
        );
    }
}
