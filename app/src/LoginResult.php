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
    public const NOT_YET = 'not_yet';

    /**
     * @param array{id:int, role:string, username:string, first_name:string}|null $user
     */
    private function __construct(
        public readonly string $status,
        public readonly ?array $user = null,
        private readonly ?int $upcomingYear = null,
        private readonly ?string $startsOn = null
    ) {
    }

    /**
     * A student enrolled ahead: right password, but the enrollment hasn't
     * started. $startsOn is null when the start date has passed and only the
     * school year switch is missing.
     */
    public static function notYet(int $syear, ?string $startsOn): self
    {
        return new self(self::NOT_YET, null, $syear, $startsOn);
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
            self::NOT_YET => $this->startsOn !== null
                ? 'Your enrollment starts on ' . Format::date($this->startsOn) . '. You can sign in from that day.'
                : 'Your enrollment for SY ' . $this->upcomingYear . '–' . ((int) $this->upcomingYear + 1) . " isn't open for sign-in yet. Please contact the school office.",
            default => 'That username and password do not match. Check them and try again.',
        };
    }
}
