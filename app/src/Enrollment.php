<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusEnrollment.fnc.php';
require_once dirname(__DIR__, 2) . '/ProgramFunctions/SmartCampusSms.fnc.php';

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

    /**
     * @param list<string>|null $grades Only applications whose grade_level is one of
     *        these (a teacher's advised grades); null for all (admins).
     * @param int|null $actorId The signed-in staff member, recorded on decisions.
     */
    public function __construct(
        private readonly Connection $conn,
        private readonly ?array $grades = null,
        private readonly ?int $actorId = null
    )
    {
    }

    /**
     * For a teacher: only applications for the grades of the sections they
     * advise this school year.
     */
    public static function forTeacher(Connection $conn, int $staffId): self
    {
        $context = SmartCampusSchoolContext($conn);
        $advised = array_map('intval', array_column(self::fetch($conn,
            "SELECT DISTINCT c.grade_level FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            WHERE cs.title = $1 AND cp.teacher_id = $2 AND cp.syear = $3 AND cp.school_id = $4",
            [SMARTCAMPUS_ADVISORY, $staffId, $context['syear'], $context['school_id']]
        ), 'grade_level'));

        // Applications name grades as typed ("Grade 7"); match them to grade levels.
        $grades = [];

        if ($advised !== []) {
            foreach (array_column(self::fetch($conn, "SELECT DISTINCT grade_level FROM enrollment_applications WHERE grade_level IS NOT NULL", []), 'grade_level') as $text) {
                if (in_array(SmartCampusResolveGradeId($conn, (string) $text, $context['school_id']), $advised, true)) {
                    $grades[] = (string) $text;
                }
            }
        }

        return new self($conn, $grades, $staffId);
    }

    /** Whether this view is limited to some grades (a teacher's). */
    public function isLimited(): bool
    {
        return $this->grades !== null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function applications(string $status, string $query): array
    {
        $params = [];
        $where = [$this->scope($params)];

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

        return $this->rows(
            "SELECT id, ref, COALESCE(NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), ''), learner_name, '') AS name,
                COALESCE(grade_level, '') AS grade_level, COALESCE(status, '') AS status, COALESCE(enrollment_type, '') AS enrollment_type,
                COALESCE(documents_received, '') AS documents_received, student_id, created_at
            FROM enrollment_applications WHERE " . implode(' AND ', $where) . '
            ORDER BY created_at DESC, id DESC LIMIT ' . self::LIMIT,
            $params
        );
    }

    /**
     * Applications per status.
     *
     * @return array<string,int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);

        $params = [];

        foreach ($this->rows('SELECT status, count(*) AS n FROM enrollment_applications WHERE ' . $this->scope($params) . ' GROUP BY status', $params) as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * Applications waiting for staff: new, being reviewed, and approved but not enrolled yet.
     *
     * @return array{submitted:int, under_review:int, to_enroll:int}
     */
    public function waiting(): array
    {
        $params = [];
        $row = $this->rows(
            "SELECT count(*) FILTER (WHERE status = 'submitted') AS submitted,
                count(*) FILTER (WHERE status = 'under_review') AS under_review,
                count(*) FILTER (WHERE status IN ('approved', 'enrolled') AND student_id IS NULL) AS to_enroll
            FROM enrollment_applications WHERE " . $this->scope($params),
            $params
        )[0];

        return ['submitted' => (int) $row['submitted'], 'under_review' => (int) $row['under_review'], 'to_enroll' => (int) $row['to_enroll']];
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

        $params = [$unit, $count];
        $scope = $this->scope($params, 'e.grade_level');
        $rows = $this->rows(
            "SELECT to_char(b.start, 'YYYY-MM-DD') AS start, count(e.id) AS n
            FROM generate_series(
                date_trunc($1, now()::timestamp) - ($2::int - 1) * ('1 ' || $1)::interval,
                date_trunc($1, now()::timestamp),
                ('1 ' || $1)::interval
            ) AS b(start)
            LEFT JOIN enrollment_applications e
                ON e.created_at >= b.start AND e.created_at < b.start + ('1 ' || $1)::interval AND {$scope}
            GROUP BY b.start
            ORDER BY b.start",
            $params
        );

        return array_map(static fn (array $row): array => ['start' => (string) $row['start'], 'n' => (int) $row['n']], $rows);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $params = [$id];

        // With the names of the staff who decided and enrolled.
        return $this->rows(
            "SELECT a.*, TRIM(d.first_name || ' ' || d.last_name) AS decided_by_name,
                TRIM(e.first_name || ' ' || e.last_name) AS enrolled_by_name
            FROM enrollment_applications a
            LEFT JOIN staff d ON d.staff_id = a.decided_by
            LEFT JOIN staff e ON e.staff_id = a.enrolled_by
            WHERE a.id = $1 AND " . $this->scope($params, 'a.grade_level'),
            $params
        )[0] ?? null;
    }

    /** Longest reason staff can give for a rejection (it goes into one SMS). */
    public const REASON_MAX = 80;

    /**
     * Mark a submitted application as being reviewed (no text message).
     */
    public function markUnderReview(int $id): void
    {
        $this->mustSee($id);
        $updated = $this->rows(
            "UPDATE enrollment_applications SET status = 'under_review', updated_at = NOW()
            WHERE id = $1 AND status = 'submitted' RETURNING id",
            [$id]
        );

        if ($updated === []) {
            $this->refuse($id);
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
        $this->mustSee($id);
        $status = $approve ? 'approved' : 'rejected';
        $reason = $approve ? '' : self::cleanReason($reason);
        $updated = $this->rows(
            "UPDATE enrollment_applications SET status = $1, decision_note = NULLIF($3, ''),
                decided_by = $4, decided_at = NOW(), updated_at = NOW()
            WHERE id = $2 AND status IN ('submitted', 'under_review') RETURNING id",
            [$status, $id, $reason, $this->actorId]
        );

        if ($updated === []) {
            $this->refuse($id);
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
        $this->mustSee($id);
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
        $this->mustSee($id);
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
     * "grade_level = ANY(...)" for a limited view (adding the parameter), else TRUE.
     *
     * @param list<mixed> $params
     */
    private function scope(array &$params, string $column = 'grade_level'): string
    {
        if ($this->grades === null) {
            return 'TRUE';
        }

        $params[] = '{' . implode(',', array_map(static fn (string $g): string => '"' . addcslashes($g, '"\\') . '"', $this->grades)) . '}';

        return $column . ' = ANY($' . count($params) . '::text[])';
    }

    /** Refuses an application this view may not see (another grade's). */
    private function mustSee(int $id): void
    {
        if ($this->find($id) === null) {
            throw new RuntimeException('Application not found.');
        }
    }

    /**
     * Explains why a status change didn't apply.
     */
    private function refuse(int $id): never
    {
        $current = $this->find($id);

        throw new RuntimeException($current === null
            ? 'Application not found.'
            : 'This application is already ' . str_replace('_', ' ', (string) $current['status']) . '.');
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        return self::fetch($this->conn, $sql, $params);
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string,mixed>>
     */
    private static function fetch(Connection $conn, string $sql, array $params): array
    {
        $result = pg_query_params($conn, $sql, $params);

        if ($result === false) {
            throw new RuntimeException('Database query failed: ' . pg_last_error($conn));
        }

        return pg_fetch_all($result) ?: [];
    }
}
