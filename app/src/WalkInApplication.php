<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

/**
 * An application staff enter for a family who came to the office (paper
 * forms, no internet). Same fields and rules as the online form, but it may
 * be entered while online enrollment is closed (late enrollees), and the
 * documents the family brought are recorded as received.
 */
final class WalkInApplication
{
    public const GRADES = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
    public const SEXES = ['Male', 'Female'];
    private const TEXT_MAX = 200;

    public function __construct(private readonly Connection $conn, private readonly int $staffId)
    {
    }

    /**
     * The form's fields, trimmed, from a POST (or empty for a new form).
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    public static function form(array $post): array
    {
        $text = static fn (string $name): string => is_string($post[$name] ?? null) ? trim($post[$name]) : '';
        $documents = is_array($post['documents'] ?? null) ? array_map('strval', $post['documents']) : [];

        return [
            'first_name' => $text('first_name'),
            'middle_name' => $text('middle_name'),
            'last_name' => $text('last_name'),
            'name_suffix' => $text('name_suffix'),
            'lrn' => (string) preg_replace('/[\s-]/', '', $text('lrn')),
            'birth_date' => $text('birth_date'),
            'sex' => $text('sex'),
            'birthplace' => $text('birthplace'),
            'address' => $text('address'),
            'grade_level' => $text('grade_level'),
            'enrollment_type' => $text('enrollment_type'),
            'prev_school' => $text('prev_school'),
            'last_grade' => $text('last_grade'),
            'parent_name' => $text('parent_name'),
            'parent_relationship' => $text('parent_relationship'),
            'parent_contact' => $text('parent_contact'),
            'parent_email' => $text('parent_email'),
            'documents' => array_values(array_intersect(array_keys(Enrollment::DOCUMENTS), $documents)),
            'consent' => !empty($post['consent']) ? 'yes' : '',
        ] + BeefFields::form($post);
    }

    /**
     * Problems with the form, keyed by field; empty when it can be saved.
     *
     * @param array<string,mixed> $form
     * @return array<string,string>
     */
    public static function validate(array $form, string $today): array
    {
        $errors = [];
        $required = [
            'first_name' => 'Enter the first name.',
            'last_name' => 'Enter the last name.',
            'birthplace' => 'Enter the birthplace.',
            'address' => 'Enter the address.',
            'last_grade' => 'Enter the last grade completed.',
            'parent_name' => 'Enter the parent or guardian\'s name.',
        ];

        foreach ($required as $field => $message) {
            if ($form[$field] === '') {
                $errors[$field] = $message;
            }
        }

        foreach ($form as $field => $value) {
            if (is_string($value) && mb_strlen($value) > self::TEXT_MAX && !in_array($field, BeefFields::COLUMNS, true)) {
                $errors[$field] = 'Use at most ' . self::TEXT_MAX . ' characters.';
            }
        }

        $errors += BeefFields::validate($form, $form['grade_level']);

        if (($form['consent'] ?? '') !== 'yes') {
            $errors['consent'] = 'Read the privacy notice to the parent or guardian and tick the box when they agree.';
        }

        if ($form['lrn'] !== '' && !preg_match('/^\d{12}$/', $form['lrn'])) {
            $errors['lrn'] = 'The LRN is 12 digits. Leave it empty if the learner has none yet.';
        }

        $birth = \DateTimeImmutable::createFromFormat('!Y-m-d', $form['birth_date']);
        if ($birth === false || $birth->format('Y-m-d') !== $form['birth_date']) {
            $errors['birth_date'] = 'Enter the birthdate.';
        } elseif ($form['birth_date'] > $today || $form['birth_date'] < (new \DateTimeImmutable($today))->modify('-25 years')->format('Y-m-d')) {
            $errors['birth_date'] = 'Check the birthdate: the learner must be under 25.';
        }

        if (!in_array($form['sex'], self::SEXES, true)) {
            $errors['sex'] = 'Choose Male or Female.';
        }

        if (!in_array($form['grade_level'], self::GRADES, true)) {
            $errors['grade_level'] = 'Choose the grade the learner is applying for.';
        }

        if (!isset(Enrollment::TYPES[$form['enrollment_type']])) {
            $errors['enrollment_type'] = 'Choose who the learner is.';
        } elseif (in_array($form['enrollment_type'], ['Transferee', 'Returning'], true) && $form['prev_school'] === '') {
            $errors['prev_school'] = 'Enter the previous school: it is needed for a transferee or a returning learner.';
        }

        $digits = (string) preg_replace('/\D/', '', $form['parent_contact']);
        if (!preg_match('/^\+?[\d\s\-()]+$/', $form['parent_contact']) || strlen($digits) < 10 || strlen($digits) > 13) {
            $errors['parent_contact'] = 'Enter a mobile number, e.g. 0917 123 4567.';
        }

        if ($form['parent_email'] !== '' && filter_var($form['parent_email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['parent_email'] = 'Check the email address, or leave it empty.';
        }

        return $errors;
    }

    /**
     * Save a validated walk-in application for $schoolYear ("2026-2027").
     * Returns its id and reference number. Refuses a second active
     * application for the same LRN, like the online form.
     *
     * @param array<string,mixed> $form
     * @param string|null $intake The window open today (early_registration or enrollment), or null outside both.
     * @return array{id:int, ref:string}
     */
    public function save(array $form, string $schoolYear, ?string $intake = null): array
    {
        if ($form['lrn'] !== '' && $this->one(
            "SELECT ref FROM enrollment_applications WHERE learner_ref_no = $1 AND status <> 'rejected' LIMIT 1",
            [$form['lrn']]
        ) !== null) {
            throw new RuntimeException('An application with this LRN already exists. Search for the LRN in the list to open it.');
        }

        $name = implode(' ', array_filter([$form['first_name'], $form['middle_name'], $form['last_name'], $form['name_suffix']], static fn (string $p): bool => $p !== ''));
        $nullable = static fn (string $value): ?string => $value === '' ? null : $value;
        $documents = implode(',', $form['documents']);
        $beef = BeefFields::params(BeefFields::values($form, $form['grade_level'], $form['address']));
        $beefPlaceholders = implode(', ', array_map(static fn (int $n): string => '$' . $n, range(23, 22 + count(BeefFields::COLUMNS))));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $ref = 'BATU-' . date('Y') . '-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            if ($this->one('SELECT 1 FROM enrollment_applications WHERE ref = $1', [$ref]) !== null) {
                continue;
            }

            $row = $this->one(
                "INSERT INTO enrollment_applications (
                    ref, learner_name, first_name, middle_name, last_name, name_suffix,
                    birth_date, sex, birthplace, address, grade_level, school_year, enrollment_type,
                    parent_name, parent_relationship, parent_contact, parent_email,
                    prev_school, last_grade, learner_ref_no, documents, documents_received,
                    status, source, created_by, created_at, consent_at, intake, " . implode(', ', BeefFields::COLUMNS) . "
                ) VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15, $16, $17, $18, $19, $20, $21, $21,
                    'submitted', 'walk_in', $22, NOW(), NOW(), \$" . (23 + count(BeefFields::COLUMNS)) . ", {$beefPlaceholders})
                RETURNING id",
                [
                    $ref, $name, $form['first_name'], $nullable($form['middle_name']), $form['last_name'], $nullable($form['name_suffix']),
                    $form['birth_date'], $form['sex'], $form['birthplace'], $form['address'], $form['grade_level'], $schoolYear, $form['enrollment_type'],
                    $form['parent_name'], $nullable($form['parent_relationship']), $form['parent_contact'], $nullable($form['parent_email']),
                    $form['prev_school'], $form['last_grade'], $nullable($form['lrn']), $documents,
                    $this->staffId,
                    ...$beef,
                    $intake,
                ]
            );

            return ['id' => (int) $row['id'], 'ref' => $ref];
        }

        throw new RuntimeException('Could not make a reference number. Please try again.');
    }

    /**
     * @param list<mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $result = pg_query_params($this->conn, $sql, $params);

        if ($result === false) {
            throw new RuntimeException('Database query failed: ' . pg_last_error($this->conn));
        }

        return pg_fetch_assoc($result) ?: null;
    }
}
