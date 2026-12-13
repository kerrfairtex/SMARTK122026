<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;
use PgSql\Connection;

/**
 * DepEd Forms: SF1 School Register, SF2 Daily Attendance and SF9 Report
 * Card, printable (browser Print / Save as PDF) and, for SF1 and SF2, CSV.
 *
 * Admins open every section (and SF1 for a whole grade); teachers open
 * only the sections they advise, as with sf2.php.
 *
 * Returns ['html' => …], ['redirect' => …] or
 * ['download' => ['name' => …, 'type' => …, 'body' => …]].
 */
final class FormPages
{
    public const PAGE = 'forms';

    private readonly DepEdForms $forms;

    public function __construct(
        private readonly PDO $db,
        Connection $conn,
        private readonly ?int $adviserId,
        private readonly DateTimeImmutable $today
    ) {
        $this->forms = new DepEdForms($conn);
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
     */
    public function handle(array $get, array &$session): array
    {
        $sections = $this->forms->sections($this->adviserId);
        $form = TeacherPages::stringParam($get, 'form');
        $sectionId = TeacherPages::intParam($get, 'section');
        $section = $sectionId === null ? null : ($sections[$sectionId] ?? null);
        $format = TeacherPages::stringParam($get, 'format');
        $csv = $format === 'csv' || $format === 'lis';

        if ($sectionId !== null && $section === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That section was not found, or you are not its adviser.'];

            return ['redirect' => TeacherPages::url(self::PAGE)];
        }

        return match (true) {
            $form === 'sf1' => $this->register($get, $sections, $sectionId, $section, $csv, $session, $format === 'lis'),
            $form === 'quick-count' && $this->adviserId === null => $this->quickCount($csv),
            $form === 'sf2' && $section !== null => $this->attendance($get, (int) $sectionId, $section, $csv),
            $form === 'sf9' && $section !== null => $this->reportCard($get, (int) $sectionId, $section, $session),
            default => ['html' => View::render('forms', [
                'sections' => $sections,
                'grades' => $this->adviserId === null ? $this->forms->gradeLevels() : [],
                'isAdviser' => $this->adviserId !== null,
                'month' => $this->today->format('Y-m'),
            ])],
        };
    }

    /**
     * @param array<string,mixed> $get
     * @param array<int,array<string,mixed>> $sections
     * @param array<string,mixed>|null $section
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
     */
    private function register(array $get, array $sections, ?int $sectionId, ?array $section, bool $csv, array &$session, bool $lis = false): array
    {
        $grades = $this->forms->gradeLevels();
        $gradeId = $section !== null ? (int) $section['grade_id'] : TeacherPages::intParam($get, 'grade');

        // A whole grade is for admins; advisers print their own section.
        if ($gradeId === null || !isset($grades[$gradeId]) || ($section === null && $this->adviserId !== null)) {
            $session['flash'] = ['type' => 'error', 'text' => 'Choose a grade level or section for SF1.'];

            return ['redirect' => TeacherPages::url(self::PAGE)];
        }

        $learners = $this->forms->register($gradeId, $sectionId);
        $data = [
            'school' => $this->forms->school(),
            'schoolYear' => self::schoolYear($this->forms->syear()),
            'grade' => $grades[$gradeId],
            'section' => $section,
            'learners' => $learners,
            'counts' => self::sexCounts($learners),
            'csvUrl' => TeacherPages::url(self::PAGE, ['form' => 'sf1', 'grade' => $gradeId, 'section' => $sectionId, 'format' => 'csv']),
            'lisUrl' => TeacherPages::url(self::PAGE, ['form' => 'sf1', 'grade' => $gradeId, 'section' => $sectionId, 'format' => 'lis']),
        ];

        if ($csv) {
            return ['download' => $lis ? $this->lisCsv($data) : $this->registerCsv($data)];
        }

        return ['html' => View::render('form-register', $data)];
    }

    /**
     * Headcounts for LIS Quick Count (admins: the whole school).
     *
     * @return array{html?:string, download?:array{name:string, type:string, body:string}}
     */
    private function quickCount(bool $csv): array
    {
        // Grades with nobody enrolled (such as unused elementary levels) are left out.
        $grades = array_values(array_filter($this->forms->quickCount(), static fn (array $grade): bool => $grade['T'] > 0));
        $data = [
            'school' => $this->forms->school(),
            'schoolYear' => self::schoolYear($this->forms->syear()),
            'grades' => $grades,
            'total' => [
                'M' => array_sum(array_column($grades, 'M')),
                'F' => array_sum(array_column($grades, 'F')),
                'T' => array_sum(array_column($grades, 'T')),
            ],
            'asOf' => $this->today->format('Y-m-d'),
            'csvUrl' => TeacherPages::url(self::PAGE, ['form' => 'quick-count', 'format' => 'csv']),
        ];

        if (!$csv) {
            return ['html' => View::render('form-quick-count', $data)];
        }

        $rows = [
            ['Quick Count', $data['school']['name'], 'School ID ' . $data['school']['id'], 'SY ' . $data['schoolYear'], 'As of ' . $data['asOf']],
            ['Grade level', 'Track', 'Male', 'Female', 'Total'],
        ];

        foreach ($grades as $grade) {
            $rows[] = [$grade['grade'], '', $grade['M'], $grade['F'], $grade['T']];

            foreach ($grade['tracks'] as $track => $counts) {
                $rows[] = [$grade['grade'], BeefFields::TRACKS[$track] ?? 'Track not recorded', $counts['M'], $counts['F'], $counts['T']];
            }
        }

        $rows[] = ['Total', '', $data['total']['M'], $data['total']['F'], $data['total']['T']];

        return ['download' => self::csv('Quick Count ' . $data['schoolYear'] . ' ' . $data['asOf'], $rows)];
    }

    /**
     * The register in the order LIS asks for it, names split, to copy from
     * when encoding. A pre-encoding list: the official SF1 comes from LIS.
     *
     * @param array<string,mixed> $data
     * @return array{name:string, type:string, body:string}
     */
    private function lisCsv(array $data): array
    {
        $sectionName = $data['section']['name'] ?? '';
        $rows = [
            ['LIS pre-encoding list (not the official SF1)', $data['school']['name'], 'School ID ' . $data['school']['id'], 'SY ' . $data['schoolYear'], $data['grade'], $sectionName !== '' ? 'Section ' . $sectionName : ''],
            ['LRN', 'Last Name', 'First Name', 'Middle Name', 'Extension Name', 'Sex', 'Birthdate (mm/dd/yyyy)', 'Mother Tongue', 'IP Community', 'Religion', 'Address', "Father's Name", "Mother's Maiden Name", 'Guardian', 'Relationship', 'Contact Number'],
        ];

        foreach ($data['learners'] as $l) {
            $rows[] = [$l['lrn'] !== '' ? "'" . $l['lrn'] : '', $l['last_name'], $l['first_name'], $l['middle_name'], $l['extension'], $l['sex'], $l['birth_date'],
                $l['mother_tongue'], $l['ip'], $l['religion'], $l['address'], $l['father'], $l['mother'], $l['guardian'], $l['relation'], $l['phone']];
        }

        return self::csv('LIS list ' . $data['grade'] . ' ' . $sectionName . ' ' . $data['schoolYear'], $rows);
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $section
     * @return array{html?:string, download?:array{name:string, type:string, body:string}}
     */
    private function attendance(array $get, int $sectionId, array $section, bool $csv): array
    {
        $months = $this->forms->months();
        $month = TeacherPages::stringParam($get, 'month');
        $month = isset($months[$month]) ? $month : (isset($months[$this->today->format('Y-m')]) ? $this->today->format('Y-m') : (string) array_key_first($months));
        $report = $this->forms->attendance($sectionId, new DateTimeImmutable($month . '-01'));
        $data = $report + [
            'school' => $this->forms->school(),
            'schoolYear' => self::schoolYear($this->forms->syear()),
            'section' => $section,
            'sectionId' => $sectionId,
            'month' => $month,
            'months' => $months,
            'csvUrl' => TeacherPages::url(self::PAGE, ['form' => 'sf2', 'section' => $sectionId, 'month' => $month, 'format' => 'csv']),
        ];

        return $csv ? ['download' => $this->attendanceCsv($data)] : ['html' => View::render('form-attendance', $data)];
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $section
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function reportCard(array $get, int $sectionId, array $section, array &$session): array
    {
        $studentId = TeacherPages::intParam($get, 'student');

        if ($studentId === null) {
            return ['html' => View::render('form-report-cards', [
                'section' => $section,
                'sectionId' => $sectionId,
                'learners' => $this->forms->sectionLearners($sectionId),
            ])];
        }

        $learner = $this->forms->learner($studentId, $sectionId);

        if ($learner === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That learner is not in this section.'];

            return ['redirect' => TeacherPages::url(self::PAGE, ['form' => 'sf9', 'section' => $sectionId])];
        }

        $records = new StudentRecords($this->db, $studentId, $this->forms->syear());

        return ['html' => View::render('form-report-card', [
            'school' => $this->forms->school(),
            'schoolYear' => self::schoolYear($this->forms->syear()),
            'section' => $section,
            'sectionId' => $sectionId,
            'learner' => $learner,
            'grades' => Sf9Grades::build($records->reportCardGrades(), $this->forms->quarterIds()),
            'attendance' => $this->forms->monthlyAttendance($studentId, $this->today),
        ])];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{name:string, type:string, body:string}
     */
    private function registerCsv(array $data): array
    {
        $sectionName = $data['section']['name'] ?? '';
        $rows = [
            ['School Form 1 (SF1) School Register: pre-encoding draft (the official SF1 is generated in LIS)', $data['school']['name'], 'School ID ' . $data['school']['id'], 'SY ' . $data['schoolYear'], $data['grade'], $sectionName !== '' ? 'Section ' . $sectionName : ''],
            ['LRN', 'Name (Last, First, Middle)', 'Sex', 'Birth Date (mm/dd/yyyy)', 'Age as of 1st Friday of June', 'Mother Tongue', 'IP (Ethnic Group)', 'Religion', 'Address', "Father's Name", "Mother's Maiden Name", 'Guardian', 'Relationship', 'Contact Number', 'Remarks'],
        ];

        foreach ($data['learners'] as $l) {
            // Leading apostrophe keeps Excel from turning the 12-digit LRN into 1.2E+11.
            $rows[] = [$l['lrn'] !== '' ? "'" . $l['lrn'] : '', $l['name'], $l['sex'], $l['birth_date'], $l['age'], $l['mother_tongue'], $l['ip'], $l['religion'], $l['address'], $l['father'], $l['mother'], $l['guardian'], $l['relation'], $l['phone'], ''];
        }

        $rows[] = ['Male', $data['counts']['M'], 'Female', $data['counts']['F'], 'Total', count($data['learners'])];

        return self::csv('SF1 ' . $data['grade'] . ' ' . $sectionName . ' ' . $data['schoolYear'], $rows);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{name:string, type:string, body:string}
     */
    private function attendanceCsv(array $data): array
    {
        $section = $data['section'];
        $monthLabel = $data['months'][$data['month']];
        $rows = [
            ['School Form 2 (SF2) Daily Attendance Report of Learners', $data['school']['name'], 'School ID ' . $data['school']['id'], 'SY ' . $data['schoolYear'], $monthLabel, $section['grade'], 'Section ' . $section['name']],
            array_merge(['Learner', 'Sex'], array_map(static fn (string $d): string => date('D j', (int) strtotime($d)), $data['days']), ['Absent', 'Tardy']),
        ];

        foreach ($data['learners'] as $l) {
            $rows[] = array_merge([$l['name'], $l['sex']], array_map(static fn (string $d): string => $l['marks'][$d] ?? '', $data['days']), [$l['absent'], $l['tardy']]);
        }

        $rows[] = array_merge(['Present (total)', ''], array_map(static fn (string $d): int => $data['present'][$d]['T'], $data['days']));

        return self::csv('SF2 ' . $section['grade'] . ' ' . $section['name'] . ' ' . $data['month'], $rows);
    }

    /**
     * @param list<list<mixed>> $rows
     * @return array{name:string, type:string, body:string}
     */
    private static function csv(string $title, array $rows): array
    {
        $out = fopen('php://memory', 'w+');

        // UTF-8 BOM so Excel shows ñ and accents correctly.
        fwrite($out, "\xEF\xBB\xBF");

        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }

        rewind($out);
        $body = (string) stream_get_contents($out);
        fclose($out);

        return [
            'name' => trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $title), '_') . '.csv',
            'type' => 'text/csv; charset=utf-8',
            'body' => $body,
        ];
    }

    /**
     * @param list<array{sex:string}> $learners
     * @return array{M:int, F:int}
     */
    private static function sexCounts(array $learners): array
    {
        $counts = ['M' => 0, 'F' => 0];

        foreach ($learners as $learner) {
            if (isset($counts[$learner['sex']])) {
                $counts[$learner['sex']]++;
            }
        }

        return $counts;
    }

    private static function schoolYear(int $syear): string
    {
        return $syear . '-' . ($syear + 1);
    }
}
