<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;
use RuntimeException;

/**
 * Users & Passwords: teacher and admin accounts (staff) and student
 * sign-ins. Parent accounts are not listed: parents can't sign in.
 *
 * New passwords use password_hash(); RosarioSIS checks passwords with
 * crypt(), which accepts these hashes too, so both systems keep working.
 */
final class UserAccounts
{
    public const KINDS = ['staff', 'student'];
    public const PROFILES = ['teacher' => 'Teacher', 'admin' => 'Administrator'];

    /** RosarioSIS's profile for an account that may not sign in. */
    public const NO_ACCESS = 'none';
    public const PASSWORD_MIN = 8;
    /** bcrypt only uses the first 72 bytes. */
    public const PASSWORD_MAX = 72;
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]{3,50}$/';
    private const LIMIT = 200;

    public function __construct(private readonly PDO $db, private readonly int $syear)
    {
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function staff(string $query): array
    {
        return $this->rows(
            "SELECT staff_id AS id, last_name, first_name, COALESCE(username, '') AS username, profile, last_login
            FROM staff
            WHERE syear = :syear AND profile IN ('admin', 'teacher', 'none')" . $this->nameFilter($query) . '
            ORDER BY last_name, first_name LIMIT ' . self::LIMIT,
            [':syear' => $this->syear] + $this->nameParams($query)
        );
    }

    /**
     * Students enrolled this school year.
     *
     * @return list<array<string,mixed>>
     */
    public function students(string $query): array
    {
        return $this->rows(
            "SELECT s.student_id AS id, s.last_name, s.first_name, COALESCE(s.username, '') AS username,
                'student' AS profile, s.last_login
            FROM students s
            WHERE EXISTS (SELECT 1 FROM student_enrollment se WHERE se.student_id = s.student_id AND se.syear = :syear)"
            . $this->nameFilter($query) . '
            ORDER BY s.last_name, s.first_name LIMIT ' . self::LIMIT,
            [':syear' => $this->syear] + $this->nameParams($query)
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(string $kind, int $id): ?array
    {
        $rows = $kind === 'staff'
            ? $this->rows(
                "SELECT staff_id AS id, last_name, first_name, COALESCE(username, '') AS username, profile, last_login
                FROM staff WHERE staff_id = :id AND syear = :syear AND profile IN ('admin', 'teacher', 'none')",
                [':id' => $id, ':syear' => $this->syear]
            )
            : $this->rows(
                "SELECT student_id AS id, last_name, first_name, COALESCE(username, '') AS username,
                    'student' AS profile, last_login
                FROM students WHERE student_id = :id",
                [':id' => $id]
            );

        return $rows[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function validatePassword(string $password, string $confirm): array
    {
        $errors = [];

        if (strlen($password) < self::PASSWORD_MIN || strlen($password) > self::PASSWORD_MAX) {
            $errors[] = 'The password must be ' . self::PASSWORD_MIN . ' to ' . self::PASSWORD_MAX . ' characters.';
        }

        if ($password !== $confirm) {
            $errors[] = 'The two passwords do not match.';
        }

        return $errors;
    }

    /**
     * Set a new password, and give the account a username if it has none.
     * Also resets RosarioSIS's failed sign-in counter. A sign-in lockout
     * (too many recent failures) still ends on its own after 10 minutes.
     */
    public function setPassword(string $kind, int $id, string $password, string $username = ''): void
    {
        $account = $this->find($kind, $id);

        if ($account === null) {
            throw new RuntimeException('Account not found.');
        }

        $table = $kind === 'staff' ? 'staff' : 'students';
        $key = $kind === 'staff' ? 'staff_id' : 'student_id';
        $params = [':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id];
        $sets = 'password = :hash, failed_login = NULL, updated_at = CURRENT_TIMESTAMP';

        if ($account['username'] === '' && $username !== '') {
            $sets .= ', username = :username';
            $params[':username'] = $username;
        }

        $this->db->prepare("UPDATE {$table} SET {$sets} WHERE {$key} = :id")->execute($params);
    }

    /**
     * A signed-in user changes their own password. Returns problems, in form
     * order; empty when the password was changed.
     *
     * A staff account has a row per school year: its rows for this year and
     * any later year already started change together, so the new password
     * still works after the school year is switched.
     *
     * @return list<string>
     */
    public function changeOwnPassword(string $kind, int $id, string $current, string $password, string $confirm): array
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new RuntimeException('Unknown account kind.');
        }

        $account = $kind === 'staff'
            ? $this->rows('SELECT COALESCE(username, \'\') AS username, COALESCE(password, \'\') AS hash FROM staff WHERE staff_id = :id', [':id' => $id])
            : $this->rows('SELECT COALESCE(username, \'\') AS username, COALESCE(password, \'\') AS hash FROM students WHERE student_id = :id', [':id' => $id]);

        if ($account === []) {
            throw new RuntimeException('Account not found.');
        }

        if (!Auth::passwordMatches((string) $account[0]['hash'], $current)) {
            return ['Your current password is not right.'];
        }

        $errors = self::validatePassword($password, $confirm);

        if ($errors === [] && $password === $current) {
            $errors[] = 'Choose a password different from your current one.';
        }

        if ($errors !== []) {
            return $errors;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        if ($kind === 'staff') {
            $this->db->prepare(
                'UPDATE staff SET password = :hash, failed_login = NULL, updated_at = CURRENT_TIMESTAMP
                WHERE staff_id = :id OR (username = :username AND :username2 <> \'\' AND syear > :syear)'
            )->execute([':hash' => $hash, ':id' => $id, ':username' => $account[0]['username'], ':username2' => $account[0]['username'], ':syear' => $this->syear]);
        } else {
            $this->db->prepare(
                'UPDATE students SET password = :hash, failed_login = NULL, updated_at = CURRENT_TIMESTAMP WHERE student_id = :id'
            )->execute([':hash' => $hash, ':id' => $id]);
        }

        return [];
    }

    /**
     * This year's role of a staff account, or null when it may not sign in
     * to the app (removed, or not a teacher or admin any more).
     */
    public function staffRole(int $id): ?string
    {
        $role = $this->rows(
            "SELECT profile FROM staff WHERE staff_id = :id AND syear = :syear AND profile IN ('admin', 'teacher')",
            [':id' => $id, ':syear' => $this->syear]
        )[0]['profile'] ?? null;

        return $role === null ? null : (string) $role;
    }

    /** "Teacher", "Administrator" or "No access" (or "Student"). */
    public static function roleLabel(string $profile): string
    {
        return self::PROFILES[$profile] ?? ($profile === self::NO_ACCESS ? 'No access' : 'Student');
    }

    /**
     * Take away a staff account's sign-in (a teacher who left). Nothing is
     * deleted: their classes, grades and decisions stay, and choosing a role
     * again gives access back. Their rows for later school years already
     * started change too. Returns the sections they still advise.
     *
     * @return list<string>
     */
    public function removeAccess(int $id): array
    {
        $account = $this->find('staff', $id);

        if ($account === null) {
            throw new RuntimeException('Account not found.');
        }

        $this->db->prepare(
            "UPDATE staff SET profile = 'none', profile_id = NULL, updated_at = CURRENT_TIMESTAMP
            WHERE staff_id = :id OR (username = :username AND :username2 <> '' AND syear > :syear)"
        )->execute([':id' => $id, ':username' => $account['username'], ':username2' => $account['username'], ':syear' => $this->syear]);

        return array_map(static fn (array $row): string => (string) $row['section'], $this->rows(
            "SELECT DISTINCT cp.short_name AS section
            FROM course_periods cp
            JOIN courses c ON c.course_id = cp.course_id
            JOIN course_subjects cs ON cs.subject_id = c.subject_id
            WHERE cp.teacher_id = :id AND cp.syear = :syear AND cs.title = 'Advisory'
            ORDER BY 1",
            [':id' => $id, ':syear' => $this->syear]
        ));
    }

    /**
     * Switch a staff account between Teacher and Administrator. profile_id
     * follows, so RosarioSIS gives the same permissions as the new app.
     */
    public function changeRole(int $id, string $profile): void
    {
        if (!isset(self::PROFILES[$profile])) {
            throw new RuntimeException('Please choose Teacher or Administrator.');
        }

        if ($this->find('staff', $id) === null) {
            throw new RuntimeException('Account not found.');
        }

        $this->db->prepare(
            'UPDATE staff SET profile = :profile, profile_id = (SELECT min(id) FROM user_profiles WHERE profile = :profile2),
                updated_at = CURRENT_TIMESTAMP
            WHERE staff_id = :id AND syear = :syear'
        )->execute([':profile' => $profile, ':profile2' => $profile, ':id' => $id, ':syear' => $this->syear]);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{first_name:string, last_name:string, username:string, profile:string}
     */
    public static function staffForm(array $post): array
    {
        $field = static fn (string $key): string => isset($post[$key]) && is_string($post[$key]) ? trim($post[$key]) : '';

        return [
            'first_name' => $field('first_name'),
            'last_name' => $field('last_name'),
            'username' => $field('username'),
            'profile' => $field('profile'),
        ];
    }

    /**
     * @param array<string,string> $form
     * @return list<string>
     */
    public function validateStaff(array $form): array
    {
        $errors = [];

        foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $key => $label) {
            if ($form[$key] === '' || mb_strlen($form[$key]) > StudentDirectory::NAME_MAX) {
                $errors[] = $label . ' is required (at most ' . StudentDirectory::NAME_MAX . ' characters).';
            }
        }

        if (!isset(self::PROFILES[$form['profile']])) {
            $errors[] = 'Please choose Teacher or Administrator.';
        }

        $errors = array_merge($errors, $this->validateUsername($form['username']));

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function validateUsername(string $username): array
    {
        if (!preg_match(self::USERNAME_PATTERN, $username)) {
            return ['The username must be 3 to 50 letters, numbers, dots, dashes or underscores.'];
        }

        if ($this->usernameTaken($username)) {
            return ['That username is already used. Please choose another.'];
        }

        return [];
    }

    /**
     * Creates a teacher or admin account at the given school.
     *
     * @param array<string,string> $form A form that passed validateStaff().
     * @return int The new staff id.
     */
    public function createStaff(array $form, string $password, int $schoolId): int
    {
        $statement = $this->db->prepare(
            "INSERT INTO staff (syear, current_school_id, first_name, last_name, username, password, profile, schools, profile_id)
            VALUES (:syear, :school, :first, :last, :username, :hash, :profile, :schools,
                (SELECT min(id) FROM user_profiles WHERE profile = :profile2))
            RETURNING staff_id"
        );
        $statement->execute([
            ':syear' => $this->syear,
            ':school' => $schoolId,
            ':first' => $form['first_name'],
            ':last' => $form['last_name'],
            ':username' => $form['username'],
            ':hash' => password_hash($password, PASSWORD_DEFAULT),
            ':profile' => $form['profile'],
            ':profile2' => $form['profile'],
            ':schools' => ',' . $schoolId . ',',
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Usernames are unique across this year's staff and all students
     * (as RosarioSIS requires), ignoring case like the sign-in does.
     */
    private function usernameTaken(string $username): bool
    {
        return $this->rows(
            'SELECT 1 FROM staff WHERE UPPER(username) = UPPER(:u1) AND syear = :syear
            UNION ALL SELECT 1 FROM students WHERE UPPER(username) = UPPER(:u2) LIMIT 1',
            [':u1' => $username, ':u2' => $username, ':syear' => $this->syear]
        ) !== [];
    }

    private function nameFilter(string $query): string
    {
        return $query === '' ? '' : ' AND (last_name ILIKE :q1 OR first_name ILIKE :q2 OR username ILIKE :q3)';
    }

    /**
     * @return array<string,string>
     */
    private function nameParams(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $like = '%' . addcslashes($query, '%_\\') . '%';

        return [':q1' => $like, ':q2' => $like, ':q3' => $like];
    }

    /**
     * @param array<string,mixed> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }
}
