<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\DepEdForms;
use SmartCampus\App\Sf9Grades;
use SmartCampus\App\View;

final class AppDepEdFormsTest extends TestCase
{
    public function testFinalGradeIsTheRoundedAverageOfFourQuarters(): void
    {
        $this->assertSame(85, Sf9Grades::finalGrade([84, 85, 85, 86]));
        $this->assertSame(85, Sf9Grades::finalGrade([84, 85, 85, 84]), '84.5 rounds up');
        $this->assertSame(84, Sf9Grades::finalGrade([84, 84, 84, 85]), '84.25 rounds down');
        $this->assertNull(Sf9Grades::finalGrade([84, null, 85, 86]), 'blank until all four are in');
        $this->assertNull(Sf9Grades::finalGrade([84, 85, 86]));
    }

    public function testGeneralAverage(): void
    {
        $this->assertSame(87, Sf9Grades::generalAverage([85, 88, 90, 86]), '87.25');
        $this->assertSame(88, Sf9Grades::generalAverage([85, 90]), '87.5 rounds up');
        $this->assertNull(Sf9Grades::generalAverage([85, null]));
        $this->assertNull(Sf9Grades::generalAverage([]));
    }

    public function testBuildPlacesGradesByQuarterAndAddsRemarks(): void
    {
        $row = static fn (string $subject, int $mp, ?string $grade): array => ['course_title' => $subject, 'marking_period_id' => $mp, 'grade_percent' => $grade];
        $card = Sf9Grades::build([
            $row('Science 7', 5, '74'),
            $row('English 7', 4, '80.6'),
            $row('Science 7', 4, '72'),
            $row('English 7', 5, '82'),
            $row('English 7', 7, '84'),
            $row('English 7', 8, '86'),
            $row('Science 7', 7, '75'),
            $row('Science 7', 8, '73'),
            $row('English 7', 2, '90'),
            $row('Science 7', 6, null),
        ], [4, 5, 7, 8]);

        $this->assertSame([
            ['title' => 'English 7', 'quarters' => [81, 82, 84, 86], 'final' => 83, 'remarks' => 'Passed'],
            ['title' => 'Science 7', 'quarters' => [72, 74, 75, 73], 'final' => 74, 'remarks' => 'Failed'],
        ], $card['subjects'], 'semester grades (id 2) are ignored; 80.6 shows as 81');
        $this->assertSame(79, $card['average'], '78.5 rounds up');

        $partial = Sf9Grades::build([$row('Math 7', 4, '88')], [4, 5, 7, 8]);
        $this->assertSame([88, null, null, null], $partial['subjects'][0]['quarters']);
        $this->assertNull($partial['subjects'][0]['final']);
        $this->assertNull($partial['average']);
        $this->assertSame(['subjects' => [], 'average' => null], Sf9Grades::build([], [4, 5, 7, 8]));
    }

    public function testAgeOnTheFirstFridayOfJune(): void
    {
        // First Friday of June 2026 is June 5.
        $this->assertSame('13', DepEdForms::age('2013-06-05', 2026));
        $this->assertSame('12', DepEdForms::age('2013-06-06', 2026));
        $this->assertSame('', DepEdForms::age('not a date', 2026));
        $this->assertSame('', DepEdForms::age('2027-01-01', 2026));
        // 2029: June 1 is a Friday.
        $this->assertSame('15', DepEdForms::age('2014-06-01', 2029));
    }

    public function testLearnersListMalesFirstThenFemalesByName(): void
    {
        $sorted = DepEdForms::sortBySex([
            ['name' => 'Cruz, Ana', 'sex' => 'F'],
            ['name' => 'abad, Ben', 'sex' => 'M'],
            ['name' => 'Zamora, Lee', 'sex' => ''],
            ['name' => 'Bautista, Carl', 'sex' => 'M'],
            ['name' => 'Aquino, Dina', 'sex' => 'F'],
        ]);

        $this->assertSame(['abad, Ben', 'Bautista, Carl', 'Aquino, Dina', 'Cruz, Ana', 'Zamora, Lee'], array_column($sorted, 'name'));
    }

    public function testReportCardViewEscapesAndMarksFailingGrades(): void
    {
        $html = View::render('form-report-card', [
            'school' => ['name' => 'Batu <School>', 'id' => '305053'],
            'schoolYear' => '2026-2027',
            'section' => ['name' => 'Rosal', 'adviser' => 'Ana Lim', 'grade' => '7th'],
            'sectionId' => 4,
            'learner' => ['lrn' => '', 'name' => 'Reyes, Mia', 'sex' => 'F', 'age' => '13'],
            'grades' => ['subjects' => [['title' => 'Science 7', 'quarters' => [72, 74, 75, 73], 'final' => 74, 'remarks' => 'Failed']], 'average' => null],
            'attendance' => [['month' => 'Jun 2026', 'days' => 12, 'present' => 11, 'absent' => 1]],
        ]);

        $this->assertStringContainsString('Batu &lt;School&gt;', $html);
        $this->assertStringContainsString('<span class="failing">74</span>', $html);
        $this->assertStringContainsString('____________', $html, 'blank LRN line');
        $this->assertMatchesRegularExpression('/No\. of days present.*?11/s', $html);
    }
}
