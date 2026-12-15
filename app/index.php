<?php
/**
 * SmartCampus K12 app: every page goes through here (/app/?page=...).
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use SmartCampus\App\AdminOverview;
use SmartCampus\App\AdminPages;
use SmartCampus\App\AdviserPages;
use SmartCampus\App\Auth;
use SmartCampus\App\ClassAnnouncements;
use SmartCampus\App\ContinuingConfirmation;
use SmartCampus\App\Csrf;
use SmartCampus\App\Db;
use SmartCampus\App\FormPages;
use SmartCampus\App\Http;
use SmartCampus\App\LoginResult;
use SmartCampus\App\Menu;
use SmartCampus\App\PdoAccountStore;
use SmartCampus\App\Roles;
use SmartCampus\App\Session;
use SmartCampus\App\StudentPages;
use SmartCampus\App\StudentRecords;
use SmartCampus\App\SetupPages;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\UserAccounts;
use SmartCampus\App\View;

Http::sendSecurityHeaders();
Session::start($_SERVER);

$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'home';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$user = $_SESSION['user'] ?? null;

if ($page === 'login') {
    if ($user) {
        Http::redirect('./?page=home');
    }

    $error = '';
    $username = '';
    // Set by Session::expireIdle(); shown once.
    $notice = !empty($_SESSION['signed_out_idle']) ? 'You were signed out after 2 hours without activity. Please sign in again.' : '';
    unset($_SESSION['signed_out_idle']);

    if ($isPost) {
        $username = trim(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        if (!Csrf::isValid($_SESSION, $_POST)) {
            // A stale form, not a guess: not counted as a failed login.
            $error = 'Your session expired. Please sign in again.';
        } elseif ($username === '' || $password === '') {
            $error = 'Please enter your username and password.';
        } else {
            try {
                $auth = new Auth(
                    new PdoAccountStore(Db::connectFromEnv(getenv())),
                    Http::schoolYear()
                );
                $result = $auth->attempt(
                    $username,
                    $password,
                    Http::clientIp($_SERVER),
                    (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')
                );
            } catch (Throwable $exception) {
                error_log('[SmartCampus app] sign-in failed: ' . $exception->getMessage());
                http_response_code(503);
                $result = null;
                $error = 'We can\'t reach the school records right now. Please try again in a few minutes.';
            }

            if ($result !== null && $result->status === LoginResult::OK) {
                // Back to the page they asked for before signing in, if their
                // role has that page; otherwise Home.
                $returnTo = is_string($_SESSION['return_to'] ?? null) ? $_SESSION['return_to'] : '';
                unset($_SESSION['return_to']);
                parse_str((string) parse_url($returnTo, PHP_URL_QUERY), $asked);
                if (!is_string($asked['page'] ?? null) || ($asked['page'] !== 'password' && Menu::find($result->user['role'], $asked['page']) === null)) {
                    $returnTo = '';
                }
                Session::signIn($result->user);
                Http::redirect($returnTo !== '' ? $returnTo : './?page=home');
            }

            if ($result !== null) {
                $error = $result->message();
            }
        }
    }

    echo View::render('login', [
        'error' => $error,
        'notice' => $error === '' ? $notice : '',
        'username' => $username,
        'csrf' => Csrf::token($_SESSION),
    ]);
    exit;
}

if ($page === 'logout') {
    if ($isPost && Csrf::isValid($_SESSION, $_POST)) {
        Session::signOut();
        Http::redirect('./?page=login');
    }

    Http::redirect('./?page=home');
}

if (!$user) {
    if (!$isPost) {
        $_SESSION['return_to'] = Http::returnTo($_GET);
    }
    Http::redirect('./?page=login');
}

// A registrar may have changed this staff account's role since sign-in:
// use the current one, and sign out an account that may no longer sign in.
if (in_array($user['role'], Roles::STAFF, true)) {
    try {
        $role = (new UserAccounts(Db::connectFromEnv(getenv()), Http::schoolYear()))->staffRole($user['id']);
    } catch (Throwable $exception) {
        // Pages that need the database report the outage themselves.
        error_log('[SmartCampus app] role check failed: ' . $exception->getMessage());
        $role = $user['role'];
    }

    if ($role === null) {
        Session::signOut();
        Http::redirect('./?page=login');
    }

    if ($role !== $user['role']) {
        $_SESSION['user']['role'] = $role;
        $user = $_SESSION['user'];
    }
}

// Every signed-in user may change their own password.
if ($page === 'password') {
    $errors = [];

    if ($isPost) {
        if (!Csrf::isValid($_SESSION, $_POST)) {
            $errors[] = 'Your session expired. Please try again.';
        } else {
            $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

            try {
                $errors = (new UserAccounts(Db::connectFromEnv(getenv()), Http::schoolYear()))->changeOwnPassword(
                    $user['role'] === Roles::STUDENT ? 'student' : 'staff',
                    $user['id'],
                    $field('current'),
                    $field('password'),
                    $field('confirm')
                );
            } catch (Throwable $exception) {
                error_log('[SmartCampus app] password change failed: ' . $exception->getMessage());
                $errors[] = 'We can\'t reach the school records right now. Please try again in a few minutes.';
            }

            if ($errors === []) {
                session_regenerate_id(true);
                $_SESSION['flash'] = ['type' => 'ok', 'text' => 'Your password is changed. Use the new one next time you sign in.'];
                Http::redirect('./?page=home');
            }
        }
    }

    $item = ['page' => 'password', 'label' => 'Change password', 'summary' => '', 'ready' => true];
    $content = View::render('password', ['errors' => $errors, 'csrf' => Csrf::token($_SESSION)]);
} else {
    $item = Menu::find($user['role'], $page);
}

if ($page === 'password') {
    // $content was rendered above.
} elseif ($item === null) {
    http_response_code(404);
    $content = View::render('not-found');
} elseif ($item['page'] === 'home') {
    $overview = null;
    // Shown in place of the enrollment summary when it can't load.
    $summaryFailed = false;

    if ($user['role'] === Roles::ADMIN) {
        try {
            $overview = AdminOverview::build(Db::pgConnectFromEnv(getenv()), date('Y-m-d'), Http::schoolYear());
        } catch (Throwable $exception) {
            // The menu below still works without the overview.
            error_log('[SmartCampus app] admin overview failed: ' . $exception->getMessage());
            $summaryFailed = true;
        }
    }

    $enrolled = null;
    $slip = null;
    $attention = null;

    // Teachers handle applications too: the same list, without admin-only items.
    if ($user['role'] === Roles::TEACHER) {
        try {
            $attention = AdminOverview::attention(Db::pgConnectFromEnv(getenv()), date('Y-m-d'), false);
        } catch (Throwable $exception) {
            error_log('[SmartCampus app] teacher attention list failed: ' . $exception->getMessage());
            $summaryFailed = true;
        }
    }

    if ($user['role'] === Roles::STUDENT) {
        // The confirmation slip: will they continue here next school year?
        if ($isPost) {
            $answer = is_string($_POST['continuing'] ?? null) ? $_POST['continuing'] : '';

            if (!Csrf::isValid($_SESSION, $_POST)) {
                $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];
            } elseif ($answer === 'yes' || $answer === 'no') {
                try {
                    (new ContinuingConfirmation(Db::pgConnectFromEnv(getenv()), Http::schoolYear(), date('Y-m-d')))->answer($user['id'], $answer === 'yes');
                    $_SESSION['flash'] = ['type' => 'ok', 'text' => $answer === 'yes'
                        ? 'Thank you. The school has your confirmation that you will continue.'
                        : 'Thank you. The school knows you are moving to another school. Ask the registrar for your documents.'];
                } catch (Throwable $exception) {
                    error_log('[SmartCampus app] confirmation slip failed: ' . $exception->getMessage());
                    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Your answer was not saved. Please try again, or tell your adviser.'];
                }
            }

            Http::redirect('./?page=home');
        }

        try {
            $enrolled = StudentPages::enrolledIn(new StudentRecords(Db::connectFromEnv(getenv()), $user['id'], Http::schoolYear()), Http::schoolYear());
        } catch (Throwable $exception) {
            // The menu below still works without the summary.
            error_log('[SmartCampus app] student enrollment summary failed: ' . $exception->getMessage());
            $summaryFailed = true;
        }

        try {
            $slip = (new ContinuingConfirmation(Db::pgConnectFromEnv(getenv()), Http::schoolYear(), date('Y-m-d')))->slip($user['id']);
        } catch (Throwable $exception) {
            error_log('[SmartCampus app] confirmation slip failed: ' . $exception->getMessage());
            $summaryFailed = true;
        }
    }

    $content = View::render('home', [
        'user' => $user,
        'menu' => Menu::forRole($user['role']),
        'overview' => $overview,
        'enrolled' => $enrolled,
        'slip' => $slip,
        'attention' => $attention,
        'summaryFailed' => $summaryFailed,
        'csrf' => Csrf::token($_SESSION),
    ]);
} elseif (!$item['ready']) {
    $content = View::render('coming-soon', ['item' => $item]);
} else {
    try {
        $result = renderReadyPage($item['page'], $user, $_GET, $_POST, $isPost, $_SESSION);

        if (isset($result['redirect'])) {
            Http::redirect($result['redirect']);
        }

        if (isset($result['download'])) {
            Http::download($result['download']['name'], $result['download']['type'], $result['download']['body']);
        }

        $content = $result['html'];
    } catch (Throwable $exception) {
        error_log('[SmartCampus app] page ' . $item['page'] . ' failed: ' . $exception->getMessage());
        http_response_code(503);
        $content = View::render('load-error', ['label' => $item['label']]);
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

echo View::render('layout', [
    'user' => $user,
    'menu' => Menu::forRole($user['role']),
    'current' => $item,
    'csrf' => Csrf::token($_SESSION),
    'flash' => is_array($flash) ? $flash : null,
    'content' => $content,
]);

/**
 * @param array{id:int, role:string} $user
 * @param array<string,mixed> $get
 * @param array<string,mixed> $post
 * @param array<string,mixed> $session
 * @return array{html?:string, redirect?:string, download?:array{name:string, type:string, body:string}}
 */
function renderReadyPage(string $page, array $user, array $get, array $post, bool $isPost, array &$session): array
{
    $today = new DateTimeImmutable('today');

    if ($user['role'] === Roles::STUDENT && in_array($page, StudentPages::PAGES, true)) {
        $db = Db::connectFromEnv(getenv());
        $records = new StudentRecords($db, $user['id'], Http::schoolYear());
        $classNews = new ClassAnnouncements($db, Http::schoolYear());

        return ['html' => StudentPages::render($page, $records, $today, $classNews)];
    }

    if ($page === FormPages::PAGE && ($user['role'] === Roles::ADMIN || $user['role'] === Roles::TEACHER)) {
        $pages = new FormPages(
            Db::connectFromEnv(getenv()),
            Db::pgConnectFromEnv(getenv()),
            $user['role'] === Roles::TEACHER ? $user['id'] : null,
            $today
        );

        return $pages->handle($get, $session);
    }

    if ($user['role'] === Roles::TEACHER && $page === 'enrollment') {
        $pages = new SetupPages(Db::connectFromEnv(getenv()), Db::pgConnectFromEnv(getenv()), Http::schoolYear(), $user['id']);

        return $pages->handle($page, $get, $post, $isPost, $session);
    }

    if ($user['role'] === Roles::TEACHER && $page === AdviserPages::PAGE) {
        return (new AdviserPages(Db::pgConnectFromEnv(getenv()), $user['id']))->handle($get, $post, $isPost, $session);
    }

    if ($user['role'] === Roles::TEACHER && in_array($page, TeacherPages::PAGES, true)) {
        $pages = new TeacherPages(Db::connectFromEnv(getenv()), $user, Http::schoolYear(), $today);

        return $pages->handle($page, $get, $post, $isPost, $session);
    }

    if ($user['role'] === Roles::ADMIN && in_array($page, AdminPages::PAGES, true)) {
        $pages = new AdminPages(Db::connectFromEnv(getenv()), $user['id'], Http::schoolYear(), $today);

        return $pages->handle($page, $get, $post, $isPost, $session);
    }

    if ($user['role'] === Roles::ADMIN && in_array($page, SetupPages::PAGES, true)) {
        $pages = new SetupPages(Db::connectFromEnv(getenv()), Db::pgConnectFromEnv(getenv()), Http::schoolYear(), null, $user['id']);

        return $pages->handle($page, $get, $post, $isPost, $session);
    }

    throw new LogicException('No page renderer for ' . $user['role'] . '/' . $page);
}
