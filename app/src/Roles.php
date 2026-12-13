<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * Who can sign in: admins, teachers and students. There is no parent role;
 * parents and guardians apply for enrollment on the public site.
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
