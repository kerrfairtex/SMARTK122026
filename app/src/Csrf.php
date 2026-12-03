<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * One token per session, sent with every form.
 */
final class Csrf
{
    public const FIELD = 'csrf';

    private const SESSION_KEY = 'csrf';

    /**
     * @param array<string,mixed> $session
     */
    public static function token(array &$session): string
    {
        if (empty($session[self::SESSION_KEY]) || !is_string($session[self::SESSION_KEY])) {
            $session[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $session[self::SESSION_KEY];
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $post
     */
    public static function isValid(array $session, array $post): bool
    {
        $expected = $session[self::SESSION_KEY] ?? '';
        $supplied = $post[self::FIELD] ?? '';

        return is_string($expected) && is_string($supplied)
            && $expected !== '' && hash_equals($expected, $supplied);
    }
}
