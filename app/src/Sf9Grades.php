<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Report card (SF9) grades, DepEd Order 8, s. 2015:
 * - final grade of a learning area = average of its four quarterly grades,
 *   as a whole number;
 * - remarks: Passed at 75 or above, else Failed;
 * - general average = average of the final grades, as a whole number.
 * Finals and the general average stay blank until every grade is in.
 */
final class Sf9Grades
{
    public const QUARTERS = 4;

    /**
     * @param list<array<string,mixed>> $grades Posted grades (StudentRecords::reportCardGrades()).
     * @param list<int> $quarterIds The school year's quarters, in order.
     * @return array{subjects:list<array{title:string, quarters:list<?int>, final:?int, remarks:string}>, average:?int}
     */
    public static function build(array $grades, array $quarterIds): array
    {
        $position = array_flip(array_slice(array_values($quarterIds), 0, self::QUARTERS));
        $bySubject = [];

        foreach ($grades as $grade) {
            $quarter = $position[(int) $grade['marking_period_id']] ?? null;

            if ($quarter === null || $grade['grade_percent'] === null || $grade['grade_percent'] === '') {
                continue;
            }

            $title = (string) $grade['course_title'];
            $bySubject[$title] ??= array_fill(0, self::QUARTERS, null);
            $bySubject[$title][$quarter] = self::roundHalfUp((float) $grade['grade_percent']);
        }

        ksort($bySubject, SORT_NATURAL | SORT_FLAG_CASE);
        $subjects = [];
        $finals = [];

        foreach ($bySubject as $title => $quarters) {
            $final = self::finalGrade($quarters);
            $finals[] = $final;
            $subjects[] = [
                'title' => (string) $title,
                'quarters' => $quarters,
                'final' => $final,
                'remarks' => $final === null ? '' : ($final >= DepEdGrading::PASSING ? 'Passed' : 'Failed'),
            ];
        }

        return ['subjects' => $subjects, 'average' => self::generalAverage($finals)];
    }

    /**
     * @param list<?int> $quarters
     */
    public static function finalGrade(array $quarters): ?int
    {
        if (count($quarters) !== self::QUARTERS || in_array(null, $quarters, true)) {
            return null;
        }

        return self::roundHalfUp(array_sum($quarters) / self::QUARTERS);
    }

    /**
     * @param list<?int> $finals
     */
    public static function generalAverage(array $finals): ?int
    {
        if ($finals === [] || in_array(null, $finals, true)) {
            return null;
        }

        return self::roundHalfUp(array_sum($finals) / count($finals));
    }

    private static function roundHalfUp(float $value): int
    {
        // round() first so 84.4999999 from float division still counts as 84.5.
        return (int) floor(round($value, 6) + 0.5);
    }
}
