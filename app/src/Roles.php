<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Who can sign in. Parent accounts are not part of the new app.
 */
final class Roles
{
    public const ADMIN = 'admin';
    public const TEACHER = 'teacher';
    public const STUDENT = 'student';

    public const ALL = [self::ADMIN, self::TEACHER, self::STUDENT];

    /** RosarioSIS staff profiles that may sign in. */
    public const STAFF = [self::ADMIN, self::TEACHER];

    public static function label(string $role): string
    {
        return match ($role) {
            self::ADMIN => 'Registrar / Admin',
            self::TEACHER => 'Teacher',
            self::STUDENT => 'Student',
            default => '',
        };
    }
}
