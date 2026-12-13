<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The student pages: Grades & Report Card, Attendance, Class Schedule,
 * Calendar & Announcements.
 */
final class StudentPages
{
    public const PAGES = ['grades', 'attendance', 'schedule', 'calendar'];

    public static function render(
        string $page,
        StudentRecords $records,
        DateTimeImmutable $today,
        ClassAnnouncements $classNews
    ): string {
        return match ($page) {
            'grades' => View::render('grades', ['card' => ReportCard::build($records->reportCardGrades())]),
            'attendance' => View::render('attendance', [
                'totals' => $records->attendanceTotals(),
                'exceptions' => self::attendanceExceptions($records->attendanceExceptions()),
            ]),
            'schedule' => View::render('schedule', ['classes' => self::classes($records->schedule(), $today)]),
            'calendar' => self::calendar($records, $classNews->forStudent($records->studentId())),
            default => throw new InvalidArgumentException('Unknown student page: ' . $page),
        };
    }

    /**
     * What the student home page says about this year's enrollment: grade,
     * section and adviser. Null when there is no current enrollment.
     *
     * @return array{school_year:string, grade:string, section:string, adviser:string}|null
     */
    public static function enrolledIn(StudentRecords $records, int $syear): ?array
    {
        $enrollment = $records->enrollment();

        if ($enrollment === null) {
            return null;
        }

        $section = $records->section();

        return [
            'school_year' => $syear . '–' . ($syear + 1),
            'grade' => $enrollment['grade_level'],
            'section' => $section['section'] ?? '',
            'adviser' => $section['adviser'] ?? '',
        ];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{date:string, code:string, state_code:string, subject:string, period:string, comment:string}>
     */
    public static function attendanceExceptions(array $rows): array
    {
        return array_map(static fn (array $row): array => [
            'date' => Format::date($row['school_date']),
            'code' => (string) $row['code'],
            'state_code' => (string) $row['state_code'],
            'subject' => (string) $row['subject'],
            'period' => (string) $row['period'],
            'comment' => (string) $row['comment'],
        ], $rows);
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array{subject:string, teacher:string, room:string, period:string, time:string, days:string, today:bool}>
     */
    public static function classes(array $rows, DateTimeImmutable $today): array
    {
        return array_map(static fn (array $row): array => [
            'subject' => (string) $row['subject'],
            'teacher' => Format::personName(
                (string) $row['teacher_title'],
                (string) $row['teacher_first'],
                (string) $row['teacher_last']
            ),
            'room' => (string) $row['room'],
            'period' => (string) $row['period'],
            'time' => Format::timeRange((string) $row['start_time'], (string) $row['end_time']),
            'days' => Format::days((string) $row['days']),
            'today' => Format::meetsOn((string) $row['days'], $today),
        ], $rows);
    }

    /**
     * School announcements, portal notes and class announcements in one
     * list, newest first. 'from' names the class and teacher for class posts.
     *
     * @param list<array<string,mixed>> $announcements
     * @param list<array<string,mixed>> $notes
     * @param list<array<string,mixed>> $classPosts
     * @return list<array{title:string, body:string, date:string, from:string}>
     */
    public static function news(array $announcements, array $notes, array $classPosts = []): array
    {
        $items = [];

        foreach ($announcements as $row) {
            $items[] = ['title' => (string) $row['title'], 'body' => (string) $row['body'], 'at' => (string) $row['created_at'], 'from' => ''];
        }

        foreach ($notes as $row) {
            $items[] = ['title' => (string) $row['title'], 'body' => (string) $row['content'], 'at' => (string) $row['created_at'], 'from' => ''];
        }

        foreach ($classPosts as $row) {
            $items[] = [
                'title' => (string) $row['title'],
                'body' => (string) $row['body'],
                'at' => (string) $row['created_at'],
                'from' => implode(' · ', array_filter([(string) $row['subject'], (string) $row['teacher']])),
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        return array_map(static fn (array $item): array => [
            'title' => $item['title'],
            'body' => Format::plainText($item['body']),
            'date' => Format::date($item['at']),
            'from' => $item['from'],
        ], $items);
    }

    /**
     * @param list<array<string,mixed>> $classPosts
     */
    private static function calendar(StudentRecords $records, array $classPosts): string
    {
        $enrollment = $records->enrollment();
        $schoolId = $enrollment['school_id'] ?? null;

        $events = $schoolId === null ? [] : array_map(static fn (array $row): array => [
            'date' => Format::date($row['school_date']),
            'title' => (string) $row['title'],
            'description' => Format::plainText((string) $row['description']),
        ], $records->upcomingEvents($schoolId));

        return View::render('calendar', [
            'events' => $events,
            'news' => self::news(
                $records->announcements(),
                $schoolId === null ? [] : $records->portalNotes($schoolId),
                $classPosts
            ),
        ]);
    }
}
