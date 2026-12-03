<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * DepEd K to 12 grading (DepEd Order No. 8, s. 2015).
 *
 * For each component (Written Work, Performance Tasks, Quarterly Assessment):
 *   Percentage Score PS = total score / highest possible score x 100
 *   Weighted Score   WS = PS x component weight
 * Initial Grade = sum of WS; Quarterly Grade = transmuted Initial Grade.
 * PS and WS are rounded to 2 decimals, as in the DepEd class record.
 *
 * A component with no counted work (e.g. the learner was excused from all
 * of it) is left out and the remaining weights are scaled up, as RosarioSIS
 * does; with all components counted this is exactly the DepEd formula.
 */
final class DepEdGrading
{
    /**
     * Component weights (WW, PT, QA) in percent, by learning area.
     */
    public const PRESETS = [
        'languages' => ['label' => 'Languages, Araling Panlipunan, EsP (30 / 50 / 20)', 'weights' => [30, 50, 20]],
        'math-science' => ['label' => 'Science, Mathematics (40 / 40 / 20)', 'weights' => [40, 40, 20]],
        'mapeh-tle' => ['label' => 'MAPEH, EPP / TLE (20 / 60 / 20)', 'weights' => [20, 60, 20]],
        'shs-core' => ['label' => 'Senior High: Core subjects (25 / 50 / 25)', 'weights' => [25, 50, 25]],
        'shs-academic' => ['label' => 'Senior High: Academic track subjects (25 / 45 / 30)', 'weights' => [25, 45, 30]],
        'shs-immersion' => ['label' => 'Senior High: Work Immersion, Research, Exhibit (35 / 40 / 25)', 'weights' => [35, 40, 25]],
        'shs-tvl' => ['label' => 'Senior High: TVL, Sports, Arts & Design (20 / 60 / 20)', 'weights' => [20, 60, 20]],
    ];

    public const COMPONENTS = ['Written Work', 'Performance Tasks', 'Quarterly Assessment'];

    /** Lowest passing quarterly grade. */
    public const PASSING = 75;

    /**
     * Initial Grade -> Quarterly Grade, per the DepEd transmutation table:
     * 60-100 maps onto 75-100 in steps of 1.6; 0-59.99 onto 60-74 in steps of 4.
     */
    public static function transmute(float $initialGrade): int
    {
        // Work in hundredths so table edges (e.g. 61.60) are exact.
        $hundredths = (int) round(max(0.0, min(100.0, $initialGrade)) * 100);

        if ($hundredths >= 6000) {
            return 75 + intdiv($hundredths - 6000, 160);
        }

        return 60 + intdiv($hundredths, 400);
    }

    /**
     * @param list<array{score:float, highest:float, weight:float}> $components
     *        weight as a fraction (0.30); highest = sum of highest possible scores.
     * @return array{initial:float, quarterly:int, ps:list<float|null>, ws:list<float|null>}|null
     *         Null when no component has any scored work.
     */
    public static function grade(array $components): ?array
    {
        $ps = [];
        $ws = [];
        $total = 0.0;
        $countedWeight = 0.0;

        foreach ($components as $component) {
            if ($component['highest'] <= 0) {
                $ps[] = null;
                $ws[] = null;
                continue;
            }

            $percentage = round($component['score'] / $component['highest'] * 100, 2);
            $weighted = round($percentage * $component['weight'], 2);
            $ps[] = $percentage;
            $ws[] = $weighted;
            $total += $weighted;
            $countedWeight += $component['weight'];
        }

        if ($countedWeight <= 0) {
            return null;
        }

        $initial = round(abs($countedWeight - 1.0) < 0.00001 ? $total : $total / $countedWeight, 2);

        return ['initial' => $initial, 'quarterly' => self::transmute($initial), 'ps' => $ps, 'ws' => $ws];
    }

    /**
     * DepEd descriptor for a quarterly or final grade.
     */
    public static function descriptor(int $grade): string
    {
        return match (true) {
            $grade >= 90 => 'Outstanding',
            $grade >= 85 => 'Very Satisfactory',
            $grade >= 80 => 'Satisfactory',
            $grade >= 75 => 'Fairly Satisfactory',
            default => 'Did Not Meet Expectations',
        };
    }
}
