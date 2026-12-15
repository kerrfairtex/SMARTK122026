<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Registrar / admin pages: Students, Users & Passwords, Announcements, Settings.
 *
 * handle() returns ['html' => ...] or ['redirect' => ...] after a
 * successful form post (message left in $session['flash']).
 */
final class AdminPages
{
    public const PAGES = ['students', 'users', 'announcements', 'settings'];

    public function __construct(
        private readonly PDO $db,
        private readonly int $staffId,
        private readonly int $syear,
        private readonly DateTimeImmutable $today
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

        $csrf = Csrf::token($session);

        return match ($page) {
            'students' => $this->students($get, $post, $isPost, $session, $csrf),
            'users' => $this->users($get, $post, $isPost, $session, $csrf),
            'announcements' => $this->announcements($get, $post, $isPost, $session, $csrf),
            'settings' => ['html' => View::render('admin-settings', [])],
            default => throw new InvalidArgumentException('Unknown admin page: ' . $page),
        };
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
     */
    private function students(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $directory = new StudentDirectory($this->db, $this->syear);
        $id = TeacherPages::intParam($get, 'id');

        if ($id === null) {
            $query = mb_substr(trim(TeacherPages::stringParam($get, 'q')), 0, 100);
            $gradeId = TeacherPages::intParam($get, 'grade');
            $everyone = TeacherPages::stringParam($get, 'all') === '1';
            $format = TeacherPages::stringParam($get, 'format');

            if ($format === 'print' || $format === 'csv') {
                return $this->studentList($directory, $gradeId, $everyone, $format === 'csv');
            }

            return ['html' => View::render('admin-students', [
                'students' => $directory->search($query, $gradeId, $everyone),
                'grades' => $directory->gradeLevels(),
                'query' => $query,
                'gradeId' => $gradeId,
                'everyone' => $everyone,
            ])];
        }

        $student = $directory->find($id);

        if ($student === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That learner was not found.'];

            return ['redirect' => TeacherPages::url('students')];
        }

        $form = [
            'last_name' => (string) $student['last_name'],
            'first_name' => (string) $student['first_name'],
            'middle_name' => (string) $student['middle_name'],
            'lrn' => (string) $student['lrn'],
            'gender' => (string) $student['gender'],
            'birthdate' => (string) $student['birthdate'],
        ];
        $errors = [];
        $ending = new EnrollmentEnd($this->db, $this->syear, $this->today->format('Y-m-d'));
        $current = $ending->current($id);
        $endForm = ['reason' => '', 'date' => $this->today->format('Y-m-d')];
        $endErrors = [];

        if ($isPost && TeacherPages::stringParam($post, 'action') === 'end') {
            $endForm = ['reason' => TeacherPages::stringParam($post, 'reason'), 'date' => TeacherPages::stringParam($post, 'date')];

            if ($current === null) {
                $endErrors[] = 'This learner has no current enrollment to end.';
            } else {
                $endErrors = EnrollmentEnd::validate($current, $endForm['reason'], $endForm['date'], TeacherPages::stringParam($post, 'confirm') === '1', $this->today->format('Y-m-d'));
            }

            if ($endErrors === []) {
                $ended = $ending->end($id, $endForm['reason'], $endForm['date']);
                $session['flash'] = ['type' => 'ok', 'text' => sprintf(
                    'Enrollment ended (%s) on %s. Their grades and attendance are kept; they can no longer sign in after that day.',
                    EnrollmentEnd::REASONS[$endForm['reason']][1],
                    Format::date($ended)
                )];

                return ['redirect' => TeacherPages::url('students', ['id' => $id])];
            }
        } elseif ($isPost) {
            $form = StudentDirectory::form($post);
            $errors = $directory->validate($id, $form, $this->today);

            if ($errors === []) {
                $directory->update($id, $form);
                $session['flash'] = ['type' => 'ok', 'text' => 'Learner record saved.'];

                return ['redirect' => TeacherPages::url('students', ['id' => $id])];
            }
        }

        return ['html' => View::render('admin-student', [
            'student' => $student,
            'details' => $directory->details($id),
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
            'today' => $this->today->format('Y-m-d'),
            'current' => $current,
            'endForm' => $endForm,
            'endErrors' => $endErrors,
        ])];
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function users(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $accounts = new UserAccounts($this->db, $this->syear);
        $kind = TeacherPages::stringParam($get, 'kind');
        $kind = in_array($kind, UserAccounts::KINDS, true) ? $kind : 'staff';
        $id = TeacherPages::intParam($get, 'id');
        $errors = [];

        if (TeacherPages::stringParam($get, 'new') === '1') {
            $form = UserAccounts::staffForm($isPost ? $post : []);

            if ($isPost) {
                $password = TeacherPages::stringParam($post, 'password');
                $errors = array_merge(
                    $accounts->validateStaff($form),
                    UserAccounts::validatePassword($password, TeacherPages::stringParam($post, 'confirm'))
                );

                if ($errors === []) {
                    $newId = $accounts->createStaff($form, $password, $this->schoolId());
                    $session['flash'] = ['type' => 'ok', 'text' => 'Account created. ' . $form['first_name'] . ' can now sign in as "' . $form['username'] . '".'];

                    return ['redirect' => TeacherPages::url('users', ['kind' => 'staff', 'id' => $newId])];
                }
            }

            return ['html' => View::render('user-new', ['form' => $form, 'errors' => $errors, 'csrf' => $csrf])];
        }

        if ($id === null) {
            $query = mb_substr(trim(TeacherPages::stringParam($get, 'q')), 0, 100);

            return ['html' => View::render('users', [
                'kind' => $kind,
                'query' => $query,
                'accounts' => $kind === 'staff' ? $accounts->staff($query) : $accounts->students($query),
            ])];
        }

        $account = $accounts->find($kind, $id);

        if ($account === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That account was not found.'];

            return ['redirect' => TeacherPages::url('users', ['kind' => $kind])];
        }

        $username = '';
        $isSelf = $kind === 'staff' && $id === $this->staffId;

        if ($isPost && $kind === 'staff' && TeacherPages::stringParam($post, 'action') === 'role') {
            return $this->changeRole($accounts, $account, TeacherPages::stringParam($post, 'profile'), $isSelf, $session);
        }

        if ($isPost && $kind === 'staff' && TeacherPages::stringParam($post, 'action') === 'remove') {
            return $this->removeAccess($accounts, $account, TeacherPages::stringParam($post, 'confirm') === '1', $isSelf, $session);
        }

        if ($isPost) {
            $password = TeacherPages::stringParam($post, 'password');
            $errors = UserAccounts::validatePassword($password, TeacherPages::stringParam($post, 'confirm'));

            if ($account['username'] === '') {
                $username = trim(TeacherPages::stringParam($post, 'username'));
                $errors = array_merge($errors, $accounts->validateUsername($username));
            }

            if ($errors === []) {
                $accounts->setPassword($kind, $id, $password, $username);
                $session['flash'] = ['type' => 'ok', 'text' => 'New password saved. Give it to ' . $account['first_name'] . ' privately.'];

                return ['redirect' => TeacherPages::url('users', ['kind' => $kind, 'id' => $id])];
            }
        }

        return ['html' => View::render('user', [
            'kind' => $kind,
            'account' => $account,
            'username' => $username,
            'errors' => $errors,
            'csrf' => $csrf,
            'isSelf' => $isSelf,
        ])];
    }

    /**
     * Like a role change, never on one's own account, so the school keeps
     * at least one admin.
     *
     * @param array<string,mixed> $account
     * @param array<string,mixed> $session
     * @return array{redirect:string}
     */
    private function removeAccess(UserAccounts $accounts, array $account, bool $confirmed, bool $isSelf, array &$session): array
    {
        $name = (string) $account['first_name'];

        if ($isSelf) {
            $session['flash'] = ['type' => 'error', 'text' => 'You can\'t remove your own access. Ask another administrator.'];
        } elseif ($account['profile'] === UserAccounts::NO_ACCESS) {
            $session['flash'] = ['type' => 'ok', 'text' => $name . ' already has no access.'];
        } elseif (!$confirmed) {
            $session['flash'] = ['type' => 'error', 'text' => 'Tick the box to confirm removing ' . $name . '\'s access.'];
        } else {
            $sections = $accounts->removeAccess((int) $account['id']);
            $session['flash'] = ['type' => 'ok', 'text' => $name . ' can no longer sign in. Their classes, grades and decisions are kept. To give access back, choose a role.'
                . ($sections === [] ? '' : ' They still advise ' . implode(', ', $sections) . ': choose a new adviser in Sections & Schedules.')];
        }

        return ['redirect' => TeacherPages::url('users', ['kind' => 'staff', 'id' => $account['id']])];
    }

    /**
     * Admins can't change their own role, so the school always keeps at
     * least one admin (the one making the change).
     *
     * @param array<string,mixed> $account
     * @param array<string,mixed> $session
     * @return array{redirect:string}
     */
    private function changeRole(UserAccounts $accounts, array $account, string $profile, bool $isSelf, array &$session): array
    {
        $back = ['redirect' => TeacherPages::url('users', ['kind' => 'staff', 'id' => $account['id']])];
        $name = (string) $account['first_name'];

        if ($isSelf) {
            $session['flash'] = ['type' => 'error', 'text' => 'You can\'t change your own role. Ask another administrator.'];
        } elseif (!isset(UserAccounts::PROFILES[$profile])) {
            $session['flash'] = ['type' => 'error', 'text' => 'Please choose Teacher or Administrator.'];
        } elseif ($profile === $account['profile']) {
            $session['flash'] = ['type' => 'ok', 'text' => $name . '\'s role is already ' . UserAccounts::PROFILES[$profile] . '.'];
        } else {
            $accounts->changeRole((int) $account['id'], $profile);
            $session['flash'] = ['type' => 'ok', 'text' => $name . '\'s role is now ' . UserAccounts::PROFILES[$profile] . '. It takes effect on their next page.'];
        }

        return $back;
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function announcements(array $get, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $announcements = new SchoolAnnouncements($this->db);
        $form = ['id' => 0, 'title' => '', 'category' => 'news', 'event_date' => '', 'expires_on' => '', 'body' => '', 'is_published' => true];
        $errors = [];

        if ($isPost && TeacherPages::stringParam($post, 'action') === 'delete') {
            $deleted = $announcements->delete(TeacherPages::intParam($post, 'id') ?? 0);
            $session['flash'] = $deleted
                ? ['type' => 'ok', 'text' => 'Announcement deleted.']
                : ['type' => 'error', 'text' => 'That announcement was already deleted.'];

            return ['redirect' => TeacherPages::url('announcements')];
        }

        if ($isPost) {
            $form = SchoolAnnouncements::form($post);
            $errors = SchoolAnnouncements::validate($form);

            if ($errors === []) {
                $saved = $announcements->save($form, $this->staffId);
                $session['flash'] = match (true) {
                    !$saved => ['type' => 'error', 'text' => 'That announcement was deleted by someone else.'],
                    $form['is_published'] => ['type' => 'ok', 'text' => 'Saved and published.'],
                    default => ['type' => 'ok', 'text' => 'Saved as a draft (not shown to anyone yet).'],
                };

                return ['redirect' => TeacherPages::url('announcements')];
            }
        } elseif (($editId = TeacherPages::intParam($get, 'edit')) !== null && ($row = $announcements->find($editId)) !== null) {
            $form = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'category' => (string) $row['category'],
                'event_date' => (string) $row['event_date'],
                'expires_on' => (string) $row['expires_on'],
                'body' => (string) $row['body'],
                'is_published' => (bool) $row['is_published'],
            ];
        }

        return ['html' => View::render('school-announcements', [
            'items' => $announcements->all(),
            'form' => $form,
            'errors' => $errors,
            'csrf' => $csrf,
        ])];
    }

    /**
     * All learners (one grade or every grade) to print or download.
     *
     * @return array{html?:string, download?:array{name:string, type:string, body:string}}
     */
    private function studentList(StudentDirectory $directory, ?int $gradeId, bool $everyone, bool $csv): array
    {
        $grades = array_column($directory->gradeLevels(), 'title', 'id');
        $gradeId = $gradeId !== null && isset($grades[$gradeId]) ? $gradeId : null;
        $filter = ($gradeId === null ? 'All grade levels' : (string) $grades[$gradeId])
            . ($everyone ? ', including learners not enrolled this school year' : ', enrolled this school year');
        $headers = ['Name (Last, First, Middle)', 'LRN', 'Sex', 'Grade level', 'Section'];
        $rows = [];

        foreach ($directory->roster($gradeId, $everyone) as $student) {
            $rows[] = [
                trim($student['last_name'] . ', ' . $student['first_name'] . ' ' . $student['middle_name']),
                (string) $student['lrn'],
                (string) $student['gender'],
                $student['enrolled'] ? (string) $student['grade_level'] : 'Not enrolled',
                (string) $student['section'],
            ];
        }

        $title = 'Learner list';

        if ($csv) {
            return ['download' => CsvFile::build($title . ' ' . $filter . ' ' . $this->today->format('Y-m-d'), array_merge([$headers], $rows))];
        }

        $keep = ['grade' => $gradeId, 'all' => $everyone ? '1' : null];

        return ['html' => View::render('print-list', [
            'title' => $title,
            'filter' => $filter,
            'school' => $this->schoolName(),
            'printed' => Format::date($this->today->format('Y-m-d')),
            'headers' => $headers,
            'rows' => $rows,
            'csvUrl' => TeacherPages::url('students', $keep + ['format' => 'csv']),
            'backUrl' => TeacherPages::url('students', $keep),
            'backLabel' => 'Students',
        ])];
    }

    private function schoolName(): string
    {
        $statement = $this->db->prepare('SELECT COALESCE(title, \'\') FROM schools WHERE id = :id AND syear = :syear');
        $statement->execute([':id' => $this->schoolId(), ':syear' => $this->syear]);

        return (string) $statement->fetchColumn();
    }

    /**
     * The admin's school, for new accounts.
     */
    private function schoolId(): int
    {
        $statement = $this->db->prepare(
            'SELECT COALESCE(
                (SELECT current_school_id FROM staff WHERE staff_id = :staff),
                (SELECT min(id) FROM schools WHERE syear = :syear))'
        );
        $statement->execute([':staff' => $this->staffId, ':syear' => $this->syear]);

        return (int) $statement->fetchColumn();
    }
}
