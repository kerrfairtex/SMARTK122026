<?php

declare(strict_types=1);

namespace SmartCampus\App;

final class LoginResult
{
    public const OK = 'ok';
    public const FAILED = 'failed';
    public const BLOCKED = 'blocked';
    public const PARENT = 'parent';
    public const INACTIVE = 'inactive';

    /**
     * @param array{id:int, role:string, username:string, first_name:string}|null $user
     */
    private function __construct(
        public readonly string $status,
        public readonly ?array $user = null
    ) {
    }

    /**
     * @param array{id:int, role:string, username:string, first_name:string} $user
     */
    public static function ok(array $user): self
    {
        return new self(self::OK, $user);
    }

    public static function refused(string $status): self
    {
        return new self($status);
    }

    /** Message shown on the login form; one text for unknown user and wrong password. */
    public function message(): string
    {
        return match ($this->status) {
            self::OK => '',
            self::BLOCKED => 'Too many failed sign-in attempts. Please try again in 10 minutes.',
            self::PARENT => 'Parent accounts can no longer sign in here. Please contact the school office.',
            self::INACTIVE => 'This account is not active. Please contact the school office.',
            default => 'That username and password do not match. Check them and try again.',
        };
    }
}
