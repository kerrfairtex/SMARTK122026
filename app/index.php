<?php
/**
 * SmartCampus K12 app: every page goes through here (/app/?page=...).
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use SmartCampus\App\Auth;
use SmartCampus\App\Csrf;
use SmartCampus\App\Db;
use SmartCampus\App\Http;
use SmartCampus\App\LoginResult;
use SmartCampus\App\Menu;
use SmartCampus\App\PdoAccountStore;
use SmartCampus\App\Session;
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
                Session::signIn($result->user);
                Http::redirect('./?page=home');
            }

            if ($result !== null) {
                $error = $result->message();
            }
        }
    }

    echo View::render('login', [
        'error' => $error,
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
    Http::redirect('./?page=login');
}

$item = Menu::find($user['role'], $page);

if ($item === null) {
    http_response_code(404);
}

echo View::render('layout', [
    'user' => $user,
    'menu' => Menu::forRole($user['role']),
    'current' => $item,
    'csrf' => Csrf::token($_SESSION),
    'content' => match (true) {
        $item === null => View::render('not-found'),
        $item['page'] === 'home' => View::render('home', [
            'user' => $user,
            'menu' => Menu::forRole($user['role']),
        ]),
        default => View::render('coming-soon', ['item' => $item]),
    },
]);
