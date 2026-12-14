<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusVisitSlots.fnc.php';

/**
 * Visit times the office offers for bringing documents (migration 030).
 * Admins add and remove times; families pick one on the status page.
 */
final class VisitSlots
{
    /** Families per time when the admin doesn't say. */
    public const DEFAULT_CAPACITY = 10;

    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * Times from $fromDate on, with who picked each.
     *
     * @return list<array{id:int, visit_date:string, starts_at:string, capacity:int, families:list<array{id:int, name:string, ref:string, grade:string}>}>
     */
    public function upcoming(string $fromDate): array
    {
        $slots = [];

        foreach ($this->rows(
            "SELECT s.id, s.visit_date, s.starts_at, s.capacity, a.id AS app_id, a.ref, COALESCE(a.grade_level, '') AS grade,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', a.first_name, a.last_name)), ''), a.learner_name, '') AS name
            FROM enrollment_visit_slots s
            LEFT JOIN enrollment_applications a ON a.visit_slot_id = s.id
            WHERE s.visit_date >= $1::date
            ORDER BY s.visit_date, s.starts_at, a.last_name, a.first_name
            LIMIT 2000",
            [$fromDate]
        ) as $row) {
            $id = (int) $row['id'];
            $slots[$id] ??= [
                'id' => $id,
                'visit_date' => (string) $row['visit_date'],
                'starts_at' => substr((string) $row['starts_at'], 0, 5),
                'capacity' => (int) $row['capacity'],
                'families' => [],
            ];

            if ($row['app_id'] !== null) {
                $slots[$id]['families'][] = ['id' => (int) $row['app_id'], 'name' => (string) $row['name'], 'ref' => (string) $row['ref'], 'grade' => (string) $row['grade']];
            }
        }

        return array_values($slots);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{date:string, times:string, capacity:string}
     */
    public static function form(array $post): array
    {
        $field = static fn (string $name): string => trim(is_string($post[$name] ?? null) ? $post[$name] : '');

        return ['date' => $field('date'), 'times' => $field('times'), 'capacity' => $field('capacity')];
    }

    /**
     * Times in the form ("8:00, 9:30, 13:00" or "1:00 PM"), as H:i, or null
     * when one can't be read.
     *
     * @return list<string>|null
     */
    public static function parseTimes(string $times): ?array
    {
        $out = [];

        foreach (preg_split('/[,;\s]+(?![AaPp][Mm])/', trim($times)) ?: [] as $part) {
            $part = strtoupper(trim($part));

            if ($part === '') {
                continue;
            }

            if (!preg_match('/^(\d{1,2})(?::(\d{2}))?\s*(AM|PM)?$/', $part, $m)) {
                return null;
            }

            [$hour, $minute, $half] = [(int) $m[1], (int) ($m[2] ?? 0), $m[3] ?? ''];

            if ($half !== '') {
                if ($hour < 1 || $hour > 12) {
                    return null;
                }
                $hour = $hour % 12 + ($half === 'PM' ? 12 : 0);
            }

            if ($hour > 23 || $minute > 59) {
                return null;
            }

            $out[] = sprintf('%02d:%02d', $hour, $minute);
        }

        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /**
     * @param array{date:string, times:string, capacity:string} $form
     * @return list<string> Problems, in form order.
     */
    public static function validate(array $form, string $today): array
    {
        $errors = [];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $form['date']);

        if ($date === false || $date->format('Y-m-d') !== $form['date']) {
            $errors[] = 'Choose the day.';
        } elseif ($form['date'] < $today) {
            $errors[] = 'Choose today or a day ahead.';
        }

        $times = self::parseTimes($form['times']);

        if ($times === null || $times === []) {
            $errors[] = 'Write the times, like 8:00, 9:00, 13:30 (or 1:30 PM).';
        }

        if ($form['capacity'] !== '' && (!ctype_digit($form['capacity']) || (int) $form['capacity'] < 1 || (int) $form['capacity'] > 200)) {
            $errors[] = 'Families per time must be a number from 1 to 200.';
        }

        return $errors;
    }

    /**
     * Adds the times of a validated form; times already offered that day
     * are skipped. Returns how many were added.
     *
     * @param array{date:string, times:string, capacity:string} $form
     */
    public function add(array $form, ?int $staffId): int
    {
        $capacity = $form['capacity'] === '' ? self::DEFAULT_CAPACITY : (int) $form['capacity'];
        $added = 0;

        foreach (self::parseTimes($form['times']) ?? [] as $time) {
            $added += count($this->rows(
                'INSERT INTO enrollment_visit_slots (visit_date, starts_at, capacity, created_by)
                VALUES ($1, $2, $3, $4) ON CONFLICT (visit_date, starts_at) DO NOTHING RETURNING id',
                [$form['date'], $time, $capacity, $staffId]
            ));
        }

        return $added;
    }

    /** Removes a time nobody picked. */
    public function delete(int $id): void
    {
        $deleted = $this->rows(
            'DELETE FROM enrollment_visit_slots s WHERE s.id = $1
                AND NOT EXISTS (SELECT 1 FROM enrollment_applications a WHERE a.visit_slot_id = s.id)
            RETURNING id',
            [$id]
        );

        if ($deleted === []) {
            throw new RuntimeException('Only a time nobody has picked can be removed.');
        }
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $result = pg_query_params($this->conn, $sql, $params);

        if ($result === false) {
            throw new RuntimeException('Database query failed: ' . pg_last_error($this->conn));
        }

        return pg_fetch_all($result) ?: [];
    }
}
