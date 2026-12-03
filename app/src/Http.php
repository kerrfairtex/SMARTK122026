<?php

declare(strict_types=1);

namespace SmartCampus\App;

final class Http
{
    public static function sendSecurityHeaders(): void
    {
        header(
            "Content-Security-Policy: default-src 'self'; script-src 'none'; "
            . "style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; "
            . "img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; "
            . "base-uri 'none'; object-src 'none'"
        );
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        // Pages show personal records: never keep them in shared caches.
        header('Cache-Control: no-store');
    }

    public static function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }

    /**
     * Client IP, as the RosarioSIS login does: the first X-Forwarded-For
     * entry when it is a valid IP (Render runs behind a proxy), else
     * REMOTE_ADDR. It can be forged, so failed logins also count per username.
     *
     * @param array<string,mixed> $server
     */
    public static function clientIp(array $server): string
    {
        $forwarded = trim(explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);

        return filter_var($forwarded, FILTER_VALIDATE_IP)
            ? $forwarded
            : (string) ($server['REMOTE_ADDR'] ?? '');
    }

    /**
     * School year used by the RosarioSIS login (DefaultSyear, set from DEFAULT_SYEAR).
     */
    public static function schoolYear(): int
    {
        $year = (int) getenv('DEFAULT_SYEAR');

        return $year > 0 ? $year : (int) date('Y');
    }
}
