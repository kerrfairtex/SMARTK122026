<?php

declare(strict_types=1);

namespace SmartCampus\App;

use InvalidArgumentException;
use PDO;
use PgSql\Connection;
use RuntimeException;

/**
 * Registrar / admin pages: Enrollment, Sections & Schedules, School Year &
 * Quarters. Same return shape as AdminPages::handle().
 */
final class SetupPages
{
    public const PAGES = ['enrollment', 'sections', 'school-year'];

    /** Weeks or months shown in the Enrollment page's new-applications chart. */
    private const TREND_PERIODS = 12;

    public function __construct(
        private readonly PDO $db,
        private readonly Connection $conn,
        private readonly int $syear
    ) {
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    public function handle(string $page, array $get, array $post, bool $isPost, array &$session): array
    {
        if ($isPost && !Csrf::isValid($session, $post)) {
            $session['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];

            return ['redirect' => TeacherPages::url($page)];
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
     * @return array{html?:string, redirect?:string}
     */
    private function enrollment(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $enrollment = new Enrollment($this->conn);
        $id = TeacherPages::intParam($get, 'id');

        if ($id === null) {
            $status = TeacherPages::stringParam($get, 'status');
            $status = isset(Enrollment::STATUSES[$status]) ? $status : '';
            $query = mb_substr(trim(TeacherPages::stringParam($get, 'q')), 0, 100);
            $unit = TeacherPages::stringParam($get, 'trend') === 'month' ? 'month' : 'week';

            try {
                $trend = TrendChart::build($enrollment->trend($unit, self::TREND_PERIODS), $unit);
            } catch (RuntimeException) {
                // The chart is a summary: if it fails, the list below still works.
                $trend = null;
            }

            return ['html' => View::render('enrollment', [
                'applications' => $enrollment->applications($status, $query),
                'counts' => $enrollment->counts(),
                'status' => $status,
                'query' => $query,
                'trend' => $trend,
                'unit' => $unit,
                'periods' => self::TREND_PERIODS,
            ])];
        }

        if ($isPost) {
            $action = TeacherPages::stringParam($post, 'action');

            try {
                if ($action === 'approve' || $action === 'reject') {
                    $sms = $enrollment->decide($id, $action === 'approve');
                    $session['flash'] = ['type' => 'ok', 'text' => ($action === 'approve' ? 'Application approved.' : 'Application rejected.') . self::smsNote($sms)];
                } elseif ($action === 'enroll') {
                    $student = $enrollment->enroll($id);
                    $session['flash'] = ['type' => 'ok', 'text' => sprintf(
                        '%s is enrolled%s. Sign-in: username "%s", temporary password "%s". Write it down now: it is shown only once.%s',
                        $student['name'],
                        $student['section'] ? ' in section ' . $student['section'] : ' (no section yet: set up sections, then place learners)',
                        $student['username'],
                        $student['password'],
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

        return ['html' => View::render('enrollment-application', ['application' => $application, 'csrf' => $csrf])];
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
            return $this->section($setup, $sectionId, $post, $isPost, $session, $csrf);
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
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function section(SchoolSetup $setup, int $sectionId, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $classes = $setup->sectionClasses($sectionId);

        if ($classes === []) {
            $session['flash'] = ['type' => 'error', 'text' => 'That section was not found.'];

            return ['redirect' => TeacherPages::url('sections')];
        }

        $errors = [];
        $editing = null;

        if ($isPost) {
            $classId = TeacherPages::intParam($post, 'class') ?? 0;
            $days = is_array($post['days'] ?? null) ? implode('', array_filter($post['days'], 'is_string')) : '';
            $room = trim(TeacherPages::stringParam($post, 'room'));
            $teacherId = TeacherPages::intParam($post, 'teacher') ?? 0;
            $periodId = TeacherPages::intParam($post, 'period') ?? 0;
            $editing = $classId;

            if (!in_array($classId, array_map('intval', array_column($classes, 'course_period_id')), true)) {
                $errors[] = 'That class is not in this section.';
            } else {
                $errors = $setup->validateClass($teacherId, $periodId, $days, $room);
            }

            if ($errors === [] && $setup->updateClass($classId, $teacherId, $periodId, $days, $room)) {
                $session['flash'] = ['type' => 'ok', 'text' => 'Class saved.'];

                return ['redirect' => TeacherPages::url('sections', ['section' => $sectionId])];
            }
        }

        return ['html' => View::render('section', [
            'sectionId' => $sectionId,
            'classes' => $classes,
            'staff' => $setup->staff(),
            'periods' => $setup->periods(),
            'errors' => $errors,
            'editing' => $editing,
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
        $year = new SchoolYear($this->db, $this->syear, (new SchoolSetup($this->conn))->context()['school_id']);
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
        ])];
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
