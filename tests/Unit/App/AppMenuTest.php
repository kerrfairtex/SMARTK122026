<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\Menu;
use SmartCampus\App\Roles;

final class AppMenuTest extends TestCase
{
    public function testStudentMenuHasOnlyTheAgreedPages(): void
    {
        $this->assertSame(
            ['Home', 'Grades & Report Card', 'Attendance', 'Class Schedule', 'Calendar & Announcements'],
            array_column(Menu::forRole(Roles::STUDENT), 'label')
        );
    }

    public function testTeacherMenu(): void
    {
        $this->assertSame(
            ['Home', 'My Classes', 'Take Attendance', 'Enter Grades', 'Student List', 'Enrollment', 'My Section', 'DepEd Forms', 'Announcements'],
            array_column(Menu::forRole(Roles::TEACHER), 'label')
        );
    }

    public function testAdminMenu(): void
    {
        $this->assertSame(
            ['Home', 'Enrollment', 'Students', 'Sections & Schedules', 'School Year & Quarters', 'Users & Passwords', 'DepEd Forms', 'Announcements'],
            array_column(Menu::forRole(Roles::ADMIN), 'label')
        );
    }

    public function testParentsHaveNoMenu(): void
    {
        $this->assertSame([], Menu::forRole('parent'));
        $this->assertNull(Menu::find('parent', 'home'));
    }

    public function testEveryRoleStartsAtHome(): void
    {
        foreach (Roles::ALL as $role) {
            $this->assertSame('home', Menu::forRole($role)[0]['page'], $role);
            $this->assertTrue(Menu::find($role, 'home')['ready'], $role);
        }
    }

    public function testStudentCannotOpenStaffPages(): void
    {
        foreach (['enrollment', 'users', 'forms', 'enter-grades', 'take-attendance', 'students'] as $page) {
            $this->assertNull(Menu::find(Roles::STUDENT, $page), $page);
        }
    }

    public function testTeacherCannotOpenAdminPages(): void
    {
        foreach (['users', 'school-year', 'sections'] as $page) {
            $this->assertNull(Menu::find(Roles::TEACHER, $page), $page);
        }
    }

    public function testAdvisersHandleEnrollment(): void
    {
        // Limited to the grades they advise: see Enrollment::forTeacher().
        $this->assertTrue(Menu::find(Roles::TEACHER, 'enrollment')['ready']);
    }

    public function testAdvisersOpenDepEdForms(): void
    {
        $this->assertTrue(Menu::find(Roles::TEACHER, 'forms')['ready']);
        $this->assertTrue(Menu::find(Roles::ADMIN, 'forms')['ready']);
    }

    public function testPageNamesAreSafeInUrls(): void
    {
        foreach (Roles::ALL as $role) {
            foreach (Menu::forRole($role) as $item) {
                $this->assertMatchesRegularExpression('/^[a-z-]+$/', $item['page']);
            }
        }
    }
}
