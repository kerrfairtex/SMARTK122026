<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\DepEdGrading;

final class AppDepEdGradingTest extends TestCase
{
    /**
     * Every row of the DepEd Order 8 s. 2015 transmutation table, at both edges.
     */
    public function testTransmutationTable(): void
    {
        $table = [
            [100.00, 100.00, 100], [98.40, 99.99, 99], [96.80, 98.39, 98], [95.20, 96.79, 97],
            [93.60, 95.19, 96], [92.00, 93.59, 95], [90.40, 91.99, 94], [88.80, 90.39, 93],
            [87.20, 88.79, 92], [85.60, 87.19, 91], [84.00, 85.59, 90], [82.40, 83.99, 89],
            [80.80, 82.39, 88], [79.20, 80.79, 87], [77.60, 79.19, 86], [76.00, 77.59, 85],
            [74.40, 75.99, 84], [72.80, 74.39, 83], [71.20, 72.79, 82], [69.60, 71.19, 81],
            [68.00, 69.59, 80], [66.40, 67.99, 79], [64.80, 66.39, 78], [63.20, 64.79, 77],
            [61.60, 63.19, 76], [60.00, 61.59, 75], [56.00, 59.99, 74], [52.00, 55.99, 73],
            [48.00, 51.99, 72], [44.00, 47.99, 71], [40.00, 43.99, 70], [36.00, 39.99, 69],
            [32.00, 35.99, 68], [28.00, 31.99, 67], [24.00, 27.99, 66], [20.00, 23.99, 65],
            [16.00, 19.99, 64], [12.00, 15.99, 63], [8.00, 11.99, 62], [4.00, 7.99, 61],
            [0.00, 3.99, 60],
        ];

        foreach ($table as [$low, $high, $grade]) {
            $this->assertSame($grade, DepEdGrading::transmute($low), "initial grade {$low}");
            $this->assertSame($grade, DepEdGrading::transmute($high), "initial grade {$high}");
        }
    }

    /**
     * Worked example from DepEd Order 8 s. 2015 (Grade 4 English, 30/50/20):
     * WW 145/160, PT 100/120, QA 40/50 -> initial 84.86 -> quarterly 90.
     */
    public function testDepEdWorkedExample(): void
    {
        $result = DepEdGrading::grade([
            ['score' => 145, 'highest' => 160, 'weight' => 0.30],
            ['score' => 100, 'highest' => 120, 'weight' => 0.50],
            ['score' => 40, 'highest' => 50, 'weight' => 0.20],
        ]);

        $this->assertSame([90.63, 83.33, 80.0], $result['ps']);
        $this->assertSame([27.19, 41.67, 16.0], $result['ws']);
        $this->assertSame(84.86, $result['initial']);
        $this->assertSame(90, $result['quarterly']);
    }

    public function testNoScoredWorkGivesNoGrade(): void
    {
        $this->assertNull(DepEdGrading::grade([['score' => 0, 'highest' => 0, 'weight' => 0.3]]));

        $partial = DepEdGrading::grade([
            ['score' => 8, 'highest' => 10, 'weight' => 0.4],
            ['score' => 0, 'highest' => 0, 'weight' => 0.4],
        ]);
        // Excused from the whole second component: the first counts fully.
        $this->assertSame([80.0, null], $partial['ps']);
        $this->assertSame(80.0, $partial['initial']);
        $this->assertSame(87, $partial['quarterly']);
    }

    public function testPresetsAddUpTo100AndDescriptors(): void
    {
        foreach (DepEdGrading::PRESETS as $key => $preset) {
            $this->assertSame(100, array_sum($preset['weights']), $key);
        }

        $this->assertSame('Outstanding', DepEdGrading::descriptor(90));
        $this->assertSame('Very Satisfactory', DepEdGrading::descriptor(89));
        $this->assertSame('Fairly Satisfactory', DepEdGrading::descriptor(75));
        $this->assertSame('Did Not Meet Expectations', DepEdGrading::descriptor(74));
    }
}
