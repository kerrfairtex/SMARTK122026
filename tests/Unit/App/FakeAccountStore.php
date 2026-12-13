<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use SmartCampus\App\AccountStore;

/**
 * In-memory accounts for testing the sign-in rules without a database.
 */
final class FakeAccountStore implements AccountStore
{
    /** @var array<string, array{id:int, username:string, password:string, profile:string, first_name:string}> */
    public array $staff = [];

    /** @var array<string, array{id:int, username:string, password:string, first_name:string}> */
    public array $students = [];

    /** @var array<string, array{id:int, username:string, password:string, first_name:string, syear:int, starts:string, starts_later:bool}> */
    public array $upcoming = [];

    /** @var list<array{username:string, profile:string, status:?string}> */
    public array $attempts = [];

    /** @var list<string> */
    public array $failedUsernames = [];

    /** @var list<array{role:string, id:int}> */
    public array $successes = [];

    /** @var array{banned:int, by_client:int, by_username:int} */
    public array $failures = ['banned' => 0, 'by_client' => 0, 'by_username' => 0];

    public int $limit = 3;

    public function findStaff(string $username, int $syear): ?array
    {
        return $this->staff[strtoupper($username)] ?? null;
    }

    public function findActiveStudent(string $username, int $syear): ?array
    {
        return $this->students[strtoupper($username)] ?? null;
    }

    public function findUpcomingStudent(string $username, int $syear): ?array
    {
        return $this->upcoming[strtoupper($username)] ?? null;
    }

    public function recentFailures(string $ip, string $userAgent, string $username): array
    {
        return $this->failures;
    }

    public function failedLoginLimit(): int
    {
        return $this->limit;
    }

    public function recordAttempt(
        int $syear,
        string $username,
        string $profile,
        string $ip,
        string $userAgent,
        ?string $status
    ): void {
        $this->attempts[] = ['username' => $username, 'profile' => $profile, 'status' => $status];
    }

    public function markFailed(string $username, int $syear): void
    {
        $this->failedUsernames[] = $username;
    }

    public function markSuccess(string $role, int $id): void
    {
        $this->successes[] = ['role' => $role, 'id' => $id];
    }
}
