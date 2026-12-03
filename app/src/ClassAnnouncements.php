<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;

/**
 * Announcements a teacher posts to one of their classes (migration 015).
 */
final class ClassAnnouncements
{
    public const TITLE_MAX = 120;
    public const BODY_MAX = 2000;

    public function __construct(private readonly PDO $db, private readonly int $syear)
    {
    }

    /**
     * The teacher's own posts this school year, newest first.
     *
     * @return list<array<string,mixed>>
     */
    public function byTeacher(int $staffId): array
    {
        return $this->rows(
            'SELECT a.id, a.title, a.body, a.expires_on, a.created_at, c.title AS subject, cp.short_name AS section
            FROM class_announcements a
            JOIN course_periods cp ON cp.course_period_id = a.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            WHERE a.staff_id = :staff AND cp.syear = :syear
            ORDER BY a.created_at DESC, a.id DESC
            LIMIT 100',
            [':staff' => $staffId, ':syear' => $this->syear]
        );
    }

    /**
     * Posts for the classes a student is in today, not expired.
     *
     * @return list<array<string,mixed>>
     */
    public function forStudent(int $studentId): array
    {
        return $this->rows(
            "SELECT a.title, a.body, a.created_at, c.title AS subject,
                concat_ws(' ', NULLIF(t.title, ''), t.first_name, t.last_name) AS teacher
            FROM class_announcements a
            JOIN course_periods cp ON cp.course_period_id = a.course_period_id
            JOIN courses c ON c.course_id = cp.course_id
            JOIN staff t ON t.staff_id = a.staff_id
            WHERE cp.syear = :syear
            AND (a.expires_on IS NULL OR a.expires_on >= CURRENT_DATE)
            AND a.course_period_id IN (
                SELECT s.course_period_id FROM schedule s
                WHERE s.student_id = :student AND s.syear = :syear2
                AND s.start_date <= CURRENT_DATE AND (s.end_date IS NULL OR s.end_date >= CURRENT_DATE))
            ORDER BY a.created_at DESC, a.id DESC
            LIMIT 20",
            [':syear' => $this->syear, ':syear2' => $this->syear, ':student' => $studentId]
        );
    }

    /**
     * Problems with a new post, as messages for the form. Empty when valid.
     *
     * @return list<string>
     */
    public static function validate(string $title, string $body, string $expiresOn, DateTimeImmutable $today): array
    {
        $errors = [];

        if ($title === '') {
            $errors[] = 'Please enter a title.';
        } elseif (mb_strlen($title) > self::TITLE_MAX) {
            $errors[] = 'The title can be at most ' . self::TITLE_MAX . ' characters.';
        }

        if ($body === '') {
            $errors[] = 'Please write the announcement.';
        } elseif (mb_strlen($body) > self::BODY_MAX) {
            $errors[] = 'The announcement can be at most ' . self::BODY_MAX . ' characters.';
        }

        if ($expiresOn !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiresOn);

            if (!$date || $date->format('Y-m-d') !== $expiresOn) {
                $errors[] = 'Please choose a valid "show until" date.';
            } elseif ($date < $today) {
                $errors[] = 'The "show until" date can\'t be in the past.';
            }
        }

        return $errors;
    }

    /**
     * Callers check the class belongs to the teacher first (TeacherRecords::ownedClass).
     */
    public function create(int $staffId, int $coursePeriodId, string $title, string $body, ?string $expiresOn): void
    {
        $this->db->prepare(
            'INSERT INTO class_announcements (course_period_id, staff_id, title, body, expires_on)
            VALUES (:cp, :staff, :title, :body, :expires)'
        )->execute([
            ':cp' => $coursePeriodId,
            ':staff' => $staffId,
            ':title' => $title,
            ':body' => $body,
            ':expires' => $expiresOn,
        ]);
    }

    /**
     * Deletes the post only when this teacher wrote it.
     */
    public function delete(int $staffId, int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM class_announcements WHERE id = :id AND staff_id = :staff');
        $statement->execute([':id' => $id, ':staff' => $staffId]);

        return $statement->rowCount() > 0;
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
