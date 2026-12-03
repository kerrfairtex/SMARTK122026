<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Where login accounts and login attempts are stored.
 *
 * PdoAccountStore reads the existing RosarioSIS tables (staff, students,
 * student_enrollment, access_log, config), so everyone keeps their
 * username and password.
 */
interface AccountStore
{
    /**
     * Staff account for the school year.
     *
     * @return array{id:int, username:string, password:string, profile:string, first_name:string}|null
     */
    public function findStaff(string $username, int $syear): ?array;

    /**
     * Student account with an enrollment active today in the school year.
     *
     * @return array{id:int, username:string, password:string, first_name:string}|null
     */
    public function findActiveStudent(string $username, int $syear): ?array;

    /**
     * Login attempts in the last 10 minutes.
     *
     * @return array{banned:int, by_client:int, by_username:int}
     */
    public function recentFailures(string $ip, string $userAgent, string $username): array;

    public function failedLoginLimit(): int;

    /**
     * @param string|null $status 'Y' success, null failed, 'B' blocked.
     */
    public function recordAttempt(
        int $syear,
        string $username,
        string $profile,
        string $ip,
        string $userAgent,
        ?string $status
    ): void;

    public function markFailed(string $username, int $syear): void;

    /**
     * @param string $role 'admin', 'teacher' or 'student'.
     */
    public function markSuccess(string $role, int $id): void;
}
