<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;

/**
 * Server-side rules for the public enrollment form (enroll_api.php): the
 * same checks the form's script makes, so a request sent without the form
 * is held to them too. Messages use the form's own labels.
 */
final class ApplicationRules
{
    /** Form field => the label parents see. */
    public const LABELS = [
        'first_name' => 'First name',
        'middle_name' => 'Middle name',
        'last_name' => 'Last name',
        'name_suffix' => 'Suffix',
        'lrn' => 'LRN',
        'birth_date' => 'Date of birth',
        'sex' => 'Sex',
        'birthplace' => 'Birthplace',
        'laddress' => 'Home address',
        'etype' => 'The learner is',
        'grade_level' => 'Grade level to enroll',
        'school_year' => 'School year',
        'pname' => 'Parent or guardian name',
        'pcontact' => 'Mobile number',
        'pemail' => 'Email',
        'pschool' => 'Previous school',
        'plastgrade' => 'Last grade completed',
    ];

    /** Longest answer accepted, in characters (the form's maxlength matches). */
    public const MAX_LENGTH = [
        'first_name' => 60,
        'middle_name' => 60,
        'last_name' => 60,
        'name_suffix' => 10,
        'lrn' => 12,
        'birth_date' => 10,
        'birthplace' => 150,
        'laddress' => 200,
        'pname' => 100,
        'pcontact' => 20,
        'pemail' => 254,
        'pschool' => 150,
        'plastgrade' => 100,
    ];

    public const REQUIRED = ['first_name', 'last_name', 'birth_date', 'sex', 'birthplace', 'laddress', 'etype', 'grade_level', 'pname', 'pcontact', 'plastgrade'];

    public const SEXES = ['Male', 'Female'];

    /** Ages (this year minus the birth year) the form accepts. */
    public const MIN_AGE = 4;
    public const MAX_AGE = 30;

    /**
     * The first problem with the answers' shape: not text, missing, or too
     * long. '' when there is none.
     *
     * @param array<string,mixed> $data
     */
    public static function shapeProblem(array $data): string
    {
        foreach (self::LABELS as $field => $label) {
            $value = $data[$field] ?? null;

            if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value)) {
                return $label . ': type the answer as text.';
            }
        }

        foreach (self::REQUIRED as $field) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                return 'Please fill in: ' . self::LABELS[$field] . '.';
            }
        }

        foreach (self::MAX_LENGTH as $field => $max) {
            if (mb_strlen(trim((string) ($data[$field] ?? ''))) > $max) {
                return self::LABELS[$field] . ': use at most ' . $max . ' characters.';
            }
        }

        return '';
    }

    /**
     * '' when $value is a real Y-m-d date in the past that makes the
     * learner MIN_AGE to MAX_AGE years old this year.
     */
    public static function birthDateProblem(string $value, DateTimeImmutable $today): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 'Date of birth: enter a real date, for example 27 3 2012.';
        }

        if ($value > $today->format('Y-m-d')) {
            return 'Date of birth must be in the past.';
        }

        $age = (int) $today->format('Y') - (int) $m[1];

        if ($age < self::MIN_AGE || $age > self::MAX_AGE) {
            return 'Check the year of birth: the learner would be ' . $age . ' years old.';
        }

        return '';
    }

    public static function sexProblem(string $value): string
    {
        return in_array($value, self::SEXES, true) ? '' : 'Sex: choose Male or Female.';
    }
}
