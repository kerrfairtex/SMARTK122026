<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * The pages each role sees, in menu order.
 *
 * 'ready' => false pages show a "coming soon" note until their phase ships.
 */
final class Menu
{
    private const ITEMS = [
        Roles::STUDENT => [
            ['page' => 'home', 'label' => 'Home', 'summary' => 'Your day at a glance.', 'ready' => true],
            ['page' => 'grades', 'label' => 'Grades & Report Card', 'summary' => 'Your grades for each subject and quarter.', 'ready' => true],
            ['page' => 'attendance', 'label' => 'Attendance', 'summary' => 'Times you were present, absent or late, by class.', 'ready' => true],
            ['page' => 'schedule', 'label' => 'Class Schedule', 'summary' => 'Your subjects, teachers and times.', 'ready' => true],
            ['page' => 'calendar', 'label' => 'Calendar & Announcements', 'summary' => 'School events and news.', 'ready' => true],
        ],
        Roles::TEACHER => [
            ['page' => 'home', 'label' => 'Home', 'summary' => 'Your day at a glance.', 'ready' => true],
            ['page' => 'classes', 'label' => 'My Classes', 'summary' => 'The classes you teach this school year.', 'ready' => true],
            ['page' => 'take-attendance', 'label' => 'Take Attendance', 'summary' => 'Mark today\'s attendance for a class.', 'ready' => true],
            ['page' => 'enter-grades', 'label' => 'Enter Grades', 'summary' => 'Record written work, performance tasks and quarterly assessments.', 'ready' => true],
            ['page' => 'students', 'label' => 'Student List', 'summary' => 'The learners in your classes.', 'ready' => true],
            ['page' => 'enrollment', 'label' => 'Enrollment', 'summary' => 'Approve, reject and enroll applicants.', 'ready' => true],
            ['page' => 'my-section', 'label' => 'My Section', 'summary' => 'Subject teachers and learners of the section you advise.', 'ready' => true],
            ['page' => 'forms', 'label' => 'DepEd Forms', 'summary' => 'SF1, SF2 and report cards for the sections you advise.', 'ready' => true],
            ['page' => 'announcements', 'label' => 'Announcements', 'summary' => 'Post news for students.', 'ready' => true],
        ],
        Roles::ADMIN => [
            ['page' => 'home', 'label' => 'Home', 'summary' => 'The school at a glance.', 'ready' => true],
            ['page' => 'enrollment', 'label' => 'Enrollment', 'summary' => 'Approve, reject and enroll applicants; set dates and visit times.', 'ready' => true],
            ['page' => 'students', 'label' => 'Students', 'summary' => 'Learner records, including LRN.', 'ready' => true],
            ['page' => 'sections', 'label' => 'Sections & Schedules', 'summary' => 'Sections, subjects, teachers and class times.', 'ready' => true],
            ['page' => 'school-year', 'label' => 'School Year & Quarters', 'summary' => 'School year dates and grading quarters.', 'ready' => true],
            ['page' => 'users', 'label' => 'Users & Passwords', 'summary' => 'Teacher, administrator and student accounts.', 'ready' => true],
            ['page' => 'forms', 'label' => 'DepEd Forms', 'summary' => 'SF1, SF2 and report cards.', 'ready' => true],
            ['page' => 'announcements', 'label' => 'Announcements', 'summary' => 'Post news for students and teachers.', 'ready' => true],
            ['page' => 'settings', 'label' => 'Settings', 'summary' => 'School setup, your password and about SmartCampus.', 'ready' => true],
        ],
    ];

    /**
     * @return list<array{page:string, label:string, summary:string, ready:bool}>
     */
    public static function forRole(string $role): array
    {
        return self::ITEMS[$role] ?? [];
    }

    /**
     * The menu item for a page, or null when this role may not open it.
     *
     * @return array{page:string, label:string, summary:string, ready:bool}|null
     */
    public static function find(string $role, string $page): ?array
    {
        foreach (self::forRole($role) as $item) {
            if ($item['page'] === $page) {
                return $item;
            }
        }

        return null;
    }
}
