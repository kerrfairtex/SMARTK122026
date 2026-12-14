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
     * @return array{window:?array<string,mixed>, waiting:array{submitted:int, under_review:int, to_enroll:int}, grades:list<array<string,mixed>>, confirmations:?array{school_year:string, bySection:array<int,array{continuing:int, leaving:int}>}}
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
}
