<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollmentPeriod.fnc.php';

/**
 * Enrollment dates per school year (enrollment_periods): when the public
 * form opens and closes, and when classes begin. The public site and
 * enroll_api.php read the same rows.
 */
final class EnrollmentPeriods
{
    public function __construct(private readonly Connection $conn)
    {
    }

    /**
     * Newest school year first.
     *
     * @return list<array{id:int, school_year:string, opens:?string, closes:?string, classes_begin:?string}>
     */
    public function all(): array
    {
        return array_map(
            self::shape(...),
            $this->rows('SELECT id, school_year, enrollment_opens, enrollment_closes, classes_begin
                FROM enrollment_periods ORDER BY school_year DESC, id DESC', [])
        );
    }

    /**
     * @return array{id:int, school_year:string, opens:?string, closes:?string, classes_begin:?string}|null
     */
    public function find(int $id): ?array
    {
        $rows = $this->rows('SELECT id, school_year, enrollment_opens, enrollment_closes, classes_begin
            FROM enrollment_periods WHERE id = $1', [$id]);

        return $rows === [] ? null : self::shape($rows[0]);
    }

    /**
     * The window the public site shows today (see SmartCampusEnrollmentWindow).
     *
     * @return array{id:int, school_year:string, opens:string, closes:string, classes_begin:?string, state:string}|null
     */
    public function current(string $today): ?array
    {
        return SmartCampusEnrollmentWindow($this->conn, $today);
    }

    /**
     * The school year after the newest one, for a new period.
     */
    public function nextSchoolYear(int $fallbackStart): string
    {
        $latest = $this->rows("SELECT school_year FROM enrollment_periods
            WHERE school_year ~ '^\\d{4}-\\d{4}$' ORDER BY school_year DESC LIMIT 1", [])[0]['school_year'] ?? null;
        $start = $latest === null ? $fallbackStart : (int) substr((string) $latest, 0, 4) + 1;

        return $start . '-' . ($start + 1);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{school_year:string, opens:string, closes:string, classes_begin:string}
     */
    public static function form(array $post): array
    {
        $field = static fn (string $name): string => trim(is_string($post[$name] ?? null) ? $post[$name] : '');

        return [
            'school_year' => $field('school_year'),
            'opens' => $field('opens'),
            'closes' => $field('closes'),
            'classes_begin' => $field('classes_begin'),
        ];
    }

    /**
     * @param array{school_year:string, opens:string, closes:string, classes_begin:string} $form
     * @param int|null $id The period being changed; null for a new one.
     * @return list<string> Problems, in form order.
     */
    public function validate(array $form, ?int $id): array
    {
        $errors = [];

        if (!preg_match('/^(\d{4})-(\d{4})$/', $form['school_year'], $m) || (int) $m[2] !== (int) $m[1] + 1) {
            $errors[] = 'Write the school year as two years in a row, like 2027-2028.';
        } elseif ($this->rows('SELECT 1 FROM enrollment_periods WHERE school_year = $1 AND id <> $2', [$form['school_year'], $id ?? 0]) !== []) {
            $errors[] = 'School year ' . $form['school_year'] . ' already has enrollment dates. Edit those instead.';
        }

        $opens = self::date($form['opens']);
        $closes = self::date($form['closes']);
        $begins = $form['classes_begin'] === '' ? '' : self::date($form['classes_begin']);

        if ($opens === null) {
            $errors[] = 'Choose the day enrollment opens.';
        }

        if ($closes === null) {
            $errors[] = 'Choose the day enrollment closes.';
        } elseif ($opens !== null && $closes < $opens) {
            $errors[] = 'Enrollment must close on or after the day it opens.';
        }

        if ($begins === null) {
            $errors[] = 'The first day of classes is not a valid date.';
        } elseif ($begins !== '' && $opens !== null && $begins < $opens) {
            $errors[] = 'Classes can\'t begin before enrollment opens.';
        }

        return $errors;
    }

    /**
     * Saves a validated form; returns the period's id.
     *
     * @param array{school_year:string, opens:string, closes:string, classes_begin:string} $form
     */
    public function save(?int $id, array $form): int
    {
        $params = [$form['school_year'], $form['opens'], $form['closes'], $form['classes_begin'] === '' ? null : $form['classes_begin']];

        if ($id === null) {
            return (int) $this->rows('INSERT INTO enrollment_periods (school_year, enrollment_opens, enrollment_closes, classes_begin, updated_at)
                VALUES ($1, $2, $3, $4, NOW()) RETURNING id', $params)[0]['id'];
        }

        $params[] = $id;
        $updated = $this->rows('UPDATE enrollment_periods
            SET school_year = $1, enrollment_opens = $2, enrollment_closes = $3, classes_begin = $4, updated_at = NOW()
            WHERE id = $5 RETURNING id', $params);

        if ($updated === []) {
            throw new RuntimeException('Those enrollment dates were not found.');
        }

        return $id;
    }

    /** A real Y-m-d date, or null. */
    private static function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * @param array<string,mixed> $row
     * @return array{id:int, school_year:string, opens:?string, closes:?string, classes_begin:?string}
     */
    private static function shape(array $row): array
    {
        $date = static fn ($value): ?string => $value === null ? null : (string) $value;

        return [
            'id' => (int) $row['id'],
            'school_year' => (string) $row['school_year'],
            'opens' => $date($row['enrollment_opens']),
            'closes' => $date($row['enrollment_closes']),
            'classes_begin' => $date($row['classes_begin']),
        ];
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
