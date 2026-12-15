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

    /**
     * Send a generated file (e.g. a CSV export) as an attachment.
     */
    public static function download(string $name, string $type, string $body): never
    {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?: 'download';
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . strlen($body));
        echo $body;
        exit;
    }

    public static function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }

    /**
     * The visitor's IP, for rate limits and the sign-in log.
     *
     * Render runs behind Cloudflare, which sets CF-Connecting-IP (or
     * True-Client-IP) itself, so a visitor can't fake it. X-Forwarded-For
     * can be faked: Render's proxy adds to what the visitor sent, so only its
     * LAST entry (added by the proxy) is used, and only when the Cloudflare
     * headers are missing. Failed sign-ins also count per username.
     *
     * @param array<string,mixed> $server
     */
    public static function clientIp(array $server): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP'] as $header) {
            $ip = trim((string) ($server[$header] ?? ''));
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        $forwarded = explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''));
        $last = trim((string) end($forwarded));

        return filter_var($last, FILTER_VALIDATE_IP) ? $last : (string) ($server['REMOTE_ADDR'] ?? '');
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
