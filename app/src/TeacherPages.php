<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * The teacher pages: My Classes, Take Attendance, Enter Grades (GradePages),
 * Student List, Announcements.
 *
 * handle() returns either ['html' => ...] or ['redirect' => ...] (after a
 * successful form post, with a message left in $session['flash']).
 */
final class TeacherPages
{
    public const PAGES = ['classes', 'take-attendance', 'enter-grades', 'students', 'announcements'];

    private readonly int $staffId;

    /**
     * @param array{id:int} $user
     */
    public function __construct(
        private readonly PDO $db,
        array $user,
        private readonly int $syear,
        private readonly DateTimeImmutable $today
    ) {
        $this->staffId = $user['id'];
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

            return ['redirect' => self::url($page, self::keep($get))];
        }

        return match ($page) {
            'classes' => ['html' => View::render('classes', ['classes' => $this->records()->classes()])],
            'take-attendance' => $this->takeAttendance($get, $post, $isPost, $session),
            'enter-grades' => (new GradePages($this->db, $this->staffId, $this->syear, $this->today))
                ->handle($get, $post, $isPost, $session),
            'students' => $this->students($get),
            'announcements' => $this->announcements($get, $post, $isPost, $session),
            default => throw new InvalidArgumentException('Unknown teacher page: ' . $page),
        };
    }

    /**
     * @param array<string,mixed> $params
     */
    public static function url(string $page, array $params = []): string
    {
        $query = http_build_query(['page' => $page] + array_filter($params, static fn ($v): bool => $v !== '' && $v !== null));

        return './?' . $query;
    }

    /**
     * Safe query values to keep in a redirect.
     *
     * @param array<string,mixed> $get
     * @return array<string,string>
     */
    private static function keep(array $get): array
    {
        $kept = [];

        foreach (['date', 'cp', 'period', 'class', 'quarter', 'activity'] as $key) {
            if (isset($get[$key]) && is_string($get[$key]) && preg_match('/^[0-9-]{1,10}$/', $get[$key])) {
                $kept[$key] = $get[$key];
            }
        }

        return $kept;
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function takeAttendance(array $get, array $post, bool $isPost, array &$session): array
    {
        $taker = new AttendanceTaker($this->db, $this->staffId, $this->syear);
        $date = self::stringParam($get, 'date') ?: $this->today->format('Y-m-d');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            $date = $this->today->format('Y-m-d');
        }

        $coursePeriodId = self::intParam($get, 'cp');
        $periodId = self::intParam($get, 'period');
        $view = [
            'date' => $date,
            'today' => $this->today->format('Y-m-d'),
            'problem' => '',
            'meeting' => null,
            'csrf' => Csrf::token($session),
        ];

        if ($date > $view['today']) {
            $view['problem'] = 'You can\'t take attendance for a future date.';

            return ['html' => View::render('take-attendance', $view + ['meetings' => []])];
        }

        if ($coursePeriodId !== null && $periodId === null) {
            // From "Take attendance" on My Classes: this class's meetings today.
            $meetings = array_values(array_filter(
                $taker->meetings($date),
                static fn (array $m): bool => (int) $m['course_period_id'] === $coursePeriodId
            ));

            if (count($meetings) === 1) {
                return ['redirect' => self::url('take-attendance', [
                    'date' => $date,
                    'cp' => $coursePeriodId,
                    'period' => (int) $meetings[0]['period_id'],
                ])];
            }

            if ($meetings === []) {
                $view['problem'] = 'This class doesn\'t meet, or doesn\'t take attendance, on this day. Choose another date.';
            }

            return ['html' => View::render('take-attendance', $view + ['meetings' => $meetings])];
        }

        if ($coursePeriodId === null || $periodId === null) {
            return ['html' => View::render('take-attendance', $view + ['meetings' => $taker->meetings($date)])];
        }

        $meeting = $taker->meeting($date, $coursePeriodId, $periodId);

        if ($meeting === null) {
            $view['problem'] = 'This class doesn\'t meet, or doesn\'t take attendance, on this day.';

            return ['html' => View::render('take-attendance', $view + ['meetings' => $taker->meetings($date)])];
        }

        $view['meeting'] = $meeting;
        $view['problem'] = $taker->dateProblem((int) $meeting['school_id'], $date, $this->today);

        if ($isPost && $view['problem'] === '') {
            $marks = is_array($post['marks'] ?? null) ? $post['marks'] : [];
            $comments = is_array($post['comments'] ?? null) ? $post['comments'] : [];

            try {
                $saved = $taker->save($meeting, $date, $marks, $comments);
                $session['flash'] = ['type' => 'ok', 'text' => 'Attendance saved for ' . $saved . ' student' . ($saved === 1 ? '' : 's') . '.'];
            } catch (RuntimeException $exception) {
                $session['flash'] = ['type' => 'error', 'text' => 'Attendance was not saved: please choose a mark for each student.'];
            }

            return ['redirect' => self::url('take-attendance', ['date' => $date, 'cp' => $coursePeriodId, 'period' => $periodId])];
        }

        return ['html' => View::render('take-attendance', $view + [
            'meetings' => [],
            'codes' => $taker->codes((int) $meeting['school_id']),
            'roster' => $view['problem'] === '' ? $taker->roster($meeting, $date) : [],
        ])];
    }

    /**
     * @param array<string,mixed> $get
     * @return array{html:string}
     */
    private function students(array $get): array
    {
        $records = $this->records();
        $classId = self::intParam($get, 'class');

        if ($classId !== null && $records->ownedClass($classId) === null) {
            $classId = null;
        }

        $search = mb_substr(trim(self::stringParam($get, 'q')), 0, 100);

        return ['html' => View::render('students', [
            'classes' => $records->classes(),
            'classId' => $classId,
            'search' => $search,
            'students' => $records->students($classId, $search),
        ])];
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function announcements(array $get, array $post, bool $isPost, array &$session): array
    {
        $records = $this->records();
        $announcements = new ClassAnnouncements($this->db, $this->syear);
        $form = [
            'class' => (string) (self::intParam($get, 'class') ?? ''),
            'title' => '',
            'body' => '',
            'expires_on' => '',
        ];
        $errors = [];

        if ($isPost && self::stringParam($post, 'action') === 'delete') {
            $deleted = $announcements->delete($this->staffId, self::intParam($post, 'id') ?? 0);
            $session['flash'] = $deleted
                ? ['type' => 'ok', 'text' => 'Announcement deleted.']
                : ['type' => 'error', 'text' => 'That announcement could not be deleted.'];

            return ['redirect' => self::url('announcements')];
        }

        if ($isPost) {
            $form = [
                'class' => (string) (self::intParam($post, 'class') ?? ''),
                'title' => trim(self::stringParam($post, 'title')),
                'body' => trim(self::stringParam($post, 'body')),
                'expires_on' => trim(self::stringParam($post, 'expires_on')),
            ];

            if ($form['class'] === '' || $records->ownedClass((int) $form['class']) === null) {
                $errors[] = 'Please choose one of your classes.';
            }

            $errors = array_merge(
                $errors,
                ClassAnnouncements::validate($form['title'], $form['body'], $form['expires_on'], $this->today)
            );

            if ($errors === []) {
                $announcements->create(
                    $this->staffId,
                    (int) $form['class'],
                    $form['title'],
                    $form['body'],
                    $form['expires_on'] === '' ? null : $form['expires_on']
                );
                $session['flash'] = ['type' => 'ok', 'text' => 'Announcement posted.'];

                return ['redirect' => self::url('announcements')];
            }
        }

        return ['html' => View::render('announcements', [
            'classes' => $records->classes(),
            'posts' => $announcements->byTeacher($this->staffId),
            'form' => $form,
            'errors' => $errors,
            'csrf' => Csrf::token($session),
            'today' => $this->today->format('Y-m-d'),
        ])];
    }

    private function records(): TeacherRecords
    {
        return new TeacherRecords($this->db, $this->staffId, $this->syear);
    }

    /**
     * @param array<string,mixed> $source
     */
    public static function stringParam(array $source, string $key): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? $source[$key] : '';
    }

    /**
     * @param array<string,mixed> $source
     */
    public static function intParam(array $source, string $key): ?int
    {
        $value = self::stringParam($source, $key);

        // Up to 9 digits: fits a PostgreSQL integer.
        return preg_match('/^[1-9][0-9]{0,8}$/', $value) ? (int) $value : null;
    }
}
