<?php
/**
 * Public Enrollment Application Status
 *
 * Families check their application with the reference number and the last
 * 4 digits of the guardian's mobile number (see SmartCampusStatusCheck).
 * Shows the status, the date sent, a rejection's reason, the documents the
 * school still needs and the chosen visit time: never the learner's name,
 * birth date or parent details.
 *
 * Route: /enroll_status.php (?ref=2627-0012-150310-14 fills in the reference)
 * JSON API: POST /enroll_api.php?action=status with ref and phone_last4
 */

declare(strict_types=1);

require_once __DIR__ . '/public_bootstrap.php';
require_once __DIR__ . '/ProgramFunctions/SmartCampusStatusCheck.fnc.php';
require_once __DIR__ . '/ProgramFunctions/SmartCampusVisitSlots.fnc.php';
require_once __DIR__ . '/app/src/Http.php';
require_once __DIR__ . '/app/src/Session.php';

// Security headers
header('Content-Security-Policy: default-src \'self\'; script-src \'self\'; style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com; font-src \'self\' https://fonts.gstatic.com; img-src \'self\' data:; connect-src \'self\'; frame-ancestors \'none\'; form-action \'self\'; base-uri \'self\'; object-src \'none\';');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// Database connection helper (uses existing database.inc.php bootstrap)
function db_conn() {
    static $c = null;
    if ($c === null) {
        $c = db_start(false);
        if ($c === false) {
            throw new Exception('Database unavailable');
        }
    }
    return $c;
}

// Same session and CSRF token as enroll_api.php.
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 7200,
        'path' => '/',
        'secure' => \SmartCampus\App\Session::isHttps($_SERVER),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// The digits come by POST so they stay out of addresses and logs; the
// reference may come in the link from the confirmation page.
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$ref = \SmartCampus\App\ReferenceNumber::normalize((string) ($isPost ? ($_POST['ref'] ?? '') : ($_GET['ref'] ?? '')));
$statusResult = null;
$statusError = null;
$visitNote = null;
$openSlots = [];
// A reference proved with the phone digits stays open for 30 minutes in
// this browser, so the family can pick a visit time without retyping them.
const STATUS_VERIFIED_FOR = 1800;
$now = date('Y-m-d H:i:s');

if ($isPost) {
    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        $statusError = 'This page expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'visit') {
        $verifiedAt = (int) ($_SESSION['status_verified'][$ref] ?? 0);

        if ($verifiedAt < time() - STATUS_VERIFIED_FOR) {
            $statusError = 'For your privacy, check the status again before picking a time.';
        } else {
            try {
                $statusResult = SmartCampusStatusForVerifiedRef(db_conn(), $ref);
                $choice = (string) ($_POST['slot'] ?? '');

                if ($statusResult !== null) {
                    SmartCampusBookVisitSlot(db_conn(), $statusResult['id'], $choice === 'none' ? null : (ctype_digit($choice) ? (int) $choice : 0), $now);
                    $statusResult = SmartCampusStatusForVerifiedRef(db_conn(), $ref);
                    $visitNote = $statusResult['visit'] !== null ? 'Saved. Come in on ' . $statusResult['visit'] . '.' : 'Visit time cancelled.';
                }
            } catch (RuntimeException $e) {
                // A booking problem the family can act on (e.g. the time filled up).
                $visitNote = $e->getMessage();
                try {
                    $statusResult = SmartCampusStatusForVerifiedRef(db_conn(), $ref);
                } catch (Throwable $again) {
                    error_log('[SmartCampus] visit booking: ' . $again->getMessage());
                    $statusResult = null;
                    $visitNote = null;
                    $statusError = 'Unable to save the visit time. Please try again.';
                }
            } catch (Throwable $e) {
                error_log('[SmartCampus] visit booking: ' . $e->getMessage());
                $statusError = 'Unable to save the visit time. Please try again.';
            }
        }
    } else {
        try {
            $check = SmartCampusStatusCheck(db_conn(), $ref, (string) ($_POST['phone_last4'] ?? ''), \SmartCampus\App\Http::clientIp($_SERVER));
            $statusResult = $check['application'];
            $statusError = match ($check['result']) {
                'found' => null,
                'invalid' => 'Enter the reference number, like 2627-0012-150310-14, and the last 4 digits of the guardian\'s mobile number.',
                'locked' => 'Too many tries. Please wait an hour, or contact the school office.',
                default => 'No application matches that reference number and mobile number. Check both and try again.',
            };

            if ($statusResult !== null) {
                // Keep only the latest few, so the session stays small.
                $_SESSION['status_verified'] = array_slice([$statusResult['ref'] => time()] + ($_SESSION['status_verified'] ?? []), 0, 5, true);
            }
        } catch (Throwable $e) {
            error_log('[SmartCampus] status check: ' . $e->getMessage());
            $statusError = 'Unable to check status. Please try again.';
        }
    }
}

if ($statusResult !== null && $statusResult['can_visit']) {
    try {
        $openSlots = SmartCampusOpenVisitSlots(db_conn(), $now);
    } catch (Throwable $e) {
        // The status still shows; only the time picker is left out.
        error_log('[SmartCampus] visit times: ' . $e->getMessage());
    }
}

// Map status for display. The tone picks colour + icon so a rejection
// never looks like good news; the word itself always carries the meaning.
$displayStatus = '';
$nextStep = '';
$statusTone = 'pending';
if ($statusResult) {
    $statusTone = match ($statusResult['status']) {
        'approved', 'enrolled' => 'good',
        'rejected' => 'bad',
        default => 'pending',
    };
    // The same names staff see in the app.
    $displayStatus = \SmartCampus\App\Enrollment::STATUSES[$statusResult['status']] ?? ucfirst(str_replace('_', ' ', $statusResult['status']));
    $nextStep = SmartCampusStatusNextStep($statusResult['status'], $statusResult['missing'] !== []);
}

?><!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Enrollment Status | Batu-Batu National High School</title>
  <link rel="canonical" href="https://smartcampk12.onrender.com/enroll_status.php">
  <meta name="description" content="Check your enrollment application at Batu-Batu National High School with the reference number and the guardian's mobile number.">
  <meta property="og:title" content="Check enrollment status | Batu-Batu National High School">
  <meta property="og:description" content="Check your application with the reference number and the last 4 digits of the guardian's mobile number.">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://smartcampk12.onrender.com/enroll_status.php">
  <meta property="og:image" content="https://smartcampk12.onrender.com/assets/images/og-seal-1200x630.jpg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="The seal of Batu-Batu National High School.">
  <meta property="og:site_name" content="SmartCampus K-12">
  <meta property="og:locale" content="en_PH">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="stylesheet" href="/css/tokens.css">
  <link rel="stylesheet" href="/css/page.css?v=<?= substr((string) md5_file(__DIR__ . '/public/css/page.css'), 0, 8) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Inter:wght@400;600&display=swap" rel="stylesheet">
  <style>
    /* Status check: a plain form on the page; the answer in a white card. */
    .status-check { margin-bottom: var(--space-4); }
    .form-field { margin-bottom: var(--space-4); }
    label { display: block; font-weight: 600; margin-bottom: var(--space-1); }
    input[type="text"], select { width: 100%; min-height: 44px; padding: 0 var(--space-3); border: 1px solid var(--line-strong); border-radius: var(--radius-2); background: var(--surface); color: var(--ink); font: 1rem var(--font-body); }
    input[type="text"] { font-variant-numeric: tabular-nums; }
    .input-short { max-width: 8ch; }
    .hint { margin: var(--space-1) 0 0; font-size: 0.875rem; color: var(--muted); }
    .error { margin: var(--space-3) 0 0; padding-left: var(--space-2); border-left: 4px solid var(--danger); color: var(--danger); font-weight: 600; }
    .result dl { margin: 0; }
    .result dt { margin-top: var(--space-3); color: var(--muted); font-size: 0.875rem; font-weight: 600; }
    .result dt:first-child { margin-top: 0; }
    .result dd { margin: 0; font-size: 1.0625rem; }
    .ref { font-variant-numeric: tabular-nums; font-weight: 600; }
    .status-badge { display: inline-flex; align-items: center; gap: var(--space-2); padding: 0 var(--space-3); border-radius: var(--radius-4); font-weight: 600; line-height: 2; }
    .status-badge--good { background: var(--success-tint); color: var(--success); }
    .status-badge--bad { background: var(--danger-tint); color: var(--danger); }
    .status-badge--pending { background: var(--teal-tint); color: var(--teal); }
    .status-next { margin: var(--space-2) 0 0; }
    .visit { margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--line); }
    .visit-note { padding-left: var(--space-2); border-left: 4px solid var(--success); font-weight: 600; }
  </style>
</head>
<body>
  <header class="site-header">
    <div class="site-header__inner">
      <a href="/"><img src="/assets/images/seal-216.webp" width="108" height="108" alt=""> Batu-Batu National High School</a>
    </div>
  </header>
  <main class="wrap" id="main">
    <a class="back" href="/">&larr; Home</a>
    <h1>Check your application</h1>
    <p class="lead">Use the reference number from your confirmation page.</p>

    <div class="status-check">
      <form method="post" action="/enroll_status.php" class="status-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <div class="form-field">
          <label for="ref">Reference number</label>
          <input type="text" id="ref" name="ref" value="<?= htmlspecialchars($ref) ?>" autocapitalize="characters" autocomplete="off" spellcheck="false" aria-describedby="ref-hint" required>
          <p class="hint" id="ref-hint">For example, 2627-0012-150310-14</p>
        </div>
        <div class="form-field">
          <label for="phone_last4">Last 4 digits of the guardian's mobile number</label>
          <input type="text" id="phone_last4" name="phone_last4" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" class="input-short" aria-describedby="phone-hint" required>
          <p class="hint" id="phone-hint">For 0917 123 4567, enter 4567</p>
        </div>
        <button type="submit" class="btn btn--primary">Check status</button>
      </form>

      <?php if ($statusError): ?>
        <p class="error" role="alert"><?= htmlspecialchars($statusError) ?></p>
      <?php endif; ?>
      
      <?php if ($statusResult): ?>
    </div>

    <div class="card result">
      <dl>
        <dt>Reference</dt>
        <dd class="ref"><?= htmlspecialchars($statusResult['ref']) ?></dd>
        <dt>Status</dt>
        <dd>
          <span class="status-badge status-badge--<?= $statusTone ?>">
            <span aria-hidden="true"><?= ['good' => '&#10003;', 'bad' => '&#10005;', 'pending' => '&#9719;'][$statusTone] ?></span>
            <?= htmlspecialchars($displayStatus) ?>
          </span>
          <?php if ($nextStep !== ''): ?>
            <p class="status-next"><?= htmlspecialchars($nextStep) ?></p>
          <?php endif; ?>
        </dd>
        <?php if (!empty($statusResult['reason'])): ?>
          <dt>Reason</dt>
          <dd><?= htmlspecialchars($statusResult['reason']) ?></dd>
        <?php endif; ?>
        <dt>Submitted</dt>
        <dd><?= htmlspecialchars(date('F j, Y', strtotime($statusResult['created_at']))) ?></dd>
      </dl>

        <?php if ($statusResult['can_visit'] && ($statusResult['visit'] !== null || $openSlots !== [])): ?>
          <section class="visit" aria-labelledby="visit-title">
            <h2 id="visit-title">Visit the school with the documents</h2>
            <?php if ($visitNote !== null): ?>
              <p class="visit-note" role="status"><?= htmlspecialchars($visitNote) ?></p>
            <?php endif; ?>
            <p>Still needed: <?= htmlspecialchars(implode(', ', $statusResult['missing'])) ?>.
              <?= $statusResult['visit'] !== null ? 'Your time: <strong>' . htmlspecialchars($statusResult['visit']) . '</strong>.' : 'Pick a time so you don\'t have to wait in line.' ?></p>
            <?php if ($openSlots !== []): ?>
              <form method="post" action="/enroll_status.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="visit">
                <input type="hidden" name="ref" value="<?= htmlspecialchars($statusResult['ref']) ?>">
                <div class="form-field">
                  <label for="slot"><?= $statusResult['visit'] !== null ? 'Change the time' : 'Time' ?></label>
                  <select id="slot" name="slot" required>
                    <?php if ($statusResult['visit'] === null): ?>
                      <option value="">Choose a time</option>
                    <?php endif; ?>
                    <?php foreach ($openSlots as $slot): ?>
                      <option value="<?= (int) $slot['id'] ?>" <?= $slot['id'] === $statusResult['visit_slot_id'] ? 'selected' : '' ?>><?= htmlspecialchars(SmartCampusVisitLabel($slot['visit_date'], $slot['starts_at']) . ($slot['left'] <= 3 ? ' (' . $slot['left'] . ' left)' : '')) ?></option>
                    <?php endforeach; ?>
                    <?php if ($statusResult['visit'] !== null): ?>
                      <option value="none">Cancel my visit time</option>
                    <?php endif; ?>
                  </select>
                </div>
                <button type="submit" class="btn btn--primary">Save time</button>
              </form>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </main>
  <footer class="site-footer">
    <div class="site-footer__inner">
      <a href="/">Home</a>
      <a href="/privacy.php">Privacy</a>
      <a href="/citizens_charter.php">Citizen&rsquo;s Charter</a>
    </div>
  </footer>
</body>
</html>
