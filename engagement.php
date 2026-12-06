<?php
/**
 * Page Engagement Signal Endpoint (PR-4, non-destructive)
 *
 * Receives a single POST from the public landing page when a visitor
 * scrolls a section into view for the first time in a session. Writes
 * one row to the school access_log with status='scroll:<section>'.
 * The existing access_log table already receives login events from the
 * SIS portal; engagement rows are distinguishable by the 'scroll:' prefix
 * on status.
 *
 * Endpoint: POST /engagement.php
 *   Body:  { "section": "<section-id>", "duration": <int-ms-optional> }
 *   Reply: { "ok": true } on success
 *
 * Privacy:
 *   - No cookies set, no fingerprinting, no third-party calls.
 *   - IP recorded as-is (server logs already do this).
 *   - Rate limit: 1 row per (section, IP) per hour, checked in access_log.
 */

require_once __DIR__ . '/public_bootstrap.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');

function db_conn() {
    static $c = null;
    if ($c === null) {
        $c = db_start(false);
        if ($c === false) {
            throw new Exception('db');
        }
    }
    return $c;
}

function engagement_reply($code, $payload) {
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

/**
 * Rate limit kept in access_log: PHP keeps no memory between requests, so
 * this IP already has a row for this section (with or without a ":<ms>"
 * duration suffix) within the last hour.
 */
function engagement_recently_logged($conn, string $ip, string $status): bool {
    $res = @pg_query_params(
        $conn,
        "SELECT 1 FROM kerrfairtex.access_log
         WHERE ip_address = $1
           AND (status = $2 OR left(status, length($2) + 1) = $2 || ':')
           AND created_at > now() - interval '1 hour'
         LIMIT 1",
        [$ip, $status]
    );
    return $res !== false && pg_fetch_row($res) !== false;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// PR-3: contact_click beacon (?action=contact_click&channel=viber|whatsapp)
// Writes a single row to access_log with status='contact_click:<channel>'.
// This is the read-only beacon used by the floating Viber/WhatsApp button
// to surface channel-level analytics in the admin snapshot.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'contact_click') {
    $channel = strtolower(preg_replace('/[^a-z]/', '', (string)($_GET['channel'] ?? '')));
    if (!in_array($channel, ['viber', 'whatsapp', 'sms', 'email'], true)) {
        $channel = 'unknown';
    }
    try {
        $conn = db_conn();
        $ip_esc = pg_escape_string($conn, substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 50));
        $ua_esc = pg_escape_string($conn, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500));
        @pg_query(
            $conn,
            "INSERT INTO kerrfairtex.access_log
                (syear, username, profile, ip_address, user_agent, status, created_at, updated_at)
             VALUES (2026, '', '', '$ip_esc', '$ua_esc', '" .
                pg_escape_string($conn, 'contact_click:' . $channel) . "', now(), now())"
        );
        header('Content-Type: image/gif');
        // 1x1 transparent GIF, 43 bytes
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    } catch (Throwable $t) { /* silent */ }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    engagement_reply(405, ['error' => 'Method not allowed']);
}

$raw = file_get_contents('php://input');
if (!$raw) {
    engagement_reply(400, ['error' => 'Empty body']);
}
$data = json_decode($raw, true);
if (!is_array($data)) {
    engagement_reply(400, ['error' => 'Invalid JSON']);
}

$section_raw = isset($data['section']) ? (string)$data['section'] : '';
$section     = strtolower(preg_replace('/[^a-z0-9_-]/', '', $section_raw));
$section     = substr($section, 0, 64);
$duration    = isset($data['duration']) ? max(0, min(86400000, (int)$data['duration'])) : 0;  // clamp to <=24h

if ($section === '') {
    engagement_reply(400, ['error' => 'Missing section']);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

try {
    $conn = db_conn();
} catch (Throwable $t) {
    engagement_reply(503, ['error' => 'Database unavailable']);
}

if (engagement_recently_logged($conn, substr($ip, 0, 50), 'scroll:' . $section)) {
    engagement_reply(429, ['error' => 'rate-limited']);
}

$syear  = 2026;  // Engagement events are landing-page-aggregate; not bound to a single syear.
$ua     = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
$status = 'scroll:' . $section . ($duration > 0 ? ':' . $duration : '');

$res = @pg_query_params(
    $conn,
    "INSERT INTO kerrfairtex.access_log
     (syear, username, profile, ip_address, user_agent, status, created_at, updated_at)
     VALUES ($1, '', '', $2, $3, $4, now(), now())",
    [$syear, substr($ip, 0, 50), substr($ua, 0, 500), $status]
);
if (!$res) {
    engagement_reply(500, ['error' => 'Write failed']);
}

engagement_reply(200, ['ok' => true]);
