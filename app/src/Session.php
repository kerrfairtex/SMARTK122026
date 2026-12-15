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

        if (self::expireIdle($_SESSION, time())) {
            session_regenerate_id(true);
        }
    }

    /**
     * Signs out a user idle for more than IDLE_SECONDS, leaving a note so
     * the sign-in page can say why. True when it did.
     *
     * @param array<string,mixed> $session
     */
    public static function expireIdle(array &$session, int $now): bool
    {
        $lastSeen = (int) ($session['last_seen'] ?? $now);
        $expired = isset($session['user']) && $now - $lastSeen > self::IDLE_SECONDS;

        if ($expired) {
            $session = ['signed_out_idle' => true];
        }

        $session['last_seen'] = $now;

        return $expired;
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
