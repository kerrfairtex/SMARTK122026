<?php
/**
 * @var string $error
 * @var string $notice Why the user was signed out, if they were.
 * @var string $username
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\View;

$notice ??= '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?= View::render('head', ['title' => 'Sign in']) ?>
</head>
<body class="login-page">
<main class="login-card">
    <img class="login-logo" src="/app/assets/logo.jpg" width="72" height="72" alt="Batu-Batu National High School seal">
    <h1>SmartCampus K-12</h1>
    <p class="muted">Batu-Batu National High School</p>

    <?php if ($error !== '') : ?>
        <p class="alert" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($notice !== '') : ?>
        <p class="notice" role="status"><?= View::e($notice) ?></p>
    <?php endif; ?>

    <form method="post" action="./?page=login" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

        <label for="username">Username</label>
        <input id="username" name="username" type="text" value="<?= View::e($username) ?>"
            autocomplete="username" autocapitalize="none" spellcheck="false" required>

        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>

        <button type="submit" class="button">Sign in</button>
    </form>

    <p class="muted small">Use the username and password the school gave you. Forgot your password? Ask the school office to reset it.</p>
    <p class="small"><a href="/">Back to the school website</a></p>
</main>
</body>
</html>
