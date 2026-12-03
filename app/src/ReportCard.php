<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Turns report card grade rows into a subject-by-period table:
 * quarters in date order, then semesters, then the final grade.
 */
final class ReportCard
{
    private const KIND_ORDER = ['QTR' => 1, 'SEM' => 2, 'FY' => 3];

    /**
     * @param list<array<string,mixed>> $rows From StudentRecords::reportCardGrades().
     * @return array{
     *     columns: list<array{id:int, label:string}>,
     *     subjects: array<string, array<int, string>>,
     *     comments: list<array{subject:string, period:string, comment:string}>
     * }
     */
    public static function build(array $rows): array
    {
        $columns = [];
        $subjects = [];
        $comments = [];

        foreach ($rows as $row) {
            $id = (int) $row['marking_period_id'];
            $kind = (string) $row['mp_kind'];
            $label = $kind === 'FY' ? 'Final' : (string) $row['mp_title'];
            $subject = (string) $row['course_title'];

            $columns[$id] = [
                'id' => $id,
                'label' => $label,
                'sort' => [self::KIND_ORDER[$kind] ?? 9, (string) $row['mp_start'], $label],
            ];
            $subjects[$subject][$id] = self::grade($row['grade_percent'] ?? null, $row['grade_letter'] ?? null);

            $comment = trim((string) ($row['comment'] ?? ''));

            if ($comment !== '') {
                $comments[] = ['subject' => $subject, 'period' => $label, 'comment' => $comment];
            }
        }

        usort($columns, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        ksort($subjects, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'columns' => array_map(
                static fn (array $column): array => ['id' => $column['id'], 'label' => $column['label']],
                $columns
            ),
            'subjects' => $subjects,
            'comments' => $comments,
        ];
    }

    /**
     * The number when there is one (85.0 -> "85", 87.5 -> "87.5"), else the letter.
     */
    public static function grade(mixed $percent, mixed $letter): string
    {
        if ($percent !== null && $percent !== '') {
            $value = round((float) $percent, 1);

            return $value == floor($value) ? (string) (int) $value : number_format($value, 1);
        }

        return trim((string) $letter);
    }
}
