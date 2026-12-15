<?php

declare(strict_types=1);

namespace SmartCampus\App;

use InvalidArgumentException;
use PDO;
use PgSql\Connection;
use RuntimeException;

/**
 * Registrar / admin pages: Enrollment, Sections & Schedules, School Year &
 * Quarters. With a teacher id, only Enrollment (every application, but no
 * enrollment dates). Same return shape as AdminPages::handle().
 */
final class SetupPages
{
    public const PAGES = ['enrollment', 'sections', 'school-year'];

    /** Weeks or months shown in the Enrollment page's new-applications chart. */
    private const TREND_PERIODS = 12;

    public function __construct(
        private readonly PDO $db,
        private readonly Connection $conn,
        private readonly int $syear,
        private readonly ?int $teacherId = null,
        private readonly ?int $staffId = null
    ) {
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
     */
    public function handle(string $page, array $get, array $post, bool $isPost, array &$session): array
    {
        if ($isPost && !Csrf::isValid($session, $post)) {
            $session['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];

            return ['redirect' => TeacherPages::url($page)];
        }

        if ($this->teacherId !== null && $page !== 'enrollment') {
            throw new InvalidArgumentException('Teachers may only open Enrollment.');
        }

        $csrf = Csrf::token($session);

        return match ($page) {
            'enrollment' => $this->enrollment($get, $post, $isPost, $session, $csrf),
            'sections' => $this->sections($get, $post, $isPost, $session, $csrf),
            'school-year' => $this->schoolYear($get, $post, $isPost, $session, $csrf),
            default => throw new InvalidArgumentException('Unknown setup page: ' . $page),
        };
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
     */
    private function enrollment(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        if (TeacherPages::stringParam($get, 'view') === 'dates' && $this->teacherId === null) {
            return $this->enrollmentDates($get, $post, $isPost, $session, $csrf);
        }

        if (TeacherPages::stringParam($get, 'view') === 'new' && $this->teacherId === null) {
            return $this->walkIn($post, $isPost, $session, $csrf);
        }

        if (TeacherPages::stringParam($get, 'view') === 'visits' && $this->teacherId === null) {
            return $this->visitTimes($post, $isPost, $session, $csrf);
        }

        $enrollment = new Enrollment($this->conn, $this->staffId ?? $this->teacherId);
        $id = TeacherPages::intParam($get, 'id');
        $retention = new ApplicationRetention($this->conn);

        if ($id === null && $isPost && $this->teacherId === null && TeacherPages::stringParam($post, 'action') === 'clear-old') {
            return $this->clearOld($retention, $post, $session);
        }

        // Follow-up lists: mark many learners at once (both roles, like the per-learner buttons).
        if ($id === null && $isPost && in_array(TeacherPages::stringParam($post, 'action'), ['bulk-lis', 'bulk-documents'], true)) {
            return $this->bulkFollowUp($enrollment, $post, $session);
        }

        if ($id === null) {
            $status = TeacherPages::stringParam($get, 'status');
            $status = isset(Enrollment::STATUSES[$status]) ? $status : '';
            $followUp = TeacherPages::stringParam($get, 'follow');
            $followUp = isset(Enrollment::FOLLOW_UPS[$followUp]) ? $followUp : '';
            $query = mb_substr(trim(TeacherPages::stringParam($get, 'q')), 0, 100);
            $intake = TeacherPages::stringParam($get, 'intake') === 'early_registration' ? 'early_registration' : '';
            $unit = TeacherPages::stringParam($get, 'trend') === 'month' ? 'month' : 'week';
            $format = TeacherPages::stringParam($get, 'format');

            if (($format === 'print' || $format === 'csv') && $this->teacherId === null) {
                return $this->applicationList($enrollment, $status, $query, $followUp, $intake, $format === 'csv');
            }

            try {
                $trend = TrendChart::build($enrollment->trend($unit, self::TREND_PERIODS), $unit);
            } catch (RuntimeException) {
                // The chart is a summary: if it fails, the list below still works.
                $trend = null;
            }

            return ['html' => View::render('enrollment', [
                'applications' => $enrollment->applications($status, $query, $followUp, $intake),
                'intake' => $intake,
                'counts' => $enrollment->counts(),
                'followUp' => $followUp,
                'followUpCounts' => $enrollment->followUpCounts(),
                'status' => $status,
                'query' => $query,
                'trend' => $trend,
                'unit' => $unit,
                'periods' => self::TREND_PERIODS,
                'window' => (new EnrollmentPeriods($this->conn))->current($this->today()),
                'admin' => $this->teacherId === null,
                'retention' => $this->teacherId === null ? ['due' => $retention->due($this->today()), 'cutoff' => ApplicationRetention::cutoff($this->today())] : null,
                'csrf' => $csrf,
            ])];
        }

        $sensitive = new SensitiveDetails($this->conn, $this->syear, $this->today());

        if ($isPost && TeacherPages::stringParam($post, 'action') === 'sensitive') {
            return $this->showSensitive($enrollment, $sensitive, $id, $session, $csrf);
        }

        if ($isPost && TeacherPages::stringParam($post, 'action') === 'enroll-preview') {
            return $this->previewEnroll($enrollment, $sensitive, $id, $post, $session, $csrf);
        }

        if ($isPost) {
            $action = TeacherPages::stringParam($post, 'action');
            $current = $enrollment->find($id);

            if ($current !== null && !empty($current['purged_at'])) {
                $session['flash'] = ['type' => 'error', 'text' => 'This application\'s personal details were cleared, so it can no longer be changed. Ask the family to apply again.'];

                return ['redirect' => TeacherPages::url('enrollment', ['id' => $id])];
            }

            try {
                if ($action === 'review') {
                    $enrollment->markUnderReview($id);
                    $session['flash'] = ['type' => 'ok', 'text' => 'Marked as under review. The family sees this when they check their status.'];
                } elseif ($action === 'approve' || $action === 'reject') {
                    $sms = $enrollment->decide($id, $action === 'approve', TeacherPages::stringParam($post, 'reason'));
                    $session['flash'] = ['type' => 'ok', 'text' => ($action === 'approve' ? 'Application approved.' : 'Application rejected.') . self::smsNote($sms)];
                } elseif ($action === 'lis' || $action === 'lis-undo') {
                    $enrollment->markEncoded($id, $action === 'lis');
                    $session['flash'] = ['type' => 'ok', 'text' => $action === 'lis' ? 'Marked as encoded in LIS.' : 'No longer marked as encoded in LIS.'];
                } elseif ($action === 'documents') {
                    $keys = is_array($post['documents'] ?? null) ? array_filter($post['documents'], 'is_string') : [];
                    $enrollment->saveReceived($id, array_values($keys));
                    $session['flash'] = ['type' => 'ok', 'text' => 'Documents saved.'];
                } elseif ($action === 'enroll') {
                    $section = TeacherPages::stringParam($post, 'section');
                    $existing = TeacherPages::stringParam($post, 'learner');
                    $student = $enrollment->enroll(
                        $id,
                        $section === '' ? null : $section,
                        ctype_digit($existing) ? (int) $existing : null
                    );
                    $placed = $student['section'] ? ' in section ' . $student['section'] : ' (no section yet: set up sections, then place learners)';
                    $session['flash'] = ['type' => 'ok', 'text' => $student['password'] === null
                        ? sprintf('%s is enrolled%s, using their existing record and sign-in.%s%s', $student['name'], $placed, $this->signInFrom($student), self::smsNote($student['sms']))
                        : sprintf(
                            '%s is enrolled%s. Sign-in: username "%s", temporary password "%s". Write it down now: it is shown only once.%s%s',
                            $student['name'],
                            $placed,
                            $student['username'],
                            $student['password'],
                            $this->signInFrom($student),
                            self::smsNote($student['sms'])
                        )];
                }
            } catch (RuntimeException $exception) {
                $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
            }

            return ['redirect' => TeacherPages::url('enrollment', ['id' => $id])];
        }

        $application = $enrollment->find($id);

        if ($application === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That application was not found.'];

            return ['redirect' => TeacherPages::url('enrollment')];
        }

        return ['html' => $this->applicationPage($enrollment, $sensitive, $application, $csrf, null)];
    }

    /**
     * Admins: every application on the chosen tab and search, to print or download.
     *
     * @return array{html?:string, download?:array{name:string, type:string, body:string}}
     */
    private function applicationList(Enrollment $enrollment, string $status, string $query, string $followUp, string $intake, bool $csv): array
    {
        $filter = $followUp !== '' ? Enrollment::FOLLOW_UPS[$followUp]
            : ($status !== '' ? 'Status: ' . Enrollment::STATUSES[$status] : 'All applications');
        $filter .= ($intake !== '' ? ', early registration only' : '') . ($query !== '' ? ', matching "' . $query . '"' : '');
        $headers = ['Name (Last, First, Middle)', 'LRN', 'Grade', 'Type', 'Status', 'Applied', 'Reference'];
        $rows = [];

        foreach ($enrollment->printList($status, $query, $followUp, $intake) as $row) {
            $rows[] = [
                self::listName($row),
                (string) $row['lrn'],
                (string) $row['grade_level'],
                Enrollment::typeLabel((string) $row['enrollment_type']),
                Enrollment::STATUSES[$row['status']] ?? (string) $row['status'],
                Format::date((string) $row['created_at']),
                (string) $row['ref'],
            ];
        }

        $title = 'Enrollment list';
        $today = $this->today();

        if ($csv) {
            return ['download' => CsvFile::build($title . ' ' . $filter . ' ' . $today, array_merge([$headers], $rows))];
        }

        $keep = ['status' => $status, 'follow' => $followUp, 'q' => $query, 'intake' => $intake];

        return ['html' => View::render('print-list', [
            'title' => $title,
            'filter' => $filter,
            'school' => (new DepEdForms($this->conn))->school()['name'],
            'printed' => Format::date($today),
            'headers' => $headers,
            'rows' => $rows,
            'csvUrl' => TeacherPages::url('enrollment', $keep + ['format' => 'csv']),
            'backUrl' => TeacherPages::url('enrollment', $keep),
            'backLabel' => 'Enrollment',
        ])];
    }

    /**
     * "Last, First Middle", or the single name an older application has.
     *
     * @param array<string,mixed> $row
     */
    private static function listName(array $row): string
    {
        if ($row['purged'] === 't') {
            return 'Details cleared';
        }

        if ($row['last_name'] === '' && $row['first_name'] === '') {
            return $row['learner_name'] !== '' ? (string) $row['learner_name'] : 'No name';
        }

        return trim($row['last_name'] . ', ' . $row['first_name'] . ' ' . $row['middle_name'], ', ');
    }

    /**
     * @param array<string,mixed> $application
     * @param array<string,string>|null $shown the sensitive answers, when opened
     */
    private function applicationPage(Enrollment $enrollment, SensitiveDetails $sensitive, array $application, string $csrf, ?array $shown, ?array $preview = null): string
    {
        $purged = !empty($application['purged_at']);
        $canEnroll = Enrollment::can($application, 'enrolled');

        return View::render('enrollment-application', [
            'application' => $application,
            'preview' => $preview,
            'sections' => $canEnroll ? $enrollment->sectionsFor($application) : [],
            'matches' => empty($application['student_id']) && !$purged ? $enrollment->matches($application) : [],
            'csrf' => $csrf,
            'admin' => $this->teacherId === null,
            'preferred' => $this->teacherId === null ? [] : $this->advisedSectionNames(),
            'today' => $this->today(),
            'sensitive' => [
                'has' => BeefFields::facts($application, true) !== [],
                'allowed' => $sensitive->allowed($application, $this->teacherId),
                'shown' => $shown,
                'views' => $this->teacherId === null ? $sensitive->views((int) $application['id']) : [],
            ],
        ]);
    }

    /**
     * Marks the ticked learners (or every one listed) on a follow-up list.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{redirect:string}
     */
    private function bulkFollowUp(Enrollment $enrollment, array $post, array &$session): array
    {
        $lis = TeacherPages::stringParam($post, 'action') === 'bulk-lis';
        $back = TeacherPages::url('enrollment', ['follow' => $lis ? 'lis' : 'documents']);
        $field = TeacherPages::stringParam($post, 'scope') === 'all' ? 'listed' : 'ids';
        $ids = [];

        foreach (is_array($post[$field] ?? null) ? $post[$field] : [] as $value) {
            if (is_string($value) && preg_match('/^[1-9][0-9]{0,8}$/', $value)) {
                $ids[] = (int) $value;
            }
        }

        if ($ids === []) {
            $session['flash'] = ['type' => 'error', 'text' => 'Tick the learners to mark first.'];

            return ['redirect' => $back];
        }

        $changed = $lis ? $enrollment->markEncodedMany($ids) : $enrollment->receiveRequiredMany($ids);
        $learners = $changed . ' learner' . ($changed === 1 ? '' : 's');
        $session['flash'] = ['type' => 'ok', 'text' => $lis
            ? $learners . ' marked as encoded in LIS. To undo one, open the learner\'s application.'
            : 'Required documents marked received for ' . $learners . '. To change one, open the learner\'s application.'];

        return ['redirect' => $back];
    }

    /**
     * Shows what enrolling would do (record, section, sign-in, text to the
     * guardian) with a button to confirm. Nothing is saved.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function previewEnroll(Enrollment $enrollment, SensitiveDetails $sensitive, int $id, array $post, array &$session, string $csrf): array
    {
        $application = $enrollment->find($id);

        if ($application === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That application was not found.'];

            return ['redirect' => TeacherPages::url('enrollment')];
        }

        $section = TeacherPages::stringParam($post, 'section');
        $existing = TeacherPages::stringParam($post, 'learner');

        try {
            $preview = $enrollment->enrollPreview($application, $section === '' ? null : $section, ctype_digit($existing) ? (int) $existing : null);
        } catch (RuntimeException $exception) {
            $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];

            return ['redirect' => TeacherPages::url('enrollment', ['id' => $id])];
        }

        return ['html' => $this->applicationPage($enrollment, $sensitive, $application, $csrf, null, $preview)];
    }

    /**
     * Opens an application's sensitive answers for those who need them, and
     * records who did. Shown on this response only, never in a link.
     *
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function showSensitive(Enrollment $enrollment, SensitiveDetails $sensitive, int $id, array &$session, string $csrf): array
    {
        $application = $enrollment->find($id);

        if ($application === null || !$sensitive->allowed($application, $this->teacherId)) {
            $session['flash'] = ['type' => 'error', 'text' => 'Only administrators and the learner\'s adviser can see these details.'];

            return ['redirect' => TeacherPages::url('enrollment', $application === null ? [] : ['id' => $id])];
        }

        $sensitive->record($id, (int) ($this->staffId ?? $this->teacherId));

        return ['html' => $this->applicationPage($enrollment, $sensitive, $application, $csrf, BeefFields::facts($application, true))];
    }

    /**
     * Clears the personal details of applications a year old that did not
     * lead to enrollment. The admin confirms the number first.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{redirect:string}
     */
    private function clearOld(ApplicationRetention $retention, array $post, array &$session): array
    {
        $due = $retention->due($this->today());

        if ($due === 0) {
            $session['flash'] = ['type' => 'ok', 'text' => 'No applications are due to be cleared.'];
        } elseif (TeacherPages::stringParam($post, 'confirm') !== (string) $due) {
            $session['flash'] = ['type' => 'error', 'text' => 'Type the number of applications (' . $due . ') to confirm. Nothing was cleared.'];
        } else {
            try {
                $cleared = $retention->clear($this->today());
                $session['flash'] = ['type' => 'ok', 'text' => 'Cleared the personal details of ' . $cleared . ' old ' . ($cleared === 1 ? 'application' : 'applications') . '.'];
            } catch (RuntimeException $exception) {
                $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
            }
        }

        return ['redirect' => TeacherPages::url('enrollment')];
    }

    /**
     * Enrollment dates per school year: list, add, edit.
     *
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function enrollmentDates(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $periods = new EnrollmentPeriods($this->conn);
        $here = TeacherPages::url('enrollment', ['view' => 'dates']);
        $editing = TeacherPages::stringParam($get, 'period');
        $id = $editing === 'new' ? null : TeacherPages::intParam($get, 'period');
        $period = $id === null ? null : $periods->find($id);

        if ($id !== null && $period === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'Those enrollment dates were not found.'];

            return ['redirect' => $here];
        }

        $errors = [];
        $form = null;

        if ($editing === 'new') {
            $form = ['school_year' => $periods->nextSchoolYear($this->syear), 'opens' => '', 'closes' => '', 'classes_begin' => '', 'early_opens' => '', 'early_closes' => ''];
        } elseif ($period !== null) {
            $form = [
                'school_year' => $period['school_year'],
                'opens' => (string) $period['opens'],
                'closes' => (string) $period['closes'],
                'classes_begin' => (string) $period['classes_begin'],
                'early_opens' => (string) $period['early_opens'],
                'early_closes' => (string) $period['early_closes'],
            ];
        }

        if ($isPost && $form !== null) {
            $form = EnrollmentPeriods::form($post);
            $errors = $periods->validate($form, $id);

            if ($errors === []) {
                $periods->save($id, $form);
                $session['flash'] = ['type' => 'ok', 'text' => 'Enrollment dates for ' . $form['school_year'] . ' saved.'];

                return ['redirect' => $here];
            }
        }

        return ['html' => View::render('enrollment-dates', [
            'periods' => $periods->all(),
            'window' => $periods->current($this->today()),
            'editing' => $editing === 'new' ? 'new' : $id,
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
        ])];
    }

    /**
     * Names of the sections this teacher advises (to pre-select when enrolling).
     *
     * @return list<string>
     */
    private function advisedSectionNames(): array
    {
        return array_values(array_map(
            static fn (string $label): string => (string) preg_replace('/^.* — /u', '', $label),
            (new SchoolSetup($this->conn))->advisedSections((int) $this->teacherId)
        ));
    }

    /**
     * Admins set the times families can come in with documents, and see who
     * picked each one.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function visitTimes(array $post, bool $isPost, array &$session, string $csrf): array
    {
        $slots = new VisitSlots($this->conn);
        $here = TeacherPages::url('enrollment', ['view' => 'visits']);
        $form = VisitSlots::form($isPost ? $post : []);
        $errors = [];

        if ($isPost) {
            $remove = TeacherPages::intParam($post, 'remove');

            if ($remove !== null) {
                try {
                    $slots->delete($remove);
                    $session['flash'] = ['type' => 'ok', 'text' => 'Visit time removed.'];
                } catch (RuntimeException $exception) {
                    $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
                }

                return ['redirect' => $here];
            }

            $errors = VisitSlots::validate($form, $this->today());

            if ($errors === []) {
                $added = $slots->add($form, $this->staffId);
                $session['flash'] = ['type' => 'ok', 'text' => $added === 0
                    ? 'Those times were already offered on that day.'
                    : $added . ' visit time' . ($added === 1 ? '' : 's') . ' added. Families can pick ' . ($added === 1 ? 'it' : 'them') . ' when they check their status.'];

                return ['redirect' => $here];
            }
        }

        return ['html' => View::render('enrollment-visits', [
            'slots' => $slots->upcoming($this->today()),
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
            'here' => $here,
        ])];
    }

    /** The school's day, Y-m-d (the app sets the school's time zone). */
    /**
     * Admins enter an application for a family who came to the office. It
     * goes to the school year of the current enrollment dates, open or not.
     *
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function walkIn(array $post, bool $isPost, array &$session, string $csrf): array
    {
        $window = (new EnrollmentPeriods($this->conn))->current($this->today());
        $form = WalkInApplication::form($isPost ? $post : []);
        $errors = [];

        if ($isPost && $window !== null) {
            $errors = WalkInApplication::validate($form, $this->today());

            if ($errors === []) {
                try {
                    $saved = (new WalkInApplication($this->conn, (int) $this->staffId))->save($form, (string) $window['school_year'], $window['state'] === 'open' ? $window['kind'] : null);
                    $sms = \SmartCampusNotifyGuardian($this->conn, $saved['id'], 'submitted');
                    $session['flash'] = ['type' => 'ok', 'text' => 'Walk-in application saved. Reference ' . $saved['ref'] . ': give it to the family so they can check the status.' . self::smsNote($sms)];

                    return ['redirect' => TeacherPages::url('enrollment', ['id' => $saved['id']])];
                } catch (RuntimeException $exception) {
                    $errors['form'] = $exception->getMessage();
                }
            }
        }

        return ['html' => View::render('enrollment-new', [
            'form' => $form,
            'errors' => $errors,
            'window' => $window,
            'csrf' => $csrf,
        ])];
    }

    private function today(): string
    {
        return date('Y-m-d');
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function sections(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $setup = new SchoolSetup($this->conn);
        $sectionId = TeacherPages::intParam($get, 'section');

        if ($sectionId !== null) {
            return (new SectionPage($setup, 'sections', false, TeacherPages::url('sections')))
                ->handle($sectionId, $post, $isPost, $session, $csrf);
        }

        $errors = [];
        $form = ['sections' => [], 'adviser' => [], 'learning_areas' => true];

        if ($isPost) {
            $form = [
                'sections' => is_array($post['sections'] ?? null) ? $post['sections'] : [],
                'adviser' => is_array($post['adviser'] ?? null) ? $post['adviser'] : [],
                'learning_areas' => TeacherPages::stringParam($post, 'learning_areas') === '1',
            ];

            try {
                $plan = [];

                foreach ($form['sections'] as $gradeId => $raw) {
                    $names = SchoolSetup::parseSections(is_string($raw) ? $raw : '');

                    if ($names !== []) {
                        $adviser = $form['adviser'][$gradeId] ?? '';
                        $plan[(int) $gradeId] = ['sections' => $names, 'adviser' => is_string($adviser) ? (int) $adviser : 0];
                    }
                }

                $summary = $setup->run($plan, $form['learning_areas'], TeacherPages::stringParam($post, 'action') === 'place');
                $session['flash'] = ['type' => 'ok', 'text' => sprintf(
                    'Done: %d section(s), %d class(es), %d school day(s) added; %d learner(s) placed in a section.',
                    $summary['sections'],
                    $summary['classes'],
                    $summary['school_days'],
                    $summary['assigned']
                )];

                return ['redirect' => TeacherPages::url('sections')];
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        return ['html' => View::render('sections', [
            'overview' => $setup->overview(),
            'staff' => $setup->staff(),
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
        ])];
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function schoolYear(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $schoolId = (new SchoolSetup($this->conn))->context()['school_id'];
        $next = new NewSchoolYear($this->conn, $this->syear, $schoolId);

        if (TeacherPages::stringParam($get, 'view') === 'next' || TeacherPages::stringParam($post, 'action') === 'start-next') {
            return $this->nextYear($next, $get, $post, $isPost, $session, $csrf);
        }

        $year = new SchoolYear($this->db, $this->syear, $schoolId);
        $id = TeacherPages::intParam($get, 'id');
        $period = $id === null ? null : $year->find($id);

        if ($id !== null && $period === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That school year or quarter was not found.'];

            return ['redirect' => TeacherPages::url('school-year')];
        }

        $errors = [];
        $form = $period === null ? null : [
            'title' => (string) $period['title'],
            'start_date' => (string) $period['start_date'],
            'end_date' => (string) $period['end_date'],
            'post_start_date' => (string) $period['post_start_date'],
            'post_end_date' => (string) $period['post_end_date'],
            'does_grades' => (bool) $period['does_grades'],
        ];

        if ($isPost && $period !== null) {
            $form = SchoolYear::form($post);
            $errors = $year->validate($period, $form);

            if ($errors === []) {
                $year->update((int) $period['id'], $form);
                $session['flash'] = ['type' => 'ok', 'text' => $form['title'] . ' saved.'];

                return ['redirect' => TeacherPages::url('school-year')];
            }
        }

        return ['html' => View::render('school-year', [
            'periods' => $year->periods(),
            'days' => $year->schoolDays(),
            'period' => $period,
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
            'syear' => $this->syear,
            'nextStarted' => $next->isStarted(),
        ])];
    }

    /**
     * Start the next school year (moving learners up a grade), then review
     * who repeats.
     *
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function nextYear(NewSchoolYear $next, array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $grades = $next->grades();
        $started = $next->isStarted();
        $counts = $started ? $next->counts() : $next->currentCounts();
        // Open on the first grade that has learners.
        $gradeId = TeacherPages::intParam($get, 'grade')
            ?? (array_values(array_filter(array_column($grades, 'id'), static fn (int $id): bool => ($counts[$id] ?? 0) > 0))[0] ?? ($grades[0]['id'] ?? 0));
        $here = TeacherPages::url('school-year', ['view' => 'next', 'grade' => $gradeId]);

        if ($isPost) {
            try {
                if (TeacherPages::stringParam($post, 'action') === 'start-next') {
                    if (TeacherPages::stringParam($post, 'confirm') !== '1') {
                        throw new RuntimeException('Tick the box to confirm this school year is over.');
                    }

                    $done = $next->start();
                    $session['flash'] = ['type' => 'ok', 'text' => sprintf(
                        'School year %d–%d is started: %d learner(s) moved up a grade, %d graduated, %d staff account(s) and %d term(s) copied. Mark any learner who repeats below.',
                        $next->next(),
                        $next->next() + 1,
                        $done['promoted'],
                        $done['graduated'],
                        $done['staff'],
                        $done['terms']
                    )];

                    return ['redirect' => TeacherPages::url('school-year', ['view' => 'next'])];
                }

                $studentId = TeacherPages::intParam($post, 'student');
                $newGrade = TeacherPages::intParam($post, 'grade');

                if ($studentId !== null && $newGrade !== null) {
                    $next->setGrade($studentId, $newGrade);
                    $session['flash'] = ['type' => 'ok', 'text' => 'Grade for next school year saved.'];
                }
            } catch (RuntimeException $exception) {
                $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
            }

            return ['redirect' => $here];
        }

        return ['html' => View::render('next-school-year', [
            'syear' => $this->syear,
            'started' => $started,
            'grades' => $grades,
            'gradeId' => $gradeId,
            'counts' => $counts,
            'learners' => $started ? $next->learners($gradeId) : [],
            'graduates' => $next->graduates(),
            'csrf' => $csrf,
        ])];
    }

    /**
     * " They can sign in from ..." for a learner enrolled ahead (later this
     * year, or for a school year that isn't the current one); '' otherwise.
     *
     * @param array{syear?:int, starts?:string} $student
     */
    private function signInFrom(array $student): string
    {
        $starts = (string) ($student['starts'] ?? '');
        $syear = (int) ($student['syear'] ?? $this->syear);

        if ($starts !== '' && $starts > $this->today()) {
            return ' They can sign in from ' . Format::date($starts) . '.';
        }

        return $syear > $this->syear
            ? ' They can sign in once SY ' . $syear . '–' . ($syear + 1) . ' is the current school year.'
            : '';
    }

    private static function smsNote(string $sms): string
    {
        return match ($sms) {
            'sent' => ' The guardian was sent a text message.',
            'failed' => ' The text message to the guardian could not be sent.',
            default => '',
        };
    }
}
