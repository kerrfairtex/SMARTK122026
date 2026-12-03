<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;

/**
 * School-wide announcements (migration 009): shown on the homepage News &
 * Events and on the student Calendar & Announcements page. Same rules as
 * the old admin page announcements.php.
 */
final class SchoolAnnouncements
{
    public const CATEGORIES = ['news' => 'News', 'event' => 'Event', 'advisory' => 'Advisory'];
    public const TITLE_MIN = 3;
    public const TITLE_MAX = 120;
    public const BODY_MAX = 2000;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function all(): array
    {
        return $this->db->query(
            'SELECT id, title, body, category, event_date, expires_on, is_published, created_at,
                (expires_on IS NOT NULL AND expires_on < CURRENT_DATE) AS expired
            FROM announcements ORDER BY created_at DESC, id DESC LIMIT 100'
        )->fetchAll();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, title, body, category, event_date, expires_on, is_published FROM announcements WHERE id = :id'
        );
        $statement->execute([':id' => $id]);

        return $statement->fetch() ?: null;
    }

    /**
     * A form from POST values, with the body's line endings normalised.
     *
     * @param array<string,mixed> $post
     * @return array{id:int, title:string, category:string, event_date:string, expires_on:string, body:string, is_published:bool}
     */
    public static function form(array $post): array
    {
        $field = static fn (string $key): string => isset($post[$key]) && is_string($post[$key]) ? trim($post[$key]) : '';

        return [
            'id' => preg_match('/^[1-9][0-9]{0,8}$/', $field('id')) ? (int) $field('id') : 0,
            'title' => $field('title'),
            'category' => $field('category'),
            'event_date' => $field('event_date'),
            'expires_on' => $field('expires_on'),
            'body' => str_replace("\r\n", "\n", $field('body')),
            'is_published' => $field('is_published') === '1',
        ];
    }

    /**
     * @param array<string,mixed> $form
     * @return list<string>
     */
    public static function validate(array $form): array
    {
        $errors = [];
        $titleLength = mb_strlen($form['title']);

        if ($titleLength < self::TITLE_MIN || $titleLength > self::TITLE_MAX) {
            $errors[] = 'The title must be ' . self::TITLE_MIN . ' to ' . self::TITLE_MAX . ' characters.';
        }

        if ($form['body'] === '' || mb_strlen($form['body']) > self::BODY_MAX) {
            $errors[] = 'The message must be 1 to ' . self::BODY_MAX . ' characters.';
        }

        if (!isset(self::CATEGORIES[$form['category']])) {
            $errors[] = 'Please choose a category.';
        }

        foreach (['event_date' => 'The event date', 'expires_on' => 'The "hide after" date'] as $key => $label) {
            if ($form[$key] !== '' && !self::isDate($form[$key])) {
                $errors[] = $label . ' is not a valid date.';
            }
        }

        if ($form['category'] === 'event' && $form['event_date'] === '') {
            $errors[] = 'Events need an event date.';
        }

        return $errors;
    }

    /**
     * Insert, or update when the form has an id. Returns false if that id no longer exists.
     *
     * @param array<string,mixed> $form A form that passed validate().
     */
    public function save(array $form, int $staffId): bool
    {
        $params = [
            ':title' => $form['title'],
            ':body' => $form['body'],
            ':category' => $form['category'],
            ':event_date' => $form['category'] === 'event' ? $form['event_date'] : null,
            ':expires_on' => $form['expires_on'] === '' ? null : $form['expires_on'],
            ':published' => $form['is_published'] ? 'true' : 'false',
        ];

        if ($form['id'] > 0) {
            $statement = $this->db->prepare(
                'UPDATE announcements SET title = :title, body = :body, category = :category, event_date = :event_date,
                    expires_on = :expires_on, is_published = CAST(:published AS BOOLEAN), updated_at = NOW()
                WHERE id = :id'
            );
            $statement->execute($params + [':id' => $form['id']]);

            return $statement->rowCount() > 0;
        }

        $this->db->prepare(
            'INSERT INTO announcements (title, body, category, event_date, expires_on, is_published, created_by)
            VALUES (:title, :body, :category, :event_date, :expires_on, CAST(:published AS BOOLEAN), :staff)'
        )->execute($params + [':staff' => $staffId]);

        return true;
    }

    public function delete(int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM announcements WHERE id = :id');
        $statement->execute([':id' => $id]);

        return $statement->rowCount() > 0;
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
