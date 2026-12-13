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
     * @return array{window:?array<string,mixed>, waiting:array{submitted:int, under_review:int, to_enroll:int}, grades:list<array<string,mixed>>}
     */
    public static function build(Connection $conn, string $today): array
    {
        $setup = new SchoolSetup($conn);

        return [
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
