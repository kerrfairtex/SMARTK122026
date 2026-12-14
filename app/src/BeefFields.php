<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * The parts of DepEd's Basic Education Enrollment Form (BEEF, DO 017 s.2025
 * Annex B) beyond the basic learner and contact details: PSA certificate
 * number, religion, mother tongue, IP and 4Ps, permanent address, father,
 * mother and guardian, disability, last school year and School ID, and the
 * Senior High semester and track. Read the same way from the online form and
 * the walk-in form, so advisers can copy them into LIS.
 *
 * All optional except the Senior High semester and track for Grades 11–12.
 */
final class BeefFields
{
    public const SHS_GRADES = ['Grade 11', 'Grade 12'];
    public const SEMESTERS = ['1' => 'First semester', '2' => 'Second semester'];
    /** Strengthened SHS curriculum tracks (LIS tags Academic vs Tech-Pro). */
    public const TRACKS = ['Academic' => 'Academic', 'TechPro' => 'Technical-Professional (Tech-Pro)'];

    /** Column => longest value. */
    private const TEXT = [
        'psa_cert_no' => 30,
        'religion' => 60,
        'mother_tongue' => 60,
        'ip_group' => 100,
        'household_4ps_id' => 30,
        'permanent_address' => 200,
        'father_name' => 100,
        'mother_name' => 100,
        'guardian_name' => 100,
        'disability_detail' => 200,
        'shs_strand' => 100,
    ];
    private const PHONES = ['father_contact', 'mother_contact', 'guardian_contact'];

    /** Field names in messages, as the form labels them. */
    public const LABELS = [
        'psa_cert_no' => 'PSA birth certificate number',
        'religion' => 'Religion',
        'mother_tongue' => 'Mother tongue',
        'ip_group' => 'IP community',
        'household_4ps_id' => '4Ps household ID',
        'permanent_address' => 'Permanent address',
        'father_name' => "Father's name",
        'father_contact' => "Father's mobile number",
        'mother_name' => "Mother's maiden name",
        'mother_contact' => "Mother's mobile number",
        'guardian_name' => "Guardian's name",
        'guardian_contact' => "Guardian's mobile number",
        'disability_detail' => 'Disability',
        'shs_strand' => 'Strand or elective',
    ];
    private const YES_NO = ['is_ip', 'is_4ps', 'has_disability'];

    /** The columns, in the order save() lists them. */
    public const COLUMNS = [
        'psa_cert_no', 'religion', 'mother_tongue', 'is_ip', 'ip_group', 'is_4ps', 'household_4ps_id',
        'permanent_address', 'father_name', 'father_contact', 'mother_name', 'mother_contact',
        'guardian_name', 'guardian_contact', 'prev_sy', 'prev_school_id', 'has_disability',
        'disability_detail', 'shs_semester', 'shs_track', 'shs_strand',
    ];

    /**
     * The fields from a POST, trimmed. Yes/no answers are 'yes', 'no' or ''.
     *
     * @param array<string,mixed> $input
     * @return array<string,string>
     */
    public static function form(array $input): array
    {
        $form = [];

        foreach (self::COLUMNS as $column) {
            $value = $input[$column] ?? '';
            $form[$column] = is_scalar($value) ? trim((string) $value) : '';
        }

        foreach (self::YES_NO as $column) {
            $form[$column] = in_array($form[$column], ['yes', 'no'], true) ? $form[$column] : '';
        }

        // "Same as current address": values() copies the current address.
        $form['same_address'] = !empty($input['same_address']) ? 'yes' : '';

        if ($form['same_address'] === 'yes') {
            $form['permanent_address'] = '';
        }

        $form['prev_school_id'] = (string) preg_replace('/\s/', '', $form['prev_school_id']);

        return $form;
    }

    /**
     * Problems, keyed by field; empty when the fields can be saved.
     *
     * @param array<string,string> $form
     * @return array<string,string>
     */
    public static function validate(array $form, string $gradeLevel): array
    {
        $errors = [];

        foreach (self::TEXT as $column => $max) {
            if (mb_strlen($form[$column]) > $max) {
                $errors[$column] = self::LABELS[$column] . ': use at most ' . $max . ' characters.';
            }
        }

        foreach (self::PHONES as $column) {
            if ($form[$column] !== '' && !self::isPhone($form[$column])) {
                $errors[$column] = self::LABELS[$column] . ': enter a mobile number like 0917 123 4567, or leave it empty.';
            }
        }

        if ($form['prev_sy'] !== '' && !self::isSchoolYear($form['prev_sy'])) {
            $errors['prev_sy'] = 'Last school year completed: write it like 2025-2026, or leave it empty.';
        }

        if ($form['prev_school_id'] !== '' && !preg_match('/^\d{6}$/', $form['prev_school_id'])) {
            $errors['prev_school_id'] = 'Last school ID: a DepEd School ID is 6 digits. Leave it empty if you don\'t know it.';
        }

        if (in_array($gradeLevel, self::SHS_GRADES, true)) {
            if (!isset(self::SEMESTERS[$form['shs_semester']])) {
                $errors['shs_semester'] = 'Choose the Senior High semester.';
            }

            if (!isset(self::TRACKS[$form['shs_track']])) {
                $errors['shs_track'] = 'Choose the Senior High track.';
            }
        }

        return $errors;
    }

    /**
     * Values to store, by column: empty text is NULL, yes/no is a boolean
     * or NULL, "same as current" copies $currentAddress, and Senior High
     * answers are dropped for Junior High grades.
     *
     * @param array<string,string> $form
     * @return array<string,string|bool|null>
     */
    public static function values(array $form, string $gradeLevel, string $currentAddress): array
    {
        $values = [];

        foreach (self::COLUMNS as $column) {
            $values[$column] = $form[$column] === '' ? null : $form[$column];
        }

        if (($form['same_address'] ?? '') === 'yes' && trim($currentAddress) !== '') {
            $values['permanent_address'] = trim($currentAddress);
        }

        foreach (self::YES_NO as $column) {
            $values[$column] = $form[$column] === '' ? null : $form[$column] === 'yes';
        }

        // Details only make sense with a "yes".
        if ($values['is_ip'] !== true) {
            $values['ip_group'] = null;
        }

        if ($values['is_4ps'] !== true) {
            $values['household_4ps_id'] = null;
        }

        if ($values['has_disability'] !== true) {
            $values['disability_detail'] = null;
        }

        if (!in_array($gradeLevel, self::SHS_GRADES, true)) {
            $values['shs_semester'] = $values['shs_track'] = $values['shs_strand'] = null;
        }

        return $values;
    }

    /**
     * For pg_query_params: booleans as 't'/'f', in COLUMNS order.
     *
     * @param array<string,string|bool|null> $values
     * @return list<string|null>
     */
    public static function params(array $values): array
    {
        return array_map(
            static fn ($value): ?string => is_bool($value) ? ($value ? 't' : 'f') : $value,
            array_values(array_replace(array_fill_keys(self::COLUMNS, null), $values))
        );
    }

    /**
     * Sensitive personal information under RA 10173 (religion, ethnic origin,
     * health, government-issued numbers): shown only to administrators and
     * the learner's adviser, each viewing recorded (SensitiveDetails).
     */
    public const SENSITIVE = [
        'psa_cert_no', 'religion', 'is_ip', 'ip_group', 'is_4ps', 'household_4ps_id', 'has_disability', 'disability_detail',
    ];

    /**
     * Label => value for the staff application page; unanswered ones left
     * out. The sensitive answers come only when asked for.
     *
     * @param array<string,mixed> $application
     * @return array<string,string>
     */
    public static function facts(array $application, bool $sensitive = false): array
    {
        $yesNo = static function ($value, string $detail = ''): string {
            if ($value === null || $value === '') {
                return '';
            }

            $yes = $value === true || $value === 't' || $value === 'true' || $value === 1 || $value === '1';

            return $yes ? 'Yes' . ($detail !== '' ? ': ' . $detail : '') : 'No';
        };
        $phone = static fn (string $name, $contact): string => trim($name . ((string) $contact !== '' ? ' · ' . $contact : ''));
        $a = static fn (string $column): string => trim((string) ($application[$column] ?? ''));

        if ($sensitive) {
            return array_filter([
                'PSA birth certificate no.' => $a('psa_cert_no'),
                'Religion' => $a('religion'),
                'Indigenous Peoples (IP) community' => $yesNo($application['is_ip'] ?? null, $a('ip_group')),
                '4Ps beneficiary' => $yesNo($application['is_4ps'] ?? null, $a('household_4ps_id') !== '' ? 'Household ID ' . $a('household_4ps_id') : ''),
                'Disability (SNEd)' => $yesNo($application['has_disability'] ?? null, $a('disability_detail')),
            ], static fn (string $value): bool => $value !== '');
        }

        return array_filter([
            'Mother tongue' => $a('mother_tongue'),
            'Permanent address' => $a('permanent_address'),
            "Father's name" => $phone($a('father_name'), $a('father_contact')),
            "Mother's maiden name" => $phone($a('mother_name'), $a('mother_contact')),
            'Legal guardian' => $phone($a('guardian_name'), $a('guardian_contact')),
            'Semester' => self::SEMESTERS[$a('shs_semester')] ?? '',
            'Track' => self::TRACKS[$a('shs_track')] ?? '',
            'Strand / elective' => $a('shs_strand'),
        ], static fn (string $value): bool => $value !== '');
    }

    public static function isPhone(string $value): bool
    {
        $digits = (string) preg_replace('/\D/', '', $value);

        return (bool) preg_match('/^\+?[\d\s\-()]+$/', $value) && strlen($digits) >= 10 && strlen($digits) <= 13;
    }

    private static function isSchoolYear(string $value): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{4})$/', $value, $m) && (int) $m[2] === (int) $m[1] + 1;
    }
}
