<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\Format;
use SmartCampus\App\ReportCard;
use SmartCampus\App\StudentPages;
use SmartCampus\App\StudentRecords;
use SmartCampus\App\View;

final class AppStudentPagesTest extends TestCase
{
    public function testReportCardOrdersQuartersThenSemestersThenFinal(): void
    {
        $card = ReportCard::build([
            self::grade('Math', 1, 'Full Year', 'FY', '2026-06-13', '88.0'),
            self::grade('Math', 5, 'Quarter 2', 'QTR', '2026-09-14', '87.5'),
            self::grade('Math', 2, 'Semester 1', 'SEM', '2026-06-13', '86'),
            self::grade('Math', 4, 'Quarter 1', 'QTR', '2026-06-13', '85'),
            self::grade('English', 4, 'Quarter 1', 'QTR', '2026-06-13', null, 'B+'),
        ]);

        $this->assertSame(['Quarter 1', 'Quarter 2', 'Semester 1', 'Final'], array_column($card['columns'], 'label'));
        $this->assertSame(['English', 'Math'], array_keys($card['subjects']));
        $math = $card['subjects']['Math'];
        ksort($math);
        $this->assertSame([1 => '88', 2 => '86', 4 => '85', 5 => '87.5'], $math);
        $this->assertSame([4 => 'B+'], $card['subjects']['English']);
    }

    public function testReportCardCollectsComments(): void
    {
        $row = self::grade('Science', 4, 'Quarter 1', 'QTR', '2026-06-13', '90');
        $row['comment'] = '  Excellent lab work.  ';

        $card = ReportCard::build([$row, self::grade('Math', 4, 'Quarter 1', 'QTR', '2026-06-13', '80')]);

        $this->assertSame(
            [['subject' => 'Science', 'period' => 'Quarter 1', 'comment' => 'Excellent lab work.']],
            $card['comments']
        );
    }

    public function testEmptyReportCard(): void
    {
        $this->assertSame(['columns' => [], 'subjects' => [], 'comments' => []], ReportCard::build([]));
    }

    public function testGradeDisplay(): void
    {
        $this->assertSame('85', ReportCard::grade('85.0', 'B'));
        $this->assertSame('87.5', ReportCard::grade('87.5', null));
        $this->assertSame('A', ReportCard::grade(null, ' A '));
        $this->assertSame('', ReportCard::grade(null, null));
    }

    public function testDays(): void
    {
        $this->assertSame('Mon–Fri', Format::days('MTWHF'));
        $this->assertSame('Mon–Fri', Format::days('FHWTM'));
        $this->assertSame('Mon, Wed, Fri', Format::days('MWF'));
        $this->assertSame('Sun, Thu, Sat', Format::days('ush'));
        $this->assertSame('', Format::days(''));
    }

    public function testMeetsOn(): void
    {
        $thursday = new DateTimeImmutable('2026-12-03');
        $sunday = new DateTimeImmutable('2026-12-06');

        $this->assertTrue(Format::meetsOn('MTWHF', $thursday));
        $this->assertFalse(Format::meetsOn('MTWF', $thursday));
        $this->assertFalse(Format::meetsOn('MTWHF', $sunday));
        $this->assertTrue(Format::meetsOn('', $sunday));
    }

    public function testTimesDatesAndNames(): void
    {
        $this->assertSame('8:00 AM – 3:30 PM', Format::timeRange('08:00', '15:30'));
        $this->assertSame('7:30 AM', Format::timeRange('07:30:00', ''));
        $this->assertSame('after lunch', Format::timeRange('after lunch', ''));
        $this->assertSame('', Format::timeRange('', ''));
        $this->assertSame('Mon, Dec 7, 2026', Format::date('2026-12-07'));
        $this->assertSame('Thu, Dec 3, 2026', Format::date('2026-12-03 08:15:00+08'));
        $this->assertSame('', Format::date('not a date'));
        $this->assertSame('', Format::date(null));
        $this->assertSame('Ms. Ana Cruz', Format::personName('Ms.', 'Ana', 'Cruz'));
        $this->assertSame('Ana Cruz', Format::personName('', 'Ana', ' Cruz'));
    }

    public function testPlainTextFromPortalNoteHtml(): void
    {
        $html = '<p>Exams on <b>Monday</b>.</p><p>Bring a pencil &amp; eraser.<br>Good luck!</p><script>alert(1)</script>';

        $this->assertSame("Exams on Monday.\nBring a pencil & eraser.\nGood luck!\nalert(1)", Format::plainText($html));
    }

    public function testNewsIsNewestFirstAndPlainText(): void
    {
        $news = StudentPages::news(
            [['title' => 'Old news', 'body' => 'Plain body', 'created_at' => '2026-11-01 08:00:00+08']],
            [['title' => 'Office note', 'content' => '<p>Hi <i>all</i></p>', 'created_at' => '2026-12-01 09:00:00']],
            [['title' => 'Quiz', 'body' => 'Chapter 3', 'created_at' => '2026-11-15 10:00:00', 'subject' => 'Math', 'teacher' => 'Ms. Cruz']]
        );

        $this->assertSame(['Office note', 'Quiz', 'Old news'], array_column($news, 'title'));
        $this->assertSame('Hi all', $news[0]['body']);
        $this->assertSame('Tue, Dec 1, 2026', $news[0]['date']);
        $this->assertSame(['', 'Math · Ms. Cruz', ''], array_column($news, 'from'));
    }

    public function testClassesMarkTodaysMeetings(): void
    {
        $classes = StudentPages::classes([
            [
                'subject' => 'Math', 'room' => '101', 'period' => 'Period 1', 'start_time' => '07:30',
                'end_time' => '08:30', 'days' => 'MWF', 'teacher_title' => 'Mr.', 'teacher_first' => 'Ben',
                'teacher_last' => 'Diaz',
            ],
        ], new DateTimeImmutable('2026-12-02'));

        $this->assertSame([[
            'subject' => 'Math',
            'teacher' => 'Mr. Ben Diaz',
            'room' => '101',
            'period' => 'Period 1',
            'time' => '7:30 AM – 8:30 AM',
            'days' => 'Mon, Wed, Fri',
            'today' => true,
        ]], $classes);
    }

    public function testPagesEscapeRecordText(): void
    {
        $evil = '<img src=x onerror=alert(1)>';

        $grades = View::render('grades', ['card' => ReportCard::build([
            self::grade($evil, 4, $evil, 'QTR', '2026-06-13', '90'),
        ])]);
        $schedule = View::render('schedule', ['classes' => [[
            'subject' => $evil, 'teacher' => $evil, 'room' => $evil, 'period' => $evil,
            'time' => '', 'days' => '', 'today' => false,
        ]]]);
        $calendar = View::render('calendar', [
            'events' => [['date' => 'x', 'title' => $evil, 'description' => $evil]],
            'news' => [['title' => $evil, 'body' => $evil, 'date' => 'x', 'from' => $evil]],
        ]);

        foreach ([$grades, $schedule, $calendar] as $html) {
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringContainsString('&lt;img', $html);
        }
    }

    public function testAttendanceSaysMostRecentOnlyWhenTheListIsCut(): void
    {
        $entry = ['date' => 'Mon Jun 1', 'code' => 'Absent', 'state_code' => 'A', 'subject' => 'Math', 'period' => 'P1', 'comment' => ''];
        $totals = [['title' => 'Absent', 'state_code' => 'A', 'sessions' => 3]];
        $render = static fn (int $n): string => View::render('attendance', ['totals' => $totals, 'exceptions' => array_fill(0, $n, $entry)]);

        $this->assertStringNotContainsString('most recent', $render(3));
        $this->assertStringContainsString('Showing the 30 most recent.', $render(StudentRecords::EXCEPTIONS_SHOWN));
    }

    public function testEmptyStatesRender(): void
    {
        $this->assertStringContainsString('No grades have been posted yet', View::render('grades', ['card' => ReportCard::build([])]));
        $this->assertStringContainsString('No attendance has been recorded', View::render('attendance', ['totals' => [], 'exceptions' => []]));
        $this->assertStringContainsString('any classes scheduled yet', View::render('schedule', ['classes' => []]));

        $calendar = View::render('calendar', ['events' => [], 'news' => []]);
        $this->assertStringContainsString('No school events', $calendar);
        $this->assertStringContainsString('No announcements', $calendar);
    }

    /**
     * @return array<string,mixed>
     */
    private static function grade(
        string $course,
        int $mpId,
        string $mpTitle,
        string $kind,
        string $start,
        ?string $percent,
        ?string $letter = null
    ): array {
        return [
            'course_title' => $course,
            'marking_period_id' => $mpId,
            'mp_title' => $mpTitle,
            'mp_kind' => $kind,
            'mp_start' => $start,
            'grade_percent' => $percent,
            'grade_letter' => $letter,
            'comment' => null,
        ];
    }
}
