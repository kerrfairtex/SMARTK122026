<?php

declare(strict_types=1);

namespace SmartCampus\App;

/**
 * The app's own session cookie, separate from RosarioSIS's, so both
 * systems can be used side by side during the move.
 */
final class Session
{
    public const NAME = 'SMARTCAMPUS';

    /** Sign out after this long without activity. */
    public const IDLE_SECONDS = 7200;

    /**
     * @param array<string,mixed> $server
     */
    public static function start(array $server): void
    {
        ini_set('session.use_strict_mode', '1');
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/app/',
            'secure' => self::isHttps($server),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $lastSeen = (int) ($_SESSION['last_seen'] ?? $now);

        if (isset($_SESSION['user']) && $now - $lastSeen > self::IDLE_SECONDS) {
            $_SESSION = [];
            session_regenerate_id(true);
        }

        $_SESSION['last_seen'] = $now;
    }

    /**
     * New session id on sign-in, so an id set before sign-in can't be reused.
     *
     * @param array{id:int, role:string, username:string, first_name:string} $user
     */
    public static function signIn(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = $user;
        unset($_SESSION['csrf']);
    }

    public static function signOut(): void
    {
        $_SESSION = [];
        $params = session_get_cookie_params();
        setcookie(self::NAME, '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }

    /**
     * Render terminates TLS in front of Apache, so also trust its forwarded header.
     *
     * @param array<string,mixed> $server
     */
    public static function isHttps(array $server): bool
    {
        return (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
            || strtolower((string) ($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}
