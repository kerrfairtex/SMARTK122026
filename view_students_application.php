<?php
/**
 * View Students Application - Teacher/Admin Login Card
 *
 * Shows a login card styled after the SMARTCAMPUS-K12 design system.
 * Authenticates against the RosarioSIS staff table (teacher/admin profiles only).
 * On success: redirects to dashboard.php
 * On failure: shows error message.
 *
 * @package SmartCampus
 */

declare(strict_types=1);

require_once __DIR__ . '/database.inc.php';
require_once __DIR__ . '/Warehouse.php';

// Security headers
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://accounts.google.com https://apis.google.com https://www.googletagmanager.com https://www.google-analytics.com https://ssl.google-analytics.com https://cdn.ampproject.org; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none';");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// If already authenticated as teacher or admin, redirect to dashboard
if (isset($_SESSION['STAFF_ID']) && in_array($_SESSION['PROFILE'] ?? '', ['admin', 'teacher'])) {
    header('Location: dashboard.php');
    exit;
}

/**
 * Client IP, as RosarioSIS core login does (index.php): the first
 * X-Forwarded-For entry when it is a valid IP (Render runs behind a proxy),
 * else REMOTE_ADDR. It can be forged, so bans also count per username.
 */
function staff_login_client_ip(): string
{
    $forwarded = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);

    return filter_var($forwarded, FILTER_VALIDATE_IP) ? $forwarded : (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * Too many failed logins in the last 10 minutes, from this IP + browser or
 * for this username. Shares access_log and the FAILED_LOGIN_LIMIT setting
 * with the core login, so attempts on either page count together.
 */
function staff_login_is_banned($conn, string $ip, string $user_agent, string $username): bool
{
    $limit = (int)Config('FAILED_LOGIN_LIMIT') ?: 30;

    $result = pg_query_params(
        $conn,
        "SELECT
            COUNT(*) FILTER (WHERE status = 'B' AND ip_address = $1 AND user_agent = $2) AS banned,
            COUNT(*) FILTER (WHERE (status IS NULL OR status = 'B') AND ip_address = $1 AND user_agent = $2) AS by_client,
            COUNT(*) FILTER (WHERE (status IS NULL OR status = 'B') AND UPPER(username) = UPPER($3)) AS by_username
        FROM access_log
        WHERE created_at > CURRENT_TIMESTAMP - INTERVAL '10 minutes'",
        [$ip, $user_agent, $username]
    );
    $counts = $result ? pg_fetch_assoc($result) : false;

    // Fail closed: if the check itself fails, do not allow unlimited guesses.
    if (!$counts) {
        return true;
    }

    return (int)$counts['banned'] > 0
        || (int)$counts['by_client'] >= $limit
        || (int)$counts['by_username'] >= $limit;
}

/**
 * Record the attempt in access_log (Users > Access Log), like the core login.
 * Status: 'Y' success, NULL failed, 'B' banned.
 */
function staff_login_record($conn, string $username, string $profile, string $ip, string $user_agent, ?string $status): void
{
    pg_query_params(
        $conn,
        'INSERT INTO access_log (syear, username, profile, ip_address, user_agent, status)
        VALUES ($1, $2, $3, $4, $5, $6)',
        [Config('SYEAR'), mb_substr($username, 0, 100), $profile, $ip, $user_agent, $status]
    );
}

$login_error = '';

// One message for unknown user and wrong password, so usernames can't be probed.
const STAFF_LOGIN_FAILED = 'Invalid username or password.';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['username'], $_POST['password'])) {
    $username = trim((string)$_POST['username']);
    $password = (string)$_POST['password'];

    if (empty($_SESSION['token']) || !hash_equals($_SESSION['token'], (string)($_POST['token'] ?? ''))) {
        // Missing or stale CSRF token: not a guess, so not counted as a failed login.
        $login_error = 'Your session expired. Please sign in again.';
    } elseif ($username === '' || $password === '') {
        $login_error = 'Please enter both username and password.';
    } else {
        try {
            $conn = db_start(false);
            if ($conn === false) {
                throw new Exception('Database unavailable');
            }

            $ip = staff_login_client_ip();
            $user_agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

            $banned = staff_login_is_banned($conn, $ip, $user_agent, $username);

            if ($banned) {
                staff_login_record($conn, $username, '', $ip, $user_agent, 'B');
                $login_error = 'Too many failed login attempts. Please try again in 10 minutes.';
            }

            // Admin and teacher accounts of the current school year only, like the core login.
            $sql = "SELECT s.STAFF_ID, s.USERNAME, s.PASSWORD, s.PROFILE
                    FROM staff s
                    WHERE UPPER(s.USERNAME) = UPPER($1)
                    AND s.SYEAR = $2
                    AND s.PROFILE IN ('admin', 'teacher')";
            $result = $banned ? false : pg_query_params($conn, $sql, [$username, Config('SYEAR')]);
            $staff = $result ? pg_fetch_assoc($result) : false;

            // Verify password using RosarioSIS-compatible hash verification
            $pwd = $staff ? ($staff['PASSWORD'] ?? $staff['password'] ?? '') : '';
            $verified = $staff && $pwd !== '' && (function_exists('match_password')
                ? match_password($pwd, $password)
                : hash_equals($pwd, crypt($password, $pwd)));

            if ($banned) {
                // Message set above; the password is not checked while banned.
            } elseif (!$verified) {
                staff_login_record($conn, $username, '', $ip, $user_agent, null);
                pg_query_params(
                    $conn,
                    'UPDATE staff SET failed_login = COALESCE(failed_login, 0) + 1
                    WHERE UPPER(username) = UPPER($1) AND syear = $2',
                    [$username, Config('SYEAR')]
                );
                $login_error = STAFF_LOGIN_FAILED;
            } else {
                $profile = (string)($staff['PROFILE'] ?? $staff['profile'] ?? '');
                staff_login_record($conn, $username, $profile, $ip, $user_agent, 'Y');
                session_regenerate_id(true);
                $staffId = $staff['STAFF_ID'] ?? $staff['staff_id'] ?? $staff['STAFFID'] ?? null;
                $_SESSION['STAFF_ID'] = $staffId ? (int)$staffId : 0;
                $_SESSION['USERNAME'] = $staff['USERNAME'] ?? $staff['username'] ?? '';
                $_SESSION['PROFILE'] = $profile;
                $_SESSION['LAST_LOGIN'] = date('Y-m-d H:i:s');
                $_SESSION['FAILED_LOGIN'] = null;

                pg_query_params(
                    $conn,
                    'UPDATE staff SET last_login = CURRENT_TIMESTAMP, failed_login = NULL
                    WHERE staff_id = $1',
                    [$_SESSION['STAFF_ID']]
                );

                // Ensure school context is available
                if (!isset($_SESSION['UserSchool'])) {
                    $_SESSION['UserSchool'] = DBGetOne("SELECT id FROM schools LIMIT 1");
                }
                if (!isset($_SESSION['UserSyear'])) {
                    $_SESSION['UserSyear'] = Config('SYEAR');
                }

                // Redirect to dashboard
                header('Location: dashboard.php');
                exit;
            }
        } catch (Exception $e) {
            $login_error = 'Login temporarily unavailable. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <!-- build: 220019fc2 2026-08-29T08:46:36.167Z -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Staff sign in — SmartCampus K12</title>
  <link rel="icon" href="favicon.ico" sizes="32x32">
  <link rel="icon" href="apple-touch-icon.png" sizes="128x128">
  <link rel="canonical" href="https://smartcampk12.onrender.com/view_students_application.php">
  <link rel="stylesheet" href="/css/tokens.css">
  <link rel="stylesheet" href="/css/base.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
  <style>

    /* Colors and fonts come from /css/tokens.css; only panel shades are local. */
    :root {
      --panel: #0F1D2C;
      --border: #1F3247;
      --text: var(--sand);
      --muted: #9DB0B4;
    }
    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: var(--space-3);
      font-family: var(--font-body);
      background: var(--ink-deep);
      color: var(--text);
    }
    .login-card {
      width: 100%;
      max-width: 380px;
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 14px;
      padding: 2.5rem 2rem;
      box-shadow: var(--elev-3);
    }
    .brand-row {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 1.5rem;
      justify-content: center;
    }
    .brand-mark {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background: var(--sun-gold);
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }
    .brand-mark span {
      font-family: var(--font-utility, monospace);
      font-weight: 600;
      font-size: 14px;
      color: var(--ink-deep);
    }
    .brand-name {
      font-weight: 600;
      font-size: 1rem;
      color: var(--sand);
    }
    .login-card h1 {
      font-size: 1.1rem;
      margin: 0 0 0.5rem;
      font-weight: 600;
      color: var(--sand);
      text-align: center;
    }
    .login-card p {
      font-size: 0.85rem;
      color: var(--muted, #8B9096);
      margin: 0 0 1.5rem;
      text-align: center;
    }
    .field {
      margin-bottom: 1.25rem;
    }
    .field label {
      display: block;
      font-size: 0.75rem;
      color: var(--muted, #8B9096);
      margin-bottom: 0.5rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }
    .field input {
      width: 100%;
      background: var(--ink-deep);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 0.75rem 1rem;
      color: var(--text);
      font-size: 0.95rem;
      transition: border-color 0.2s;
    }
    .field input:focus {
      outline: none;
      border-color: var(--sun-gold);
    }
    .btn-login {
      width: 100%;
      background: var(--sun-gold);
      color: var(--ink-deep);
      border: none;
      border-radius: 8px;
      padding: 0.75rem 1rem;
      font-weight: 600;
      font-size: 0.9rem;
      cursor: pointer;
      transition: opacity 0.2s;
    }
    .btn-login:hover { opacity: 0.9; }
    .error-msg {
      color: var(--reef-coral);
      font-size: 0.8rem;
      margin-bottom: 1rem;
      text-align: center;
    }
    .back-link {
      display: block;
      text-align: center;
      margin-top: 1.5rem;
      font-size: 0.8rem;
      color: var(--muted, #8B9096);
    }
    .back-link:hover { color: var(--sand); }
  </style>
</head>
<body>
  <div class="login-card">
    <div class="brand-row">
      <div class="brand-mark"><span>SK</span></div>
      <div class="brand-name">SmartCampus K12</div>
    </div>
    <h1>Staff sign in</h1>
    <p>For school administrators and teachers.</p>

    <?php if (!empty($login_error)): ?>
      <div class="error-msg"><?= htmlspecialchars($login_error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'] ?? '', ENT_QUOTES) ?>">
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required autofocus autocomplete="username">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required autocomplete="current-password">
      </div>
      <button type="submit" class="btn-login">Login</button>
    </form>



    <a href="/" class="back-link">&larr; Back to Home</a>
  </div>
</body>
</html>