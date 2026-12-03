<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;

/**
 * School Year & Quarters: the marking periods (Full Year > Semesters >
 * Quarters) with their dates, grade posting dates and "takes grades".
 *
 * Changing dates keeps the tree valid: a period stays inside its parent,
 * its own sub-periods stay inside it, and same-level periods don't overlap.
 */
final class SchoolYear
{
    public const KINDS = ['FY' => 'School year', 'SEM' => 'Semester', 'QTR' => 'Quarter'];

    public function __construct(
        private readonly PDO $db,
        private readonly int $syear,
        private readonly int $schoolId
    ) {
    }

    /**
     * @return list<array<string,mixed>> Ordered FY, then each semester followed by its quarters.
     */
    public function periods(): array
    {
        $rows = $this->rows(
            "SELECT marking_period_id AS id, mp, parent_id, title, COALESCE(short_name, '') AS short_name,
                start_date, end_date, post_start_date, post_end_date, COALESCE(does_grades, '') = 'Y' AS does_grades
            FROM school_marking_periods
            WHERE syear = :syear AND school_id = :school AND mp IN ('FY', 'SEM', 'QTR')
            ORDER BY CASE mp WHEN 'FY' THEN 1 WHEN 'SEM' THEN 2 ELSE 3 END, start_date",
            [':syear' => $this->syear, ':school' => $this->schoolId]
        );
        $ordered = [];

        foreach ($rows as $row) {
            if ($row['mp'] === 'FY') {
                $ordered[] = $row;
            }
        }

        foreach ($rows as $semester) {
            if ($semester['mp'] !== 'SEM') {
                continue;
            }

            $ordered[] = $semester;

            foreach ($rows as $quarter) {
                if ($quarter['mp'] === 'QTR' && (int) $quarter['parent_id'] === (int) $semester['id']) {
                    $ordered[] = $quarter;
                }
            }
        }

        // Quarters whose semester is missing still show.
        foreach ($rows as $row) {
            if (!in_array($row, $ordered, true)) {
                $ordered[] = $row;
            }
        }

        return $ordered;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        foreach ($this->periods() as $period) {
            if ((int) $period['id'] === $id) {
                return $period;
            }
        }

        return null;
    }

    /**
     * School days on the school's default calendar.
     *
     * @return array{days:int, first:?string, last:?string}
     */
    public function schoolDays(): array
    {
        $row = $this->rows(
            "SELECT count(*) AS days, min(ac.school_date) AS first, max(ac.school_date) AS last
            FROM attendance_calendar ac
            WHERE ac.syear = :syear AND ac.school_id = :school
            AND ac.calendar_id = (SELECT calendar_id FROM attendance_calendars
                WHERE syear = :syear2 AND school_id = :school2
                ORDER BY (default_calendar = 'Y') DESC NULLS LAST, calendar_id LIMIT 1)",
            [':syear' => $this->syear, ':school' => $this->schoolId, ':syear2' => $this->syear, ':school2' => $this->schoolId]
        )[0];

        return ['days' => (int) $row['days'], 'first' => $row['first'], 'last' => $row['last']];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{title:string, start_date:string, end_date:string, post_start_date:string, post_end_date:string, does_grades:bool}
     */
    public static function form(array $post): array
    {
        $field = static fn (string $key): string => isset($post[$key]) && is_string($post[$key]) ? trim($post[$key]) : '';

        return [
            'title' => $field('title'),
            'start_date' => $field('start_date'),
            'end_date' => $field('end_date'),
            'post_start_date' => $field('post_start_date'),
            'post_end_date' => $field('post_end_date'),
            'does_grades' => $field('does_grades') === '1',
        ];
    }

    /**
     * @param array<string,mixed> $period The period being changed.
     * @param array<string,mixed> $form
     * @return list<string>
     */
    public function validate(array $period, array $form): array
    {
        $errors = [];

        if ($form['title'] === '' || mb_strlen($form['title']) > 50) {
            $errors[] = 'The name is required (at most 50 characters).';
        }

        foreach (['start_date' => 'Start date', 'end_date' => 'End date'] as $key => $label) {
            if (!self::isDate($form[$key])) {
                $errors[] = $label . ' is not a valid date.';
            }
        }

        $postStart = $form['post_start_date'];
        $postEnd = $form['post_end_date'];

        if (($postStart === '') !== ($postEnd === '')) {
            $errors[] = 'Give both grade posting dates, or neither.';
        } elseif ($postStart !== '' && (!self::isDate($postStart) || !self::isDate($postEnd))) {
            $errors[] = 'The grade posting dates are not valid dates.';
        } elseif ($postStart !== '' && $postStart > $postEnd) {
            $errors[] = 'Grade posting must start on or before it ends.';
        }

        if ($errors !== []) {
            return $errors;
        }

        $start = $form['start_date'];
        $end = $form['end_date'];

        if ($start > $end) {
            return ['The start date must be on or before the end date.'];
        }

        foreach ($this->periods() as $other) {
            if ((int) $other['id'] === (int) $period['id']) {
                continue;
            }

            if ((int) $other['id'] === (int) $period['parent_id'] && ($start < $other['start_date'] || $end > $other['end_date'])) {
                $errors[] = 'It must stay within ' . $other['title'] . ' (' . Format::date($other['start_date']) . ' to ' . Format::date($other['end_date']) . ').';
            }

            if ((int) $other['parent_id'] === (int) $period['id'] && ($other['start_date'] < $start || $other['end_date'] > $end)) {
                $errors[] = $other['title'] . ' (' . Format::date($other['start_date']) . ' to ' . Format::date($other['end_date']) . ') must stay inside it.';
            }

            if ($other['mp'] === $period['mp'] && $start <= $other['end_date'] && $end >= $other['start_date']) {
                $errors[] = 'It overlaps ' . $other['title'] . ' (' . Format::date($other['start_date']) . ' to ' . Format::date($other['end_date']) . ').';
            }
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $form A form that passed validate().
     */
    public function update(int $id, array $form): void
    {
        $this->db->prepare(
            "UPDATE school_marking_periods SET title = :title, start_date = :start, end_date = :end,
                post_start_date = :post_start, post_end_date = :post_end,
                does_grades = :grades, updated_at = CURRENT_TIMESTAMP
            WHERE marking_period_id = :id AND syear = :syear AND school_id = :school"
        )->execute([
            ':title' => $form['title'],
            ':start' => $form['start_date'],
            ':end' => $form['end_date'],
            ':post_start' => $form['post_start_date'] === '' ? null : $form['post_start_date'],
            ':post_end' => $form['post_end_date'] === '' ? null : $form['post_end_date'],
            ':grades' => $form['does_grades'] ? 'Y' : null,
            ':id' => $id,
            ':syear' => $this->syear,
            ':school' => $this->schoolId,
        ]);
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * @param array<string,mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }
}
