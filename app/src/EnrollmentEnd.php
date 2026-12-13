<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Ends a learner's enrollment for this school year: transferred out, dropped
 * out, or enrolled by mistake. Nothing is deleted from this year: the
 * enrollment and class rows get an end date (and a RosarioSIS drop code), so
 * grades and attendance stay. An enrollment for a later school year (already
 * started, learners moved up) is removed with its classes, so the learner
 * isn't carried into a year they won't attend.
 * After the end date the learner can't sign in and leaves class lists.
 */
final class EnrollmentEnd
{
    /** Reason => [drop code short name (migration 024), label]. */
    public const REASONS = [
        'transferred' => ['SC-TOUT', 'Transferred out'],
        'dropped' => ['SC-DROP', 'Dropped out'],
        'mistake' => ['SC-ERR', 'Enrolled by mistake'],
    ];

    /**
     * @param string $today The app's date (Y-m-d), not the database's: they
     *        can differ by a day around midnight.
     */
    public function __construct(private readonly PDO $db, private readonly int $syear, private readonly string $today)
    {
    }

    /**
     * This year's enrollment that hasn't ended, or null.
     *
     * @return array{id:int, start_date:string, grade_level:string}|null
     */
    public function current(int $studentId): ?array
    {
        $row = $this->one(
            "SELECT se.id, se.start_date::text AS start_date, COALESCE(g.title, '') AS grade_level
            FROM student_enrollment se
            LEFT JOIN school_gradelevels g ON g.id = se.grade_id
            WHERE se.student_id = :student AND se.syear = :syear
            AND (se.end_date IS NULL OR se.end_date >= :today)
            ORDER BY se.start_date DESC NULLS LAST
            LIMIT 1",
            [':student' => $studentId, ':syear' => $this->syear, ':today' => $this->today]
        );

        return $row === null ? null : [
            'id' => (int) $row['id'],
            'start_date' => (string) $row['start_date'],
            'grade_level' => (string) $row['grade_level'],
        ];
    }

    /**
     * Problems with the form; empty when the enrollment can be ended.
     *
     * @param array{start_date:string} $enrollment
     * @return list<string>
     */
    public static function validate(array $enrollment, string $reason, string $date, bool $confirmed, string $today): array
    {
        $errors = [];

        if (!isset(self::REASONS[$reason])) {
            $errors[] = 'Choose why the enrollment ends.';
        }

        // Enrolled by mistake ends on the first day; the date is not asked.
        if ($reason !== 'mistake') {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                $errors[] = 'Enter the last day the learner attended.';
            } elseif ($date > $today) {
                $errors[] = 'The last day can\'t be in the future.';
            } elseif ($date < $enrollment['start_date']) {
                $errors[] = 'The last day can\'t be before the enrollment started (' . Format::date($enrollment['start_date']) . ').';
            }
        }

        if (!$confirmed) {
            $errors[] = 'Tick the box to confirm.';
        }

        return $errors;
    }

    /**
     * End the enrollment. Returns the end date used.
     */
    public function end(int $studentId, string $reason, string $date): string
    {
        $enrollment = $this->current($studentId);

        if ($enrollment === null) {
            throw new RuntimeException('This learner has no current enrollment to end.');
        }

        $end = $reason === 'mistake' ? $enrollment['start_date'] : $date;
        $this->db->beginTransaction();

        try {
            $this->db->prepare(
                'UPDATE student_enrollment SET end_date = :end, updated_at = CURRENT_TIMESTAMP,
                    drop_code = (SELECT id FROM student_enrollment_codes WHERE syear = :syear AND short_name = :code ORDER BY id LIMIT 1)
                WHERE id = :id'
            )->execute([':end' => $end, ':syear' => $this->syear, ':code' => self::REASONS[$reason][0], ':id' => $enrollment['id']]);

            // Classes: end the ones under way, drop the ones not yet begun.
            $this->db->prepare(
                'DELETE FROM schedule WHERE student_id = :student AND syear = :syear AND start_date > :end'
            )->execute([':student' => $studentId, ':syear' => $this->syear, ':end' => $end]);
            $this->db->prepare(
                'UPDATE schedule SET end_date = :end, updated_at = CURRENT_TIMESTAMP
                WHERE student_id = :student AND syear = :syear AND (end_date IS NULL OR end_date > :end2)'
            )->execute([':end' => $end, ':end2' => $end, ':student' => $studentId, ':syear' => $this->syear]);

            // A next school year already started (learners moved up) must not
            // carry them along.
            $this->db->prepare('DELETE FROM schedule WHERE student_id = :student AND syear > :syear')
                ->execute([':student' => $studentId, ':syear' => $this->syear]);
            $this->db->prepare('DELETE FROM student_enrollment WHERE student_id = :student AND syear > :syear')
                ->execute([':student' => $studentId, ':syear' => $this->syear]);

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        return $end;
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
