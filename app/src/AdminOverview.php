<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;

/**
 * The admin home page's enrollment overview: whether the online form is
 * open, what is waiting for staff, and learners per grade and section.
 */
final class AdminOverview
{
    /**
     * With $syear, also the continuing learners' answers per section for
     * next school year, while its enrollment dates are upcoming or open (or
     * once anyone has answered).
     *
     * @return array{attention:list<array{text:string, url:string, age:string, overdue:bool}>, window:?array<string,mixed>, waiting:array{submitted:int, under_review:int, to_enroll:int}, grades:list<array<string,mixed>>, confirmations:?array{school_year:string, bySection:array<int,array{continuing:int, leaving:int}>}}
     */
    public static function build(Connection $conn, string $today, ?int $syear = null): array
    {
        $setup = new SchoolSetup($conn);
        $confirmations = null;

        if ($syear !== null) {
            $slips = new ContinuingConfirmation($conn, $syear, $today);
            $bySection = $slips->bySection();

            if ($bySection !== [] || $slips->window() !== null) {
                $confirmations = ['school_year' => $slips->nextSchoolYear(), 'bySection' => $bySection];
            }
        }

        return [
            'attention' => self::attention($conn, $today, true),
            'confirmations' => $confirmations,
            'window' => (new EnrollmentPeriods($conn))->current($today),
            'waiting' => (new Enrollment($conn))->waiting(),
            // Only grades with learners or sections: a K-12 list would bury them.
            'grades' => array_values(array_filter(
                $setup->overview(),
                static fn (array $grade): bool => $grade['enrolled'] > 0 || $grade['sections'] !== []
            )),
        ];
    }

    /**
     * What is waiting for staff, most urgent first: each queue with how
     * long its oldest application has waited, overdue past DUE_DAYS.
     * Admins also see learners without a section.
     *
     * @return list<array{text:string, url:string, age:string, overdue:bool}>
     */
    public static function attention(Connection $conn, string $today, bool $admin): array
    {
        $enrollment = new Enrollment($conn);
        $waiting = $enrollment->waiting();
        $oldest = $enrollment->oldestWaiting($today);
        $followUp = $enrollment->followUpCounts();
        $plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
        $age = static fn (?int $days): string => $days === null ? '' : ($days === 0 ? 'oldest came in today' : 'oldest waiting ' . $plural($days, 'day', 'days'));
        $items = [];

        foreach ([
            'submitted' => [$plural($waiting['submitted'], 'new application', 'new applications') . ' to review', 'submitted'],
            'under_review' => [$plural($waiting['under_review'], 'application', 'applications') . ' under review', 'under_review'],
            'to_enroll' => [$plural($waiting['to_enroll'], 'approved learner', 'approved learners') . ' to enroll', 'approved'],
        ] as $queue => [$text, $status]) {
            if ($waiting[$queue] > 0) {
                $items[] = [
                    'text' => $text,
                    'url' => TeacherPages::url('enrollment', ['status' => $status]),
                    'age' => $age($oldest[$queue]),
                    'overdue' => ($oldest[$queue] ?? 0) > Enrollment::DUE_DAYS[$queue],
                ];
            }
        }

        if ($followUp['documents'] > 0) {
            $late = $enrollment->documentsOverdue($today);
            $items[] = [
                'text' => $plural($followUp['documents'], 'enrolled learner', 'enrolled learners') . ' with documents pending',
                'url' => TeacherPages::url('enrollment', ['follow' => 'documents']),
                'age' => $late > 0 ? $late . ' past the October 31 deadline' : 'due by October 31',
                'overdue' => $late > 0,
            ];
        }

        if ($followUp['lis'] > 0) {
            $items[] = [
                'text' => $plural($followUp['lis'], 'enrolled learner', 'enrolled learners') . ' not yet in LIS',
                'url' => TeacherPages::url('enrollment', ['follow' => 'lis']),
                'age' => '',
                'overdue' => false,
            ];
        }

        if ($admin) {
            $unplaced = array_sum(array_column((new SchoolSetup($conn))->overview(), 'unplaced'));

            if ($unplaced > 0) {
                $items[] = ['text' => $plural($unplaced, 'learner', 'learners') . ' without a section', 'url' => TeacherPages::url('sections'), 'age' => '', 'overdue' => false];
            }
        }

        // Overdue first; otherwise the order above (the enrollment flow).
        usort($items, static fn (array $a, array $b): int => $b['overdue'] <=> $a['overdue']);

        return $items;
    }
}
