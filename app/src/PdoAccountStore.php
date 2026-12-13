<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PDO;

final class PdoAccountStore implements AccountStore
{
    /** Same default as the RosarioSIS login (config FAILED_LOGIN_LIMIT). */
    private const DEFAULT_FAILED_LOGIN_LIMIT = 30;

    public function __construct(private readonly PDO $db)
    {
    }

    public function findStaff(string $username, int $syear): ?array
    {
        $row = $this->one(
            'SELECT staff_id, username, password, profile, first_name
            FROM staff
            WHERE UPPER(username) = UPPER(:username) AND syear = :syear
            LIMIT 1',
            [':username' => $username, ':syear' => $syear]
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['staff_id'],
            'username' => (string) $row['username'],
            'password' => (string) $row['password'],
            'profile' => (string) $row['profile'],
            'first_name' => (string) $row['first_name'],
        ];
    }

    public function findUpcomingStudent(string $username, int $syear): ?array
    {
        $row = $this->one(
            'SELECT s.student_id, s.username, s.password, s.first_name, se.syear, se.start_date,
                se.start_date > CURRENT_DATE AS starts_later
            FROM students s
            JOIN student_enrollment se ON se.student_id = s.student_id
            WHERE UPPER(s.username) = UPPER(:username)
            AND se.start_date IS NOT NULL
            AND (se.syear > :syear OR (se.syear = :syear2 AND se.start_date > CURRENT_DATE))
            AND (se.end_date IS NULL OR se.end_date >= se.start_date)
            ORDER BY se.syear, se.start_date
            LIMIT 1',
            [':username' => $username, ':syear' => $syear, ':syear2' => $syear]
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['student_id'],
            'username' => (string) $row['username'],
            'password' => (string) ($row['password'] ?? ''),
            'first_name' => (string) $row['first_name'],
            'syear' => (int) $row['syear'],
            'starts' => (string) $row['start_date'],
            'starts_later' => $row['starts_later'] === true || $row['starts_later'] === 't',
        ];
    }

    public function findActiveStudent(string $username, int $syear): ?array
    {
        $row = $this->one(
            'SELECT s.student_id, s.username, s.password, s.first_name
            FROM students s
            JOIN student_enrollment se ON se.student_id = s.student_id
            WHERE UPPER(s.username) = UPPER(:username)
            AND se.syear = :syear
            AND CURRENT_DATE >= se.start_date
            AND (se.end_date IS NULL OR CURRENT_DATE <= se.end_date)
            LIMIT 1',
            [':username' => $username, ':syear' => $syear]
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['student_id'],
            'username' => (string) $row['username'],
            'password' => (string) $row['password'],
            'first_name' => (string) $row['first_name'],
        ];
    }

    public function recentFailures(string $ip, string $userAgent, string $username): array
    {
        $row = $this->one(
            "SELECT
                COUNT(*) FILTER (WHERE status = 'B' AND ip_address = :ip1 AND user_agent = :ua1) AS banned,
                COUNT(*) FILTER (WHERE (status IS NULL OR status = 'B') AND ip_address = :ip2 AND user_agent = :ua2) AS by_client,
                COUNT(*) FILTER (WHERE (status IS NULL OR status = 'B') AND UPPER(username) = UPPER(:username)) AS by_username
            FROM access_log
            WHERE created_at > CURRENT_TIMESTAMP - INTERVAL '10 minutes'",
            [':ip1' => $ip, ':ua1' => $userAgent, ':ip2' => $ip, ':ua2' => $userAgent, ':username' => $username]
        );

        return [
            'banned' => (int) ($row['banned'] ?? 0),
            'by_client' => (int) ($row['by_client'] ?? 0),
            'by_username' => (int) ($row['by_username'] ?? 0),
        ];
    }

    public function failedLoginLimit(): int
    {
        $row = $this->one(
            "SELECT config_value FROM config WHERE school_id = 0 AND title = 'FAILED_LOGIN_LIMIT' LIMIT 1",
            []
        );
        $limit = (int) ($row['config_value'] ?? 0);

        return $limit > 0 ? $limit : self::DEFAULT_FAILED_LOGIN_LIMIT;
    }

    public function recordAttempt(
        int $syear,
        string $username,
        string $profile,
        string $ip,
        string $userAgent,
        ?string $status
    ): void {
        $this->db->prepare(
            'INSERT INTO access_log (syear, username, profile, ip_address, user_agent, status)
            VALUES (:syear, :username, :profile, :ip, :ua, :status)'
        )->execute([
            ':syear' => $syear,
            ':username' => mb_substr($username, 0, 100),
            ':profile' => $profile,
            ':ip' => mb_substr($ip, 0, 50),
            ':ua' => $userAgent,
            ':status' => $status,
        ]);
    }

    public function markFailed(string $username, int $syear): void
    {
        $this->db->prepare(
            'UPDATE staff SET failed_login = COALESCE(failed_login, 0) + 1
            WHERE UPPER(username) = UPPER(:username) AND syear = :syear'
        )->execute([':username' => $username, ':syear' => $syear]);

        $this->db->prepare(
            'UPDATE students SET failed_login = COALESCE(failed_login, 0) + 1
            WHERE UPPER(username) = UPPER(:username)'
        )->execute([':username' => $username]);
    }

    public function markSuccess(string $role, int $id): void
    {
        $sql = $role === Roles::STUDENT
            ? 'UPDATE students SET last_login = CURRENT_TIMESTAMP, failed_login = NULL WHERE student_id = :id'
            : 'UPDATE staff SET last_login = CURRENT_TIMESTAMP, failed_login = NULL WHERE staff_id = :id';

        $this->db->prepare($sql)->execute([':id' => $id]);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>|null
     */
    private function one(string $sql, array $params): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }
}
