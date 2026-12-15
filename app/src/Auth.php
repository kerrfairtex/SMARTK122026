<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Sign-in rules. Uses the same accounts, password hashes and failed-login
 * limit as the RosarioSIS login, so attempts on either page count together.
 */
final class Auth
{
    /**
     * Checked when no account has the username, so an unknown name takes as
     * long as a wrong password and response time doesn't reveal which
     * usernames exist. Same kind of hash as real accounts; its password is
     * random and was never kept.
     */
    public const DUMMY_HASH = '$6$a426fc0a4455c837$zt3QG6r.x7u0.m8XR6YnG/yWB8Jpf9mWDBVStlncufBs/EskdIbinNSrp2nbgJfMZe/qFS7UW3VdoVaOcilHg.';

    public function __construct(
        private readonly AccountStore $store,
        private readonly int $syear
    ) {
    }

    public function attempt(string $username, string $password, string $ip, string $userAgent): LoginResult
    {
        $username = trim($username);

        if ($username === '' || $password === '') {
            return LoginResult::refused(LoginResult::FAILED);
        }

        if ($this->isBlocked($ip, $userAgent, $username)) {
            $this->store->recordAttempt($this->syear, $username, '', $ip, $userAgent, 'B');
            return LoginResult::refused(LoginResult::BLOCKED);
        }

        $staff = $this->store->findStaff($username, $this->syear);

        if ($staff !== null && self::passwordMatches($staff['password'], $password)) {
            return $this->staffResult($staff, $ip, $userAgent);
        }

        $student = $this->store->findActiveStudent($username, $this->syear);

        if ($student !== null && self::passwordMatches($student['password'], $password)) {
            return $this->succeed(Roles::STUDENT, $student, $ip, $userAgent);
        }

        // Enrolled ahead (e.g. for next school year): the password is right,
        // so say when they can sign in rather than "do not match". Not counted
        // as a failure on the account.
        $upcoming = $this->store->findUpcomingStudent($username, $this->syear);

        if ($upcoming !== null && self::passwordMatches($upcoming['password'], $password)) {
            $this->store->recordAttempt($this->syear, $username, Roles::STUDENT, $ip, $userAgent, null);

            return LoginResult::notYet($upcoming['syear'], $upcoming['starts_later'] ? $upcoming['starts'] : null);
        }

        if ($staff === null && $student === null && $upcoming === null) {
            self::passwordMatches(self::DUMMY_HASH, $password);
        }

        $this->store->recordAttempt($this->syear, $username, '', $ip, $userAgent, null);
        $this->store->markFailed($username, $this->syear);

        return LoginResult::refused(LoginResult::FAILED);
    }

    /**
     * RosarioSIS stores SHA-512 crypt hashes ($6$...), which password_verify() checks.
     */
    public static function passwordMatches(string $hash, string $password): bool
    {
        return $hash !== '' && $password !== '' && password_verify($password, $hash);
    }

    private function isBlocked(string $ip, string $userAgent, string $username): bool
    {
        $limit = $this->store->failedLoginLimit();
        $counts = $this->store->recentFailures($ip, $userAgent, $username);

        return $counts['banned'] > 0
            || $counts['by_client'] >= $limit
            || $counts['by_username'] >= $limit;
    }

    /**
     * @param array{id:int, username:string, password:string, profile:string, first_name:string} $staff
     */
    private function staffResult(array $staff, string $ip, string $userAgent): LoginResult
    {
        if (in_array($staff['profile'], Roles::STAFF, true)) {
            return $this->succeed($staff['profile'], $staff, $ip, $userAgent);
        }

        // Right password, but this kind of account (e.g. an old parent
        // account) has no place in the app, which is for enrollment staff and
        // students.
        return LoginResult::refused(LoginResult::INACTIVE);
    }

    /**
     * @param array{id:int, username:string, first_name:string} $account
     */
    private function succeed(string $role, array $account, string $ip, string $userAgent): LoginResult
    {
        $this->store->recordAttempt($this->syear, $account['username'], $role, $ip, $userAgent, 'Y');
        $this->store->markSuccess($role, $account['id']);

        return LoginResult::ok([
            'id' => $account['id'],
            'role' => $role,
            'username' => $account['username'],
            'first_name' => $account['first_name'],
        ]);
    }
}
