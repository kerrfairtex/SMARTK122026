<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollment.fnc.php';
require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusSms.fnc.php';
require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollmentPeriod.fnc.php';
require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusVisitSlots.fnc.php';

/**
 * Online enrollment applications (enrollment_applications), with the same
 * steps as the staff dashboard (enroll_api.php):
 *   submitted / under review -> approve or reject -> enroll an approved one.
 * Enrolling creates the student, enrollment, contacts and section placement
 * (SmartCampusEnrollApplication). The guardian gets the same SMS as before
 * (only logged when SEMAPHORE_API_KEY is not set).
 */
final class Enrollment
{
    public const STATUSES = [
        'submitted' => 'Submitted',
        'under_review' => 'Under review',
        'approved' => 'Approved',
        'enrolled' => 'Enrolled',
        'rejected' => 'Rejected',
    ];

    /**
     * Tag tone per status, for the "tag tag-<tone>" class: new = info, in
     * progress = warning, approved/enrolled = success, rejected = danger
     * ("tag-alert"). Unknown statuses stay neutral.
     */
    public static function statusTone(string $status): string
    {
        return match ($status) {
            'submitted' => 'tag-info',
            'under_review' => 'tag-warning',
            'approved', 'enrolled' => 'tag-success',
            'rejected' => 'tag-alert',
            default => '',
        };
    }

    /**
     * The only status changes the app makes: from => [to, ...]. Every change
     * (and every button offering one) checks this table. "enrolled" from
     * "enrolled" covers old applications marked enrolled before the learner
     * record was linked (student_id still empty).
     */
    public const TRANSITIONS = [
        'submitted' => ['under_review', 'approved', 'rejected'],
        'under_review' => ['approved', 'rejected'],
        'approved' => ['enrolled'],
        'enrolled' => ['enrolled'],
        'rejected' => [],
    ];

    /**
     * Can an application move from $from to $to? Enrolling also needs the
     * learner not linked yet.
     *
     * @param array<string,mixed> $application
     */
    public static function can(array $application, string $to): bool
    {
        if (!empty($application['purged_at'])) {
            return false;
        }

        if ($to === 'enrolled' && !empty($application['student_id'])) {
            return false;
        }

        return in_array($to, self::TRANSITIONS[(string) ($application['status'] ?? '')] ?? [], true);
    }

    /** Statuses an application can be in to move to $to, as a Postgres array. */
    private static function fromStatuses(string $to): string
    {
        $from = array_keys(array_filter(self::TRANSITIONS, static fn (array $targets): bool => in_array($to, $targets, true)));

        return '{' . implode(',', $from) . '}';
    }

    /** Documents the school asks for, by the key stored in documents / documents_received. */
    public const DOCUMENTS = [
        'birth_certificate' => 'PSA birth certificate',
        'report_card' => 'Report card (SF9)',
        'transfer_credentials' => 'Transfer credentials',
        'other' => 'Other required documents',
    ];

    /** Enrollment types the public form offers, by stored value. */
    public const TYPES = [
        'New' => 'New to this school',
        'Transferee' => 'Transferring from another school',
        'Returning' => 'Returning after a break (balik-aral)',
        'Continuing' => 'Already studying here',
    ];

    private const LIMIT = 100;

    /** Follow-up lists for enrolled learners, by the `follow` parameter. */
    public const FOLLOW_UPS = [
        'documents' => 'Documents pending',
        'lis' => 'Not yet in LIS',
    ];

    /**
     * Documents every enrolled learner must hand in. DepEd lets a learner
     * without them be temporarily enrolled until October 31 (DO 017 s.2025).
     */
    private const REQUIRED = ['birth_certificate', 'report_card'];

    /**
     * Required documents not yet checked at the school, as DOCUMENTS keys.
     *
     * @param array<string,mixed> $application
     * @return list<string>
     */
    public static function missingDocuments(array $application): array
    {
        $required = self::REQUIRED;

        if (($application['enrollment_type'] ?? '') === 'Transferee') {
            $required[] = 'transfer_credentials';
        }

        return array_values(array_diff($required, self::documentKeys((string) ($application['documents_received'] ?? ''))));
    }

    /** October 31 of the school year's first year (Y-m-d), or '' when unknown. */
    public static function documentsDue(string $schoolYear): string
    {
        return preg_match('/^(\d{4})-\d{4}$/', $schoolYear, $m) ? $m[1] . '-10-31' : '';
    }

    /** SQL: an enrolled learner with a required document still missing. */
    private static function documentsPendingSql(): string
    {
        $missing = static fn (string $key): string => "(',' || COALESCE(documents_received, '') || ',') NOT LIKE '%,{$key},%'";

        return "(student_id IS NOT NULL AND purged_at IS NULL AND ("
            . implode(' OR ', array_map($missing, self::REQUIRED))
            . " OR (enrollment_type = 'Transferee' AND " . $missing('transfer_credentials') . ')))';
    }

    /** SQL for a follow-up list. */
    private static function followUpSql(string $followUp): string
    {
        return match ($followUp) {
            'documents' => self::documentsPendingSql(),
            'lis' => '(student_id IS NOT NULL AND purged_at IS NULL AND lis_encoded_at IS NULL)',
            default => 'TRUE',
        };
    }

    /**
     * @param int|null $actorId The signed-in staff member (admin or teacher), recorded on decisions.
     */
    public function __construct(private readonly Connection $conn, private readonly ?int $actorId = null)
    {
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function applications(string $status, string $query, string $followUp = '', string $intake = ''): array
    {
        [$where, $params] = $this->filters($status, $query, $followUp, $intake);

        return $this->rows(
            "SELECT id, ref, COALESCE(NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), ''), learner_name, '') AS name, purged_at IS NOT NULL AS purged,
                COALESCE(grade_level, '') AS grade_level, COALESCE(status, '') AS status, COALESCE(enrollment_type, '') AS enrollment_type,
                COALESCE(documents_received, '') AS documents_received,  student_id, created_at, lis_encoded_at IS NOT NULL AS in_lis, intake
            FROM enrollment_applications WHERE " . $where . '
            ORDER BY ' . (self::isQueue($status) ? 'created_at ASC, id ASC' : 'created_at DESC, id DESC') . ' LIMIT ' . self::LIMIT,
            $params
        );
    }

    /**
     * The same applications as applications(), all of them, for printing:
     * sorted by grade (7 before 10) and then by name.
     *
     * @return list<array<string,mixed>>
     */
    public function printList(string $status, string $query, string $followUp = '', string $intake = ''): array
    {
        [$where, $params] = $this->filters($status, $query, $followUp, $intake);

        return $this->rows(
            "SELECT ref, COALESCE(last_name, '') AS last_name, COALESCE(first_name, '') AS first_name,
                COALESCE(middle_name, '') AS middle_name, COALESCE(learner_name, '') AS learner_name,
                COALESCE(learner_ref_no, '') AS lrn, purged_at IS NOT NULL AS purged,
                COALESCE(grade_level, '') AS grade_level, COALESCE(status, '') AS status,
                COALESCE(enrollment_type, '') AS enrollment_type, created_at
            FROM enrollment_applications WHERE " . $where . "
            ORDER BY NULLIF(regexp_replace(COALESCE(grade_level, ''), '[^0-9]', '', 'g'), '')::int NULLS LAST,
                grade_level, lower(COALESCE(NULLIF(last_name, ''), learner_name, '')), lower(COALESCE(first_name, '')), id",
            $params
        );
    }

    /**
     * WHERE clause and parameters for the list filters.
     *
     * @return array{0:string, 1:list<string>}
     */
    private function filters(string $status, string $query, string $followUp, string $intake): array
    {
        $params = [];
        $where = [isset(self::FOLLOW_UPS[$followUp]) ? self::followUpSql($followUp) : 'TRUE'];

        if (isset(\SMARTCAMPUS_WINDOW_KINDS[$intake])) {
            $params[] = $intake;
            $where[] = 'intake = $' . count($params);
        }

        if (isset(self::STATUSES[$status])) {
            $params[] = $status;
            $where[] = 'status = $' . count($params);
        }

        if ($query !== '') {
            $params[] = '%' . addcslashes($query, '%_\\') . '%';
            $n = count($params);
            $where[] = "(learner_name ILIKE \${$n} OR first_name ILIKE \${$n} OR last_name ILIKE \${$n}"
                . " OR ref ILIKE \${$n} OR learner_ref_no ILIKE \${$n})";
        }

        return [implode(' AND ', $where), $params];
    }

    /** Statuses staff work through, so their list shows the oldest first. */
    public static function isQueue(string $status): bool
    {
        return in_array($status, ['submitted', 'under_review', 'approved'], true);
    }

    /**
     * Applications per status.
     *
     * @return array<string,int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);

        foreach ($this->rows('SELECT status, count(*) AS n FROM enrollment_applications GROUP BY status', []) as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * Enrolled learners still to follow up, per FOLLOW_UPS key.
     *
     * @return array<string,int>
     */
    public function followUpCounts(): array
    {
        $row = $this->rows(
            'SELECT count(*) FILTER (WHERE ' . self::followUpSql('documents') . ') AS documents,
                count(*) FILTER (WHERE ' . self::followUpSql('lis') . ') AS lis
            FROM enrollment_applications',
            []
        )[0];

        return ['documents' => (int) $row['documents'], 'lis' => (int) $row['lis']];
    }

    /** Documents pending past October 31 of the application's school year. */
    public function documentsOverdue(string $today): int
    {
        return (int) $this->rows(
            'SELECT count(*) AS n FROM enrollment_applications WHERE ' . self::documentsPendingSql()
            . " AND school_year ~ '^\\d{4}-\\d{4}$' AND (substring(school_year, 1, 4) || '-10-31')::date < $1::date",
            [$today]
        )[0]['n'];
    }

    /**
     * Record that an enrolled learner was entered in LIS, or undo it.
     */
    public function markEncoded(int $id, bool $encoded): void
    {
        $updated = $this->rows(
            'UPDATE enrollment_applications
            SET lis_encoded_at = CASE WHEN $2 THEN NOW() END, lis_encoded_by = CASE WHEN $2 THEN $3::integer END
            WHERE id = $1 AND student_id IS NOT NULL AND purged_at IS NULL RETURNING id',
            [$id, $encoded ? 't' : 'f', $this->actorId]
        );

        if ($updated === []) {
            throw new RuntimeException('Only an enrolled learner can be marked as encoded in LIS.');
        }
    }

    /** Most learners one bulk action changes. */
    public const BULK_MAX = 200;

    /**
     * Mark several enrolled learners as encoded in LIS at once. Only those
     * still on the "Not yet in LIS" list change; returns how many did.
     *
     * @param list<int> $ids
     */
    public function markEncodedMany(array $ids): int
    {
        return count($this->rows(
            'UPDATE enrollment_applications SET lis_encoded_at = NOW(), lis_encoded_by = $2::integer
            WHERE id = ANY($1::int[]) AND ' . self::followUpSql('lis') . ' RETURNING id',
            [self::idArray($ids), $this->actorId]
        ));
    }

    /**
     * Mark the required documents (PSA birth certificate, report card, and
     * transfer credentials for transferees) received for several enrolled
     * learners at once, keeping any others already ticked. Only those on
     * the "Documents pending" list change; returns how many did.
     *
     * @param list<int> $ids
     */
    public function receiveRequiredMany(array $ids): int
    {
        $changed = 0;

        foreach ($this->rows(
            'SELECT id, documents_received, enrollment_type FROM enrollment_applications
            WHERE id = ANY($1::int[]) AND ' . self::documentsPendingSql(),
            [self::idArray($ids)]
        ) as $row) {
            $keys = array_values(array_unique([...self::documentKeys($row['documents_received']), ...self::missingDocuments($row)]));
            // No updated_at: older live tables don't have it.
            $changed += count($this->rows(
                'UPDATE enrollment_applications SET documents_received = $2 WHERE id = $1 RETURNING id',
                [(int) $row['id'], implode(',', array_values(array_intersect(array_keys(self::DOCUMENTS), $keys)))]
            ));
        }

        return $changed;
    }

    /**
     * A Postgres int[] literal of at most BULK_MAX positive ids.
     *
     * @param list<int> $ids
     */
    private static function idArray(array $ids): string
    {
        $ids = array_slice(array_values(array_unique(array_filter($ids, static fn ($id): bool => is_int($id) && $id > 0))), 0, self::BULK_MAX);

        return '{' . implode(',', $ids) . '}';
    }

    /**
     * Applications waiting for staff: new, being reviewed, and approved but not enrolled yet.
     *
     * @return array{submitted:int, under_review:int, to_enroll:int}
     */
    public function waiting(): array
    {
        $row = $this->rows(
            "SELECT count(*) FILTER (WHERE status = 'submitted') AS submitted,
                count(*) FILTER (WHERE status = 'under_review') AS under_review,
                count(*) FILTER (WHERE status IN ('approved', 'enrolled') AND student_id IS NULL) AS to_enroll
            FROM enrollment_applications",
            []
        )[0];

        return ['submitted' => (int) $row['submitted'], 'under_review' => (int) $row['under_review'], 'to_enroll' => (int) $row['to_enroll']];
    }

    /** Days a queue may wait before it shows as overdue on staff Home. */
    public const DUE_DAYS = ['submitted' => 3, 'under_review' => 7, 'to_enroll' => 7];

    /**
     * Whole days the oldest application in each queue has waited, as of
     * $today (Y-m-d); null for an empty queue. Waiting counts from when it
     * was made, or from the decision for approved ones.
     *
     * @return array{submitted:?int, under_review:?int, to_enroll:?int}
     */
    public function oldestWaiting(string $today): array
    {
        $row = $this->rows(
            "SELECT $1::date - (min(created_at) FILTER (WHERE status = 'submitted'))::date AS submitted,
                $1::date - (min(created_at) FILTER (WHERE status = 'under_review'))::date AS under_review,
                $1::date - (min(COALESCE(decided_at, created_at)) FILTER (WHERE status IN ('approved', 'enrolled') AND student_id IS NULL))::date AS to_enroll
            FROM enrollment_applications",
            [$today]
        )[0];
        $days = static fn ($value): ?int => $value === null ? null : max(0, (int) $value);

        return ['submitted' => $days($row['submitted']), 'under_review' => $days($row['under_review']), 'to_enroll' => $days($row['to_enroll'])];
    }

    /**
     * Applications received per week or month, oldest first, the last
     * $count periods including the current one (zero-filled).
     *
     * @param 'week'|'month' $unit
     * @return list<array{start:string, n:int}>
     */
    public function trend(string $unit, int $count): array
    {
        if (!in_array($unit, ['week', 'month'], true) || $count < 1) {
            throw new RuntimeException('Invalid trend range.');
        }

        $rows = $this->rows(
            "SELECT to_char(b.start, 'YYYY-MM-DD') AS start, count(e.id) AS n
            FROM generate_series(
                date_trunc($1, now()::timestamp) - ($2::int - 1) * ('1 ' || $1)::interval,
                date_trunc($1, now()::timestamp),
                ('1 ' || $1)::interval
            ) AS b(start)
            LEFT JOIN enrollment_applications e
                ON e.created_at >= b.start AND e.created_at < b.start + ('1 ' || $1)::interval
            GROUP BY b.start
            ORDER BY b.start",
            [$unit, $count]
        );

        return array_map(static fn (array $row): array => ['start' => (string) $row['start'], 'n' => (int) $row['n']], $rows);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        // With the names of the staff who entered (walk-in), decided and enrolled,
        // and the visit time the family picked (migration 030).
        return $this->rows(
            "SELECT a.*, TRIM(d.first_name || ' ' || d.last_name) AS decided_by_name,
                TRIM(e.first_name || ' ' || e.last_name) AS enrolled_by_name,
                TRIM(c.first_name || ' ' || c.last_name) AS created_by_name,
                TRIM(l.first_name || ' ' || l.last_name) AS lis_encoded_by_name,
                v.visit_date, v.starts_at AS visit_starts_at
            FROM enrollment_applications a
            LEFT JOIN enrollment_visit_slots v ON v.id = a.visit_slot_id
            LEFT JOIN staff d ON d.staff_id = a.decided_by
            LEFT JOIN staff e ON e.staff_id = a.enrolled_by
            LEFT JOIN staff c ON c.staff_id = a.created_by
            LEFT JOIN staff l ON l.staff_id = a.lis_encoded_by
            WHERE a.id = $1",
            [$id]
        )[0] ?? null;
    }

    /** Longest reason staff can give for a rejection (it goes into one SMS). */
    public const REASON_MAX = 80;

    /**
     * Mark a submitted application as being reviewed (no text message).
     */
    public function markUnderReview(int $id): void
    {
        $updated = $this->rows(
            "UPDATE enrollment_applications SET status = 'under_review', updated_at = NOW()
            WHERE id = $1 AND status = ANY($2::text[]) AND purged_at IS NULL RETURNING id",
            [$id, self::fromStatuses('under_review')]
        );

        if ($updated === []) {
            $this->refuse($id, 'under_review');
        }
    }

    /**
     * Approve or reject a submitted / under-review application. A rejection
     * may carry a short reason, saved and sent to the guardian.
     *
     * @return string SMS result (sent, dry_run, skipped, failed).
     */
    public function decide(int $id, bool $approve, string $reason = ''): string
    {
        $status = $approve ? 'approved' : 'rejected';
        $reason = $approve ? '' : self::cleanReason($reason);
        $updated = $this->rows(
            "UPDATE enrollment_applications SET status = $1, decision_note = NULLIF($3, ''),
                decided_by = $4, decided_at = NOW(), updated_at = NOW()
            WHERE id = $2 AND status = ANY($5::text[]) AND purged_at IS NULL RETURNING id",
            [$status, $id, $reason, $this->actorId, self::fromStatuses($status)]
        );

        if ($updated === []) {
            $this->refuse($id, $status);
        }

        return SmartCampusNotifyGuardian($this->conn, $id, $status, $reason === '' ? [] : ['reason' => $reason]);
    }

    /**
     * Sections of the application's grade, smallest first.
     *
     * @param array<string,mixed> $application
     * @return list<array{name:string, adviser:string, learners:int}>
     */
    public function sectionsFor(array $application): array
    {
        try {
            $context = SmartCampusApplicationContext($this->conn, $application);
        } catch (RuntimeException) {
            return [];
        }

        $gradeId = SmartCampusResolveGradeId($this->conn, (string) $application['grade_level'], $context['school_id']);

        if ($gradeId === null) {
            return [];
        }

        $sections = array_values(array_map(
            static fn (array $s): array => ['name' => (string) $s['name'], 'adviser' => $s['adviser'], 'learners' => $s['learners']],
            SmartCampusGradeSections($this->conn, $context, $gradeId)
        ));
        usort($sections, static fn (array $a, array $b): int => [$a['learners'], $a['name']] <=> [$b['learners'], $b['name']]);

        return $sections;
    }

    /**
     * Learners already in the system who may be this applicant.
     *
     * @param array<string,mixed> $application
     * @return list<array{student_id:int, name:string, lrn:string, grade:string, enrolled:bool, reason:string}>
     */
    public function matches(array $application): array
    {
        return SmartCampusMatchingStudents($this->conn, $application);
    }

    /**
     * Known document keys in a stored list ("birth_certificate,report_card").
     *
     * @return list<string>
     */
    public static function documentKeys(?string $stored): array
    {
        $keys = array_map('trim', explode(',', (string) $stored));

        return array_values(array_filter(array_keys(self::DOCUMENTS), static fn (string $key): bool => in_array($key, $keys, true)));
    }

    /**
     * The label for a stored enrollment type; old "Transfer" rows read as Transferee.
     */
    public static function typeLabel(?string $type): string
    {
        $type = $type === 'Transfer' ? 'Transferee' : (string) $type;

        return self::TYPES[$type] ?? $type;
    }

    /**
     * Records which documents staff have received at the school.
     *
     * @param list<string> $keys Unknown keys are ignored.
     */
    public function saveReceived(int $id, array $keys): void
    {
        $known = array_values(array_intersect(array_keys(self::DOCUMENTS), $keys));
        $updated = $this->rows(
            'UPDATE enrollment_applications SET documents_received = $1, updated_at = NOW() WHERE id = $2 RETURNING id',
            [implode(',', $known), $id]
        );

        if ($updated === []) {
            throw new RuntimeException('Application not found.');
        }
    }

    /**
     * Enroll an approved application: as a new learner, or as the existing
     * learner $studentId. $section is a section of the grade, or null for
     * the smallest.
     *
     * @return array{student_id:int, username:?string, password:?string, name:string, section:?string, sms:string}
     */
    public function enroll(int $id, ?string $section = null, ?int $studentId = null): array
    {
        $application = $this->find($id);

        if ($application === null || !self::can($application, 'enrolled')) {
            $this->refuse($id, 'enrolled');
        }

        $student = SmartCampusEnrollApplication($this->conn, $id, $section, $studentId, $this->actorId);
        $student['sms'] = SmartCampusNotifyGuardian($this->conn, $id, 'enrolled', ['section' => $student['section'] ?? '']);

        return $student;
    }

    /** One line of plain text, at most REASON_MAX characters. */
    public static function cleanReason(string $reason): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $reason)), 0, self::REASON_MAX);
    }

    /**
     * Explains why a status change didn't apply.
     */
    private function refuse(int $id, string $to): never
    {
        $current = $this->find($id);

        if ($current === null) {
            throw new RuntimeException('Application not found.');
        }

        if (!empty($current['purged_at'])) {
            throw new RuntimeException('This application\'s personal details were cleared, so it can no longer be changed.');
        }

        $status = (string) $current['status'];
        $now = strtolower(self::STATUSES[$status] ?? $status);

        if ($status === $to || ($to === 'enrolled' && !empty($current['student_id']))) {
            throw new RuntimeException('This application is already ' . $now . '.');
        }

        throw new RuntimeException(match ($to) {
            'enrolled' => in_array('approved', self::TRANSITIONS[$status] ?? [], true)
                ? 'Approve the application before enrolling.'
                : 'Only an approved application can be enrolled. This one is ' . $now . '.',
            'under_review' => 'Only a new application can be marked under review. This one is ' . $now . '.',
            default => 'This application is already ' . $now . ', so it can no longer be ' . strtolower(self::STATUSES[$to] ?? $to) . '.',
        });
    }

    /**
     * What enrolling would do, without doing it: which record, which
     * section and how full it would be, the sign-in, documents still
     * missing, and the exact text the guardian would get.
     *
     * @param array<string,mixed> $application
     * @return array{name:string, grade:string, existing:?array{student_id:int, name:string}, section:?array{name:string, adviser:string, learners:int}, sms:?array{text:string, to:?string}, missing:list<string>}
     */
    public function enrollPreview(array $application, ?string $section, ?int $studentId): array
    {
        if (!self::can($application, 'enrolled')) {
            $this->refuse((int) $application['id'], 'enrolled');
        }

        $sections = $this->sectionsFor($application);
        $chosen = $sections[0] ?? null;

        if ($section !== null) {
            $named = array_values(array_filter($sections, static fn (array $s): bool => $s['name'] === $section));

            if ($named === []) {
                throw new RuntimeException('Section "' . $section . '" is not a section of ' . $application['grade_level'] . '.');
            }

            $chosen = $named[0];
        }

        $existing = null;

        if ($studentId !== null) {
            $free = array_values(array_filter(
                $this->matches($application),
                static fn (array $m): bool => $m['student_id'] === $studentId && !$m['enrolled']
            ));

            if ($free === []) {
                throw new RuntimeException('That learner record can\'t be used: choose one listed on this page.');
            }

            $existing = ['student_id' => $studentId, 'name' => $free[0]['name']];
        }

        $name = trim((string) ($application['learner_name'] ?? ''));

        return [
            'name' => $name !== '' ? $name : trim($application['first_name'] . ' ' . $application['last_name']),
            'grade' => (string) $application['grade_level'],
            'existing' => $existing,
            'section' => $chosen,
            'sms' => SmartCampusSmsPreview($this->conn, (int) $application['id'], 'enrolled', ['section' => $chosen['name'] ?? '']),
            'missing' => array_map(static fn (string $key): string => self::DOCUMENTS[$key], self::missingDocuments($application)),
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
