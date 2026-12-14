<?php
/**
 * SmartCampus K-12 Enrollment API
 *
 * Public enrollment endpoint: enrollment configuration, application
 * status, and new applications. Staff review and enroll applications in
 * the SmartCampus app (/app/?page=enrollment).
 *
 * Grounded in the live kerrfairtex schema:
 *   - enrollment_applications: id, ref, learner_name, first_name, middle_name,
 *     last_name, name_suffix, birth_date, sex, birthplace, address,
 *     grade_level, school_year, enrollment_type, parent_name, parent_contact,
 *     parent_email, prev_school, last_grade, status, created_at
 *   - enrollment_periods: id, school_year, enrollment_opens, enrollment_closes,
 *     classes_begin, grade_levels, status, updated_at
 *   - enrollment_drafts: id, token, payload, status, expires_at, created_at, updated_at
 */

declare(strict_types=1);

require_once __DIR__ . '/public_bootstrap.php';
require_once __DIR__ . '/ProgramFunctions/SmartCampusSms.fnc.php';
require_once __DIR__ . '/ProgramFunctions/SmartCampusEnrollmentPeriod.fnc.php';
require_once __DIR__ . '/app/src/Http.php';
require_once __DIR__ . '/app/src/Session.php';
require_once __DIR__ . '/app/src/Enrollment.php';
require_once __DIR__ . '/app/src/BeefFields.php';

use SmartCampus\App\BeefFields;
use SmartCampus\App\Enrollment;

// Error handling — never display errors to applicants
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
// error_log goes to stderr (Docker php.ini), which Render shows in its logs.

// ---------------------------------------------------------------------------
// Database helpers (wrap the existing PostgreSQL connection)
// ---------------------------------------------------------------------------

/**
 * Get a PostgreSQL connection reusing the RosarioSIS db_start() bootstrap.
 */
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

/**
 * Execute a parameterized PostgreSQL query.
 * Uses pg_query_params for safe parameter binding.
 *
 * @return resource|false PostgreSQL result resource
 */
function enrollDbQuery($sql, $params = []) {
    $conn = db_conn();
    if ($params !== null && count($params) > 0) {
        $result = pg_query_params($conn, $sql, $params);
    } else {
        $result = pg_query($conn, $sql);
    }
    return $result;
}

/**
 * Fetch a single row as an associative array.
 */
function dbFetchRow($result) {
    if ($result === false) return null;
    $row = pg_fetch_assoc($result);
    return $row ?: null;
}

/**
 * Fetch all rows as an array of associative arrays.
 */
function dbFetchAll($result) {
    if ($result === false) return [];
    $rows = [];
    while ($row = pg_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

// ---------------------------------------------------------------------------
// Input validation and sanitization
// ---------------------------------------------------------------------------

function sanitizeInput($data, $type = 'string') {
    if (is_array($data)) {
        return array_map(function($item) use ($type) {
            return sanitizeInput($item, $type);
        }, $data);
    }

    if (empty($data) && $type !== 'date' && $type !== 'boolean') {
        return $data;
    }

    switch ($type) {
        // Text is stored as typed; every page escapes it when it shows it.
        // (Escaping here stored "O'Brien" as "O&#039;Brien".)
        case 'string':
            return trim((string)$data);

        case 'int':
            $sanitized = (int) $data;
            if ($sanitized < 0) {
                throw new Exception("Invalid integer value");
            }
            return $sanitized;

        case 'email':
            $sanitized = trim((string)$data);
            if (!filter_var($sanitized, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format");
            }
            return $sanitized;

        case 'phone':
            $sanitized = preg_replace('/[^0-9+()\-\s]/', '', (string)$data);
            if (!preg_match('/^\+?[\d\s\-\(\)]{10,}$/', $sanitized)) {
                throw new Exception("Invalid phone format. Please enter a valid phone number.");
            }
            return $sanitized;

        case 'date':
            $timestamp = strtotime((string)$data);
            if ($timestamp === false) {
                throw new Exception("Invalid date format. Expected YYYY-MM-DD.");
            }
            $sanitized = date('Y-m-d', $timestamp);
            $today = date('Y-m-d');
            if ($sanitized > $today) {
                throw new Exception("Date of birth cannot be in the future.");
            }
            $min_age_date = date('Y-m-d', strtotime('-25 years'));
            if ($sanitized < $min_age_date) {
                throw new Exception("Student age appears too old for current enrollment period.");
            }
            return $sanitized;

        case 'grade':
            // The school offers Junior (7-10) and Senior (11-12) High School only.
            $valid_grades = [
                'Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'
            ];
            if (!in_array($data, $valid_grades)) {
                throw new Exception("Invalid grade level. Must be one of: " . implode(', ', $valid_grades));
            }
            return $data;

        case 'grade_or_text':
            // For plastgrade: accept predefined grades OR free text
            $valid_grades = [
                'Kinder', 'Grade 1', 'Grade 2', 'Grade 3', 'Grade 4',
                'Grade 5', 'Grade 6', 'Grade 7', 'Grade 8', 'Grade 9',
                'Grade 10', 'Grade 11', 'Grade 12'
            ];
            if (in_array($data, $valid_grades)) {
                return $data;
            }
            // Allow free text (e.g., "Grade 6", "4th Grade", "Nursery", etc.)
            $sanitized = trim((string)$data);
            if (strlen($sanitized) < 1 || strlen($sanitized) > 100) {
                throw new Exception("Last grade completed must be 1-100 characters.");
            }
            return $sanitized;

        case 'boolean':
            $sanitized = filter_var($data, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($sanitized === null) {
                throw new Exception("Invalid boolean value");
            }
            return $sanitized;

        case 'text':
            return trim((string)$data);

        case 'school_year':
            $sanitized = trim((string)$data);
            if (!preg_match('/^\d{4}-\d{4}$/', $sanitized)) {
                throw new Exception("Invalid school year format. Expected YYYY-YYYY (e.g., 2026-2027).");
            }
            $parts = explode('-', $sanitized);
            if ((int)$parts[1] !== (int)$parts[0] + 1) {
                throw new Exception("Invalid school year range. Must be consecutive years (e.g., 2026-2027).");
            }
            return $sanitized;

        case 'enrollment_type':
            // Older pages sent "Transfer".
            $type = $data === 'Transfer' ? 'Transferee' : (string)$data;
            if (!isset(Enrollment::TYPES[$type])) {
                throw new Exception("Choose who the learner is: " . implode(', ', array_keys(Enrollment::TYPES)) . ".", 400);
            }
            return $type;

        default:
            return $data;
    }
}

/**
 * Generate unique enrollment reference number.
 * Format: BATU-YYYY-XXXXXX (6-digit numeric, matching existing data)
 */
function generateReferenceNumber() {
    $year = date('Y');
    $random_part = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    return "BATU-{$year}-{$random_part}";
}

/**
 * The window open today (early registration or enrollment) and its school
 * year. A form that names another school year (an old page left open) is
 * refused.
 *
 * @return array{school_year:string, kind:string, closes:string}
 */
function resolveEnrollmentPeriod($postedSchoolYear) {
    $window = SmartCampusEnrollmentWindow(db_conn(), date('Y-m-d'));

    if ($window === null || $window['state'] !== 'open') {
        throw new Exception("Online enrollment is not currently open.");
    }

    if ($postedSchoolYear !== '' && $postedSchoolYear !== $window['school_year']) {
        throw new Exception("Enrollment for " . htmlspecialchars($postedSchoolYear) . " is not currently open. Reload the page to apply for " . htmlspecialchars($window['school_year']) . ".");
    }

    return $window;
}

/**
 * Process enrollment submission.
 * Aligns to the live kerrfairtex.enrollment_applications schema.
 */
function handleEnrollmentSubmission($data) {
    $conn = db_conn();

    // Honeypot: if website_url is populated, this is a bot — reject silently
    if (!empty($data['website_url'])) {
        throw new Exception('Submission rejected.');
    }

    // Required fields (from the public form after rename)
    $required_fields = [
        'first_name', 'last_name', 'birth_date', 'laddress',
        'sex', 'birthplace', 'grade_level',
        'etype', 'pname', 'pcontact', 'plastgrade'
    ];

    foreach ($required_fields as $field) {
        if (!isset($data[$field]) || empty($data[$field])) {
            throw new Exception("Missing required field: " . $field);
        }
    }

    // Sanitize and validate all input
    $sanitized = [];

    $sanitized['first_name']      = sanitizeInput($data['first_name'], 'string');
    $sanitized['last_name']       = sanitizeInput($data['last_name'], 'string');
    $sanitized['middle_name']     = !empty($data['middle_name']) ? sanitizeInput($data['middle_name'], 'string') : null;
    $sanitized['name_suffix']     = !empty($data['name_suffix']) ? sanitizeInput($data['name_suffix'], 'string') : null;
    $sanitized['birth_date']      = sanitizeInput($data['birth_date'], 'date');
    $sanitized['laddress']        = sanitizeInput($data['laddress'], 'string');
    $sanitized['sex']             = sanitizeInput($data['sex'], 'string');
    $sanitized['birthplace']      = sanitizeInput($data['birthplace'], 'string');
    $sanitized['grade_level']     = sanitizeInput($data['grade_level'], 'grade');
    $sanitized['school_year']     = empty($data['school_year']) ? '' : sanitizeInput($data['school_year'], 'school_year');
    $sanitized['etype']           = sanitizeInput($data['etype'], 'enrollment_type');
    $sanitized['pname']           = sanitizeInput($data['pname'], 'string');
    $sanitized['pcontact']        = sanitizeInput($data['pcontact'], 'phone');
    $sanitized['pschool']         = sanitizeInput($data['pschool'] ?? '', 'string');
    $sanitized['plastgrade']      = sanitizeInput($data['plastgrade'], 'grade_or_text');

    // Optional fields
    $sanitized['pemail'] = !empty($data['pemail']) ? sanitizeInput($data['pemail'], 'email') : null;

    // A transferee or returning learner comes from another school.
    if (in_array($sanitized['etype'], ['Transferee', 'Returning'], true) && $sanitized['pschool'] === '') {
        throw new Exception('Please go back to step 3 and enter the previous school. It is needed for a transferee or a returning learner.', 400);
    }

    // Documents the family says they have (checkbox name => stored key).
    $documentFields = ['doc_bc' => 'birth_certificate', 'doc_rc' => 'report_card', 'doc_tc' => 'transfer_credentials', 'doc_other' => 'other'];
    $documents = [];
    foreach ($documentFields as $field => $key) {
        if (!empty($data[$field])) {
            $documents[] = $key;
        }
    }
    $sanitized['documents'] = implode(',', $documents);

    // LRN (DepEd Learner Reference Number): optional, because first-time
    // learners may not have one yet; when given it must be 12 digits.
    $lrn = preg_replace('/[\s-]/', '', (string)($data['lrn'] ?? ''));
    if ($lrn !== '' && !preg_match('/^\d{12}$/', $lrn)) {
        throw new Exception('Invalid LRN: it must be exactly 12 digits.', 400);
    }
    $sanitized['lrn'] = $lrn !== '' ? $lrn : null;

    // The rest of DepEd's enrollment form (BEEF): all optional, except the
    // Senior High semester and track for Grades 11-12.
    $beef = BeefFields::form($data);
    $beefErrors = BeefFields::validate($beef, $sanitized['grade_level']);
    if ($beefErrors !== []) {
        throw new Exception(reset($beefErrors), 400);
    }
    $beefValues = BeefFields::values($beef, $sanitized['grade_level'], $sanitized['laddress']);

    // RA 10173: the parent or guardian agrees to the privacy notice.
    $consent = $data['privacy_consent'] ?? '';
    if (!is_scalar($consent) || !in_array((string) $consent, ['1', 'on', 'yes', 'true'], true)) {
        throw new Exception('Please tick the box to agree to the privacy notice. We cannot keep the application without it.', 400);
    }

    // learner_name: construct from structured name components
    $nameParts = array_filter([
        $sanitized['first_name'],
        $sanitized['middle_name'],
        $sanitized['last_name'],
        $sanitized['name_suffix']
    ], function($p) { return $p !== null && $p !== ''; });
    $learnerName = implode(' ', $nameParts);

    // The open school year, from the enrollment dates staff set.
    $window = resolveEnrollmentPeriod($sanitized['school_year']);
    $sanitized['school_year'] = $window['school_year'];

    // One active application per learner.
    if ($sanitized['lrn'] !== null) {
        $dup = pg_query_params($conn,
            "SELECT 1 FROM kerrfairtex.enrollment_applications
             WHERE learner_ref_no = $1 AND status <> 'rejected' LIMIT 1",
            [$sanitized['lrn']]
        );
        if ($dup !== false && pg_num_rows($dup) > 0) {
            throw new Exception('An application with this LRN already exists. Check its status with your reference number, or contact the school.', 409);
        }
    }

    // Generate unique reference number
    $ref = generateReferenceNumber();

    // Ensure ref uniqueness (retry on collision)
    $attempts = 0;
    while ($attempts < 5) {
        $exists = pg_query_params($conn,
            "SELECT id FROM kerrfairtex.enrollment_applications WHERE ref = $1",
            [$ref]
        );
        if ($exists !== false && pg_num_rows($exists) === 0) {
            break;
        }
        $ref = generateReferenceNumber();
        $attempts++;
    }

    // INSERT into enrollment_applications matching the LIVE schema
    $sql = "INSERT INTO kerrfairtex.enrollment_applications (
        ref, learner_name, first_name, middle_name, last_name, name_suffix,
        birth_date, sex, birthplace, address,
        grade_level, school_year, enrollment_type,
        parent_name, parent_contact, parent_email,
        prev_school, last_grade, learner_ref_no, documents,
        " . implode(', ', BeefFields::COLUMNS) . ",
        intake, consent_at, status, created_at
    ) VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12, $13, $14, $15, $16, $17, $18, $19, $20, "
        . implode(', ', array_map(static fn (int $n): string => '$' . $n, range(21, 20 + count(BeefFields::COLUMNS))))
        . ', $' . (21 + count(BeefFields::COLUMNS)) . ", NOW(), 'submitted', NOW())
    RETURNING id";

    $params = [
        $ref,
        $learnerName,
        $sanitized['first_name'],
        $sanitized['middle_name'],
        $sanitized['last_name'],
        $sanitized['name_suffix'],
        $sanitized['birth_date'],
        $sanitized['sex'],
        $sanitized['birthplace'],
        $sanitized['laddress'],
        $sanitized['grade_level'],
        $sanitized['school_year'],
        $sanitized['etype'],
        $sanitized['pname'],
        $sanitized['pcontact'],
        $sanitized['pemail'],
        $sanitized['pschool'],
        $sanitized['plastgrade'],
        $sanitized['lrn'],
        $sanitized['documents'],
        ...BeefFields::params($beefValues),
        $window['kind'],
    ];

    $result = pg_query_params($conn, $sql, $params);

    if ($result === false) {
        throw new Exception("Failed to save application");
    }

    // Confirmation text with the reference number (never blocks the submission).
    $sms = SmartCampusNotifyGuardian($conn, (int)pg_fetch_result($result, 0, 0), 'submitted');

    // For the confirmation page: what happens next, and by when.
    return [
        'success' => true,
        'ref' => $ref,
        'status' => 'submitted',
        'message' => 'Enrollment application submitted successfully',
        'school_year' => $sanitized['school_year'],
        'intake' => $window['kind'],
        'documents_by' => $window['closes'],
        'sms_sent' => $sms === 'sent',
        'school_phone' => trim((string) getenv('SCHOOL_PHONE')) ?: null,
    ];
}

/**
 * Get current enrollment period configuration.
 * Uses the live schema: enrollment_periods with school_year, enrollment_opens,
 * enrollment_closes. Open status is determined by date comparison.
 */
function getEnrollmentConfiguration() {
    $window = SmartCampusEnrollmentWindow(db_conn(), date('Y-m-d'));

    if ($window === null) {
        return [
            'success' => true,
            'period' => null,
            'status' => 'Closed',
            'is_open' => false,
        ];
    }

    $isOpen = $window['state'] === 'open';

    return [
        'success' => true,
        'period' => [
            'enrollment_period_id' => $window['id'],
            'school_year' => $window['school_year'],
            'title' => $window['school_year'] . ' Academic Year',
            'enrollment_opens' => $window['opens'],
            'enrollment_closes' => $window['closes'],
            'classes_begin' => $window['classes_begin'],
            'kind' => $window['kind'],
        ],
        'status' => $isOpen ? 'Open' : 'Closed',
        'is_open' => $isOpen,
    ];
}

/**
 * Get application status by reference number.
 * Uses the live schema: ref is a UNIQUE column on enrollment_applications.
 */
function getApplicationStatus($ref) {
    $conn = db_conn();

    // Validate reference format: BATU-YYYY-XXXXXX
    if (!preg_match('/^BATU-\d{4}-\d{6}$/', $ref)) {
        throw new Exception("Invalid reference format.");
    }

    $sql = "SELECT ref, status, created_at
            FROM kerrfairtex.enrollment_applications
            WHERE ref = $1";

    $result = pg_query_params($conn, $sql, [$ref]);

    if ($result === false) {
        throw new Exception("Database error");
    }

    $row = pg_fetch_assoc($result);

    if (!$row) {
        return [
            'success' => false,
            'found' => false,
            'error' => "Application not found."
        ];
    }

    // Map internal status to display status
    $displayStatus = '';
    switch ($row['status']) {
        case 'submitted':
            $displayStatus = 'Submitted';
            break;
        case 'under_review':
            $displayStatus = 'Under Review';
            break;
        case 'approved':
            $displayStatus = 'Approved';
            break;
        case 'rejected':
            $displayStatus = 'Rejected';
            break;
        case 'enrolled':
            $displayStatus = 'Enrolled';
            break;
        default:
            $displayStatus = ucfirst(str_replace('_', ' ', $row['status']));
    }
    
    return [
        'success' => true,
        'found' => true,
        'ref' => $row['ref'],
        'status' => $displayStatus,
    ];
}


// ---------------------------------------------------------------------------
// Rate limiting: saved applications per client IP per hour
// ---------------------------------------------------------------------------

const ENROLL_RATE_LIMIT = 10;

/**
 * Counter file for this IP and hour. Kept on disk because PHP forgets
 * variables between requests. Only a hash of the IP is stored.
 */
function rateLimitFile(string $ip): string {
    $dir = sys_get_temp_dir() . '/smartcampus-enroll-rate';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . '/' . hash('sha256', $ip . '|' . date('Y-m-d H'));
}

function rateLimitCount(string $ip): int {
    $count = @file_get_contents(rateLimitFile($ip));
    return $count === false ? 0 : (int) $count;
}

/**
 * Refuse a submission once this IP has saved ENROLL_RATE_LIMIT
 * applications this hour. Failed attempts don't count, so a parent fixing
 * mistakes (or families sharing a mobile carrier's IP) isn't locked out.
 */
function checkRateLimit(string $ip): void {
    if (rateLimitCount($ip) >= ENROLL_RATE_LIMIT) {
        throw new Exception('Rate limit exceeded. Please try again later.', 429);
    }
}

function recordSubmission(string $ip): void {
    $file = rateLimitFile($ip);
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        // Never block applicants because the counter can't be written.
        error_log('Enrollment API: rate limit counter not writable');
        return;
    }
    flock($handle, LOCK_EX);
    $count = (int) stream_get_contents($handle);
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string) ($count + 1));
    flock($handle, LOCK_UN);
    fclose($handle);

    // Drop counters from earlier hours.
    foreach (glob(dirname($file) . '/*') ?: [] as $old) {
        if (@filemtime($old) < time() - 7200) {
            @unlink($old);
        }
    }
}

// ---------------------------------------------------------------------------
// Error logging
// ---------------------------------------------------------------------------

function logError($message, $context = []) {
    $entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'error' => $message,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200),
        'method' => $_SERVER['REQUEST_METHOD'] ?? 'unknown',
        'action' => $_GET['action'] ?? $_POST['action'] ?? 'unknown',
        'context' => $context
    ];
    error_log('[' . date('Y-m-d H:i:s') . '] Enrollment API: ' . json_encode($entry));
}

// ---------------------------------------------------------------------------
// Request handler
// ---------------------------------------------------------------------------

function handleRequest() {
    // Set JSON response headers
    header('Content-Type: application/json; charset=utf-8');

    // CORS: restrict to known frontend origin
    $allowedOrigin = getenv('CORS_ORIGIN') ?: 'https://smartk-122026.vercel.app';
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === $allowedOrigin) {
        header('Access-Control-Allow-Origin: ' . $origin);
    } else {
        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    }
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 86400');

    // Handle CORS preflight
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit(0);
    }

    // Initialize session
    if (session_status() === PHP_SESSION_NONE) {
        $cookieParams = [
            'lifetime' => 7200,
            'path' => '/',
            // Render ends HTTPS at its proxy, so PHP alone sees plain HTTP.
            'secure' => \SmartCampus\App\Session::isHttps($_SERVER),
            'httponly' => true,
            'samesite' => 'Lax'
        ];
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params($cookieParams);
        session_start();
    }

    // Generate CSRF token
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    try {
        $action = $_GET['action'] ?? $_POST['action'] ?? '';

        switch ($action) {
            case 'config':
                $result = getEnrollmentConfiguration();
                // The form reads its CSRF token from here before submitting.
                $result['csrf_token'] = $_SESSION['csrf_token'];
                http_response_code(200);
                echo json_encode($result);
                break;

        case 'status':
                if (empty($_GET['ref'])) {
                    throw new Exception("Missing required parameter: ref");
                }
                $result = getApplicationStatus($_GET['ref']);
                http_response_code($result['success'] ? 200 : 404);
                echo json_encode($result);
                break;

            case 'submit':
                // Rate limiting for unauthenticated public endpoint
                $clientIp = \SmartCampus\App\Http::clientIp($_SERVER);
                checkRateLimit($clientIp);

                // Parse JSON input
                $raw_input = file_get_contents('php://input');
                $input_data = json_decode($raw_input, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'error' => 'Invalid JSON input'
                    ]);
                    exit(0);
                }

                if (!is_array($input_data)) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'error' => 'Request body must be a JSON object'
                    ]);
                    exit(0);
                }

                // CSRF: the token from action=config is required.
                $token = $input_data['csrf_token'] ?? '';
                if (!is_string($token) || $token === '' ||
                    !hash_equals($_SESSION['csrf_token'], $token)) {
                    throw new Exception('Your session expired. Please reload the page and submit again.', 403);
                }

                $result = handleEnrollmentSubmission($input_data);
                recordSubmission($clientIp);
                http_response_code($result['success'] ? 201 : 400);
                echo json_encode($result);
                break;

            default:
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => "Unknown action. Supported: config, status, submit"
                ]);
                break;
        }

    } catch (Exception $e) {
        logError($e->getMessage());

        $code = 500;
        $msg = $e->getMessage();
        if ($e->getCode() >= 400 && $e->getCode() < 600) {
            $code = (int)$e->getCode();
        } elseif (strpos($msg, 'Missing required') !== false ||
            strpos($msg, 'Invalid') !== false ||
            strpos($msg, 'No enrollment period') !== false ||
            strpos($msg, 'not currently open') !== false ||
            strpos($msg, 'Rate limit') !== false ||
            strpos($msg, 'Invalid JSON') !== false ||
            strpos($msg, 'JSON object') !== false) {
            $code = 400;
        }

        http_response_code($code);
        echo json_encode([
            'success' => false,
            'error' => $msg
        ]);
    }
}

// Execute the request handler
handleRequest();
