<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\TrendChart;

final class AppTrendChartTest extends TestCase
{
    public function testScaleUsesCleanStepsWithAtMostFourTicks(): void
    {
        $this->assertSame([1, 1], TrendChart::scale(0));
        $this->assertSame([1, 4], TrendChart::scale(4));
        $this->assertSame([2, 6], TrendChart::scale(5));
        $this->assertSame([5, 15], TrendChart::scale(13));
        $this->assertSame([50, 150], TrendChart::scale(101));
    }

    public function testBuildPlacesPointsAndLabelsTheNewestPeriod(): void
    {
        $points = [];

        foreach ([0, 3, 6, 2] as $i => $n) {
            $points[] = ['start' => sprintf('2026-11-%02d', 9 + 7 * $i), 'n' => $n];
        }

        $chart = TrendChart::build($points, 'week');
        $first = $chart['points'][0];
        $last = $chart['points'][3];

        $this->assertSame(11, $chart['total']);
        $this->assertSame($chart['plot']['bottom'], $first['y'], 'Zero sits on the baseline.');
        $this->assertSame($chart['plot']['right'], $last['x']);
        $this->assertSame('Nov 30', $last['axis']);
        $this->assertNull($chart['points'][2]['axis']);
        $this->assertSame('Week of Nov 30 (so far)', $last['period']);
        $this->assertSame('2 applications', $last['tip']['value']);
        $this->assertLessThanOrEqual(TrendChart::WIDTH, $last['tip']['x'] + $last['tip']['width'], 'Tooltip stays inside the chart.');
        $this->assertStringStartsWith('M' . $first['x'] . ' ' . $first['y'], $chart['line']);
    }

    public function testMonthLabelsShowTheYearInJanuary(): void
    {
        $chart = TrendChart::build([['start' => '2027-01-01', 'n' => 1]], 'month');

        $this->assertSame("Jan '27", $chart['points'][0]['axis']);
        $this->assertSame('1 application', $chart['points'][0]['tip']['value']);
    }
}
